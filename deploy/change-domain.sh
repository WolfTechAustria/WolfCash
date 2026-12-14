#!/usr/bin/env bash
# =============================================================================
#  WolfCash – öffentliche Domain der Kasse umstellen
# =============================================================================
#
#  Beispiel: kassa-dev.wolftech.cloud → dreicash.wolftech.cloud
#
#    sudo bash /var/www/kassensystem/deploy/change-domain.sh dreicash.wolftech.cloud
#    sudo bash …/change-domain.sh dreicash.wolftech.cloud --keep-old
#
#  Erledigt auf diesem Gerät:
#    - .env: APP_URL, SELF_ORDER_BASE_URL, VITE_REVERB_HOST … (php artisan
#      wolfcash:change-domain, mit Sicherung)
#    - frpc: customDomains in /etc/frp/frpc.toml
#    - nginx: server_name der Site "kassensystem" (+ Zertifikat, falls die
#      Kasse selbst ein Let's-Encrypt-Zertifikat hat)
#    - /etc/hosts
#    - Weboberfläche neu bauen (VITE_REVERB_HOST steckt im JavaScript),
#      Cache neu, PHP-FPM, Reverb und Worker neu starten
#
#  --keep-old   Die alte Domain bleibt parallel erreichbar (frpc + nginx),
#               damit gedruckte Tisch-QR-Codes und registrierte Apps bis zur
#               Umstellung weiter funktionieren. Später ohne --keep-old
#               erneut aufrufen, dann gilt nur noch die neue Domain.
#  --scheme=http|https   nur wenn sich auch das Protokoll ändert
#
#  Am Ende steht, was von Hand bleibt (DNS/zentraler Server, QR-Codes,
#  Apps, Geräte, SumUp).
# =============================================================================
set -euo pipefail

red()   { printf '\033[31m%s\033[0m\n' "$*"; }
green() { printf '\033[32m%s\033[0m\n' "$*"; }
step()  { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
ok()    { green "  ✓ $*"; }
warn()  { printf '\033[33m  ! %s\033[0m\n' "$*"; }
die()   { red "FEHLER: $*" >&2; exit 1; }

NEW=""
KEEP_OLD=0
SCHEME_ARG=()
for arg in "$@"; do
    case "$arg" in
        --keep-old) KEEP_OLD=1 ;;
        --scheme=*) SCHEME_ARG=("$arg") ;;
        -h|--help) sed -n '2,29p' "$0"; exit 0 ;;
        -*) die "Unbekannte Option: $arg" ;;
        *) NEW="$arg" ;;
    esac
done
[[ $EUID -eq 0 ]] || die "Bitte als root ausführen (sudo)."
[[ -n "$NEW" ]] || die "Aufruf: sudo bash $0 <neue-domain> [--keep-old] [--scheme=https]"
NEW="${NEW#http://}"; NEW="${NEW#https://}"; NEW="${NEW%/}"; NEW="${NEW,,}"
[[ "$NEW" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$ ]] \
    || die "\"$NEW\" ist keine gültige Domain (ohne https:// angeben)."

APP_DIR="$(cd "$(dirname "$(readlink -f "$0")")/.." && pwd)"
[[ -f "$APP_DIR/artisan" && -f "$APP_DIR/.env" ]] || die "Keine WolfCash-Installation in $APP_DIR."
DEPLOY_USER="$(stat -c %U "$APP_DIR/.env")"
as_deploy() { sudo -u "$DEPLOY_USER" -H "$@"; }

if [[ -r /etc/wolfcash/wolfcash.conf ]]; then
    # shellcheck disable=SC1091
    . /etc/wolfcash/wolfcash.conf
fi
PHP_VER="${PHP_VER:-$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')}"

