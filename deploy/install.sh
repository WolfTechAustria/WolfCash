#!/usr/bin/env bash
# =============================================================================
#  WolfCash – Server-Installation für Ubuntu 22.04 / 24.04 und Debian 12 / 13
# =============================================================================
#
#  Installiert und aktiviert alles, was das Kassensystem braucht:
#    nginx, PHP 8.4 (FPM + CLI), PostgreSQL, Composer, Node.js 22,
#    Avahi (mDNS-Autodiscovery für die Mobile-App), optional Let's Encrypt + ufw
#  und richtet die App ein:
#    Repository von GitHub klonen, .env schreiben, Composer/NPM-Build,
#    Migrationen, Server-Identität, systemd-Dienste
#    (Queue-Worker, Druck-Worker, Reverb, Scheduler).
#  Updates:
#    wolfcash-update-check.timer prüft täglich um 03:00 auf GitHub, ob eine
#    neue Version bereitliegt, und installiert sie, wenn das im Admin unter
#    "Updates" eingeschaltet ist. Über dieselbe Seite lässt sich jederzeit
#    prüfen und installieren (wolfcash-update.path nimmt die Anforderung an).
#    Eine Version ist ein Git-Tag vX.Y.Z (angelegt mit deploy/release.sh);
#    Zwischenstände auf main werden nie automatisch installiert.
#
#  Gedacht für einen frischen Server. Auf einem bereits eingerichteten
#  Server überschreibt es u. a. die nginx-Site und die systemd-Dienste –
#  dort stattdessen nur die Update-Funktion nachrüsten:
#    sudo bash install.sh --nur-updates     (oder: deploy/nachruesten.sh)
#
#  All-in-One-Kasse (Debian, auch ohne Desktop): Bildschirm am Gerät zeigt
#  die Kasse im Vollbild – bei der Installation mitwählen oder nachrüsten:
#    sudo bash install.sh --kiosk
#
#  Aufruf (als root):
#    sudo bash install.sh
#  Debian ohne sudo:
#    su -c "bash install.sh"
#
#  Alle Eingaben können auch vorab als Umgebungsvariable gesetzt werden,
#  dann wird nicht gefragt, z. B.:
#    sudo WC_HOSTNAME=kassa-01 WC_DOMAIN=kassa.example.at bash install.sh
#  Mit WC_NONINTERACTIVE=1 werden für alle nicht gesetzten Werte die
#  Vorgaben verwendet.
#
#  Das Skript ist wiederholbar: Ein zweiter Lauf aktualisiert Code, Pakete
#  und Dienste, eine vorhandene .env bleibt erhalten.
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

