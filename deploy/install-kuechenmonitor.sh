#!/usr/bin/env bash
# =============================================================================
#  WolfCash – Küchenmonitor-Installation für Debian 12 / 13 (All-in-One-Touch)
# =============================================================================
#
#  Macht aus einem All-in-One-Touchgerät einen Küchenmonitor, der nach dem
#  Einschalten direkt die Bons seiner Produktionsstation anzeigt.
#
#  Grundlage ist ein minimales Debian ohne Desktop (Netinst, bei der
#  Softwareauswahl nur "SSH-Server" und "Standard-Systemwerkzeuge"), wie beim
#  Kiosk-Modus der All-in-One-Kasse (install.sh --kiosk). Das Skript installiert:
#    cage (minimaler Wayland-Kiosk-Compositor) und Chromium,
#    Avahi (findet den WolfCash-Server im Netz), PipeWire (Signalton),
#    automatische Sicherheitsupdates,
#  und richtet ein:
#    Gerät am Server registrieren und auf die Freigabe im Admin warten,
#    Produktionsstation aus der Liste des Servers wählen,
#    Dienst wolfcash-kds: Chromium im Vollbild auf tty1, startet selbst,
#    nächtlicher Neustart des Browsers um 04:30.
#
#  Der Server braucht eine WolfCash-Version mit Küchenmonitor-Unterstützung
#  (/kiosk/start für Geräte "kds", /production/stations).
#
#  Aufruf (als root):
#    sudo bash install-kuechenmonitor.sh
#  Debian ohne sudo:
#    su -c "bash install-kuechenmonitor.sh"
#  Später nur Ansicht und Station wechseln (das Skript liegt dann auf dem Gerät):
#    sudo wolfcash-kds-setup --station
#
#  Ansicht: Küchenmonitor (Standard) oder Abholanzeige für die Gäste
#  (Abholnummern), vorab z. B. mit WC_KDS_VIEW=pickup.
#
#  Alle Eingaben können auch vorab als Umgebungsvariable gesetzt werden,
#  dann wird nicht gefragt, z. B.:
#    sudo WC_KDS_SERVER=192.168.1.10 WC_KDS_STATION=Grill bash install-kuechenmonitor.sh
#  Mit WC_NONINTERACTIVE=1 werden für alle nicht gesetzten Werte die
#  Vorgaben verwendet.
#
#  Das Skript ist wiederholbar: Ein zweiter Lauf behält den Geräteschlüssel
#  (das Gerät bleibt im Admin freigegeben) und schlägt die bisherigen Werte vor.
# =============================================================================

set -Eeuo pipefail

# ---------------------------------------------------------------------------
# Hilfsfunktionen
# ---------------------------------------------------------------------------
C_RESET=$'\e[0m'; C_BOLD=$'\e[1m'; C_GREEN=$'\e[32m'; C_YELLOW=$'\e[33m'; C_RED=$'\e[31m'; C_BLUE=$'\e[34m'

step()  { echo; echo "${C_BLUE}${C_BOLD}==> $*${C_RESET}"; }
info()  { echo "    $*"; }
ok()    { echo "${C_GREEN}    ✔ $*${C_RESET}"; }
warn()  { echo "${C_YELLOW}    ! $*${C_RESET}"; }
die()   { echo "${C_RED}FEHLER: $*${C_RESET}" >&2; exit 1; }

trap 'die "Abbruch in Zeile $LINENO (Befehl: $BASH_COMMAND)"' ERR

# ask VAR "Frage" "Vorgabe"  – übernimmt eine bereits gesetzte Variable
ask() {
    local var="$1" question="$2" default="${3:-}" answer
    if [[ -n "${!var:-}" ]]; then return; fi
    if [[ "${WC_NONINTERACTIVE:-0}" == "1" ]]; then
        printf -v "$var" '%s' "$default"; return
    fi
    if [[ -n "$default" ]]; then
        read -r -p "  $question [${default}]: " answer
    else
        read -r -p "  $question: " answer
    fi
    printf -v "$var" '%s' "${answer:-$default}"
}

# ask_yn VAR "Frage" "j|n"
ask_yn() {
    local var="$1" question="$2" default="${3:-n}" answer
    if [[ -z "${!var:-}" ]]; then
        if [[ "${WC_NONINTERACTIVE:-0}" == "1" ]]; then
            answer="$default"
        else
            read -r -p "  $question (j/n) [${default}]: " answer
            answer="${answer:-$default}"
        fi
        printf -v "$var" '%s' "$answer"
    fi
    case "${!var,,}" in j|ja|y|yes|1|true) printf -v "$var" '1' ;; *) printf -v "$var" '0' ;; esac
}