OLD_URL="$(sed -n -E 's/^APP_URL=["'\'']?([^"'\'']*)["'\'']?$/\1/p' "$APP_DIR/.env" | tail -n 1)"
OLD="$(printf '%s' "$OLD_URL" | sed -E 's#^[a-z]+://##; s#[:/].*$##')"
[[ "$OLD" == "$NEW" ]] && KEEP_OLD=0
OLD_DOMAINS=()
# Frühere Domains dieser Kasse (für den späteren Aufruf ohne --keep-old).
PREV=/etc/wolfcash/previous-domains
if [[ -r "$PREV" ]]; then
    while read -r d; do [[ -n "$d" && "$d" != "$NEW" ]] && OLD_DOMAINS+=("$d"); done <"$PREV"
fi

as_deploy php "$APP_DIR/artisan" list --raw 2>/dev/null | grep '^wolfcash:change-domain' >/dev/null \
    || die "Diese WolfCash-Version kennt wolfcash:change-domain noch nicht – erst aktualisieren."

echo "WolfCash in $APP_DIR (Benutzer $DEPLOY_USER)"
echo "  bisher: ${OLD:-unbekannt}"
echo "  neu:    $NEW$([[ $KEEP_OLD == 1 ]] && echo "  (alte Domain bleibt parallel erreichbar)")"
if [[ -t 0 ]]; then
    read -r -p "Fortfahren? [j/N] " answer
    [[ "$answer" =~ ^[jJyY]$ ]] || exit 1
fi

STAMP="$(date +%Y%m%d-%H%M%S)"

# Ersetzt in einer Liste von Domains alles außer der neuen (und mit
# --keep-old der alten) – Hostname/.local/_ bei nginx bleiben stehen.
keep_domain() {
    local d="$1"
    [[ "$d" == "$NEW" ]] && return 1
    [[ $KEEP_OLD == 1 && "$d" == "$OLD" ]] && return 0
    [[ "$d" == "$OLD" ]] && return 1
    # alles andere (Hostname, *.local, _, weitere Domains von früher)
    # nur behalten, wenn es keine frühere Domain dieser Kasse war
    for o in "${OLD_DOMAINS[@]}"; do [[ "$d" == "$o" ]] && return 1; done
    return 0
}

# --- .env ---------------------------------------------------------------------
step ".env"
as_deploy php "$APP_DIR/artisan" wolfcash:change-domain "$NEW" "${SCHEME_ARG[@]}" --no-checklist
NEW_SCHEME="$(sed -n -E 's#^APP_URL=["'\'']?([a-z]+)://.*#\1#p' "$APP_DIR/.env" | tail -n 1)"