# ask_secret VAR "Frage" – leere Eingabe = zufällig erzeugen
ask_secret() {
    local var="$1" question="$2" answer
    if [[ -n "${!var:-}" ]]; then return; fi
    if [[ "${WC_NONINTERACTIVE:-0}" == "1" ]]; then
        printf -v "$var" '%s' "$(random_string 24)"; return
    fi
    read -r -s -p "  $question [leer = zufällig erzeugen]: " answer; echo
    printf -v "$var" '%s' "${answer:-$(random_string 24)}"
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

random_string() { tr -dc 'A-Za-z0-9' </dev/urandom | head -c "${1:-32}" || true; }

# set_env KEY VALUE – Wert in .env setzen oder anhängen
set_env() {
    local key="$1" value="$2" file="$APP_DIR/.env"
    # Werte mit Leerzeichen/Sonderzeichen in Anführungszeichen setzen
    if [[ "$value" =~ [[:space:]\#\$] ]]; then value="\"${value//\"/\\\"}\""; fi
    local escaped
    escaped=$(printf '%s' "$value" | sed -e 's/[\/&|]/\\&/g')
    if grep -qE "^#?\s*${key}=" "$file"; then
        sed -i -E "s|^#?\s*${key}=.*|${key}=${escaped}|" "$file"
    else
        printf '%s=%s\n' "$key" "$value" >>"$file"
    fi
}

as_deploy() { sudo -u "$DEPLOY_USER" -H "$@"; }
artisan()   { as_deploy php "$APP_DIR/artisan" "$@"; }

# Wert für einen TOML-String in doppelten Anführungszeichen
toml_escape() { local s="${1//\\/\\\\}"; printf '%s' "${s//\"/\\\"}"; }

# Hat das Paket in den aktuellen Paketquellen einen Installationskandidaten?
# Kein "grep -q" hinter einer Pipe: grep beendet sich beim ersten Treffer,
# der Schreiber bekommt SIGPIPE (141) und pipefail meldet dann Fehler –
# ausgerechnet, wenn das Paket verfügbar ist.
pkg_available() {
    LC_ALL=C apt-cache policy "$1" 2>/dev/null | grep -E '^\s*Candidate: [^(]' >/dev/null
}

# install_any paket [ersatz …] – installiert das erste verfügbare Paket
install_any() {
    local pkg
    for pkg in "$@"; do
        if pkg_available "$pkg"; then
            apt-get install -y -q "$pkg"
            return 0
        fi
    done
    return 1
}

# PHP-Einstellungen für WolfCash (Zeitzone, Limits, OPcache)
configure_php_ini() {
cat >"/etc/php/${PHP_VER}/mods-available/wolfcash.ini" <<EOF
; WolfCash – vom Installationsskript verwaltet
date.timezone = ${WC_TIMEZONE}
memory_limit = 256M
upload_max_filesize = 20M
post_max_size = 25M
expose_php = Off
EOF
cat >"/etc/php/${PHP_VER}/mods-available/wolfcash-opcache.ini" <<'EOF'
; WolfCash – OPcache für FPM. validate_timestamps=0: nach jedem Deploy
; "systemctl reload php8.4-fpm" (erledigt wolfcash-deploy automatisch).
opcache.enable = 1
opcache.memory_consumption = 192
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
EOF
ln -sf "/etc/php/${PHP_VER}/mods-available/wolfcash.ini" "/etc/php/${PHP_VER}/cli/conf.d/99-wolfcash.ini"
ln -sf "/etc/php/${PHP_VER}/mods-available/wolfcash.ini" "/etc/php/${PHP_VER}/fpm/conf.d/99-wolfcash.ini"
ln -sf "/etc/php/${PHP_VER}/mods-available/wolfcash-opcache.ini" "/etc/php/${PHP_VER}/fpm/conf.d/99-wolfcash-opcache.ini"
}

# Deploy- und Update-Helfer, Timer 03:00, Anforderungen aus dem Admin.
# Erwartet: APP_DIR DEPLOY_USER WC_BRANCH PHP_VER SERVICES GIT_USER
#           WC_STORE_TOKEN WC_GITHUB_TOKEN
install_update_helpers() {
step "Deploy- und Update-Befehle"
install -d -m 0755 /etc/wolfcash /usr/local/lib/wolfcash
cat >/etc/wolfcash/wolfcash.conf <<EOF
# WolfCash – vom Installationsskript erzeugt, gelesen von wolfcash-deploy/-update
APP_DIR="${APP_DIR}"
DEPLOY_USER="${DEPLOY_USER}"
# Benutzer für git fetch/pull: deploy bei HTTPS+Token, root bei SSH-Deploy-Key
GIT_USER="${GIT_USER}"
BRANCH="${WC_BRANCH}"
PHP_VER="${PHP_VER}"
SERVICES="${SERVICES[*]}"
EOF
chmod 644 /etc/wolfcash/wolfcash.conf

if [[ "$WC_STORE_TOKEN" == "1" ]]; then
    ( umask 077; printf 'GITHUB_TOKEN=%q\n' "$WC_GITHUB_TOKEN" >/etc/wolfcash/update.env )
    ok "GitHub-Token in /etc/wolfcash/update.env (nur root)"
fi

# --- wolfcash-deploy: Version installieren und neu bauen ---------------------
cat >/usr/local/bin/wolfcash-deploy <<'EOF'
#!/usr/bin/env bash
# Installiert eine WolfCash-Version: Code holen, Composer, Build, Migrationen,
# Dienste neu laden.
#   sudo wolfcash-deploy            neueste Release (höchster Tag vX.Y.Z)
#   sudo wolfcash-deploy v2.0.1     bestimmte Version
#   sudo wolfcash-deploy main       Stand eines Branches (Test-/Entwicklungsserver)
# Privates Repo: Token in /etc/wolfcash/update.env oder GITHUB_TOKEN=... setzen.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "Bitte als root ausführen." >&2; exit 1; }
# shellcheck disable=SC1091
. /etc/wolfcash/wolfcash.conf
if [[ -z "${GITHUB_TOKEN:-}" && -r /etc/wolfcash/update.env ]]; then
    # shellcheck disable=SC1091
    . /etc/wolfcash/update.env
fi
TARGET="${1:-latest}"
GIT_USER="${GIT_USER:-$DEPLOY_USER}"

auth=()
if [[ -n "${GITHUB_TOKEN:-}" ]]; then
    auth=(-c "http.https://github.com/.extraheader=AUTHORIZATION: basic $(printf 'x-access-token:%s' "$GITHUB_TOKEN" | base64 -w0)")
fi
as_deploy() { sudo -u "$DEPLOY_USER" -H "$@"; }
g() { sudo -u "$GIT_USER" -H git -c safe.directory="$APP_DIR" -C "$APP_DIR" "${auth[@]}" "$@"; }

cd "$APP_DIR"
chown -R "$DEPLOY_USER":www-data "$APP_DIR"

# Erst holen, dann Wartungsmodus: scheitert GitHub, bleibt die Kasse oben.
g fetch --prune --prune-tags --tags origin
if [[ "$TARGET" == "latest" ]]; then
    TARGET="$(g tag -l 'v*' | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -V | tail -n 1 || true)"
    [[ -n "$TARGET" ]] || { echo "Keine Release-Version (Tag vX.Y.Z) gefunden." >&2; exit 1; }
fi

as_deploy php artisan down --retry=15 || true
trap 'as_deploy php artisan up >/dev/null 2>&1 || true' EXIT

if g rev-parse -q --verify "refs/tags/${TARGET}^{commit}" >/dev/null; then
    echo "Installiere Version ${TARGET} …"
    g checkout -q --detach "refs/tags/${TARGET}"
else
    echo "Installiere Branch ${TARGET} …"
    g checkout -q "$TARGET"
    g pull -q --ff-only origin "$TARGET"
fi
# Läuft git als root, gehören neue Dateien root – zurück an deploy.
chown -R "$DEPLOY_USER":www-data "$APP_DIR"
# … und PHP-FPM (www-data) muss in storage/ und bootstrap/cache/ schreiben
# dürfen (ab v2.7.5 zusätzlich über „artisan optimize“ abgesichert).
chmod -R g+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod g+s {} +
as_deploy composer install --no-dev --optimize-autoloader --no-interaction --no-progress
as_deploy bash -c 'npm ci --no-audit --no-fund && npm run build'
as_deploy php artisan migrate --force
as_deploy php artisan optimize
systemctl reload "php${PHP_VER}-fpm"
# Worker und Reverb auf den neuen Code umstellen – auch solche, die nicht
# als systemd-Dienst laufen (z. B. supervisor).
as_deploy php artisan queue:restart >/dev/null 2>&1 || true
as_deploy php artisan reverb:restart >/dev/null 2>&1 || true
for s in $SERVICES; do
    if systemctl list-unit-files "${s}.service" >/dev/null 2>&1; then
        systemctl restart "$s"
    fi
done
echo "Deploy fertig: $(g describe --tags --always)"
EOF
chmod 755 /usr/local/bin/wolfcash-deploy
ok "/usr/local/bin/wolfcash-deploy"

# --- Statusdatei für die Admin-Oberfläche ------------------------------------
cat >/usr/local/lib/wolfcash/write-status.php <<'EOF'
<?php
// Schreibt storage/app/updates/status.json für die Admin-Seite "Updates".
// Werte kommen als Umgebungsvariablen von wolfcash-update.
$file = getenv('S_FILE');
$old = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];

$env = fn (string $key): string => (string) getenv($key);

// Zeilen "a<US>b<US>c" → Liste assoziativer Arrays
$rows = function (string $text, array $keys): array {
    $result = [];
    foreach (explode("\n", $text) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $result[] = array_combine($keys, array_pad(explode("\x1f", trim($line), count($keys)), count($keys), null));
    }

    return $result;
};
$commit = fn (string $line): ?array => $rows($line, ['sha', 'date', 'subject'])[0] ?? null;

$now = date('c');

$status = [
    'state' => $env('S_STATE') ?: 'idle',
    'result' => $env('S_RESULT') !== '' ? $env('S_RESULT') : ($old['result'] ?? null),
    'branch' => $env('S_BRANCH') ?: null,
    'current_version' => $env('S_CURRENT_VERSION') ?: null,
    'current_ahead' => (int) $env('S_CURRENT_AHEAD'),
    'latest_version' => $env('S_LATEST_VERSION') ?: null,
    'versions' => $rows($env('S_VERSIONS'), ['version', 'date', 'subject']),
    'current' => $commit($env('S_CURRENT')),
    'remote' => $commit($env('S_REMOTE')),
    'pending_commits' => $rows($env('S_PENDING'), ['sha', 'date', 'subject']),
    'checked_at' => $env('S_CHECKED') === '1' ? $now : ($old['checked_at'] ?? null),
    'installed_at' => $env('S_INSTALLED') === '1' ? $now : ($old['installed_at'] ?? null),
    'updated_at' => $now,
    'message' => $env('S_MESSAGE') !== '' ? $env('S_MESSAGE') : null,
];

$tmp = $file.'.tmp';
file_put_contents($tmp, json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
rename($tmp, $file);
EOF
chmod 644 /usr/local/lib/wolfcash/write-status.php

# --- wolfcash-update: prüfen / installieren ----------------------------------
cat >/usr/local/bin/wolfcash-update <<'EOF'
#!/usr/bin/env bash
# WolfCash-Updates prüfen und installieren. Eine Version ist ein Git-Tag
# vX.Y.Z; Zwischenstände auf main werden nie automatisch installiert.
#   wolfcash-update check     – auf GitHub nach einer neueren Version suchen
#   wolfcash-update install   – prüfen und die neueste Version installieren
#   wolfcash-update auto      – nächtlicher Lauf (Timer), richtet sich nach
#                               den Einstellungen im Admin unter "Updates"
#   wolfcash-update request   – Anforderung aus der Admin-Oberfläche abarbeiten
#                               (gestartet von wolfcash-update.path)
set -uo pipefail
[[ $EUID -eq 0 ]] || { echo "Bitte als root ausführen." >&2; exit 1; }
# shellcheck disable=SC1091
. /etc/wolfcash/wolfcash.conf
if [[ -z "${GITHUB_TOKEN:-}" && -r /etc/wolfcash/update.env ]]; then
    # shellcheck disable=SC1091
    . /etc/wolfcash/update.env
fi
export GITHUB_TOKEN="${GITHUB_TOKEN:-}"

UPD_DIR="$APP_DIR/storage/app/updates"
STATUS="$UPD_DIR/status.json"
REQUEST="$UPD_DIR/request.json"
LOG="$UPD_DIR/update.log"
install -d -o "$DEPLOY_USER" -g www-data -m 2775 "$UPD_DIR"

# Nur ein Lauf gleichzeitig; ein zweiter wartet (z. B. Anforderung während
# der Nacht-Installation), statt verworfen zu werden.
exec 9>/run/wolfcash-update.lock
flock -w 3600 9 || { echo "Ein anderer Update-Lauf blockiert." >&2; exit 1; }

auth=()
if [[ -n "$GITHUB_TOKEN" ]]; then
    auth=(-c "http.https://github.com/.extraheader=AUTHORIZATION: basic $(printf 'x-access-token:%s' "$GITHUB_TOKEN" | base64 -w0)")
fi
GIT_USER="${GIT_USER:-$DEPLOY_USER}"
g() { sudo -u "$GIT_USER" -H git -c safe.directory="$APP_DIR" -C "$APP_DIR" "${auth[@]}" "$@"; }

log() { echo "[$(date '+%F %T')] $*" | tee -a "$LOG"; }

# --- Versionen ---------------------------------------------------------------
# Alle Release-Tags vX.Y.Z, aufsteigend (Vorabversionen wie -rc1 zählen nicht).
release_tags() { g tag -l 'v*' 2>/dev/null | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -V || true; }
latest_release() { release_tags | tail -n 1; }
# Nächstgelegene Version am installierten Stand (auch wenn ein Branch darüber liegt).
installed_release() {
    local tag
    for tag in $(g tag -l 'v*' --merged HEAD --sort=-v:refname 2>/dev/null); do
        if [[ "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then echo "$tag"; return; fi
    done
}
# Versionen, die neuer sind als die installierte, aufsteigend.
newer_releases() {
    local current tag
    current="$(installed_release)"
    while read -r tag; do
        [[ -n "$tag" ]] || continue
        if [[ -z "$current" ]] \
            || { [[ "$tag" != "$current" ]] && [[ "$(printf '%s\n%s\n' "$current" "$tag" | sort -V | tail -n 1)" == "$tag" ]]; }; then
            echo "$tag"
        fi
    done < <(release_tags)
}

# status STATE RESULT MESSAGE [checked=0|1] [installed=0|1]
status() {
    local fmt='%H%x1f%cI%x1f%s' current latest ahead=0 branch versions="" pending="" remote="" tag
    current="$(installed_release)"
    latest="$(latest_release)"
    branch="$(g rev-parse --abbrev-ref HEAD 2>/dev/null)"
    [[ "$branch" == "HEAD" ]] && branch=""
    if [[ -n "$current" ]]; then
        ahead="$(g rev-list --count "refs/tags/${current}..HEAD" 2>/dev/null || echo 0)"
    fi
    while read -r tag; do
        [[ -n "$tag" ]] || continue
        versions+="$(g for-each-ref "refs/tags/${tag}" --format='%(refname:short)%1f%(creatordate:iso-strict)%1f%(contents:subject)')"$'\n'
    done < <(newer_releases)
    if [[ -n "$latest" ]]; then
        remote="$(g log -1 --format="$fmt" "refs/tags/${latest}" 2>/dev/null)"
        pending="$(g log -50 --no-merges --format="$fmt" "HEAD..refs/tags/${latest}" 2>/dev/null)"
    fi
    S_FILE="$STATUS" S_STATE="$1" S_RESULT="$2" S_MESSAGE="$3" \
    S_CHECKED="${4:-0}" S_INSTALLED="${5:-0}" S_BRANCH="$branch" \
    S_CURRENT_VERSION="$current" S_CURRENT_AHEAD="$ahead" S_LATEST_VERSION="$latest" \
    S_VERSIONS="$versions" \
    S_CURRENT="$(g log -1 --format="$fmt" HEAD 2>/dev/null)" \
    S_REMOTE="$remote" S_PENDING="$pending" \
        php /usr/local/lib/wolfcash/write-status.php
    chown "$DEPLOY_USER":www-data "$STATUS" 2>/dev/null
    chmod 664 "$STATUS" 2>/dev/null
}

# Zustand während und nach der Prüfung; do_install hält beide auf
# "installing", damit die Admin-Seite zwischen Prüfung und Installation
# nie "nichts läuft" sieht (sonst lädt das Overlay mitten ins Update).
RUN_STATE=checking
DONE_STATE=idle

do_check() {
    log "Suche nach neuen Versionen …"
    status "$RUN_STATE" "" ""
    if ! g fetch --prune --prune-tags --tags origin >>"$LOG" 2>&1; then
        log "GitHub nicht erreichbar oder Zugriff verweigert."
        status idle failed "GitHub nicht erreichbar oder Zugriff verweigert (Token/Deploy-Key prüfen)." 1
        return 1
    fi
    # fetch als root legt neue Objekte als root an – zurück an deploy.
    [[ "$GIT_USER" == "$DEPLOY_USER" ]] || chown -R "$DEPLOY_USER":www-data "$APP_DIR/.git"

    local current latest
    current="$(installed_release)"
    latest="$(latest_release)"
    if [[ -z "$latest" ]]; then
        log "Noch keine Version veröffentlicht."
        status "$DONE_STATE" up_to_date "" 1
    elif [[ -n "$(newer_releases)" ]]; then
        log "Neue Version verfügbar: ${current:-keine} → ${latest}"
        status "$DONE_STATE" update_available "" 1
    else
        log "WolfCash ist aktuell (${current})."
        status "$DONE_STATE" up_to_date "" 1
    fi
}

do_install() {
    RUN_STATE=installing DONE_STATE=installing
    do_check || return 1
    if [[ -z "$(newer_releases)" ]]; then
        status idle up_to_date "" 1
        return 0
    fi
    local latest; latest="$(latest_release)"
    log "Installiere ${latest} …"
    status installing "" ""
    if /usr/local/bin/wolfcash-deploy "$latest" >>"$LOG" 2>&1; then
        log "${latest} installiert."
        status idle installed "" 1 1
    else
        log "Installation fehlgeschlagen."
        status idle failed "Installation von ${latest} fehlgeschlagen – Details im Protokoll." 1
        return 1
    fi
}

setting() {
    sudo -u "$DEPLOY_USER" -H php "$APP_DIR/artisan" wolfcash:update-settings 2>/dev/null \
        | sed -n "s/^$1=//p"
}

case "${1:-check}" in
    check)
        : >"$LOG"; do_check ;;
    install)
        : >"$LOG"; do_install ;;
    auto)
        if [[ "$(setting check_enabled)" != "1" ]]; then
            echo "Nächtliche Update-Prüfung ist im Admin ausgeschaltet."
            exit 0
        fi
        : >"$LOG"
        if [[ "$(setting auto_install)" == "1" ]]; then do_install; else do_check; fi ;;
    request)
        [[ -f "$REQUEST" ]] || exit 0
        action=$(php -r '$d = json_decode((string) @file_get_contents($argv[1]), true); echo is_array($d) ? ($d["action"] ?? "") : "";' "$REQUEST")
        # Erst "läuft" melden, dann die Anforderung entfernen – sonst sieht
        # die Admin-Seite kurz weder Anforderung noch laufenden Vorgang.
        if [[ "$action" == "install" ]]; then status installing "" ""; else status checking "" ""; fi
        rm -f "$REQUEST"
        : >"$LOG"
        log "Angefordert in der Admin-Oberfläche: ${action:-check}"
        if [[ "$action" == "install" ]]; then do_install; else do_check; fi ;;
    *)
        echo "Aufruf: wolfcash-update check|install|auto|request" >&2; exit 2 ;;
esac
EOF
chmod 755 /usr/local/bin/wolfcash-update
ok "/usr/local/bin/wolfcash-update"

# --- systemd: Timer 03:00 und Anforderungen aus dem Admin --------------------
cat >/etc/systemd/system/wolfcash-update-check.service <<'EOF'
[Unit]
Description=WolfCash nächtliche Update-Prüfung
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=/usr/local/bin/wolfcash-update auto
EOF
cat >/etc/systemd/system/wolfcash-update-check.timer <<'EOF'
[Unit]
Description=WolfCash Update-Prüfung täglich um 03:00

[Timer]
OnCalendar=*-*-* 03:00:00
# Bewusst nicht nachholen: sonst könnte nach einem Neustart tagsüber
# mitten im Betrieb ein Update installiert werden.
Persistent=false

[Install]
WantedBy=timers.target
EOF
cat >/etc/systemd/system/wolfcash-update.service <<'EOF'
[Unit]
Description=WolfCash Update (Anforderung aus der Admin-Oberfläche)
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=/usr/local/bin/wolfcash-update request
EOF
cat >/etc/systemd/system/wolfcash-update.path <<EOF
[Unit]
Description=WolfCash Update-Anforderungen aus der Admin-Oberfläche

[Path]
PathExists=${APP_DIR}/storage/app/updates/request.json
Unit=wolfcash-update.service

[Install]
WantedBy=multi-user.target
EOF
install -d -o "$DEPLOY_USER" -g www-data -m 2775 "$APP_DIR/storage/app/updates"
systemctl daemon-reload
systemctl enable --now wolfcash-update-check.timer wolfcash-update.path
ok "Update-Prüfung täglich um 03:00 ($(systemctl show wolfcash-update-check.timer -p NextElapseUSecRealtime --value 2>/dev/null || echo 'Timer aktiv'))"
if /usr/local/bin/wolfcash-update check >/dev/null 2>&1; then
    ok "Erste Update-Prüfung durchgeführt"
else
    warn "Erste Update-Prüfung fehlgeschlagen – $APP_DIR/storage/app/updates/update.log"
fi
}

# ---------------------------------------------------------------------------
# Kiosk-Modus: Bildschirm am Gerät selbst (All-in-One-Kassen)
# ---------------------------------------------------------------------------
# Braucht keine Desktop-Umgebung: Ein Debian ohne GUI bekommt nur cage
# (minimaler Wayland-Kiosk-Compositor) und Chromium. Ein Dienst meldet
# den Benutzer "kiosk" auf tty1 an und startet Chromium im Vollbild.
# Die Kasse läuft im Browser über http://127.0.0.1, das Gerät ist über
# wolfcash:kiosk-device bereits freigegeben, die Bildschirmtastatur kommt
# aus der Web-Oberfläche (resources/js/kiosk.js).
install_kiosk() {
step "Kiosk-Modus (Bildschirm am Gerät)"
if [[ "$OS_ID" != "debian" ]]; then
    warn "Kiosk-Modus nur unter Debian (unter Ubuntu gibt es Chromium nur als Snap) – übersprungen."
    return 0
fi
if ! as_deploy php "$APP_DIR/artisan" list --raw 2>/dev/null | grep '^wolfcash:kiosk-device' >/dev/null; then
    warn "Diese WolfCash-Version kennt den Kiosk-Modus noch nicht – erst aktualisieren (sudo wolfcash-deploy), dann erneut: sudo bash $APP_DIR/deploy/install.sh --kiosk"
    return 0
fi

apt-get install -y -q --no-install-recommends cage chromium fonts-dejavu-core fonts-noto-color-emoji \
    libpam-systemd dbus-user-session curl
ok "cage $(dpkg-query -W -f='${Version}' cage 2>/dev/null), Chromium $(dpkg-query -W -f='${Version}' chromium 2>/dev/null)"

if ! id kiosk >/dev/null 2>&1; then
    useradd --create-home --shell /usr/sbin/nologin --comment "WolfCash Kiosk" kiosk
fi
for grp in video render input; do
    getent group "$grp" >/dev/null && usermod -aG "$grp" kiosk
done

# Geräteschlüssel einmal erzeugen und bei weiteren Läufen behalten
install -d -m 0755 /etc/wolfcash
local fp=""
if [[ -r /etc/wolfcash/kiosk.env ]]; then
    fp="$(sed -n 's/^KIOSK_DEVICE=//p' /etc/wolfcash/kiosk.env | head -n 1)"
fi
[[ ${#fp} -ge 32 ]] || fp="kiosk-$(random_string 48)"
artisan wolfcash:kiosk-device "$fp" --name="${WC_KIOSK_NAME:-Kasse (Bildschirm)}"

local xkb="de"
if [[ -r /etc/default/keyboard ]]; then
    xkb="$(sed -n 's/^XKBLAYOUT="\{0,1\}\([^",]*\).*/\1/p' /etc/default/keyboard | head -n 1)"
    xkb="${xkb:-de}"
fi

( umask 027
  cat >/etc/wolfcash/kiosk.env <<EOF
# WolfCash Kiosk – vom Installationsskript geschrieben
KIOSK_DEVICE=${fp}
KIOSK_URL=http://127.0.0.1/kiosk/start?device=${fp}
EOF
)
chown root:kiosk /etc/wolfcash/kiosk.env
chmod 0640 /etc/wolfcash/kiosk.env

cat >/usr/local/bin/wolfcash-kiosk-browser <<'EOF'
#!/bin/sh
# Startet Chromium im Vollbild auf der Kasse (läuft unter cage, Benutzer kiosk).
. /etc/wolfcash/kiosk.env

# Nach dem Einschalten warten, bis nginx/PHP antworten (max. 2 Minuten)
i=0
while [ "$i" -lt 60 ]; do
    curl -s -o /dev/null --max-time 2 http://127.0.0.1/up && break
    i=$((i + 1))
    sleep 2
done

PROFILE="$HOME/.config/wolfcash-kiosk"
mkdir -p "$PROFILE/Default"
# Nach Stromausfall kein "Chromium wurde nicht korrekt beendet"
if [ -f "$PROFILE/Default/Preferences" ]; then
    sed -i -e 's/"exited_cleanly":false/"exited_cleanly":true/' \
           -e 's/"exit_type":"[A-Za-z]*"/"exit_type":"Normal"/' "$PROFILE/Default/Preferences"
fi

exec chromium \
    --kiosk \
    --ozone-platform=wayland \
    --user-data-dir="$PROFILE" \
    --no-first-run \
    --noerrdialogs \
    --disable-infobars \
    --disable-session-crashed-bubble \
    --disable-features=Translate,TranslateUI,MediaRouter \
    --disable-pinch \
    --overscroll-history-navigation=0 \
    --touch-events=enabled \
    --password-store=basic \
    --check-for-update-interval=31536000 \
    "$KIOSK_URL"
EOF
chmod 0755 /usr/local/bin/wolfcash-kiosk-browser

cat >/etc/systemd/system/wolfcash-kiosk.service <<EOF
[Unit]
Description=WolfCash Kiosk (Chromium im Vollbild auf tty1)
After=systemd-user-sessions.service plymouth-quit-wait.service getty@tty1.service nginx.service
Wants=nginx.service
Conflicts=getty@tty1.service

[Service]
User=kiosk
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
Environment=XKB_DEFAULT_LAYOUT=${xkb}
# -d: keine Fensterrahmen, -s: Wechsel auf tty2 (Strg+Alt+F2) für die Technik
ExecStart=/usr/bin/cage -d -s -- /usr/local/bin/wolfcash-kiosk-browser
Restart=always
RestartSec=3

[Install]
WantedBy=graphical.target
EOF
systemctl daemon-reload
systemctl disable getty@tty1.service >/dev/null 2>&1 || true
systemctl set-default graphical.target >/dev/null
systemctl enable wolfcash-kiosk.service >/dev/null
systemctl restart wolfcash-kiosk.service
sleep 3
if systemctl is-active --quiet wolfcash-kiosk; then
    ok "Kiosk läuft auf dem Bildschirm (Tastatur-Layout ${xkb}, Konsole: Strg+Alt+F2)"
else
    warn "Kiosk startet nicht – journalctl -u wolfcash-kiosk"
fi
}

# ---------------------------------------------------------------------------
# Aufruf
# ---------------------------------------------------------------------------
MODE=full
case "${1:-}" in
    "") ;;
    --nur-updates|--updates-only) MODE=updates ;;
    --kiosk) MODE=kiosk ;;
    -h|--help)
        echo "Aufruf: $0                 Neuinstallation auf einem frischen Server"
        echo "        $0 --nur-updates   Update-Funktion auf bestehendem Server nachrüsten"
        echo "        $0 --kiosk         Bildschirm am Gerät als Kasse einrichten (All-in-One, Debian)"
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
OS_ID="${ID:-}"
OS_VERSION="${VERSION_ID:-}"
OS_CODENAME="${VERSION_CODENAME:-}"
case "$OS_ID" in
    ubuntu)
        OS_NAME="Ubuntu $OS_VERSION"
        case "$OS_VERSION" in
            22.04|24.04) ;;
            *) warn "$OS_NAME ist nicht getestet (getestet: Ubuntu 22.04, 24.04)." ;;
        esac ;;
    debian)
        OS_NAME="Debian $OS_VERSION ($OS_CODENAME)"
        case "$OS_VERSION" in
            12|13) ;;
            *) warn "$OS_NAME ist nicht getestet (getestet: Debian 12, 13)." ;;
        esac ;;
    *)
        die "Nicht unterstütztes System: ${PRETTY_NAME:-$OS_ID}. Unterstützt: Ubuntu, Debian." ;;