CONF=/etc/wolfcash/kds.env
SETUP_BIN=/usr/local/sbin/wolfcash-kds-setup
KDS_USER=kds

# Basis-URL des Servers aus der Eingabe (IP, Name oder URL).
# Ohne Schema wird ein Name in eine IPv4-Adresse aufgelöst: Die Kasse
# erkennt das lokale Netz nur an einer privaten IP (kein HTTPS-Zwang,
# WebSocket über den Server selbst statt über die öffentliche Domain).
# Dieselbe Logik steht im Startskript wolfcash-kds-browser.
server_base() {
    local server="${1%/}" host port="" ip
    if [[ "$server" =~ ^https?:// ]]; then
        printf '%s' "$server"; return
    fi
    host="${server%%:*}"
    if [[ "$server" == *:* ]]; then port=":${server##*:}"; fi
    if [[ "$host" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
        ip="$host"
    else
        ip="$(getent ahostsv4 "$host" 2>/dev/null | awk 'NR == 1 { print $1 }' || true)"
    fi
    printf 'http://%s%s' "${ip:-$host}" "$port"
}

# api_post PFAD JSON – Antwort auf stdout
api_post() {
    curl -fsS --max-time 10 -H 'Content-Type: application/json' -H 'Accept: application/json' \
        -d "$2" "${BASE}$1"
}

device_status() {
    api_post /api/device/status "$(jq -nc --arg fp "$KDS_DEVICE" '{fingerprint: $fp}')" \
        | jq -r '.status // "unknown"'
}

# Konfiguration schreiben (Werte shell-sicher gequotet, gelesen von bash)
write_conf() {
    install -d -m 0755 /etc/wolfcash
    ( umask 027
      {
        echo "# WolfCash Küchenmonitor – geschrieben von wolfcash-kds-setup"
        printf 'KDS_SERVER=%q\n'       "$KDS_SERVER"
        printf 'KDS_DEVICE=%q\n'       "$KDS_DEVICE"
        printf 'KDS_STATION=%q\n'      "$KDS_STATION"
        printf 'KDS_STATION_NAME=%q\n' "$KDS_STATION_NAME"
        printf 'KDS_VIEW=%q\n'         "$KDS_VIEW"
        printf 'KDS_SCALE=%q\n'        "$KDS_SCALE"
      } >"$CONF"
    )
    if id "$KDS_USER" >/dev/null 2>&1; then
        chown root:"$KDS_USER" "$CONF"
    fi
    chmod 0640 "$CONF"
}

# Produktionsstation wählen: setzt KDS_STATION (leer = alle) und KDS_STATION_NAME.
# WC_KDS_STATION kann eine ID, ein Name oder "alle" sein.
choose_station() {
    local json http i count id name choice answer preset=""

    json="$(mktemp)"
    http="$(curl -sS --max-time 10 -o "$json" -w '%{http_code}' \
        -H 'Accept: application/json' -H "Cookie: wolfcash_device=${KDS_DEVICE}" \
        "${BASE}/production/stations" || true)"

    if [[ "$http" != "200" ]] || ! jq -e 'type == "array"' "$json" >/dev/null 2>&1; then
        rm -f "$json"
        case "$http" in
            403) die "Der Server kennt dieses Gerät nicht als freigegeben (HTTP 403). Im Admin unter \"Geräte\" prüfen." ;;
            404) die "Der Server liefert keine Stationsliste – zuerst WolfCash auf dem Server aktualisieren (sudo wolfcash-deploy)." ;;
            *)   die "Stationsliste nicht abrufbar (HTTP ${http:-keine Antwort}) von ${BASE}." ;;
        esac
    fi

    count="$(jq 'length' "$json")"
    if [[ "$count" == "0" ]]; then
        warn "Am Server sind noch keine Produktionsstationen angelegt – der Monitor zeigt alle Bons."
        warn "Station später wählen: sudo ${SETUP_BIN} --station"
        KDS_STATION=""; KDS_STATION_NAME=""
        rm -f "$json"; return
    fi

    # Vorgabe: WC_KDS_STATION (ID oder Name), sonst die bisherige Station
    preset="${WC_KDS_STATION:-${KDS_STATION:-}}"
    if [[ -n "${WC_KDS_STATION:-}" ]]; then
        case "${WC_KDS_STATION,,}" in
            0|alle|all) KDS_STATION=""; KDS_STATION_NAME=""; rm -f "$json"; return ;;
        esac
        id="$(jq -r --arg s "$WC_KDS_STATION" \
            'map(select((.id | tostring) == $s or (.name | ascii_downcase) == ($s | ascii_downcase))) | first | .id // empty' "$json")"
        [[ -n "$id" ]] || die "Station \"${WC_KDS_STATION}\" gibt es am Server nicht."
        KDS_STATION="$id"
        KDS_STATION_NAME="$(jq -r --argjson id "$id" 'map(select(.id == $id)) | first | .name' "$json")"
        rm -f "$json"; return
    fi

    echo
    echo "  Produktionsstationen am Server:"
    echo "     0) alle Stationen"
    choice=0
    for ((i = 0; i < count; i++)); do
        id="$(jq -r ".[$i].id" "$json")"
        name="$(jq -r ".[$i].name" "$json")"
        printf '    %2d) %s\n' "$((i + 1))" "$name"
        if [[ "$id" == "$preset" ]]; then choice=$((i + 1)); fi
    done
    # Mit nur einer Station ist sie die naheliegende Wahl
    if [[ -z "$preset" && "$count" == "1" ]]; then choice=1; fi

    while true; do
        if [[ "${WC_NONINTERACTIVE:-0}" == "1" ]]; then
            answer="$choice"
        else
            read -r -p "  Welche Station zeigt dieser Monitor? [${choice}]: " answer
            answer="${answer:-$choice}"
        fi
        if [[ "$answer" =~ ^[0-9]+$ ]] && (( answer <= count )); then break; fi
        warn "Bitte eine Zahl von 0 bis ${count} eingeben."
        if [[ "${WC_NONINTERACTIVE:-0}" == "1" ]]; then die "Ungültige Station."; fi
    done

    if (( answer == 0 )); then
        KDS_STATION=""; KDS_STATION_NAME=""
    else
        KDS_STATION="$(jq -r ".[$((answer - 1))].id" "$json")"
        KDS_STATION_NAME="$(jq -r ".[$((answer - 1))].name" "$json")"
    fi
    rm -f "$json"
}