# --- frpc ---------------------------------------------------------------------
FRPC=/etc/frp/frpc.toml
if [[ -f "$FRPC" ]]; then
    step "frpc"
    current="$(sed -n -E 's/^[[:space:]]*customDomains[[:space:]]*=[[:space:]]*\[(.*)\].*/\1/p' "$FRPC" | head -n 1)"
    # Frühere Domains dieser Kasse = alles, was frpc bisher veröffentlicht hat.
    while read -r d; do [[ -n "$d" ]] && OLD_DOMAINS+=("$d"); done \
        < <(printf '%s\n' "$current" | tr ',' '\n' | tr -d ' "'\''')
    domains=("$NEW")
    for d in "${OLD_DOMAINS[@]}"; do
        if [[ $KEEP_OLD == 1 && "$d" == "$OLD" && "$d" != "$NEW" ]]; then domains+=("$d"); fi
    done
    list="$(printf '"%s", ' "${domains[@]}")"; list="[${list%, }]"
    cp -p "$FRPC" "$FRPC.bak-$STAMP"
    if grep -E '^[[:space:]]*customDomains[[:space:]]*=' "$FRPC" >/dev/null; then
        sed -i -E "0,/^[[:space:]]*customDomains[[:space:]]*=.*/s##customDomains = ${list}#" "$FRPC"
    else
        warn "Kein customDomains-Eintrag in $FRPC – bitte von Hand ergänzen: customDomains = ${list}"
    fi
    if command -v frpc >/dev/null && ! frpc verify -c "$FRPC" >/dev/null 2>&1; then
        cp -p "$FRPC.bak-$STAMP" "$FRPC"
        die "frpc-Konfiguration ungültig – alte Fassung wiederhergestellt."
    fi
    systemctl restart frpc
    ok "customDomains = ${list} (Sicherung $FRPC.bak-$STAMP)"
    # Erfolg/Fehler der Anmeldung zeigt das Log; ein Namenskonflikt heißt,
    # dass die Domain am zentralen Server schon vergeben ist.
    sleep 3
    if tail -n 20 /var/log/frp/frpc.log 2>/dev/null | grep -E 'already exists|router config conflict' >/dev/null; then
        warn "Der FRP-Server meldet einen Konflikt – ist $NEW dort schon vergeben? /var/log/frp/frpc.log"
    fi
fi
if [[ -n "$OLD" && "$OLD" != "$NEW" ]]; then
    OLD_DOMAINS+=("$OLD")
    install -d /etc/wolfcash
    grep -qxF "$OLD" "$PREV" 2>/dev/null || echo "$OLD" >>"$PREV"
fi

# --- nginx --------------------------------------------------------------------
SITE=/etc/nginx/sites-available/kassensystem
if [[ -f "$SITE" ]]; then
    step "nginx"
    cp -p "$SITE" "/root/kassensystem.nginx.bak-$STAMP"
    # server_name-Zeilen neu zusammensetzen: neue Domain vorne, Hostname,
    # *.local und _ bleiben, alte Domain nur mit --keep-old.
    tmp="$(mktemp)"
    while IFS= read -r line; do
        if [[ "$line" =~ ^([[:space:]]*)server_name[[:space:]]+([^;]*)\;(.*)$ ]]; then
            indent="${BASH_REMATCH[1]}"; rest="${BASH_REMATCH[3]}"
            names=("$NEW")
            for d in ${BASH_REMATCH[2]}; do keep_domain "$d" && names+=("$d"); done
            line="${indent}server_name ${names[*]};${rest}"
        elif [[ "$line" =~ ^([[:space:]]*)if[[:space:]]+\(\$host[[:space:]]*=[[:space:]]*([^\)[:space:]]+)[[:space:]]*\)(.*)$ ]]; then
            # von certbot erzeugte Weiterleitung http → https
            d="${BASH_REMATCH[2]}"
            if ! keep_domain "$d"; then line="${BASH_REMATCH[1]}if (\$host = ${NEW})${BASH_REMATCH[3]}"; fi
        fi
        printf '%s\n' "$line"
    done <"$SITE" >"$tmp"
    cat "$tmp" >"$SITE"; rm -f "$tmp"

    if [[ -d "/etc/letsencrypt/live/$OLD" || -d "/etc/letsencrypt/live/$NEW" ]] && command -v certbot >/dev/null; then
        # Die Kasse hat ein eigenes Zertifikat (ohne FRP): für die neue
        # Domain ausstellen und in die Site eintragen lassen.
        certs=(-d "$NEW")
        [[ $KEEP_OLD == 1 && -n "$OLD" ]] && certs+=(-d "$OLD")
        if certbot --nginx --non-interactive --agree-tos --redirect --cert-name "$NEW" "${certs[@]}"; then
            ok "Zertifikat für $NEW$([[ $KEEP_OLD == 1 && -n "$OLD" ]] && echo " und $OLD")"
        else
            warn "Zertifikat für $NEW fehlgeschlagen (DNS schon umgestellt?) – später: sudo certbot --nginx -d $NEW"
        fi
    fi

    if nginx -t 2>/dev/null; then
        systemctl reload nginx
        ok "server_name: $(grep -m1 -E '^[[:space:]]*server_name' "$SITE" | sed -E 's/^[[:space:]]*server_name[[:space:]]+//; s/;.*//')"
    else
        cp -p "/root/kassensystem.nginx.bak-$STAMP" "$SITE"
        nginx -t && systemctl reload nginx
        die "nginx-Konfiguration ungültig – alte Fassung wiederhergestellt (.env ist bereits umgestellt)."
    fi
fi

# --- /etc/hosts ---------------------------------------------------------------
if grep -E '^127\.0\.1\.1[[:space:]]' /etc/hosts >/dev/null; then
    names=()
    for d in $(grep -m1 -E '^127\.0\.1\.1[[:space:]]' /etc/hosts | cut -d' ' -f2-); do
        keep_domain "$d" && names+=("$d")
    done
    names+=("$NEW")
    sed -i -E "s/^127\.0\.1\.1[[:space:]].*/127.0.1.1 ${names[*]}/" /etc/hosts
fi

# --- Neu bauen und Dienste --------------------------------------------------------
step "Weboberfläche neu bauen"
BUILD_LOG="$APP_DIR/storage/logs/change-domain-$STAMP.log"
if as_deploy bash -c "cd '$APP_DIR' && npm run build" >"$BUILD_LOG" 2>&1; then
    ok "Build fertig"
else
    die "npm run build fehlgeschlagen – $BUILD_LOG"
fi
as_deploy php "$APP_DIR/artisan" optimize >/dev/null
ok "Cache neu (php artisan optimize)"

systemctl reload "php${PHP_VER}-fpm" 2>/dev/null || true
as_deploy php "$APP_DIR/artisan" queue:restart >/dev/null 2>&1 || true
for s in kassensystem-reverb kassensystem-worker wolfcash-print-worker kassensystem-scheduler; do
    if systemctl list-unit-files "${s}.service" 2>/dev/null | grep "^${s}.service" >/dev/null; then
        systemctl restart "$s"
    fi
done
ok "PHP-FPM, Reverb und Worker neu gestartet"

# --- Prüfen ------------------------------------------------------------------
# Live-Verbindung (Reverb): WebSocket-Handshake, 101 = in Ordnung. Ein
# Proxy ohne Upgrade-/Connection-Header reicht nur einen normalen GET
# durch, Reverb antwortet darauf mit 500 – Küchenmonitor und Kasse zeigen
# dann "Offline". Nach dem Neustart braucht Reverb ein paar Sekunden.
REVERB_KEY="$(sed -n -E 's/^REVERB_APP_KEY=["'\'']?([^"'\'']*)["'\'']?$/\1/p' "$APP_DIR/.env" | tail -n 1)"
ws_code() {  # ws_code URL [Host-Header]
    local code try
    for try in 1 2 3; do
        # Bei Erfolg bleibt die Verbindung offen, curl endet erst mit -m;
        # der Statuscode steht trotzdem fest.
        code=$(curl -s --http1.1 -o /dev/null -m 4 -w '%{http_code}' \
            ${2:+-H "Host: $2"} \
            -H 'Connection: Upgrade' -H 'Upgrade: websocket' \
            -H 'Sec-WebSocket-Version: 13' -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' \
            "$1/app/${REVERB_KEY}?protocol=7" || true)
        [[ "$code" == "101" ]] && break
        sleep 2
    done
    printf '%s' "${code:-000}"
}

step "Prüfen"
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: ${NEW}" http://127.0.0.1/up || true)
if [[ "$code" == "200" ]]; then
    ok "Die Kasse antwortet lokal unter $NEW"
else
    warn "Lokaler Aufruf mit Host $NEW: HTTP $code"
fi
WS_LOCAL=""
if [[ -n "$REVERB_KEY" ]]; then
    WS_LOCAL="$(ws_code http://127.0.0.1 "$NEW")"
    if [[ "$WS_LOCAL" == "101" ]]; then
        ok "Live-Verbindung (Reverb) lokal unter $NEW"
    else
        warn "Live-Verbindung lokal mit Host $NEW: HTTP $WS_LOCAL statt 101 – läuft kassensystem-reverb,"
        warn "und hat die nginx-Site für $NEW den Block \"location ~ ^/apps?/\"?"
    fi
fi
if [[ "${NEW_SCHEME:-https}" == "https" ]]; then
    code=$(curl -s -o /dev/null -m 10 -w '%{http_code}' "https://${NEW}/up" || true)
    if [[ "$code" == "200" ]]; then
        ok "Von außen erreichbar: https://${NEW}"
        if [[ -n "$REVERB_KEY" ]]; then
            code="$(ws_code "https://${NEW}")"
            if [[ "$code" == "101" ]]; then
                ok "Live-Verbindung (Reverb) von außen: https://${NEW}"
            elif [[ "$WS_LOCAL" == "101" ]]; then
                warn "Live-Verbindung von außen: HTTP $code statt 101 – hier lokal klappt sie, also reicht der"
                warn "zentrale FRP/nginx-Server für $NEW keine WebSockets durch (Küchenmonitor/Kasse: \"Offline\")."
                warn "Dort im nginx-Eintrag für $NEW wie bei den anderen Kassen-Domains ergänzen:"
                warn "  location ~ ^/apps?/ { … proxy_http_version 1.1;"
                warn "      proxy_set_header Upgrade \$http_upgrade; proxy_set_header Connection \"upgrade\"; }"
            else
                warn "Live-Verbindung von außen: HTTP $code statt 101 – zuerst den lokalen Fehler oben beheben."
            fi
        fi
    else
        warn "https://${NEW} von außen noch nicht erreichbar (HTTP ${code:-–}) – DNS und zentraler FRP/nginx-Server?"
    fi
fi

checklist=(wolfcash:change-domain --checklist "--from=$OLD")
[[ $KEEP_OLD == 1 ]] && checklist+=(--keep-old)
as_deploy php "$APP_DIR/artisan" "${checklist[@]}"