esac
[[ -n "$OS_CODENAME" ]] || die "Codename des Systems unbekannt (VERSION_CODENAME fehlt in /etc/os-release)."
command -v systemctl >/dev/null || die "systemd wird benötigt."

# ---------------------------------------------------------------------------
# Kiosk nachrüsten: Bildschirm am Gerät auf einem bestehenden Server
# ---------------------------------------------------------------------------
if [[ "$MODE" == "kiosk" ]]; then
    echo
    echo "${C_BOLD}WolfCash – Kiosk-Modus einrichten${C_RESET}"
    echo "Der Bildschirm dieses Geräts zeigt danach die Kasse im Vollbild (Touch),"
    echo "auch auf einem Debian ohne Desktop. Server und Dienste bleiben unverändert."
    echo "Leere Eingabe übernimmt den Wert in eckigen Klammern."
    [[ "$OS_ID" == "debian" ]] || die "Der Kiosk-Modus ist nur für Debian vorgesehen."

    step "Bestehende Installation"
    ask WC_APP_DIR "Installationsverzeichnis" "/var/www/kassensystem"
    APP_DIR="$WC_APP_DIR"
    [[ -f "$APP_DIR/artisan" && -f "$APP_DIR/.env" ]] \
        || die "In $APP_DIR liegt keine WolfCash-Installation (artisan, .env)."
    ask WC_DEPLOY_USER "Linux-Benutzer, dem der Code gehört" "$(stat -c %U "$APP_DIR")"
    DEPLOY_USER="$WC_DEPLOY_USER"
    id "$DEPLOY_USER" >/dev/null 2>&1 || die "Benutzer $DEPLOY_USER existiert nicht."
    ask WC_KIOSK_NAME "Name des Geräts in der Geräteliste" "Kasse (Bildschirm)"

    export DEBIAN_FRONTEND=noninteractive
    apt-get update -q
    install_kiosk

    echo
    echo "${C_GREEN}${C_BOLD}Kiosk-Modus eingerichtet.${C_RESET}"
    echo "  Bildschirm:     Startseite mit \"Kasse\" und \"Anmelden\" (Admin), ⌂ unten links = zurück"
    echo "  Konsole:        Strg+Alt+F2 (zurück: Strg+Alt+F1)"
    echo "  Neu starten:    sudo systemctl restart wolfcash-kiosk"
    echo "  Abschalten:     sudo systemctl disable --now wolfcash-kiosk && sudo systemctl enable --now getty@tty1"
    exit 0
