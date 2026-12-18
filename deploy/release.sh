#!/usr/bin/env bash
# =============================================================================
#  WolfCash – neue Version veröffentlichen
# =============================================================================
#
#  Legt auf dem aktuellen Stand von main einen Versions-Tag vX.Y.Z an und
#  schiebt ihn zu GitHub. Erst dann sehen die Kassen-Server das Update
#  (nächtliche Prüfung bzw. "Jetzt prüfen" im Admin unter "Updates").
#
#  Aufruf (im Repository, z. B. in Git Bash):
#    deploy/release.sh patch "Tag/Nacht-Umschaltung im Admin"   v2.0.0 → v2.0.1
#    deploy/release.sh minor "Kartenzahlung"                    v2.0.1 → v2.1.0
#    deploy/release.sh major "Neue Bestelloberfläche"           v2.1.0 → v3.0.0
#    deploy/release.sh v2.0.0 "Erste nummerierte Version"       genau diese Nummer
#
#  Faustregel:
#    patch – Fehlerbehebungen und kleine Verbesserungen
#    minor – neue Funktionen, bestehende Abläufe bleiben gleich
#    major – große Umbauten, bei denen sich Bedienung oder Einrichtung ändert
#
#  Ergänzt CHANGELOG.md (eigener Commit "Release vX.Y.Z" auf main) und
#  taggt diesen Commit. Der Text erscheint im Admin bei "Neue Version" und
#  im Versionsverlauf – kurz und für Kunden
#  verständlich halten.
# =============================================================================
set -euo pipefail

die() { echo "Fehler: $*" >&2; exit 1; }

[[ $# -ge 1 ]] || { sed -n '9,14p' "$0" | sed 's/^#//'; exit 2; }
BUMP="$1"
TEXT="${2:-}"
BRANCH="main"

git rev-parse --is-inside-work-tree >/dev/null 2>&1 || die "Kein Git-Repository."
[[ "$(git rev-parse --abbrev-ref HEAD)" == "$BRANCH" ]] || die "Bitte auf $BRANCH wechseln (git switch $BRANCH)."
git diff --quiet && git diff --cached --quiet || die "Es gibt nicht committete Änderungen."

echo "Hole Stand von GitHub …"
git fetch -q --tags origin "$BRANCH"
[[ "$(git rev-parse HEAD)" == "$(git rev-parse "origin/$BRANCH")" ]] \
    || die "Lokales $BRANCH weicht von origin/$BRANCH ab – erst pullen bzw. pushen."

LAST="$(git tag -l 'v*' | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sort -V | tail -n 1 || true)"

if [[ "$BUMP" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    NEXT="$BUMP"
else
    [[ -n "$LAST" ]] || die "Noch keine Version vorhanden – die erste bitte als Nummer angeben, z. B. v2.0.0."
    IFS=. read -r MAJOR MINOR PATCH <<<"${LAST#v}"
    case "$BUMP" in
        patch) NEXT="v${MAJOR}.${MINOR}.$((PATCH + 1))" ;;
        minor) NEXT="v${MAJOR}.$((MINOR + 1)).0" ;;
        major) NEXT="v$((MAJOR + 1)).0.0" ;;
        *) die "Unbekannt: $BUMP (patch, minor, major oder vX.Y.Z)" ;;
    esac
fi

git rev-parse -q --verify "refs/tags/$NEXT" >/dev/null && die "$NEXT gibt es schon."
if [[ -n "$LAST" ]]; then
    [[ "$(printf '%s\n%s\n' "$LAST" "$NEXT" | sort -V | tail -n 1)" == "$NEXT" ]] \
        || die "$NEXT ist nicht neuer als $LAST."
    [[ -n "$(git rev-list "$LAST..HEAD")" ]] || die "Seit $LAST gibt es keine Änderungen."
fi

echo
echo "Version:  ${LAST:-–} → $NEXT"
echo "Stand:    $(git log -1 --format='%h %s')"
echo
if [[ -n "$LAST" ]]; then
    echo "Änderungen seit $LAST:"
    git log --no-merges --format='  - %s' "$LAST..HEAD"
    echo
fi

if [[ -z "$TEXT" ]]; then
    read -r -p "Kurzbeschreibung (für den Admin): " TEXT
fi
[[ -n "$TEXT" ]] || die "Bitte eine Kurzbeschreibung angeben."

read -r -p "$NEXT veröffentlichen? [j/N] " answer
[[ "$answer" =~ ^[jJyY]$ ]] || { echo "Abgebrochen."; exit 1; }

# Änderungsprotokoll ergänzen (Admin → Updates → Versionsverlauf):
# neuer Eintrag vor dem bisher neuesten, als eigener Commit auf main.
CHANGELOG="CHANGELOG.md"
ENTRY="$(mktemp)"
{
    echo "## $NEXT ($(date +%Y-%m-%d))"
    echo
    echo "$TEXT"
    if [[ -n "$LAST" ]]; then
        echo
        git log --no-merges --format='- %s' "$LAST..HEAD"
    fi
    echo
} >"$ENTRY"
if [[ -f "$CHANGELOG" ]] && grep -q '^## ' "$CHANGELOG"; then
    awk -v entry="$ENTRY" '!done && /^## / { while ((getline line < entry) > 0) print line; done = 1 } { print }' \
        "$CHANGELOG" >"$CHANGELOG.tmp"
else
    { [[ -f "$CHANGELOG" ]] && cat "$CHANGELOG" || printf '# Änderungsprotokoll\n'; echo; cat "$ENTRY"; } >"$CHANGELOG.tmp"
fi
mv "$CHANGELOG.tmp" "$CHANGELOG"
rm -f "$ENTRY"
git add "$CHANGELOG"
git commit -q -m "Release $NEXT" -m "$TEXT"
git push -q origin "$BRANCH" || die "Push von $BRANCH fehlgeschlagen – Commit \"Release $NEXT\" liegt nur lokal."

git tag -a "$NEXT" -m "$TEXT"
git push -q origin "refs/tags/$NEXT"
echo
echo "$NEXT veröffentlicht. Die Kassen finden das Update bei der nächsten Prüfung"
echo "(nachts um 03:00 oder im Admin unter Updates → \"Jetzt prüfen\")."
