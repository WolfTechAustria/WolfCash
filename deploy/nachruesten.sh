#!/usr/bin/env bash
# =============================================================================
#  WolfCash – Update-Funktion auf einem bestehenden Server nachrüsten (intern)
# =============================================================================
#
#  Für Server, die schon laufen (z. B. kassa-dev). Ergänzt nur:
#    - /usr/local/bin/wolfcash-update und wolfcash-deploy
#    - Update-Prüfung täglich um 03:00 (wolfcash-update-check.timer)
#    - Annahme von Prüf-/Installations-Anforderungen aus dem Admin
#      (wolfcash-update.path)
#    - PHP-Einstellungen (Zeitzone inkl. Tippfehler "Europe/Vienne", OPcache)
#    - imagick für die QR-Codes der Tische
#  Unverändert bleiben nginx, Datenbank, .env, Hostname, Firewall, frpc und
#  die bestehenden Dienste.
#
#  Voraussetzung: Der Code auf dem Server enthält die Admin-Seite "Updates"
#  (vorher deployen), sonst greift die nächtliche Prüfung erst danach.
#
#  Aufruf (als root, aus dem Repository auf dem Server):
#    sudo bash /var/www/kassensystem/deploy/nachruesten.sh
# =============================================================================
exec bash "$(dirname "$(readlink -f "$0")")/install.sh" --nur-updates "$@"