# Ansicht wählen: setzt KDS_VIEW (monitor = Küchenmonitor, pickup = Abholanzeige).
# WC_KDS_VIEW kann monitor/kueche oder pickup/abholung sein.
choose_view() {
    local answer current=1
    if [[ "${KDS_VIEW:-monitor}" == "pickup" ]]; then current=2; fi
    if [[ -n "${WC_KDS_VIEW:-}" ]]; then
        case "${WC_KDS_VIEW,,}" in
            pickup|abholung|abholanzeige|2) KDS_VIEW=pickup ;;
            *) KDS_VIEW=monitor ;;
        esac
        return
    fi
    echo "    1) Küchenmonitor (Bons der Station)"
    echo "    2) Abholanzeige für die Gäste (Abholnummern)"
    while true; do
        if [[ "${WC_NONINTERACTIVE:-0}" == "1" ]]; then
            answer="$current"
        else
            read -r -p "  Was zeigt dieser Bildschirm? [${current}]: " answer
            answer="${answer:-$current}"
        fi
        case "$answer" in
            1) KDS_VIEW=monitor; break ;;
            2) KDS_VIEW=pickup; break ;;
        esac
        warn "Bitte 1 oder 2 eingeben."
    done
}

view_label() { if [[ "${KDS_VIEW:-monitor}" == "pickup" ]]; then echo "Abholanzeige"; else echo "Küchenmonitor"; fi; }

# Prüft die ganze Kette: /kiosk/start muss zur gewählten Ansicht weiterleiten.
check_start_redirect() {
    local target expected="/production"
    if [[ "${KDS_VIEW:-monitor}" == "pickup" ]]; then expected="/pickup"; fi
    target="$(curl -sS --max-time 10 -o /dev/null -w '%{redirect_url}' \
        "${BASE}/kiosk/start?device=${KDS_DEVICE}&station=${KDS_STATION}&view=${KDS_VIEW:-monitor}" || true)"
    if [[ "$target" == *"${expected}"* ]]; then
        ok "Start-Adresse führt zur Ansicht $(view_label)"
    else
        warn "Der Server leitet nicht zur Ansicht $(view_label) weiter (Ziel: ${target:-keins})."
        warn "Wahrscheinlich ist die WolfCash-Version am Server zu alt – dort: sudo wolfcash-deploy"
    fi
}

station_label() { if [[ -n "$KDS_STATION" ]]; then echo "$KDS_STATION_NAME"; else echo "alle Stationen"; fi; }