fi

# ---------------------------------------------------------------------------
# Nachrüsten: nur die Update-Funktion auf einem bestehenden Server ergänzen
# ---------------------------------------------------------------------------
if [[ "$MODE" == "updates" ]]; then
    echo
    echo "${C_BOLD}WolfCash – Update-Funktion nachrüsten${C_RESET}"
    echo "Ergänzt: wolfcash-update/-deploy, Prüfung täglich 03:00, Anforderungen aus dem"
    echo "Admin, PHP-Einstellungen (Zeitzone, OPcache), imagick."
    echo "Unverändert: nginx, Datenbank, .env, Hostname, Firewall, frpc, Benutzer."
    echo "Leere Eingabe übernimmt den Wert in eckigen Klammern."

    step "Bestehende Installation"
    ask WC_APP_DIR "Installationsverzeichnis" "/var/www/kassensystem"
    APP_DIR="$WC_APP_DIR"
    [[ -f "$APP_DIR/artisan" && -f "$APP_DIR/.env" && -d "$APP_DIR/.git" ]] \
        || die "In $APP_DIR liegt keine WolfCash-Installation (artisan, .env, .git)."

    ask WC_DEPLOY_USER "Linux-Benutzer, dem der Code gehört" "$(stat -c %U "$APP_DIR")"
    DEPLOY_USER="$WC_DEPLOY_USER"
    id "$DEPLOY_USER" >/dev/null 2>&1 || die "Benutzer $DEPLOY_USER existiert nicht."
    [[ "$DEPLOY_USER" != "root" ]] \
        || die "Der Code gehört root. Bitte zuerst einem Deploy-Benutzer übergeben (chown -R deploy:www-data $APP_DIR)."

    root_git() { git -c safe.directory="$APP_DIR" -C "$APP_DIR" "$@"; }
    WC_BRANCH="$(root_git rev-parse --abbrev-ref HEAD)"
    # Auf einer installierten Release steht HEAD auf keinem Branch.
    [[ "$WC_BRANCH" == "HEAD" ]] && WC_BRANCH="main"
    REMOTE_URL="$(root_git remote get-url origin)"
    info "Branch $WC_BRANCH, Repository ${REMOTE_URL/\/\/*@/\/\/***@}"

    command -v php >/dev/null || die "PHP ist nicht installiert."
    PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
    [[ -d "/etc/php/${PHP_VER}/fpm" ]] || die "PHP-FPM ${PHP_VER} nicht gefunden (/etc/php/${PHP_VER}/fpm)."
    info "PHP ${PHP_VER}"
    ask WC_TIMEZONE "Zeitzone" "Europe/Vienna"

    step "Zugriff auf GitHub"
    WC_GITHUB_TOKEN="${WC_GITHUB_TOKEN:-}"
    WC_STORE_TOKEN=0
    can_fetch() { sudo -u "$1" -H git -c safe.directory="$APP_DIR" -C "$APP_DIR" ls-remote --heads origin "$WC_BRANCH" >/dev/null 2>&1; }
    if [[ "$REMOTE_URL" == https://* ]]; then
        if can_fetch "$DEPLOY_USER"; then
            GIT_USER="$DEPLOY_USER"
        else
            info "Das Repository ist privat: für die nächtliche Prüfung wird ein GitHub-Token"
            info "(Fine-grained, nur 'Contents: Read') in /etc/wolfcash/update.env gespeichert."
            if [[ -z "$WC_GITHUB_TOKEN" ]]; then
                [[ "${WC_NONINTERACTIVE:-0}" == "1" ]] && die "WC_GITHUB_TOKEN fehlt."
                read -r -s -p "  GitHub-Token: " WC_GITHUB_TOKEN; echo
            fi
            [[ -n "$WC_GITHUB_TOKEN" ]] || die "Ohne Token kann das private Repository nicht geprüft werden."
            basic=$(printf 'x-access-token:%s' "$WC_GITHUB_TOKEN" | base64 -w0)
            sudo -u "$DEPLOY_USER" -H git -c safe.directory="$APP_DIR" -C "$APP_DIR" \
                -c "http.https://github.com/.extraheader=AUTHORIZATION: basic ${basic}" \
                ls-remote --heads origin "$WC_BRANCH" >/dev/null 2>&1 \
                || die "Mit diesem Token ist das Repository nicht erreichbar."
            unset basic
            GIT_USER="$DEPLOY_USER"
            WC_STORE_TOKEN=1
        fi
    else
        # SSH-Remote: wer hat den Deploy-Key? Zuerst deploy, sonst root.
        if can_fetch "$DEPLOY_USER"; then
            GIT_USER="$DEPLOY_USER"
        elif can_fetch root; then
            GIT_USER=root
        else
            die "Weder $DEPLOY_USER noch root erreicht $REMOTE_URL (SSH-Key/known_hosts prüfen)."
        fi
    fi
    ok "git läuft als $GIT_USER"

    SERVICES=()
    for s in kassensystem-worker wolfcash-print-worker kassensystem-reverb kassensystem-scheduler; do
        if systemctl list-unit-files "${s}.service" >/dev/null 2>&1; then SERVICES+=("$s"); fi
    done
    info "Dienste, die nach einem Update neu starten: ${SERVICES[*]:-keine}"

    if [[ "${WC_NONINTERACTIVE:-0}" != "1" ]]; then
        read -r -p "  Nachrüsten starten? (j/n) [j]: " go
        [[ "${go:-j}" =~ ^[jJyY] ]] || die "Abgebrochen."
    fi
    export DEBIAN_FRONTEND=noninteractive

    step "PHP-Einstellungen"
    # Bekannter Tippfehler auf älteren Servern: Europe/Vienne → PHP läuft auf UTC.
    for ini in "/etc/php/${PHP_VER}/cli/php.ini" "/etc/php/${PHP_VER}/fpm/php.ini"; do
        if [[ -f "$ini" ]] && grep -qE '^\s*date\.timezone\s*=\s*"?Europe/Vienne"?\s*$' "$ini"; then
            cp -a "$ini" "${ini}.bak-$(date +%Y%m%d%H%M%S)"
            sed -i -E 's#^(\s*date\.timezone\s*=\s*"?)Europe/Vienne("?\s*)$#\1Europe/Vienna\2#' "$ini"
            ok "Zeitzonen-Tippfehler in $ini korrigiert"
        fi
    done
    apt-get update -q
    install_any "php${PHP_VER}-imagick" "php-imagick" || warn "imagick nicht verfügbar – QR-Codes der Tische funktionieren dann nicht."
    configure_php_ini
    systemctl reload "php${PHP_VER}-fpm"

    artisan_commands="$(sudo -u "$DEPLOY_USER" -H php "$APP_DIR/artisan" list --raw 2>/dev/null || true)"
    if ! grep -q '^wolfcash:update-settings' <<<"$artisan_commands"; then
        warn "Der installierte Code kennt die Update-Einstellungen noch nicht (wolfcash:update-settings)."
        warn "Bis zum nächsten Deploy überspringt die nächtliche Prüfung ihre Arbeit; die Admin-Seite fehlt."
    fi

    if ! systemctl list-unit-files kassensystem-scheduler.service >/dev/null 2>&1 \
        && ! grep -rqs "schedule:\(run\|work\)" /etc/cron.d /etc/crontab /var/spool/cron 2>/dev/null; then
        step "Laravel-Scheduler"
        warn "Kein Scheduler gefunden: Reservierungs-Freigabe, SumUp-Abgleich und das"
        warn "Auffangnetz für hängende Druckaufträge (print:process) laufen nicht."
        # Ältere Stände von print:process stürzen ab bzw. konkurrieren mit dem
        # Druck-Worker – erst ab der reparierten Version (--stale) einschalten.
        print_help="$(sudo -u "$DEPLOY_USER" -H php "$APP_DIR/artisan" print:process --help 2>/dev/null || true)"
        if ! grep -q -- '--stale' <<<"$print_help"; then
            warn "Der installierte Code enthält die reparierte Version von print:process noch nicht."
            warn "Scheduler bleibt aus – nach dem nächsten Deploy dieses Skript erneut ausführen."
        else
            ask_yn WC_SCHEDULER "Scheduler (kassensystem-scheduler) einrichten?" "j"
            if [[ "$WC_SCHEDULER" == "1" ]]; then
                cat >/etc/systemd/system/kassensystem-scheduler.service <<EOF
[Unit]
Description=WolfCash Scheduler
After=network-online.target postgresql.service
Wants=network-online.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php ${APP_DIR}/artisan schedule:work
Restart=always
RestartSec=5
KillSignal=SIGTERM
TimeoutStopSec=60

[Install]
WantedBy=multi-user.target
EOF
                systemctl daemon-reload
                systemctl enable --now kassensystem-scheduler
                SERVICES+=(kassensystem-scheduler)
                ok "kassensystem-scheduler läuft"
            fi
        fi
    fi

    install_update_helpers

    echo
    echo "${C_GREEN}${C_BOLD}Update-Funktion nachgerüstet.${C_RESET}"
    echo "  Admin:          Technik → Updates (Prüfung täglich 03:00)"
    echo "  Manuell:        sudo wolfcash-update check | install"
    echo "  Timer:          systemctl list-timers wolfcash-update-check.timer"
    exit 0
fi

echo
echo "${C_BOLD}WolfCash – Server-Installation${C_RESET}"
echo "Leere Eingabe übernimmt den Wert in eckigen Klammern."

# ---------------------------------------------------------------------------
# Eingaben
# ---------------------------------------------------------------------------
step "Server"
ask WC_HOSTNAME   "Hostname dieses Servers"                     "$(hostname -s)"
ask WC_DOMAIN     "Öffentliche Domain (ohne https://)"          "${WC_HOSTNAME}.local"
ask WC_TIMEZONE   "Zeitzone"                                     "Europe/Vienna"
ask WC_APP_NAME   "Name der Installation (Anzeige, mDNS)"        "WolfCash"

step "TLS / Erreichbarkeit"
info "Über den FRP-Tunnel endet HTTPS am zentralen FRP-Server; dieser Server"
info "braucht dann kein eigenes Zertifikat und keinen offenen Port von außen."
ask_yn WC_FRP "Über den FRP-Tunnel erreichbar machen (frpc installieren)?" "j"
WC_FRP_KEEP_CONFIG=0
if [[ "$WC_FRP" == "1" ]]; then
    WC_CERTBOT=0
    if [[ -f /etc/frp/frpc.toml ]]; then
        ask_yn WC_FRP_KEEP_CONFIG "Vorhandene /etc/frp/frpc.toml unverändert lassen?" "j"
    fi
    if [[ "$WC_FRP_KEEP_CONFIG" != "1" ]]; then
        ask WC_FRP_SERVER     "FRP-Server (Adresse)"                       "85.215.133.76"
        [[ -n "$WC_FRP_SERVER" ]] || die "Ohne FRP-Server-Adresse kann frpc nicht eingerichtet werden."
        ask WC_FRP_PORT       "FRP-Server-Port"                            "7000"
        [[ "$WC_FRP_PORT" =~ ^[0-9]+$ ]] || die "FRP-Server-Port muss eine Zahl sein."
        info "Der Proxy-Name muss je Server eindeutig sein (kassa-dev: wolfcash-dev)."
        ask WC_FRP_PROXY_NAME "Proxy-Name"                                 "wolfcash-${WC_HOSTNAME,,}"
        [[ "$WC_FRP_PROXY_NAME" != "wolfcash-dev" ]] \
            || warn "wolfcash-dev ist bereits von kassa-dev belegt – beide Tunnel würden sich stören."
        if [[ -z "${WC_FRP_TOKEN:-}" ]]; then
            [[ "${WC_NONINTERACTIVE:-0}" == "1" ]] && die "WC_FRP_TOKEN fehlt."
            read -r -s -p "  FRP-Token: " WC_FRP_TOKEN; echo
        fi
        [[ -n "$WC_FRP_TOKEN" ]] || die "Ohne FRP-Token kann frpc nicht eingerichtet werden."
    fi
else
    ask_yn WC_CERTBOT "HTTPS-Zertifikat per Let's Encrypt auf diesem Server einrichten?" "n"
fi
if [[ "$WC_CERTBOT" == "1" ]]; then
    ask WC_CERTBOT_EMAIL "E-Mail für Let's Encrypt" ""
    [[ -n "$WC_CERTBOT_EMAIL" ]] || die "Für Let's Encrypt wird eine E-Mail-Adresse benötigt."
fi
ask WC_PUBLIC_SCHEME "Öffentliches Schema (https hinter Proxy/Let's Encrypt, sonst http)" "https"
[[ "$WC_PUBLIC_SCHEME" == "https" ]] && WC_PUBLIC_PORT=443 || WC_PUBLIC_PORT=80

step "GitHub"
ask WC_REPO       "Repository (HTTPS-URL)"                       "https://github.com/WolfTechAustria/WolfCash.git"
ask WC_BRANCH     "Branch"                                       "main"
ask WC_VERSION    "Version (neueste, vX.Y.Z oder branch für Testserver)" "neueste"
info "Für ein privates Repository wird ein GitHub-Token (Fine-grained, nur 'Contents: Read')"
info "benötigt. Er landet nie im Repository und nicht in der .env."
if [[ -z "${WC_GITHUB_TOKEN+x}" && "${WC_NONINTERACTIVE:-0}" != "1" ]]; then
    read -r -s -p "  GitHub-Token [leer = öffentliches Repo / SSH-Key]: " WC_GITHUB_TOKEN; echo
fi
WC_GITHUB_TOKEN="${WC_GITHUB_TOKEN:-}"
if [[ -n "$WC_GITHUB_TOKEN" ]]; then
    info "Für die nächtliche Update-Prüfung muss der Token auf dem Server bleiben"
    info "(/etc/wolfcash/update.env, nur für root lesbar)."
    ask_yn WC_STORE_TOKEN "Token für automatische Updates speichern?" "j"
else
    WC_STORE_TOKEN=0
fi

step "Installation"
ask WC_APP_DIR     "Installationsverzeichnis"                    "/var/www/kassensystem"
ask WC_DEPLOY_USER "Linux-Benutzer, dem der Code gehört"         "deploy"

step "Datenbank (PostgreSQL)"
ask WC_DB_NAME    "Datenbankname"                                "wolfcash"
ask WC_DB_USER    "Datenbankbenutzer"                            "wolfcash"
ask_secret WC_DB_PASSWORD "Datenbankpasswort"

step "Admin-Zugang"
ask_yn WC_CREATE_ADMIN "Admin-Benutzer anlegen?" "j"
if [[ "$WC_CREATE_ADMIN" == "1" ]]; then
    ask WC_ADMIN_NAME  "Name"   "Administrator"
    ask WC_ADMIN_EMAIL "E-Mail" "admin@${WC_DOMAIN}"
    ask_secret WC_ADMIN_PASSWORD "Passwort"
fi

step "Optionen"
ask_yn WC_AVAHI "mDNS-Autodiscovery (Avahi) für die Mobile-App aktivieren?" "j"
ask_yn WC_UFW   "Firewall (ufw) aktivieren (SSH, HTTP/HTTPS, mDNS)?"       "j"
if [[ "$OS_ID" == "debian" ]]; then
    ask_yn WC_KIOSK "Bildschirm am Gerät als Kasse nutzen (Kiosk-Modus, All-in-One mit Touch)?" "n"
else
    WC_KIOSK=0
fi

APP_DIR="$WC_APP_DIR"
DEPLOY_USER="$WC_DEPLOY_USER"
APP_URL="${WC_PUBLIC_SCHEME}://${WC_DOMAIN}"
PHP_VER="8.4"

echo
echo "${C_BOLD}Zusammenfassung${C_RESET}"
cat <<EOF
  System:          $OS_NAME
  Hostname:        $WC_HOSTNAME
  URL:             $APP_URL
  Zeitzone:        $WC_TIMEZONE
  Repository:      $WC_REPO ($WC_BRANCH)
  Version:         $WC_VERSION
  Verzeichnis:     $APP_DIR (Besitzer: $DEPLOY_USER)
  Datenbank:       $WC_DB_NAME / $WC_DB_USER
  FRP-Tunnel:      $([[ $WC_FRP == 1 ]] && { [[ $WC_FRP_KEEP_CONFIG == 1 ]] && echo "ja (vorhandene Konfiguration)" || echo "ja (${WC_FRP_SERVER}:${WC_FRP_PORT}, Proxy ${WC_FRP_PROXY_NAME})"; } || echo nein)
  Let's Encrypt:   $([[ $WC_CERTBOT == 1 ]] && echo ja || echo nein)
  Avahi/mDNS:      $([[ $WC_AVAHI == 1 ]] && echo ja || echo nein)
  Firewall:        $([[ $WC_UFW == 1 ]] && echo ja || echo nein)
  Kiosk-Modus:     $([[ $WC_KIOSK == 1 ]] && echo "ja (Chromium im Vollbild auf diesem Gerät)" || echo nein)
EOF
if [[ "${WC_NONINTERACTIVE:-0}" != "1" ]]; then
    read -r -p "  Installation starten? (j/n) [j]: " go
    [[ "${go:-j}" =~ ^[jJyY] ]] || die "Abgebrochen."
fi

export DEBIAN_FRONTEND=noninteractive
export COMPOSER_ALLOW_SUPERUSER=1

# ---------------------------------------------------------------------------
# System
# ---------------------------------------------------------------------------
step "Hostname und Zeitzone"
hostnamectl set-hostname "$WC_HOSTNAME"
if grep -qE '^127\.0\.1\.1\s' /etc/hosts; then
    sed -i -E "s/^127\.0\.1\.1\s.*/127.0.1.1 ${WC_HOSTNAME} ${WC_DOMAIN}/" /etc/hosts
else
    echo "127.0.1.1 ${WC_HOSTNAME} ${WC_DOMAIN}" >>/etc/hosts
fi
timedatectl set-timezone "$WC_TIMEZONE"
ok "Hostname $WC_HOSTNAME, Zeitzone $WC_TIMEZONE"

step "Systempakete"
apt-get update -q
apt-get upgrade -y -q
apt-get install -y -q ca-certificates curl gnupg git unzip zip acl sudo rsync
ok "Basis-Pakete installiert"

step "PHP ${PHP_VER}"
# Bringt das System PHP 8.4 selbst mit (z. B. Debian 13), wird die
# Distributionsversion verwendet. Sonst kommt PHP aus den Paketquellen von
# Ondřej Surý: auf Ubuntu als Launchpad-PPA, auf Debian über packages.sury.org.
if pkg_available "php${PHP_VER}-fpm"; then
    info "PHP ${PHP_VER} aus den Paketquellen von $OS_NAME"
elif [[ "$OS_ID" == "ubuntu" ]]; then
    info "PHP ${PHP_VER} aus ppa:ondrej/php"
    apt-get install -y -q software-properties-common
    add-apt-repository -y ppa:ondrej/php
    apt-get update -q
else
    info "PHP ${PHP_VER} aus packages.sury.org"
    tmp=$(mktemp -d)
    curl -fsSL -o "$tmp/debsuryorg-archive-keyring.deb" https://packages.sury.org/debsuryorg-archive-keyring.deb
    dpkg -i "$tmp/debsuryorg-archive-keyring.deb" >/dev/null
    rm -rf "$tmp"
    echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ ${OS_CODENAME} main" \
        >/etc/apt/sources.list.d/php-sury.list
    apt-get update -q
fi
pkg_available "php${PHP_VER}-fpm" || die "PHP ${PHP_VER} ist für $OS_NAME nicht verfügbar."

# Kern-Pakete nur mit Versionsnummer: das allgemeine php-fpm o. Ä. würde
# sonst die Standard-PHP-Version des Systems nachziehen (Debian 12: 8.2).
php_packages=()
for ext in fpm cli common pgsql mbstring xml curl zip bcmath intl gd opcache readline; do
    pkg_available "php${PHP_VER}-${ext}" || die "Paket php${PHP_VER}-${ext} ist für $OS_NAME nicht verfügbar."
    php_packages+=("php${PHP_VER}-${ext}")
done
apt-get install -y -q "${php_packages[@]}"
# imagick (QR-Codes der Tische) heißt je nach Quelle php8.4-imagick oder php-imagick.
install_any "php${PHP_VER}-imagick" "php-imagick" || true
if ! "php${PHP_VER}" -m 2>/dev/null | grep -i '^imagick$' >/dev/null; then
    warn "imagick ist nicht aktiv – QR-Codes für Tische funktionieren dann nicht."
fi
# Sind mehrere PHP-Versionen installiert, muss "php" (Dienste, Composer,
# artisan) auf 8.4 zeigen.
update-alternatives --set php "/usr/bin/php${PHP_VER}" >/dev/null 2>&1 || true

configure_php_ini
systemctl enable --now "php${PHP_VER}-fpm"
ok "PHP $(php -r 'echo PHP_VERSION;') installiert"

step "Composer"
if ! command -v composer >/dev/null; then
    tmp=$(mktemp -d)
    expected=$(curl -fsSL https://composer.github.io/installer.sig)
    curl -fsSL https://getcomposer.org/installer -o "$tmp/composer-setup.php"
    actual=$(php -r "echo hash_file('sha384', '$tmp/composer-setup.php');")
    [[ "$expected" == "$actual" ]] || die "Composer-Installer: Prüfsumme stimmt nicht."
    php "$tmp/composer-setup.php" --quiet --install-dir=/usr/local/bin --filename=composer
    rm -rf "$tmp"
else
    composer self-update --quiet || true
fi
ok "$(composer --version 2>/dev/null | head -1)"

step "Node.js 22"
if ! command -v node >/dev/null || [[ "$(node -v | cut -d. -f1 | tr -d v)" -lt 22 ]]; then
    install -d -m 0755 /etc/apt/keyrings
    curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key \
        | gpg --dearmor --yes -o /etc/apt/keyrings/nodesource.gpg
    echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_22.x nodistro main" \
        >/etc/apt/sources.list.d/nodesource.list
    apt-get update -q
    apt-get install -y -q nodejs
fi
ok "Node $(node -v), npm $(npm -v)"

step "PostgreSQL"
apt-get install -y -q postgresql postgresql-contrib
systemctl enable --now postgresql
db_pw_sql=${WC_DB_PASSWORD//\'/\'\'}
sudo -u postgres psql -v ON_ERROR_STOP=1 -q <<SQL
DO \$\$
BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '${WC_DB_USER}') THEN
    CREATE ROLE "${WC_DB_USER}" LOGIN PASSWORD '${db_pw_sql}';
  ELSE
    ALTER ROLE "${WC_DB_USER}" WITH LOGIN PASSWORD '${db_pw_sql}';
  END IF;
END
\$\$;
SQL
if ! sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='${WC_DB_NAME}'" | grep 1 >/dev/null; then
    sudo -u postgres createdb -O "$WC_DB_USER" -E UTF8 "$WC_DB_NAME"
fi
ok "Datenbank $WC_DB_NAME bereit"

step "nginx"
apt-get install -y -q nginx
systemctl enable --now nginx
ok "nginx installiert"

# ---------------------------------------------------------------------------
# Anwendung
# ---------------------------------------------------------------------------
step "Benutzer $DEPLOY_USER"
if ! id "$DEPLOY_USER" >/dev/null 2>&1; then
    useradd -m -s /bin/bash -c "WolfCash Deploy" "$DEPLOY_USER"
fi
usermod -aG www-data "$DEPLOY_USER"
ok "Benutzer $DEPLOY_USER (Gruppe www-data)"

step "Code von GitHub"
git_auth=()
if [[ -n "$WC_GITHUB_TOKEN" ]]; then
    basic=$(printf 'x-access-token:%s' "$WC_GITHUB_TOKEN" | base64 -w0)
    git_auth=(-c "http.https://github.com/.extraheader=AUTHORIZATION: basic ${basic}")
fi
install -d -o "$DEPLOY_USER" -g www-data "$(dirname "$APP_DIR")"
if [[ -d "$APP_DIR/.git" ]]; then
    info "Repository vorhanden – aktualisiere."
    chown -R "$DEPLOY_USER":www-data "$APP_DIR"
    as_deploy git -C "$APP_DIR" "${git_auth[@]}" fetch --prune origin
    as_deploy git -C "$APP_DIR" checkout "$WC_BRANCH"
    as_deploy git -C "$APP_DIR" "${git_auth[@]}" pull --ff-only origin "$WC_BRANCH"
else
    [[ -e "$APP_DIR" && -n "$(ls -A "$APP_DIR" 2>/dev/null)" ]] && die "$APP_DIR existiert und ist nicht leer."
    install -d -o "$DEPLOY_USER" -g www-data "$APP_DIR"
    as_deploy git "${git_auth[@]}" clone --branch "$WC_BRANCH" "$WC_REPO" "$APP_DIR"
fi
# Version: Releases sind Tags vX.Y.Z. "branch" bleibt auf dem Branch-Stand
# (nur für Test-/Entwicklungsserver).
as_deploy git -C "$APP_DIR" "${git_auth[@]}" fetch -q --tags origin
case "$WC_VERSION" in
    branch) WC_RELEASE="" ;;
    neueste|latest|"")
        WC_RELEASE="$(as_deploy git -C "$APP_DIR" tag -l 'v*' | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -V | tail -n 1 || true)"
        [[ -n "$WC_RELEASE" ]] || warn "Noch keine Release-Version (Tag vX.Y.Z) – installiere den Stand von $WC_BRANCH."
        ;;
    *) WC_RELEASE="$WC_VERSION" ;;
