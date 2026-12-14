# WolfCash Kassensystem

## Anleitung mitpflegen

Die Seite **Admin → Hilfe → Anleitung** (`/admin/anleitung`, `App\Livewire\Admin\Manual\Index`) wird aus
`docs/admin/ADMIN-ANLEITUNG.md` gerendert (`App\Services\UserManual`) und baut sich bei jeder Änderung
an der Datei oder an einem Screenshot in `docs/admin/screenshots/` automatisch neu auf.

Bei jeder neuen oder geänderten Funktion, die Benutzer sehen oder bedienen, die Anleitung im selben
Change mitändern:

- Kapitel `## N. Titel`, Abschnitte `### N.M Titel`; das Kapitel `## Inhalt` ersetzt die Seite durch
  ihr eigenes Inhaltsverzeichnis (nur `>`-Hinweise daraus werden angezeigt), trotzdem aktuell halten.
- Exakte Beschriftungen aus der Oberfläche **fett**, Hinweise als `> **Hinweis:** …`, Warnungen als
  `> ⚠️ **Achtung:** …` bzw. mit „Wichtig“.
- Screenshots als `![Bildunterschrift](screenshots/NN-name.png)` (nur PNG; Dateiname mit `mobil` wird
  schmal angezeigt). Fehlt ein Bild noch: `*[Abbildung folgt: Beschreibung]*`.
- Jede beschriebene Seite mit einer eigenen Zeile `<!-- seite: routenname -->` verknüpfen. Daraus wird
  ein „Seite öffnen“-Link, und `tests/Feature/UserManualTest.php` schlägt fehl, solange eine
  parameterlose Livewire-Seite (neue Route) nicht in der Anleitung verknüpft ist.
- Kein rohes HTML im Markdown – es wird beim Rendern entfernt.

## Tests

`php artisan test` mit PHP ≥ 8.4 und `PRINT_DRIVER=simulation` (die lokale `.env` druckt sonst echt).