# ---------------------------------------------------------------------------
# Aufruf
# ---------------------------------------------------------------------------
MODE=full
case "${1:-}" in
    "") ;;
    --station|--station-wechseln) MODE=station ;;
    -h|--help)
        echo "Aufruf: $0              Küchenmonitor einrichten (Debian 12/13, All-in-One mit Touch)"
        echo "        $0 --station    Nur Ansicht (Küchenmonitor/Abholanzeige) und Station wechseln"
        exit 0 ;;
    *) die "Unbekannte Option: $1 (siehe --help)" ;;
esac

# ---------------------------------------------------------------------------
# Voraussetzungen
# ---------------------------------------------------------------------------
[[ $EUID -eq 0 ]] || die "Bitte als root ausführen: sudo bash $0  (Debian ohne sudo: su -c \"bash $0\")"
[[ -r /etc/os-release ]] || die "/etc/os-release fehlt – unbekanntes System."
# shellcheck disable=SC1091
. /etc/os-release
[[ "${ID:-}" == "debian" ]] \
    || die "Nur für Debian vorgesehen (unter Ubuntu gibt es Chromium nur als Snap). Gefunden: ${PRETTY_NAME:-unbekannt}"
case "${VERSION_ID:-}" in
    12|13) ;;
    *) warn "Debian ${VERSION_ID:-?} ist nicht getestet (getestet: Debian 12, 13)." ;;
esac
command -v systemctl >/dev/null || die "systemd wird benötigt."

# Bisherige Werte (zweiter Lauf, --station)
KDS_SERVER=""; KDS_DEVICE=""; KDS_STATION=""; KDS_STATION_NAME=""; KDS_SCALE="1"; KDS_VIEW="monitor"
if [[ -r "$CONF" ]]; then
    # shellcheck disable=SC1090
    . "$CONF"
fi

# ---------------------------------------------------------------------------
# Nur Station wechseln
# ---------------------------------------------------------------------------
if [[ "$MODE" == "station" ]]; then
    [[ -n "$KDS_SERVER" && -n "$KDS_DEVICE" ]] \
        || die "Dieses Gerät ist noch nicht eingerichtet – zuerst ohne Option aufrufen."
    command -v jq >/dev/null || die "jq fehlt – Einrichtung erneut ohne Option aufrufen."
    BASE="$(server_base "$KDS_SERVER")"
    echo
    echo "${C_BOLD}WolfCash – Ansicht und Station wechseln${C_RESET}  (Server: ${BASE})"
    echo "  Bisher: $(view_label), $(station_label)"
    choose_view
    choose_station
    write_conf
    check_start_redirect
    systemctl restart wolfcash-kds.service
    echo
    echo "${C_GREEN}${C_BOLD}Der Monitor zeigt jetzt: $(view_label), $(station_label)${C_RESET}"
    exit 0
fi

echo
echo "${C_BOLD}WolfCash – Küchenmonitor einrichten${C_RESET}"
echo "Dieses Gerät zeigt danach nach jedem Einschalten den Küchenmonitor"
echo "seiner Produktionsstation im Vollbild (Touch)."
echo "Leere Eingabe übernimmt den Wert in eckigen Klammern."

# ---------------------------------------------------------------------------
# Pakete
# ---------------------------------------------------------------------------
step "Pakete installieren"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q --no-install-recommends \
    ca-certificates curl jq \
    cage chromium fonts-dejavu-core fonts-noto-color-emoji \
    libpam-systemd dbus-user-session \
    avahi-daemon avahi-utils libnss-mdns \
    pipewire pipewire-pulse wireplumber \
    unattended-upgrades
systemctl enable --now avahi-daemon >/dev/null 2>&1 || true
ok "cage $(dpkg-query -W -f='${Version}' cage 2>/dev/null), Chromium $(dpkg-query -W -f='${Version}' chromium 2>/dev/null)"

# Sicherheitsupdates (auch Chromium) automatisch einspielen
cat >/etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
// WolfCash Küchenmonitor – vom Installationsskript geschrieben
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF
ok "Automatische Sicherheitsupdates aktiv"