esac
if [[ -n "$WC_RELEASE" ]]; then
    as_deploy git -C "$APP_DIR" rev-parse -q --verify "refs/tags/${WC_RELEASE}^{commit}" >/dev/null \
        || die "Version $WC_RELEASE gibt es auf GitHub nicht."
    as_deploy git -C "$APP_DIR" checkout -q --detach "refs/tags/${WC_RELEASE}"
fi
unset basic git_auth
# Monorepo? Laravel-App liegt dann im Unterordner kassensystem/
if [[ ! -f "$APP_DIR/artisan" && -f "$APP_DIR/kassensystem/artisan" ]]; then
    die "Die Laravel-App liegt in $APP_DIR/kassensystem. Bitte WC_APP_DIR anpassen oder das Repository-Layout prüfen."
fi
[[ -f "$APP_DIR/artisan" ]] || die "In $APP_DIR wurde keine Laravel-App (artisan) gefunden."
ok "Code in $APP_DIR ($(as_deploy git -C "$APP_DIR" describe --tags --always))"

step ".env"
FIRST_INSTALL=0
if [[ ! -f "$APP_DIR/.env" ]]; then
    FIRST_INSTALL=1
    as_deploy cp "$APP_DIR/.env.example" "$APP_DIR/.env"
    set_env APP_NAME              "$WC_APP_NAME"
    set_env APP_ENV               production
    set_env APP_DEBUG             false
    set_env APP_URL               "$APP_URL"
    set_env APP_TIMEZONE          "$WC_TIMEZONE"
    set_env APP_LOCALE            de
    set_env APP_FALLBACK_LOCALE   de
    set_env APP_FAKER_LOCALE      de_AT
    set_env LOG_CHANNEL           daily
    set_env LOG_LEVEL             warning
    set_env DB_CONNECTION         pgsql
    set_env DB_HOST               127.0.0.1
    set_env DB_PORT               5432
    set_env DB_DATABASE           "$WC_DB_NAME"
    set_env DB_USERNAME           "$WC_DB_USER"
    set_env DB_PASSWORD           "$WC_DB_PASSWORD"
    set_env QUEUE_CONNECTION      database
    set_env CACHE_STORE           database
    set_env SESSION_DRIVER        database
    set_env BROADCAST_CONNECTION  reverb
    set_env PRINT_DRIVER          escpos_network
    set_env SELF_ORDER_BASE_URL   "$APP_URL"
    # Reverb: Server lauscht lokal, nginx reicht /app und /apps weiter
    set_env REVERB_APP_ID         "$(shuf -i 100000-999999 -n 1)"
    set_env REVERB_APP_KEY        "$(random_string 20 | tr 'A-Z' 'a-z')"
    set_env REVERB_APP_SECRET     "$(random_string 20 | tr 'A-Z' 'a-z')"
    set_env REVERB_SERVER_HOST    127.0.0.1
    set_env REVERB_SERVER_PORT    8080
    set_env REVERB_HOST           127.0.0.1
    set_env REVERB_PORT           8080
    set_env REVERB_SCHEME         http
    set_env VITE_REVERB_APP_KEY   '${REVERB_APP_KEY}'
    set_env VITE_REVERB_HOST      "$WC_DOMAIN"
    set_env VITE_REVERB_PORT      "$WC_PUBLIC_PORT"
    set_env VITE_REVERB_SCHEME    "$WC_PUBLIC_SCHEME"
    set_env WOLFCASH_SERVER_NAME  "$WC_APP_NAME"
    set_env WOLFCASH_MDNS_PORT    80
    set_env WOLFCASH_MDNS_SCHEME  http
    ok ".env erzeugt"