# ---------------------------------------------------------------------------
# Eingaben
# ---------------------------------------------------------------------------
step "Gerät"
ask WC_KDS_HOSTNAME "Hostname dieses Monitors" "$(hostname -s 2>/dev/null || echo kds-01)"
[[ "$WC_KDS_HOSTNAME" =~ ^[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?$ ]] \
    || die "Ungültiger Hostname: $WC_KDS_HOSTNAME (nur Buchstaben, Ziffern, Bindestrich)"
ask WC_KDS_TIMEZONE "Zeitzone" "$(timedatectl show -p Timezone --value 2>/dev/null || echo Europe/Vienna)"
ask WC_KDS_SCALE "Zoom der Anzeige (1 = normal, 1.25 = größere Schrift)" "${KDS_SCALE:-1}"
[[ "$WC_KDS_SCALE" =~ ^[0-9]+(\.[0-9]+)?$ ]] || die "Zoom muss eine Zahl sein, z. B. 1 oder 1.25."
KDS_SCALE="$WC_KDS_SCALE"

step "WolfCash-Server"
DISCOVERED=""
if [[ -z "${WC_KDS_SERVER:-}" && -z "$KDS_SERVER" ]]; then
    info "Suche WolfCash-Server im Netz (mDNS) …"
    # =;iface;IPv4;Name;_wolfcash._tcp;local;host.local;192.168.1.10;80;"txt"…
    while IFS=';' read -r _ _ proto name _ _ _ addr port _; do
        [[ "$proto" == "IPv4" && -n "$addr" ]] || continue
        entry="$addr"
        if [[ "$port" != "80" ]]; then entry="${addr}:${port}"; fi
        if [[ " $DISCOVERED " == *" $entry "* ]]; then continue; fi
        DISCOVERED+="${DISCOVERED:+ }$entry"
        info "gefunden: ${name//\\032/ } → ${entry}"
    done < <(timeout 10 avahi-browse -rpt _wolfcash._tcp 2>/dev/null | grep '^=' || true)
    [[ -n "$DISCOVERED" ]] || info "Kein Server gefunden – Adresse bitte eingeben."
fi
info "Server im lokalen Netz: am besten seine feste IP (z. B. 192.168.1.10);"
info "  ein Name (kassa-01.local) wird bei jedem Start in die IP aufgelöst."
info "Cloud-Server bzw. nur übers Internet erreichbar: die https://-Adresse"
info "  (z. B. https://kassa.example.at)."
ask WC_KDS_SERVER "Adresse des WolfCash-Servers" "${KDS_SERVER:-${DISCOVERED%% *}}"
[[ -n "$WC_KDS_SERVER" ]] || die "Ohne Server-Adresse geht es nicht."
KDS_SERVER="${WC_KDS_SERVER%/}"
BASE="$(server_base "$KDS_SERVER")"
info "Verbinde mit ${BASE} …"
curl -fsS --max-time 10 -o /dev/null "${BASE}/up" \
    || die "Der Server antwortet unter ${BASE}/up nicht. Adresse und Netzwerk prüfen."
ok "Server erreichbar: ${BASE}"
if [[ "$BASE" == https://* ]]; then
    info "Verbindung übers Internet: Ohne Internet zeigt der Monitor keine neuen Bons."
    if [[ -n "$DISCOVERED" ]]; then
        warn "Im lokalen Netz wurde ein WolfCash-Server gefunden (${DISCOVERED})."
        warn "Ist es derselbe, besser dessen IP verwenden – dann läuft die Küche auch ohne Internet."
    fi
elif [[ "$KDS_SERVER" =~ ^http:// ]]; then
    warn "Unverschlüsseltes http:// außerhalb des lokalen Netzes vermeiden."
fi

# ---------------------------------------------------------------------------
# System
# ---------------------------------------------------------------------------
step "System"
if [[ "$(hostname)" != "$WC_KDS_HOSTNAME" ]]; then
    hostnamectl set-hostname "$WC_KDS_HOSTNAME"
    if grep -qE '^127\.0\.1\.1\s' /etc/hosts; then
        sed -i -E "s/^127\.0\.1\.1\s.*/127.0.1.1\t${WC_KDS_HOSTNAME}/" /etc/hosts
    else
        printf '127.0.1.1\t%s\n' "$WC_KDS_HOSTNAME" >>/etc/hosts
    fi
fi
timedatectl set-timezone "$WC_KDS_TIMEZONE" || warn "Zeitzone $WC_KDS_TIMEZONE nicht gesetzt."
timedatectl set-ntp true >/dev/null 2>&1 || true
ok "Hostname ${WC_KDS_HOSTNAME}, Zeitzone ${WC_KDS_TIMEZONE}"

if ! id "$KDS_USER" >/dev/null 2>&1; then
    useradd --create-home --shell /usr/sbin/nologin --comment "WolfCash Küchenmonitor" "$KDS_USER"
fi
for grp in video render input audio; do
    getent group "$grp" >/dev/null && usermod -aG "$grp" "$KDS_USER"
done
ok "Benutzer ${KDS_USER}"

# Das Skript selbst bleibt auf dem Gerät, für "--station" und spätere Läufe
SELF="$(readlink -f "${BASH_SOURCE[0]}" 2>/dev/null || true)"
if [[ -f "$SELF" && "$SELF" != "$SETUP_BIN" ]]; then
    install -m 0755 "$SELF" "$SETUP_BIN"
    ok "$SETUP_BIN"
fi

# ---------------------------------------------------------------------------
# Gerät am Server registrieren und freigeben lassen
# ---------------------------------------------------------------------------
step "Gerät am Server anmelden"
# Geräteschlüssel einmal erzeugen und bei weiteren Läufen behalten
[[ "$KDS_DEVICE" =~ ^[0-9a-f-]{36}$ ]] || KDS_DEVICE="$(cat /proc/sys/kernel/random/uuid)"
DEVICE_CODE="$(printf '%s' "${KDS_DEVICE:0:4}" | tr 'a-f' 'A-F')"
DEVICE_NAME="Küchenmonitor ${WC_KDS_HOSTNAME} · ${DEVICE_CODE}"
write_conf

STATUS="$(device_status)" || die "Gerätestatus nicht abrufbar von ${BASE}/api/device/status."
if [[ "$STATUS" == "unknown" ]]; then
    # Nur neue Geräte registrieren, damit ein im Admin vergebener Name bleibt
    STATUS="$(api_post /api/device/register "$(jq -nc \
        --arg fp "$KDS_DEVICE" --arg name "$DEVICE_NAME" \
        '{uuid: $fp, fingerprint: $fp, name: $name, platform: "kds"}')" | jq -r '.status')" \
        || die "Registrierung am Server fehlgeschlagen."
    ok "Registriert als \"${DEVICE_NAME}\""
fi

case "$STATUS" in
    approved) ok "Gerät ist am Server freigegeben" ;;
    blocked)  die "Das Gerät ist im Admin unter \"Geräte\" gesperrt – dort freigeben und das Skript erneut starten." ;;
    *)
        echo
        echo "  ${C_BOLD}Bitte jetzt im WolfCash-Admin unter \"Geräte\" freigeben:${C_RESET}"
        echo "      ${C_BOLD}${DEVICE_NAME}${C_RESET}   (Code ${C_BOLD}${DEVICE_CODE}${C_RESET})"
        echo "  Warte auf die Freigabe … (Abbrechen mit Strg+C, später einfach erneut starten)"
        while [[ "$STATUS" != "approved" ]]; do
            sleep 5
            STATUS="$(device_status 2>/dev/null || echo "$STATUS")"
            if [[ "$STATUS" == "blocked" ]]; then die "Das Gerät wurde im Admin gesperrt."; fi
        done
        ok "Gerät freigegeben"
        ;;
esac

step "Ansicht und Produktionsstation"
choose_view
choose_station
write_conf
ok "Ansicht: $(view_label), Station: $(station_label)"
check_start_redirect

# ---------------------------------------------------------------------------
# Vollbild-Browser
# ---------------------------------------------------------------------------
step "Vollbild-Browser (Dienst wolfcash-kds)"

cat >/usr/local/bin/wolfcash-kds-browser <<'EOF'
#!/usr/bin/env bash
# Startet den Küchenmonitor im Vollbild (läuft unter cage, Benutzer kds).
# Konfiguration: /etc/wolfcash/kds.env – ändern mit: sudo wolfcash-kds-setup
# shellcheck disable=SC1091
. /etc/wolfcash/kds.env

# Server-Adresse wie in wolfcash-kds-setup auflösen (Name → IPv4)
base() {
    local server="${KDS_SERVER%/}" host port="" ip
    if [[ "$server" =~ ^https?:// ]]; then printf '%s' "$server"; return; fi
    host="${server%%:*}"
    [[ "$server" == *:* ]] && port=":${server##*:}"
    if [[ "$host" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
        ip="$host"
    else
        ip="$(getent ahostsv4 "$host" 2>/dev/null | awk 'NR == 1 { print $1 }')"
    fi
    printf 'http://%s%s' "${ip:-$host}" "$port"
}

reachable() { curl -s -o /dev/null --max-time 3 "${BASE}/up"; }

# Nach Stromausfall kein "Chromium wurde nicht korrekt beendet"
clean_profile() {
    mkdir -p "$1/Default"
    if [[ -f "$1/Default/Preferences" ]]; then
        sed -i -e 's/"exited_cleanly":false/"exited_cleanly":true/' \
               -e 's/"exit_type":"[A-Za-z]*"/"exit_type":"Normal"/' "$1/Default/Preferences"
    fi
}

browser() {
    local profile="$1" url="$2"
    clean_profile "$profile"
    chromium \
        --kiosk \
        --ozone-platform=wayland \
        --user-data-dir="$profile" \
        --force-device-scale-factor="${KDS_SCALE:-1}" \
        --no-first-run \
        --noerrdialogs \
        --disable-infobars \
        --disable-session-crashed-bubble \
        --disable-features=Translate,TranslateUI,MediaRouter \
        --disable-pinch \
        --overscroll-history-navigation=0 \
        --touch-events=enabled \
        --autoplay-policy=no-user-gesture-required \
        --password-store=basic \
        --check-for-update-interval=31536000 \
        "$url"
}

uri() { jq -rn --arg v "$1" '$v | @uri'; }

# Nach dem Einschalten warten, bis Netz und Server da sind. Ohne Server
# bliebe Chromium auf einer Fehlerseite stehen, daher ohne Zeitlimit.
# Antwortet der Server nicht sofort, zeigt ein zweiter Chromium (eigenes
# Profil) solange die lokale Warteseite statt eines schwarzen Bildschirms.
WAIT_PID=""
stop_wait() {
    if [[ -n "$WAIT_PID" ]]; then
        kill "$WAIT_PID" 2>/dev/null
        wait "$WAIT_PID" 2>/dev/null
        WAIT_PID=""
    fi
}
trap stop_wait EXIT

BASE="$(base)"
until reachable; do
    if [[ -z "$WAIT_PID" ]]; then
        station="alle Stationen"
        if [[ -n "$KDS_STATION" ]]; then station="$KDS_STATION_NAME"; fi
        browser "$HOME/.config/wolfcash-kds-warten" \
            "file:///usr/local/share/wolfcash-kds/warten.html#server=$(uri "${KDS_SERVER%/}")&station=$(uri "$station")&host=$(uri "$(hostname)")&ip=$(uri "$(hostname -I 2>/dev/null | awk '{ print $1 }')")" &
        WAIT_PID=$!
    fi
    sleep 3
    BASE="$(base)"
done
stop_wait

browser "$HOME/.config/wolfcash-kds" "${BASE}/kiosk/start?device=${KDS_DEVICE}&station=${KDS_STATION}&view=${KDS_VIEW:-monitor}"
EOF
chmod 0755 /usr/local/bin/wolfcash-kds-browser

# Warteseite: rein lokal, ohne Netz; Angaben kommen aus dem #-Teil der Adresse
install -d -m 0755 /usr/local/share/wolfcash-kds
cat >/usr/local/share/wolfcash-kds/warten.html <<'EOF'
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>WolfCash Küchenmonitor</title>
<style>
    html, body { height: 100%; margin: 0; }
    body {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1.25rem;
        background: #17140f; color: #f4efe6; text-align: center; padding: 2rem; box-sizing: border-box;
        font: 18px/1.5 "DejaVu Sans", system-ui, sans-serif; cursor: none; user-select: none;
    }
    .brand { font-size: .85rem; letter-spacing: .25em; text-transform: uppercase; color: #a89f91; }
    h1 { margin: 0; font-size: 2.4rem; font-weight: 600; }
    .station { font-size: 1.4rem; color: #e0a43a; }
    .spinner {
        width: 56px; height: 56px; border-radius: 50%;
        border: 5px solid #3a342a; border-top-color: #e0a43a; animation: spin 1s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    .status { font-size: 1.2rem; }
    .server { font-family: "DejaVu Sans Mono", monospace; color: #a89f91; }
    .hint {
        display: none; max-width: 36rem; padding: 1rem 1.25rem; border-radius: 1rem;
        background: #2a241b; border: 1px solid #3a342a; color: #d8cfc0; font-size: 1rem;
    }
    .hint.show { display: block; }
    .foot { position: fixed; bottom: 1rem; left: 0; right: 0; font-size: .85rem; color: #6f675b; }
</style>
</head>
<body>
    <div class="brand">WolfCash</div>
    <h1>Küchenmonitor</h1>
    <div class="station" id="station"></div>
    <div class="spinner" aria-hidden="true"></div>
    <div class="status">Verbinde mit der Kasse … <span id="elapsed"></span></div>
    <div class="server" id="server"></div>
    <div class="hint" id="hint">
        Die Kasse antwortet noch nicht. Es wird laufend neu versucht, der
        Küchenmonitor startet von selbst.<br>
        <span id="hint-text"></span>
    </div>
    <div class="foot" id="foot"></div>
<script>
    const p = new URLSearchParams(location.hash.slice(1));
    const server = p.get('server') || '';
    const internet = /^https:\/\//.test(server);
    const set = (id, text) => { document.getElementById(id).textContent = text; };

    set('station', p.get('station') || '');
    set('server', server);
    set('hint-text', internet
        ? 'Bitte die Internetverbindung prüfen (Netzwerkkabel bzw. Router).'
        : 'Bitte prüfen, ob die Kasse eingeschaltet ist und das Netzwerkkabel steckt.');
    set('foot', [p.get('host'), p.get('ip') ? 'IP ' + p.get('ip') : 'keine IP-Adresse', 'Technik: Strg+Alt+F2']
        .filter(Boolean).join('  ·  '));

    const start = Date.now();
    setInterval(() => {
        const s = Math.floor((Date.now() - start) / 1000);
        set('elapsed', s >= 10 ? '(' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') + ')' : '');
        document.getElementById('hint').classList.toggle('show', s >= 30);
    }, 1000);
</script>
</body>
</html>
EOF
chmod 0644 /usr/local/share/wolfcash-kds/warten.html

XKB="de"
if [[ -r /etc/default/keyboard ]]; then
    XKB="$(sed -n 's/^XKBLAYOUT="\{0,1\}\([^",]*\).*/\1/p' /etc/default/keyboard | head -n 1)"
    XKB="${XKB:-de}"
fi

cat >/etc/systemd/system/wolfcash-kds.service <<EOF
[Unit]
Description=WolfCash Küchenmonitor (Chromium im Vollbild auf tty1)
After=systemd-user-sessions.service plymouth-quit-wait.service getty@tty1.service network-online.target
Wants=network-online.target
Conflicts=getty@tty1.service

[Service]
User=${KDS_USER}
PAMName=login
TTYPath=/dev/tty1
TTYReset=yes
TTYVHangup=yes
TTYVTDisallocate=yes
StandardInput=tty-fail
StandardOutput=journal
StandardError=journal
UtmpIdentifier=tty1
UtmpMode=user
Environment=XDG_SESSION_TYPE=wayland
Environment=XKB_DEFAULT_LAYOUT=${XKB}
# -d: keine Fensterrahmen, -s: Wechsel auf tty2 (Strg+Alt+F2) für die Technik
ExecStart=/usr/bin/cage -d -s -- /usr/local/bin/wolfcash-kds-browser
Restart=always
RestartSec=3

[Install]
WantedBy=graphical.target
EOF

# Nächtlicher Browser-Neustart: frischer Speicher, Chromium-Updates aktiv
cat >/etc/systemd/system/wolfcash-kds-restart.service <<'EOF'
[Unit]
Description=WolfCash Küchenmonitor neu starten

[Service]
Type=oneshot
ExecStart=/usr/bin/systemctl restart wolfcash-kds.service
EOF
cat >/etc/systemd/system/wolfcash-kds-restart.timer <<'EOF'
[Unit]
Description=WolfCash Küchenmonitor täglich um 04:30 neu starten

[Timer]
OnCalendar=*-*-* 04:30:00

[Install]
WantedBy=timers.target
EOF

systemctl daemon-reload
systemctl disable getty@tty1.service >/dev/null 2>&1 || true
systemctl set-default graphical.target >/dev/null
systemctl enable wolfcash-kds.service wolfcash-kds-restart.timer >/dev/null
systemctl restart wolfcash-kds.service
systemctl restart wolfcash-kds-restart.timer
sleep 3
if systemctl is-active --quiet wolfcash-kds; then
    ok "Küchenmonitor läuft auf dem Bildschirm"
else
    warn "Küchenmonitor startet nicht – journalctl -u wolfcash-kds"
fi

# ---------------------------------------------------------------------------
# Zusammenfassung
# ---------------------------------------------------------------------------
echo
echo "${C_GREEN}${C_BOLD}Küchenmonitor eingerichtet.${C_RESET}"
echo "  Server:         ${BASE}"
echo "  Ansicht:        $(view_label)"
echo "  Station:        $(station_label)"
echo "  Gerät im Admin: ${DEVICE_NAME}"
echo "  Ansicht/Station ändern: sudo wolfcash-kds-setup --station"
echo "  Alles ändern:   sudo wolfcash-kds-setup"
echo "  Konsole:        Strg+Alt+F2 (zurück: Strg+Alt+F1)"
echo "  Neu starten:    sudo systemctl restart wolfcash-kds"
echo "  Protokoll:      journalctl -u wolfcash-kds"
echo "  Abschalten:     sudo systemctl disable --now wolfcash-kds && sudo systemctl enable --now getty@tty1"