else
    warn ".env existiert bereits – wird nicht überschrieben."
fi
chown "$DEPLOY_USER":www-data "$APP_DIR/.env"
chmod 640 "$APP_DIR/.env"

step "Berechtigungen"
chown -R "$DEPLOY_USER":www-data "$APP_DIR"
chmod -R g+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod g+s {} +
setfacl -R  -m u:www-data:rwX -m u:"$DEPLOY_USER":rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
setfacl -dR -m u:www-data:rwX -m u:"$DEPLOY_USER":rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
ok "storage/ und bootstrap/cache/ für www-data beschreibbar"

step "Composer-Abhängigkeiten"
as_deploy bash -c "cd '$APP_DIR' && composer install --no-dev --optimize-autoloader --no-interaction --no-progress"
ok "vendor/ installiert"

step "Frontend-Build"
as_deploy bash -c "cd '$APP_DIR' && npm ci --no-audit --no-fund && npm run build"
ok "Assets gebaut"

step "Laravel einrichten"
if ! grep -qE '^APP_KEY=base64:' "$APP_DIR/.env"; then
    artisan key:generate --force
fi
artisan migrate --force
artisan wolfcash:server-identity
artisan storage:link 2>/dev/null || true
artisan optimize:clear >/dev/null
artisan optimize
ok "Migrationen, Server-Identität, Caches"

if [[ "$WC_CREATE_ADMIN" == "1" ]]; then
    step "Admin-Benutzer"
    WC_ADMIN_NAME="$WC_ADMIN_NAME" WC_ADMIN_EMAIL="$WC_ADMIN_EMAIL" WC_ADMIN_PASSWORD="$WC_ADMIN_PASSWORD" \
    sudo -u "$DEPLOY_USER" -H --preserve-env=WC_ADMIN_NAME,WC_ADMIN_EMAIL,WC_ADMIN_PASSWORD \
        php "$APP_DIR/artisan" tinker --execute='
            $u = App\Models\User::firstOrNew(["email" => getenv("WC_ADMIN_EMAIL")]);
            $u->name = getenv("WC_ADMIN_NAME");
            $u->password = Illuminate\Support\Facades\Hash::make(getenv("WC_ADMIN_PASSWORD"));
            $u->role = App\Models\User::ROLE_ADMIN;
            $u->save();
            echo "Admin #".$u->id." gespeichert\n";'
    ok "Admin $WC_ADMIN_EMAIL"
fi

# ---------------------------------------------------------------------------
# Webserver
# ---------------------------------------------------------------------------
step "nginx-Site"
cat >/etc/nginx/sites-available/kassensystem <<EOF
# WolfCash – vom Installationsskript erzeugt
map \$http_upgrade \$connection_upgrade {
    default upgrade;
    ''      close;
}

server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name ${WC_DOMAIN} ${WC_HOSTNAME} ${WC_HOSTNAME}.local _;

    root ${APP_DIR}/public;
    index index.php;
    charset utf-8;
    client_max_body_size 25M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    # Laravel Reverb (WebSockets)
    location ~ ^/apps?/ {
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection \$connection_upgrade;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_read_timeout 120s;
        proxy_pass http://127.0.0.1:8080;
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/index\.php(/|\$) {
        fastcgi_pass unix:/run/php/php${PHP_VER}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 120s;
    }

    location ~ /\.(?!well-known).* { deny all; }
    location ~ \.php\$ { return 404; }
}
EOF
ln -sf /etc/nginx/sites-available/kassensystem /etc/nginx/sites-enabled/kassensystem
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx
ok "nginx-Site aktiv"

if [[ "$WC_CERTBOT" == "1" ]]; then
    step "Let's Encrypt"
    apt-get install -y -q certbot python3-certbot-nginx
    certbot --nginx --non-interactive --agree-tos --redirect \
        -m "$WC_CERTBOT_EMAIL" -d "$WC_DOMAIN"
    ok "Zertifikat für $WC_DOMAIN"
fi

if [[ "$WC_FRP" == "1" ]]; then
    step "FRP-Client"
    FRP_VERSION="${WC_FRP_VERSION:-0.63.0}"
    case "$(uname -m)" in
        x86_64)        FRP_ARCH=amd64 ;;
        aarch64|arm64) FRP_ARCH=arm64 ;;
        *) die "Architektur $(uname -m) wird für frpc nicht unterstützt." ;;
    esac
    # Fest hinterlegte Prüfsummen (aus frp_sha256_checksums.txt des Releases).
    declare -A FRP_SHA256=(
        [0.63.0_amd64]=d0d2d71165c41c77787f1c9aafe0ae31d1b5fb677ad20071200067382976178d
        [0.63.0_arm64]=dda815b56e6a49f12456a7127bf0177213a16bd6c8bbed680b3fcb206aba7b8c
    )

    if [[ -x /usr/local/bin/frpc && "$(/usr/local/bin/frpc --version 2>/dev/null)" == "$FRP_VERSION" ]]; then
        info "frpc $FRP_VERSION ist bereits installiert."
    else
        frp_name="frp_${FRP_VERSION}_linux_${FRP_ARCH}"
        frp_url="https://github.com/fatedier/frp/releases/download/v${FRP_VERSION}"
        tmp=$(mktemp -d)
        curl -fsSL -o "$tmp/${frp_name}.tar.gz" "${frp_url}/${frp_name}.tar.gz"
        expected="${FRP_SHA256[${FRP_VERSION}_${FRP_ARCH}]:-}"
        if [[ -z "$expected" ]]; then
            warn "Keine hinterlegte Prüfsumme für frp $FRP_VERSION – verwende die Prüfsummen-Datei des Releases."
            expected=$(curl -fsSL "${frp_url}/frp_sha256_checksums.txt" | awk -v f="${frp_name}.tar.gz" '$2 == f {print $1}')
            [[ -n "$expected" ]] || die "Prüfsumme für ${frp_name}.tar.gz nicht gefunden."
        fi
        actual=$(sha256sum "$tmp/${frp_name}.tar.gz" | awk '{print $1}')
        [[ "$expected" == "$actual" ]] || die "frp-Download: Prüfsumme stimmt nicht."
        tar -xzf "$tmp/${frp_name}.tar.gz" -C "$tmp"
        install -m 0755 "$tmp/${frp_name}/frpc" /usr/local/bin/frpc
        rm -rf "$tmp"
        ok "frpc $(/usr/local/bin/frpc --version) installiert"
    fi

    id frpc >/dev/null 2>&1 || useradd --system --no-create-home --shell /usr/sbin/nologin frpc
    install -d -o root -g frpc -m 0750 /etc/frp
    install -d -o frpc -g frpc -m 0750 /var/log/frp

    # Schreibt /etc/frp/frpc.toml aus den WC_FRP_*-Werten.
    frpc_write_config() {
        (
            umask 027
            cat >/etc/frp/frpc.toml <<EOF
# WolfCash – vom Installationsskript erzeugt
serverAddr = "$(toml_escape "$WC_FRP_SERVER")"
serverPort = ${WC_FRP_PORT}

# Bei Verbindungsfehlern (Netz noch nicht da, Server kurz weg) weiter
# versuchen statt sich zu beenden.
loginFailExit = false

auth.method = "token"
auth.token = "$(toml_escape "$WC_FRP_TOKEN")"

transport.tls.enable = true

log.to = "/var/log/frp/frpc.log"
log.level = "info"
log.maxDays = 7

# HTTPS endet am zentralen FRP/nginx-Server; hier kommt nur HTTP an
# (nginx-Site "kassensystem" auf Port 80, inkl. Reverb unter /app).
[[proxies]]
name = "$(toml_escape "$WC_FRP_PROXY_NAME")"
type = "http"
localIP = "127.0.0.1"
localPort = 80
customDomains = ["$(toml_escape "$WC_DOMAIN")"]
EOF
        )
        chown root:frpc /etc/frp/frpc.toml
        chmod 0640 /etc/frp/frpc.toml
    }

    # frpc neu starten und auf die Anmeldung warten (max. 20 s).
    # Ergebnis in FRP_RESULT: ok | auth | conflict | timeout,
    # die letzte Fehler-/Warnzeile in FRP_LAST_ERROR.
    frpc_restart_and_wait() {
        local start log
        start=$(( $(wc -l 2>/dev/null </var/log/frp/frpc.log || echo 0) + 1 ))
        systemctl restart frpc
        FRP_RESULT=timeout
        FRP_LAST_ERROR=""
        for _ in $(seq 1 20); do
            sleep 1
            log="$(tail -n "+${start}" /var/log/frp/frpc.log 2>/dev/null || true)"
            FRP_LAST_ERROR="$(grep -E '\[(E|W)\]' <<<"$log" | tail -n 1 || true)"
            if grep 'start proxy success' >/dev/null <<<"$log"; then
                FRP_RESULT=ok; return
            fi
            if grep -Ei 'authorization failed|token in login doesn.t match|invalid token' >/dev/null <<<"$log"; then
                FRP_RESULT=auth; return
            fi
            if grep -Ei 'already exists|router config conflict' >/dev/null <<<"$log"; then
                FRP_RESULT=conflict; return
            fi
        done
    }

    if [[ "$WC_FRP_KEEP_CONFIG" != "1" ]]; then
        [[ -f /etc/frp/frpc.toml ]] && cp -a /etc/frp/frpc.toml "/etc/frp/frpc.toml.bak-$(date +%Y%m%d%H%M%S)"
        frpc_write_config
        ok "/etc/frp/frpc.toml geschrieben (nur root und frpc lesbar)"
    fi

    sudo -u frpc /usr/local/bin/frpc verify -c /etc/frp/frpc.toml >/dev/null \
        || die "frpc.toml ist ungültig: sudo -u frpc frpc verify -c /etc/frp/frpc.toml"

    cat >/etc/systemd/system/frpc.service <<'EOF'
[Unit]
Description=FRP Client
Documentation=https://github.com/fatedier/frp
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=frpc
Group=frpc

ExecStart=/usr/local/bin/frpc -c /etc/frp/frpc.toml
ExecReload=/bin/kill -HUP $MAINPID

Restart=on-failure
RestartSec=5s

NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full
ProtectHome=true

ReadWritePaths=/var/log/frp

[Install]
WantedBy=multi-user.target
EOF
    systemctl daemon-reload
    systemctl enable frpc >/dev/null

    # Anmelden; bei falschem Token gleich neu fragen (max. 3 Versuche).
    for frp_try in 1 2 3; do
        frpc_restart_and_wait
        [[ "$FRP_RESULT" == "auth" ]] || break
        warn "FRP-Token falsch – der FRP-Server hat die Anmeldung abgelehnt."
        if [[ "$WC_FRP_KEEP_CONFIG" == "1" || "${WC_NONINTERACTIVE:-0}" == "1" || "$frp_try" == "3" ]]; then
            break
        fi
        read -r -s -p "  FRP-Token erneut eingeben [leer = später in /etc/frp/frpc.toml korrigieren]: " WC_FRP_TOKEN; echo
        [[ -n "$WC_FRP_TOKEN" ]] || break
        frpc_write_config
    done

    FRP_OK=0
    case "$FRP_RESULT" in
        ok)
            FRP_OK=1
            ok "Tunnel steht – $APP_URL zeigt auf diesen Server" ;;
        auth)
            warn "Tunnel ohne Verbindung: FRP-Token falsch."
            warn "Token in /etc/frp/frpc.toml (auth.token) korrigieren, dann: systemctl restart frpc" ;;
        conflict)
            warn "Tunnel ohne Verbindung: Proxy-Name oder Domain ist am FRP-Server schon belegt."
            warn "name bzw. customDomains in /etc/frp/frpc.toml anpassen, dann: systemctl restart frpc" ;;
        *)
            warn "frpc hat sich noch nicht angemeldet (versucht es im Hintergrund weiter)."
            warn "Ist ${WC_FRP_SERVER:-der FRP-Server}:${WC_FRP_PORT:-7000} erreichbar? Log: /var/log/frp/frpc.log" ;;
    esac
    if [[ "$FRP_RESULT" != "ok" ]]; then
        [[ -n "$FRP_LAST_ERROR" ]] && info "Letzte Meldung: $FRP_LAST_ERROR"
        warn "Der zentrale FRP/nginx-Server braucht außerdem einen Eintrag für $WC_DOMAIN."
    fi
fi

# ---------------------------------------------------------------------------
# Dienste
# ---------------------------------------------------------------------------
step "systemd-Dienste"
write_unit() {
    local name="$1" desc="$2" cmd="$3"
    cat >"/etc/systemd/system/${name}.service" <<EOF
[Unit]
Description=${desc}
After=network-online.target postgresql.service
Wants=network-online.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php ${APP_DIR}/artisan ${cmd}
Restart=always
RestartSec=5
KillSignal=SIGTERM
TimeoutStopSec=60

[Install]
WantedBy=multi-user.target
EOF
}
write_unit kassensystem-worker    "WolfCash Queue-Worker"   "queue:work --queue=broadcasts,default --sleep=1 --tries=3 --max-time=3600"
write_unit wolfcash-print-worker  "WolfCash Druck-Worker"   "queue:work --queue=printing --sleep=1 --tries=3 --max-time=3600"
write_unit kassensystem-reverb    "WolfCash Reverb"         "reverb:start --host=127.0.0.1 --port=8080"
write_unit kassensystem-scheduler "WolfCash Scheduler"      "schedule:work"
systemctl daemon-reload
SERVICES=(kassensystem-worker wolfcash-print-worker kassensystem-reverb kassensystem-scheduler)
systemctl enable "${SERVICES[@]}"
systemctl restart "${SERVICES[@]}"
systemctl reload "php${PHP_VER}-fpm"
ok "${SERVICES[*]}"

if [[ "$WC_AVAHI" == "1" ]]; then
    step "Avahi / mDNS"
    apt-get install -y -q avahi-daemon
    install -d /etc/avahi/services
    artisan wolfcash:server-identity --avahi >/etc/avahi/services/wolfcash.service
    systemctl enable --now avahi-daemon
    systemctl restart avahi-daemon
    ok "Dienst _wolfcash._tcp wird angekündigt"
fi

if [[ "$WC_UFW" == "1" ]]; then
    step "Firewall"
    apt-get install -y -q ufw
    ufw allow OpenSSH >/dev/null
    ufw allow 80/tcp  >/dev/null
    ufw allow 443/tcp >/dev/null
    [[ "$WC_AVAHI" == "1" ]] && ufw allow 5353/udp >/dev/null
    ufw --force enable >/dev/null
    ok "ufw aktiv ($(LC_ALL=C ufw status | grep -c ALLOW || true) Regeln)"
fi

# ---------------------------------------------------------------------------
# Deploy- und Update-Helfer
# ---------------------------------------------------------------------------
GIT_USER="$DEPLOY_USER"
install_update_helpers
if [[ "$WC_KIOSK" == "1" ]]; then install_kiosk; fi

# ---------------------------------------------------------------------------
# Abschluss
# ---------------------------------------------------------------------------
step "Prüfung"
sleep 3
CHECK_SERVICES=(nginx "php${PHP_VER}-fpm" postgresql "${SERVICES[@]}")
[[ "$WC_FRP" == "1" ]] && CHECK_SERVICES+=(frpc)
if [[ "$WC_KIOSK" == "1" ]]; then CHECK_SERVICES+=(wolfcash-kiosk); fi
for s in "${CHECK_SERVICES[@]}"; do
    if ! systemctl is-active --quiet "$s"; then
        if [[ "$s" == "frpc" ]]; then
            warn "frpc läuft NICHT – Log: /var/log/frp/frpc.log (systemctl status frpc)"
        else
            warn "$s läuft NICHT – journalctl -u $s"
        fi
    elif [[ "$s" == "frpc" && "${FRP_OK:-0}" != "1" ]]; then
        # frpc versucht es weiter (loginFailExit = false), ist aber nicht verbunden.
        warn "frpc läuft, ist aber nicht mit dem FRP-Server verbunden – /var/log/frp/frpc.log"
    else
        ok "$s läuft"
    fi
done
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: ${WC_DOMAIN}" http://127.0.0.1/ || true)
[[ "$code" =~ ^(200|302)$ ]] && ok "HTTP-Antwort $code" || warn "HTTP-Antwort $code – storage/logs/ prüfen"

CRED_FILE=/root/wolfcash-zugangsdaten.txt
if [[ "$FIRST_INSTALL" == "1" || "$WC_CREATE_ADMIN" == "1" ]]; then
    umask 077
    {
        echo "WolfCash – Zugangsdaten ($(date '+%Y-%m-%d %H:%M'))"
        echo "URL:          $APP_URL"
        echo "Datenbank:    $WC_DB_NAME / $WC_DB_USER / $WC_DB_PASSWORD"
        [[ "$WC_CREATE_ADMIN" == "1" ]] && echo "Admin:        $WC_ADMIN_EMAIL / $WC_ADMIN_PASSWORD"
    } >"$CRED_FILE"
fi

echo
echo "${C_GREEN}${C_BOLD}Installation abgeschlossen.${C_RESET}"
echo "  URL:            $APP_URL"
echo "  Lokal:          http://${WC_HOSTNAME}.local  /  http://$(hostname -I | awk '{print $1}')"
[[ -f "$CRED_FILE" ]] && echo "  Zugangsdaten:   $CRED_FILE (nur root lesbar)"
echo "  Updates:        Admin → Technik → Updates (Prüfung täglich 03:00)"
echo "                  manuell: sudo wolfcash-update install   bzw.   sudo wolfcash-deploy"
if [[ -n "$WC_GITHUB_TOKEN" && "$WC_STORE_TOKEN" != "1" ]]; then
    warn "Token nicht gespeichert – automatische Updates funktionieren beim privaten Repo nicht."
fi
echo "  Logs:           journalctl -u kassensystem-worker -f   |   $APP_DIR/storage/logs/"
echo "  Noch offen:     SumUp-Zugangsdaten im Admin unter \"Kartenterminals\" eintragen."
if [[ "$WC_KIOSK" == "1" ]]; then echo "  Kiosk:          Bildschirm zeigt die Kasse, Konsole mit Strg+Alt+F2"; fi
