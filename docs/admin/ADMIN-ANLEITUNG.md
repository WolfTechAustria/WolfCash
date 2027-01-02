# WolfCash – Anleitung und Dokumentation

Diese Anleitung beschreibt alle Funktionen von WolfCash: die Einrichtung von Speisekarte, Tischen, Druckern und Kartenterminals, die Arbeit an Kasse und Küchenmonitor, Self Ordering für Gäste, die Kontrolle von Bestellungen und Stornos sowie den täglichen Abschluss.

Sie ist auch direkt im Programm unter **Hilfe → Anleitung** zu finden und wird mit jeder neuen Funktion erweitert.

## Inhalt

1. Überblick: Was WolfCash kann
2. Anmelden, Navigation und Übersicht
3. Ersteinrichtung – empfohlene Reihenfolge
4. Speisekarte
5. Tische und QR-Codes
6. Kasse und Küche im Betrieb
7. Bestellungen und Auswertungen
8. Technik
9. Einstellungen
10. System zurücksetzen
11. Automatische Abläufe im Hintergrund
12. Täglicher Ablauf – Checkliste
13. Wichtige Hinweise und bekannte Einschränkungen
14. Anhang: Technische Voraussetzungen

> **Hinweis:** Die Screenshots zeigen Beispieldaten. Beträge, Produkte und Tische sind frei erfunden. Einzelne Screenshots können älter sein als die beschriebene Funktion – maßgeblich ist der Text.

---

## 1. Überblick: Was WolfCash kann

WolfCash ist ein Kassensystem für Gastronomie und Vereinsfeste. Es läuft im Browser oder in der WolfCash-App – am PC, Tablet, Handy oder auf einem fest installierten Kassenbildschirm.

### 1.1 Die Bausteine

| Baustein | Wofür | Wer nutzt es |
|---|---|---|
| **Kellner-Kasse** | Tisch wählen, bonieren, stornieren, abrechnen | Kellner auf freigegebenen Geräten |
| **Stationärkasse** | Schank- oder Bonverkauf an einem festen Platz, druckt einen Bestellbon | Personal an der Schank/Kassa |
| **Abrechnung** | Bar, Karte (SumUp-Terminal oder Tap to Pay), Bon/Gutschein, Teilzahlungen | Kellner, Kassa |
| **Küchenmonitor** | Bons am Bildschirm abarbeiten, Druckprobleme beheben, Artikel sperren | Küche, Schank, Grill |
| **Self Ordering** | Gäste bestellen und bezahlen per QR-Code am Tisch | Gäste |
| **Backoffice** | Speisekarte, Tische, Drucker, Geräte, Auswertungen, Tagesabschluss | Admins und Mitarbeiter |

### 1.2 Rollen und Rechte

Es gibt zwei Benutzerrollen. Kellner brauchen kein eigenes Konto: Sie arbeiten auf **freigegebenen Geräten** (siehe [Geräte](#84-gerate-und-wolfcash-app)).

| Rolle | Darf |
|---|---|
| **Admin** | alles: Speisekarte, Tische, Drucker, Arbeitsplätze, Geräte, Kartenterminals, Benutzer, Protokoll, Updates, Einstellungen, System zurücksetzen |
| **Mitarbeiter** | den Betrieb: Übersicht, Bestellungen (inkl. nachträglich stornieren und Belege nachdrucken), Stornos, Tagesübersicht und **Tagesabschluss**, Tagesabschlüsse, Kellner-Endauswertung, Verkaufsstatistik, Trainingsmodus, Nachrichten, Druckjobs, Kasse und Küchenmonitor |

Menüpunkte, die nur Admins bedienen dürfen, sehen Mitarbeiter gar nicht. Auch ein direkter Aufruf wird mit „Nur für Admins.“ abgewiesen.

Nutzen mehrere Vereine das System (siehe [Mehrere Vereine](#811-mehrere-vereine)), kann jeder Benutzer zusätzlich einem **Verein** zugeordnet werden:

| Zuordnung | Darf |
|---|---|
| **Admin ohne Verein** (Gesamt-Admin) | alles wie oben, für alle Vereine |
| **Admin mit Verein** (Vereins-Admin) | **Vereine**, **RKSV**, **Buchhaltungs-Export**, **Kartenterminals**, **Geräte**, **Vereinsdaten zurücksetzen** und die **Speisekarte** (Produktgruppen, Kategorien, Produkte, Preisaktionen) nur für den eigenen Verein; Bestellungen und Berichte nur für den eigenen Verein. Darf die Kasse auf den eigenen Verein [umschalten](#811-mehrere-vereine). Tische, Drucker, Benutzer, Einstellungen usw. bleiben beim Gesamt-Admin. |
| **Mitarbeiter mit Verein** | den Betrieb wie ein Mitarbeiter, alle Listen und Auswertungen aber nur für den eigenen Verein |

> **Hinweis:** Den **Tagesabschluss durchführen** können Benutzer mit Verein nur an Tagen, an denen allein ihr Verein Umsätze hatte. Waren mehrere Vereine beteiligt, macht das ein Benutzer ohne Verein, weil der Abschluss immer den ganzen Tag umfasst.

---

## 2. Anmelden, Navigation und Übersicht

### 2.1 Anmelden

Rufe die Adresse des Kassensystems mit `/login` auf (z. B. `https://kassa.example.at/login`). Gib **E-Mail** und **Passwort** ein und klicke auf **Anmelden**. Stimmen die Daten nicht, erscheint „Login fehlgeschlagen.“. Jede Anmeldung und jeder Fehlversuch wird im [Protokoll](#87-protokoll) festgehalten.

![Anmeldeseite](screenshots/01-login.png)

Die Startseite `/` bietet zwei Wege: **zum Administrationsbereich** (Anmeldung) und **zum Bonieren** (Kasse). Darüber steht das Logo des Vereins, wenn eines unter [Einstellungen → Logo](#97-logo) hochgeladen ist; auf der Anmeldeseite erscheint es ebenso.

**Passwort vergessen?** unter dem Anmelde-Knopf schickt einen Link per E-Mail:

1. E-Mail-Adresse des Kontos eingeben und **Link senden** klicken. Es erscheint immer dieselbe Meldung – auch bei einer unbekannten Adresse, damit niemand Konten ausprobieren kann.
2. Den Link in der E-Mail öffnen (gültig 60 Minuten, nur einmal verwendbar).
3. **Neues Passwort** (mindestens 8 Zeichen) zweimal eingeben und **Passwort speichern**. Danach geht es zurück zur Anmeldung.

Je Adresse sind drei Anfragen in 10 Minuten möglich. Gesendete Links und geänderte Passwörter stehen im [Protokoll](#87-protokoll).

> **Hinweis:** Das Zurücksetzen per E-Mail braucht einen eingerichteten Mailserver unter [Einstellungen → E-Mail](#96-e-mail). Ohne ihn vergibt ein Admin unter [Benutzer](#86-benutzer) ein neues Passwort.

**Ausloggen:** Unten links in der Menüleiste auf **Ausloggen** klicken (auf dem Handy zuerst das Menü mit **☰** öffnen). Danach erscheint wieder die Anmeldeseite. Mach das immer, wenn auch andere das Gerät benutzen.

> **Hinweis:** Ohne Aktivität läuft die Sitzung nach 120 Minuten automatisch ab. Freigegebene Geräte können nach dem Ausloggen weiter bonieren und kassieren.

### 2.2 Navigation

Die Menüleiste links ist in Bereiche gegliedert (Mitarbeiter sehen nur die Betriebsseiten):

| Bereich | Menüpunkte |
|---|---|
| *(oben)* | Übersicht |
| **Speisekarte** | Produkte, Kategorien, Produktgruppen, Preisaktionen |
| **Betrieb** | Bestellungen, Stornos, Kassensturz, Helfer, Trainingsmodus, Nachrichten, Druckjobs |
| **Auswertungen** | Tagesübersicht, Tagesabschlüsse, Kellner-Endauswertung, Veranstaltungen, Verkaufsstatistik, Buchhaltungs-Export |
| **Ausstattung** | Tische, Geräte, Drucker, Arbeitsplätze, Kartenterminals |
| **Hilfe** | Anleitung (diese Seite) |
| **Gefahrenzone** | System zurücksetzen (rot); bei Vereins-Admins **Vereinsdaten zurücksetzen** |
| **Einstellungen** *(unten)* | Allgemeine Einstellungen, **Verwaltung** (Vereine, RKSV, Benutzer, Protokoll, Datensicherung, Updates), Kasse öffnen |

Das Menü zeigt nur eingeschaltete Funktionen: **Preisaktionen**, **Kassensturz**, **Helfer**, **Veranstaltungen**, **RKSV** und **Buchhaltungs-Export** schaltest du unter [Funktionen](#99-funktionen) ein und aus, **Kartenterminals** mit der [Kartenzahlung](#94-zahlungsarten). RKSV und Buchhaltungs-Export sind anfangs ausgeschaltet.

Unten in der Leiste sitzen der Schalter **Nachtansicht / Tagansicht**, **Einstellungen** und **Ausloggen**. Ohne eigene Wahl richtet sich die Ansicht nach der Hell/Dunkel-Einstellung des Geräts bzw. Browsers und wechselt mit, wenn das Gerät z. B. abends umschaltet. Ein Tipp auf den Schalter legt die Ansicht für dieses Gerät fest; schaltest du wieder auf die Ansicht des Geräts zurück, folgt sie wieder automatisch der Geräteeinstellung. **Einstellungen** öffnet ein Menü mit **Allgemeine Einstellungen** (nur Admins), den Seiten der **Verwaltung** (Vereine, RKSV, Benutzer, Protokoll, Datensicherung, Updates – je nach Rolle) und **Kasse öffnen**.

![Einstellungsmenü in der Seitenleiste](screenshots/22-menue-einstellungen.png)

Ab zwei Vereinen steht oben in der Leiste **Kassiert: …** mit dem Verein, der gerade kassiert. Admins kommen mit einem Klick darauf zu [Vereine](#811-mehrere-vereine) und können dort umschalten.

Auf Smartphone und Tablet ist das Menü eingeklappt. Du öffnest es über das **☰-Symbol** rechts oben.

![Mobile Ansicht](screenshots/23-mobil-bestellungen.png)

![Mobiles Menü](screenshots/24-mobil-menue.png)

### 2.3 Übersicht (Dashboard)

<!-- seite: admin.dashboard -->

Nach der Anmeldung landest du auf der **Übersicht**. Sie aktualisiert sich alle 30 Sekunden von selbst. Oben führen **Tagesübersicht** und **Kasse öffnen** direkt weiter, für Admins öffnet **Einrichtung** den [Einrichtungs-Assistenten](#31-einrichtungs-assistent).

![Übersicht](screenshots/02-uebersicht.png)

**Einrichtung:** Solange etwas Wichtiges fehlt, zeigt Admins und Vereins-Admins eine Karte den Stand, z. B. **Einrichtung: 4 von 8 erledigt**. **Fortsetzen** öffnet den Assistenten beim ersten offenen Schritt, **Ausblenden** blendet die Karte für alle Admins aus (bei Vereins-Admins: für die des eigenen Vereins). Auf Kassen, mit denen schon vor Version 2.10.13 kassiert wurde, ist sie von Anfang an ausgeblendet. Der Button **Einrichtung** bleibt immer.

![Karte „Einrichtung“ auf der Übersicht](screenshots/36-einrichtung-karte.png)

**Kennzahlen des Tages:**

- **Umsatz heute** mit Trend gegenüber gestern zur gleichen Uhrzeit
- **Zahlungen** (Anzahl und Ø Beleg), **Offen** (offene Bestellungen und Betrag)
- **Tische belegt** (ohne stationäre Kassen), **Bestellungen heute**, **Stornos heute**
- **Tagesabschluss** – „✓ Abgeschlossen um …“ oder „Noch offen“

Eingelöste Bons/Gutscheine zählen nicht zum Umsatz, sie werden bei den Zahlungsarten mit „nicht im Umsatz enthalten“ gekennzeichnet.

Benutzer mit Verein sehen hier nur die Zahlen ihres Vereins.

**Diagramme:** Umsatz nach Stunde, Letzte 7 Tage, Zahlungsarten und Top-Produkte (mit Link zur Statistik).

**Betrieb:** Geräte online (in den letzten 5 Minuten gemeldet), Geräte, die auf Freigabe warten, Druckjobs in der Warteschlange (ohne Belege mit **Kein Drucker** bzw. **Nicht gedruckt**) und fehlgeschlagene Drucke heute. Haben Kategorien noch keinen Steuersatz, steht hier **Steuersätze fehlen** mit ihrer Anzahl; ein Klick öffnet die Kategorien (siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer)). Bei eingeschalteter RKSV erscheinen hier außerdem **RKSV-Signatur ausgefallen** sowie **Startbeleg prüfen** bzw. **Jahresbeleg prüfen** (siehe [RKSV](#812-rksv-registrierkasse)).

> ⚠️ **Achtung – „Kartenzahlung prüfen“:** Erscheint diese rote Zeile, wurde bei SumUp abgebucht, die Zahlung konnte aber nicht verbucht werden. Prüfe die Zahlung mit der angezeigten Transaktions-ID im SumUp-Dashboard und erstatte sie dort oder kassiere die Bestellung anders ab.

**Serverauslastung:** Rechnername, Versionen, Laufzeit, CPU, Arbeitsspeicher und Speicherplatz mit Ampel (**Erhöht** ab 70 %, **Kritisch** ab 90 %).

**Dienste:** Kacheln mit Ampel – grün ✓ läuft, gelb ! bitte ansehen, rot ! Störung. Kacheln mit Link öffnen für Admins per Klick die passende Seite.

| Kachel | Zeigt |
|---|---|
| **Datenbank** | Antwortzeit, Datenbanktyp und Größe |
| **Warteschlange** | wartende Hintergrundaufträge; rot, wenn der älteste länger als 2 Minuten wartet |
| **Fehlgeschlagene Jobs** | Anzahl; Klick öffnet die Liste (siehe [8.9 Fehlgeschlagene Jobs](#89-fehlgeschlagene-jobs)) |
| **Live-Updates (Reverb)** | ob die Echtzeit-Verbindung zu den Geräten erreichbar ist |
| **Zeitplaner** | ob die zeitgesteuerten Abläufe (Kapitel 11) laufen; rot nach 3 Minuten ohne Lebenszeichen – dann gibt es keinen Druck-Fallback, keinen SumUp-Abgleich und keine Sicherung |
| **Queue-Worker** | ob die Hintergrund-Worker laufen (Druck, Live-Updates); rot nach 2 Minuten ohne Lebenszeichen |
| **Drucker** | wie viele aktive Drucker erreichbar sind und welche nicht (Netzwerkdrucker per Verbindungstest, Cloud-Drucker über ihre letzte Abfrage) |
| **Datensicherung** | Zeitpunkt der letzten Sicherung; gelb, wenn sie älter als 26 Stunden ist, rot, wenn die letzte fehlgeschlagen ist (siehe [8.10 Datensicherung](#810-datensicherung)) |
| **Code-Stand** | ob der Server den installierten Programmcode verwendet; bei **veraltet** lädt ein Klick (Admin) den Code neu |
| **Software** | ob eine neue WolfCash-Version bereitsteht (siehe [8.8 Updates](#88-updates)) |
| **Log-Fehler (24 h)** | Fehlermeldungen des Servers der letzten 24 Stunden; gelb ab 1, rot ab 10. Ein Klick (Admin) zeigt die letzten 10 Meldungen – bei wiederholten Fehlern diese an den Support weitergeben |
| **E-Mail** | ob der Mailserver eingerichtet ist und wann zuletzt erfolgreich gesendet wurde; rot mit Fehlermeldung, wenn der letzte Versand fehlgeschlagen ist (siehe [9.6 E-Mail](#96-e-mail)) |
| **Systemzeit** | aktuelle Serveruhrzeit und Abweichung gegenüber der Zeit im Internet (stündlich geprüft); gelb ab 1 Minute, rot ab 5 Minuten Abweichung. Eine falsche Uhr verschiebt Belege, Preisaktionen und Tagesabschlüsse |
| **SSL-Zertifikat** | nur bei einer öffentlichen https-Adresse: wie lange das Zertifikat noch gilt; gelb unter 14 Tagen, rot wenn abgelaufen |

> **Hinweis:** Direkt nach einem Update oder Neustart zeigen **Zeitplaner** und **Queue-Worker** bis zu einer Minute lang „keine Rückmeldung“ – das ist normal.

---

## 3. Ersteinrichtung – empfohlene Reihenfolge

Am einfachsten geht es mit dem Einrichtungs-Assistenten. Wer lieber auf den einzelnen Seiten arbeitet, findet die Reihenfolge in [3.2](#32-einrichtung-von-hand).

### 3.1 Einrichtungs-Assistent

Der Button **Einrichtung** auf der **Übersicht** öffnet ein Fenster, das Schritt für Schritt durch alles führt, was für den Betrieb nötig ist.

![Einrichtungs-Assistent, Schritt Speisekarte](screenshots/37-einrichtung-assistent.png)

| Schritt | Was du hier machst |
|---|---|
| **Belegkopf & Logo** | Überschrift und Vortext der Zahlungsbelege mit Vorschau, Logo für Startseite und Anmeldung |
| **Funktionen & Zahlung** | Zahlungsarten, Rabatte, Trinkgeld, Self Ordering und weitere Funktionen ein- oder ausschalten |
| **Drucker** | Drucker im Netzwerk suchen oder von Hand anlegen und mit **Testdruck** prüfen |
| **Druck** | Drucker für Zahlungsbelege und stationäre Kassen, automatischer Belegdruck, Schriftgrößen |
| **Arbeitsplätze** | Vorschläge wie Schank oder Küche antippen oder eigene Namen anlegen |
| **Speisekarte** | Kategorien mit Steuersatz, Arbeitsplatz und Drucker anlegen, dazu mehrere Produkte auf einmal |
| **Tische & Kassen** | Tische von–bis auf einmal anlegen, stationäre Kassen hinzufügen |
| **Geräte** | App mit dem QR-Code verbinden und wartende Geräte freigeben |
| **Fertig** | zeigt, was noch offen ist, und verlinkt weitere sinnvolle Schritte |

- **Weiter** speichert die Eingaben des Schritts sofort. Du kannst das Fenster jederzeit mit **Schließen** verlassen und später weitermachen.
- Mit **Nicht benötigt** zählt ein Schritt als erledigt, z. B. **Drucker**, wenn nur Küchenmonitore verwendet werden.
- Jeder Schritt lässt sich links in der Liste (am Handy oben) direkt antippen. Ein ✓ bedeutet erledigt, ein – nicht benötigt.
- Fehlt bei einer bestehenden Kategorie der Steuersatz oder der Arbeitsplatz, zeigt der Schritt **Speisekarte** sie unter **Hier fehlt noch etwas** zum Nachtragen.
- Der Assistent löscht nichts. Ändern und löschen kannst du auf den jeweiligen Seiten.

**Vereins-Admins** sehen nur **Belegkopf**, **Speisekarte** und **Geräte** und richten damit ausschließlich ihren eigenen Verein ein.

> ⚠️ **Achtung:** Wer in der Liste zu einem anderen Schritt springt, **Zurück** drückt oder das Fenster schließt, verwirft nicht gespeicherte Eingaben des offenen Schritts. Zum Speichern immer **Weiter** oder den Button zum Anlegen verwenden.

> **Hinweis:** Nach einem **Testdruck** fragt der Assistent, ob der Bon herauskam. Bei **Nein** zeigt er, was du am Drucker prüfen kannst.

### 3.2 Einrichtung von Hand

Viele Einträge bauen aufeinander auf: Ein Produkt braucht eine Kategorie, eine Kategorie braucht eine Gruppe und legt fest, auf welchem Drucker und an welchem Arbeitsplatz gedruckt wird. Richte das System daher in dieser Reihenfolge ein:

| # | Schritt | Menü |
|---|---|---|
| 0 | Benötigte Funktionen einschalten, nicht benötigte ausschalten | Einstellungen → [Funktionen](#99-funktionen) |
| 1 | Weitere Benutzer anlegen (Admins, Mitarbeiter) | Einstellungen → Benutzer |
| 2 | Drucker anlegen und **Testdruck** | Ausstattung → Drucker |
| 3 | Arbeitsplätze anlegen (z. B. Schank, Küche, Grill) – ohne Arbeitsplatz wird **nichts gedruckt** | Ausstattung → Arbeitsplätze |
| 4 | Produktgruppen anlegen (z. B. Getränke, Speisen) | Speisekarte → Produktgruppen |
| 5 | Kategorien anlegen, Drucker, Arbeitsplatz und Steuersatz zuordnen | Speisekarte → Kategorien |
| 6 | Produkte mit Preis, Druckmodus und Bestand anlegen | Speisekarte → Produkte |
| 7 | Tische und stationäre Kassen anlegen, Drucker je Kasse wählen | Ausstattung → Tische |
| 8 | Belegdrucker, Belegtext, Zahlungsarten und ggf. Self Ordering einstellen | Einstellungen |
| 9 | SumUp verbinden und Kartenterminals koppeln (nur bei Kartenzahlung) | Ausstattung → Kartenterminals |
| 10 | QR-Tischkarten erzeugen und drucken (nur bei Self Ordering) | Ausstattung → Tische |
| 11 | Kassengeräte und Küchenmonitore einrichten und **freigeben** | Ausstattung → Geräte |

> **Hinweis:** Teilen sich mehrere Vereine das System, zuerst unter **Einstellungen → Vereine** die Vereine anlegen und je Verein einen Vereins-Admin unter **Benutzer**. Die Vereins-Admins legen dann ihre Speisekarte und ihre SumUp-Zugangsdaten selbst an; der Gesamt-Admin ordnet Geräte und ggf. Tische zu (siehe [Mehrere Vereine](#811-mehrere-vereine)).

---

## 4. Speisekarte

Die Speisekarte hat drei Ebenen:

```
Produktgruppe   (z. B. Getränke)
 └─ Kategorie   (z. B. Bier)        → legt Drucker + Arbeitsplatz fest
     └─ Produkt (z. B. Märzen 0,5l) → Preis, Druckmodus, Bestand
```

**Speisekarte von – je Verein bearbeiten:** Ab zwei Vereinen sieht der Gesamt-Admin oben auf den Seiten **Produktgruppen**, **Kategorien**, **Produkte** und **Preisaktionen** den Umschalter **Speisekarte von** mit **Alle** und dem Kurznamen jedes Vereins.

![Produkte mit dem Umschalter „Speisekarte von“](screenshots/34-speisekarte-von.png)

- **Ein Verein gewählt:** Listen und Auswahlfelder zeigen nur diesen Verein, bei den Gruppen auch die gemeinsamen. Neue Gruppen, Kategorien und Preisaktionen gehören automatisch ihm, Produkte über ihre Kategorie.
- **Alle:** Alle Speisekarten gemischt. Bei jedem Produkt und in der Kategorie-Auswahl steht der Verein dabei. Nur hier kannst du den Verein einer Gruppe oder Kategorie ändern oder gemeinsame Gruppen anlegen.
- Die Wahl gilt auf allen vier Seiten, bis du sie änderst oder dich ausloggst. Beim Umschalten wird ein nicht gespeichertes Formular geleert.

> **Hinweis:** Der Umschalter ändert nur deine Ansicht. Wer kassiert, bleibt gleich – das stellst du unter [Mehrere Vereine](#811-mehrere-vereine) um. So kannst du während eines Fests schon die Speisekarte eines pausierten Vereins vorbereiten.

### 4.1 Produktgruppen

<!-- seite: admin.product-groups -->

Produktgruppen sind die oberste Ebene, meist „Getränke“ und „Speisen“. Ihre Reihenfolge gilt auch in der Kasse und auf der Gäste-Bestellseite.

![Produktgruppen](screenshots/05-produktgruppen.png)

1. Namen eingeben (z. B. „Speisen“).
2. **Speichern** klicken.

- **Bearbeiten** lädt den Namen ins Formular oben.
- **Reihenfolge ändern:** Zeile am Griff **⠿** an die gewünschte Position ziehen – wird sofort gespeichert.
- **Löschen** geht nur, wenn der Gruppe keine Kategorien mehr zugeordnet sind. Es erfolgt **keine Sicherheitsabfrage**.

Bei mehreren Vereinen wählt der Gesamt-Admin bei **Speisekarte von: Alle** zusätzlich den **Verein**: **Gemeinsam (alle Vereine)** – z. B. „Getränke“ und „Speisen“ für alle – oder ein bestimmter Verein. Vereins-Admins sehen gemeinsame Gruppen (Spalte **Verein**: „Gemeinsam“) und können darin eigene Kategorien anlegen; ändern können sie nur Gruppen ihres Vereins, neue Gruppen gehören automatisch ihrem Verein. An der Kasse erscheint eine Gruppe nur, wenn sie Kategorien eines aktiven Vereins enthält.

### 4.2 Kategorien

<!-- seite: admin.product-categories -->

Die Kategorie (Seitentitel „Produktkategorien“) bestimmt, **wo** ein Produkt gedruckt und zubereitet wird.

![Produktkategorien](screenshots/06-kategorien.png)

| Feld | Pflicht | Bedeutung |
|---|---|---|
| Gruppe | ja | Zugehörige Produktgruppe |
| Drucker | nein | Bondrucker für die Bestellbons |
| Arbeitsplatz | nein* | Station in Küche/Schank (z. B. Grill) |
| Name | ja | z. B. „Bier“, „Vom Grill“ |
| Steuersatz | ja | Umsatzsteuersatz der Produkte dieser Kategorie (20, 13, 10 oder 0 %), siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer). Die Spalte **Steuer** der Liste zeigt ihn; „fehlt (zählt 20 %)“ heißt, dass noch kein Satz gewählt wurde. |
| Verein | nein | nur ab zwei Vereinen und bei **Speisekarte von: Alle**: wem der Umsatz der Produkte gehört (leer = Standardverein), siehe [Mehrere Vereine](#811-mehrere-vereine). Vereins-Admins sehen das Feld nicht – ihre Kategorien gehören immer ihrem Verein. |

> **Wichtig – Arbeitsplatz nicht vergessen:** Bons werden **pro Arbeitsplatz** erstellt. Eine Kategorie **ohne Arbeitsplatz** erzeugt keinen Bon und erscheint nicht am Küchenmonitor – auch wenn ein Drucker ausgewählt ist. Hat sie einen Arbeitsplatz, aber keinen Drucker, wird die Bestellung nur am Küchenmonitor angezeigt.

Mit **Filter nach Gruppe** blendest du nur die Kategorien einer Gruppe ein. Die Reihenfolge änderst du über den Griff **⠿**. Löschen (ohne Sicherheitsabfrage) ist nur möglich, wenn der Kategorie keine Produkte zugeordnet sind.

### 4.3 Produkte

<!-- seite: admin.products -->

Vereins-Admins sehen hier nur die Produkte ihres Vereins und können nur Kategorien ihres Vereins wählen. So kann jeder Verein seine Speisekarte schon vor der Veranstaltung vorbereiten – an der Kasse erscheint sie erst, wenn der Verein **aktiv** ist (siehe [Mehrere Vereine](#811-mehrere-vereine)).

![Produkte](screenshots/07-produkte.png)

**So legst du ein Produkt an:**

1. **Name** eingeben.
2. **Kategorie** wählen (angezeigt als „Gruppe → Kategorie“).
3. **Preis (€)** eingeben (Bruttopreis, z. B. `4.60`).
   Den **Steuersatz** lässt du meist auf **Wie Kategorie**. Nur wenn dieses Produkt einen anderen Satz hat als seine Kategorie, wählst du hier einen eigenen (siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer)).
4. **Druckmodus** wählen:
   - **Sammelbon** – alle Stück eines Produkts auf einem Bon (Standard).
   - **Einzelbons** – ein eigener Bon pro Stück (z. B. für Grillhendl, wenn jede Portion einzeln ausgegeben wird).
   - **Nicht drucken** – es wird kein Bon erzeugt (z. B. Kaffee, den der Kellner selbst macht).
5. **Bestand** eingeben: `-1` = **unbegrenzt** (Standard), sonst die verfügbare Stückzahl. Sie wird bei jeder Bestellung heruntergezählt, bei `0` ist das Produkt ausverkauft.
6. **Aktiv** angehakt lassen, damit das Produkt in der Kasse erscheint.
7. Optional **Pfand** wählen (siehe unten).
8. **Produkt speichern** klicken.

**Pfand (z. B. Becherpfand):**

1. Ein eigenes Produkt für das Pfand anlegen, z. B. „Becherpfand“ mit Preis `2.00`, und **Pfandartikel** anhaken. Pfandartikel erscheinen nicht im Kassenraster, werden nie gedruckt und haben keinen Bestand.
2. Bei jedem Getränk mit Becher unter **Pfand** diesen Pfandartikel wählen.

Dann bucht die Kasse zu jedem Getränk automatisch eine Pfandzeile mit derselben Menge dazu, auch bei Self Ordering. Zurückgegebene Becher nimmt der Kellner mit **Pfandrückgabe** an (siehe [Kellner-Kasse](#62-kellner-kasse)). Pfand ist **kein Umsatz**: Tagesübersicht und Abschluss weisen es getrennt aus, und in der Vereins-Verrechnung bleibt es beim kassierenden Verein.

**Liste:** Pfandartikel tragen das Kennzeichen **Pfandartikel**, Produkte mit Pfand zeigen darunter „+ Becherpfand“.

**Liste:** Pro Produkt stehen Gruppe, Kategorie, der (von der Kategorie geerbte) Drucker und Arbeitsplatz, Preis mit Steuersatz (**eigen** = eigener Satz statt dem der Kategorie), Druckmodus, Bestand und Status. Oben filterst du nach Kategorie oder suchst nach dem Namen. Mit dem Griff **⠿** änderst du die Reihenfolge in der Kasse – das wirkt auf die gerade angezeigte (gefilterte) Liste.

- **Aktiv/Inaktiv:** Ein Klick auf den Status-Button schaltet um. Inaktive Produkte verschwinden aus Kasse und Self-Order-Seite, bleiben aber in allen Auswertungen erhalten.
- **Von Küche gesperrt:** Dieses Kennzeichen erscheint, wenn die Küche den Artikel am Küchenmonitor gesperrt hat (siehe [Artikel sperren](#67-artikel-sperren-und-bestand-andern)).
- Anlegen, Ändern, Löschen und Umschalten werden mit alten und neuen Werten im [Protokoll](#87-protokoll) festgehalten.

> **Bestand und Reservierung:** Sobald ein Produkt in einem Warenkorb liegt (Kellner, Stationärkasse oder Gast), wird es reserviert. Abgebucht wird erst beim Bonieren bzw. nach erfolgreicher Online-Zahlung. Nicht abgeschlossene Reservierungen verfallen nach 15 Minuten, während einer Self-Order-Zahlung nach 60 Minuten.

> **Hinweis:** **Löschen** hat keine Sicherheitsabfrage. Das Produkt verschwindet aus Speisekarte und Kasse, alte Bestellungen und Berichte zeigen es aber weiterhin. Verkaufst du ein Produkt nur vorübergehend nicht, setze es auf **Inaktiv** – ein gelöschtes lässt sich nicht zurückholen.

### 4.4 Preisaktionen

<!-- seite: admin.price-promotions -->

Mit Preisaktionen gelten zu bestimmten Zeiten andere Preise, z. B. eine Happy Hour „Bier 3 € von 17 bis 19 Uhr“. Während eine Aktion läuft, rechnen Kellner-Kasse, Stationärkasse und Self Ordering automatisch mit dem Aktionspreis. Im Kassenraster steht dann der Aktionspreis in Grün neben dem durchgestrichenen Normalpreis, im Warenkorb der Name der Aktion.

![Preisaktionen](screenshots/25-preisaktionen.png)

**Preisaktion anlegen:**

1. **Name** eingeben, z. B. „Happy Hour“.
2. **Wochentage** antippen, an denen die Aktion gilt.
3. **Von (Uhrzeit)** und **Bis (Uhrzeit)** eintragen. Über Mitternacht geht auch (z. B. 22:00–02:00); das Fenster gehört dann zum Wochentag, an dem es beginnt. Gleiche Uhrzeit bei Von und Bis bedeutet ganztägig.
4. Optional **Gültig ab** und **Gültig bis**, z. B. nur für das Festwochenende.
5. Bei **Art** **Fester Aktionspreis** (Preis in €) oder **Nachlass in %** wählen und den Wert eintragen.
6. Unter **Ganze Kategorien** und/oder **Einzelne Produkte** auswählen, wofür die Aktion gilt (Mehrfachauswahl mit Strg bzw. Cmd).
7. **Aktiv** angehakt lassen und **Preisaktion speichern**.

**Liste:** Der Status-Button zeigt **Läuft gerade**, **Geplant**, **Abgelaufen** oder **Inaktiv**; ein Klick schaltet die Aktion ein oder aus. **Bearbeiten** und **Löschen** wie gewohnt. Alle Änderungen stehen im [Protokoll](#87-protokoll).

**Regeln:**

- Gelten mehrere Aktionen für ein Produkt, zählt der **günstigste** Preis. Teurer als der Normalpreis wird ein Produkt nie.
- Maßgeblich ist der Zeitpunkt des **Bonierens** bzw. bei Self Ordering der Bestellung. Liegt ein Artikel noch im Warenkorb, wenn die Aktion endet, wird er zum Normalpreis boniert.
- Pfandartikel sind ausgenommen. Rabatte an der Kasse werden auf den Aktionspreis gerechnet.
- Vereins-Admins sehen und bearbeiten nur Aktionen ihres Vereins und wählen nur dessen Produkte und Kategorien.
- Hat der Gesamt-Admin bei **Speisekarte von** einen Verein gewählt, sieht er alle Aktionen, die Artikel dieses Vereins betreffen. Gilt eine davon auch für andere Vereine, bleiben deren Artikel beim Speichern erhalten; Ausschalten und Löschen wirken für alle.

Tagesübersicht und Tagesabschluss zeigen je Aktion verkaufte Stück, Umsatz und den gewährten **Nachlass** (siehe [7.4](#74-tagesubersicht-und-tagesabschluss)).

> **Hinweis:** Die Aktionen richten sich nach der Uhrzeit des Servers. Die Kachel **Systemzeit** in der [Übersicht](#23-ubersicht-dashboard) zeigt, ob sie stimmt.

### 4.5 Steuersätze und Umsatzsteuer

Jedes Produkt hat einen Umsatzsteuersatz: **20 %**, **13 %**, **10 %** oder **0 %**. Die Preise sind immer Bruttopreise, an ihnen ändert sich nichts.

**Wo der Satz herkommt:**

1. Jede [Kategorie](#42-kategorien) hat einen **Steuersatz** (z. B. Getränke 20 %, Speisen 10 %).
2. Ein [Produkt](#43-produkte) übernimmt ihn (**Wie Kategorie**) oder bekommt einen eigenen Satz, wenn es in seiner Kategorie eine Ausnahme ist.
3. Pfandartikel haben ihren eigenen Satz wie jedes andere Produkt. Trinkgeld hat keine Umsatzsteuer.

Jede Bestellposition merkt sich ihren Satz beim Bonieren. Ändert man den Satz später, bleiben alte Belege und Berichte unverändert.

> ⚠️ **Achtung:** Kategorien, die vor diesem Update angelegt wurden, haben noch **keinen** Satz und zählen so lange als 20 %. Die [Übersicht](#23-ubersicht-dashboard) zeigt dann unter **Betrieb** den Hinweis **Steuersätze fehlen**. Gehe die Kategorien durch und wähle bei jeder den richtigen Satz; welcher Satz gilt, sagt dir im Zweifel dein Steuerberater.

**Umsatzsteuer ausweisen:** Ob Belege und Berichte die Umsatzsteuer zeigen, stellst du je Verein unter [Vereine](#811-mehrere-vereine) ein (Standard: aus). Viele gemeinnützige Vereine führen keine Umsatzsteuer ab – dann bleibt der Schalter aus und die Belege sehen aus wie bisher. Ist er an:

- Auf dem **Zahlungsbeleg** stehen oben **Anschrift** und **UID-Nummer** des Vereins, hinter jeder Position der Buchstabe des Steuersatzes (**A** = 20 %, **B** = 10 %, **C** = 13 %, **D** = 0 %) und unten eine Aufstellung mit **Netto**, **USt** und **Brutto** je Satz.
- [Tagesübersicht](#74-tagesubersicht-und-tagesabschluss), [Tagesabschluss](#75-tagesabschlusse) und [Veranstaltung](#78-veranstaltungen) zeigen den Abschnitt **Umsatz je Steuersatz**, bei mehreren Vereinen je Verein.

> **Hinweis:** Gezählt werden bezahlte, nicht stornierte Positionen samt Pfand, ohne Trinkgeld. Netto und USt werden je Satz aus der Summe der Bruttopreise berechnet. Ob Helfer-Verpflegung, „Auf Haus“ oder eingelöste Bons umsatzsteuerlich anders zu behandeln sind, klärst du mit dem Steuerberater.

> **Hinweis:** Die Steuersätze bestimmen auch, in welchem Betragsfeld ein Umsatz im signierten RKSV-Beleg steht (siehe [RKSV](#812-rksv-registrierkasse)).

---

## 5. Tische und QR-Codes

<!-- seite: admin.tables -->

Die Tischverwaltung enthält die Tische für die Kellner-Kasse und die **stationären Kassen**.

![Tischverwaltung](screenshots/03-tische.png)

### 5.1 Tisch anlegen

| Feld | Pflicht | Bedeutung |
|---|---|---|
| Tischnummer | ja | Freitext, max. 20 Zeichen (z. B. `12`, `T3`, `Bar`) |
| Bezeichnung | nein | z. B. „Terrasse“ |
| Stationäre Kasse | nein | Der Tisch dient als fest installierte Kasse (z. B. Schankverkauf) |

Klicke auf **Tisch anlegen**. Neue Tische sind sofort in der Kasse wählbar, Self Ordering ist für sie automatisch aktiviert. Ist Self Ordering in den Einstellungen eingeschaltet, wird auch gleich der QR-Code erzeugt. Nachträglich umbenennen lässt sich ein Tisch nicht – im Zweifel löschen und neu anlegen.

### 5.2 Spalten und Schalter in der Liste

- **Status** – „Belegt“, solange der Tisch eine offene Rechnung hat, sonst „Frei“ (nur Anzeige). Bezahlte Self-Order-Bestellungen belegen den Tisch nicht.
- **Self Ordering** – Schalter **Self Order aktiv / aus** für diesen Tisch, darunter „QR vorhanden“ bzw. „QR fehlt“. Ab zwei Vereinen wählst du darunter bei **Kassiert online**, über welches SumUp-Konto die Gäste an diesem Tisch zahlen; **Standard** übernimmt den Verein aus den [Einstellungen](#95-self-ordering).
- **Stationäre Kasse** – Schalter **Stationär aktiv / aus**. Wenn aktiv, öffnet **Kasse öffnen** die stationäre Kasse dieses Tisches in einem neuen Tab.
- **Abholnummer** – Schalter **Abholnummer an / aus**. Wenn an, bekommt jedes Bonieren an diesem Tisch bzw. dieser Kasse eine fortlaufende Abholnummer (siehe [Abholnummern](#611-abholnummern)).
- **Drucker (Bons & Belege)** – nur bei stationären Kassen: Hier kommen die Bestellbons **und** die Zahlungsbelege dieser Kasse heraus. **Standard** verwendet den Standard-Drucker aus den [Einstellungen](#91-drucker).
- **Aktion** – **Löschen** (mit Rückfrage „Tisch wirklich löschen?“) und **QR erzeugen / QR anzeigen**.

> ⚠️ **Achtung: Beim Löschen eines Tisches werden alle Bestellungen dieses Tisches mitgelöscht** – samt Positionen und Zahlungen. Lösche Tische daher nur vor dem Betrieb oder im Zuge eines System-Resets.

### 5.3 QR-Codes für Self Ordering

Mit **QR erzeugen** bzw. **QR anzeigen** öffnet sich das QR-Fenster des Tisches:

![QR-Code eines Tisches](screenshots/04-tische-qr-code.png)

| Schaltfläche | Funktion |
|---|---|
| **Link testen** | Öffnet die Gäste-Bestellseite des Tisches in einem neuen Tab |
| **PDF-Tischkarte herunterladen** | Tischaufsteller im Format A6 mit Überschrift, Tischnummer und QR-Code |
| **QR als PNG herunterladen** | Dieselbe Karte als Bilddatei (300 dpi), z. B. für eigene Layouts |
| **QR-Code neu erzeugen** | Erzeugt nach Rückfrage einen neuen Code. **Der alte Code funktioniert danach nicht mehr** – die Tischkarte muss neu gedruckt werden. |

Ein QR-Code bleibt dauerhaft gültig, solange er nicht neu erzeugt wird. Über **Alle QR-Tischkarten als PDF** (oberhalb der Tabelle) lädst du die Karten aller Tische mit aktivem Self Ordering und vorhandenem QR-Code in einer Datei herunter.

Überschrift und Untertitel der Karten legst du in den [Einstellungen](#95-self-ordering) fest. Damit Gäste bestellen können, muss Self Ordering **sowohl in den Einstellungen als auch beim Tisch** aktiviert sein.

---

## 6. Kasse und Küche im Betrieb

### 6.1 Gerätefreigabe und Zugang

Kasse und Küchenmonitor öffnen nur:

- angemeldete Benutzer (Admin oder Mitarbeiter),
- die WolfCash-App auf einem freigegebenen Gerät,
- Browser, die unter [Geräte](#84-gerate-und-wolfcash-app) **freigegeben** sind.

Jedes andere Gerät sieht die Seite **„Gerät wartet auf Freigabe“** mit einem vierstelligen **Geräte-Code**. Es meldet sich dabei selbst unter Geräte an. Gib es dort frei (der Code steht neben dem Namen) – die Seite lädt danach von selbst weiter. Ein gesperrtes Gerät sieht „Zugriff gesperrt“; wird es mitten in der Arbeit gesperrt, wird es beim nächsten Klick abgewiesen.

In der Kopfzeile von Kasse und Küchenmonitor stehen das Kennzeichen **Lokal** (Verbindung über das lokale Netz), der Tag/Nacht-Schalter und **Verlassen** (zurück ins Backoffice). In der App findest du im Menü **⋮** den Punkt **Kassensystem wechseln**. Bei Netzproblemen oder wenn der Server nicht erreichbar ist, blendet die Seite einen Hinweis ein.

### 6.2 Kellner-Kasse

<!-- seite: pos.index -->

**Tisch wählen:** Unter **Tischauswahl** wechselst du zwischen **Nummer** (Ziffernblock, **OK**) und **Liste** (Tischkacheln: grün „Frei“, rot mit offenem Betrag). Stationäre Kassen erscheinen hier nicht.

**Bestellen:**

1. Über die Gruppen-Reiter und Kategorie-Chips die Produkte einblenden.
2. Produkte antippen – sie landen im **Warenkorb**. Mit −/+ änderst du die Menge – oder du tippst auf die Zahl und gibst die Menge direkt ein (0 entfernt die Position; ist weniger Bestand da, wird auf den Rest gekürzt). Im Feld **Notiz** hältst du Wünsche fest (z. B. „ohne Zwiebeln“). Gilt ein Wunsch nur für einen Teil der Menge (z. B. 1 von 12 Schnitzel „ohne Ketchup“), tippst du auf **Aufteilen**: 1 Stück wird als eigene Zeile mit eigener Notiz abgetrennt, die Menge dieser Zeile kannst du anpassen. Weitere Stück des Produkts landen in der Zeile ohne Notiz, und die Küche bekommt jede Zeile getrennt mit ihrer Notiz.
3. **Bonieren** schickt die Bestellung an Küche und Drucker.
4. **Abrechnen** öffnet die [Abrechnung](#65-abrechnen).

**Pfand:** Hat ein Getränk Pfand, erscheint im Warenkorb automatisch eine Pfandzeile, die immer der Menge der Getränke folgt. Bringt ein Gast Becher zurück, tippst du auf **↩ Pfandrückgabe**, wählst bei mehreren Pfandartikeln den richtigen und gibst die **Anzahl zurückgegeben** ein. **In den Warenkorb** legt eine Minuszeile (z. B. „Becherpfand Rückgabe“) an. Sie wird mit der neuen Bestellung verrechnet. Gibt der Gast nur Becher zurück, wird der Betrag beim Abrechnen bar ausbezahlt. Die Rückgabe gibt es auch an der Stationärkasse.

Produkte zeigen **Ausverkauft**, **Gesperrt** (von der Küche) oder bei weniger als 20 Stück den Restbestand. Die Anzeige aktualisiert sich laufend. Unter **Bereits boniert** stehen die schon bestellten Positionen dieses Tisches. Am Handy öffnest du den Warenkorb über die Leiste „N Artikel im Warenkorb“.

> **Hinweis:** Ist der heutige Tag bereits [abgeschlossen](#74-tagesubersicht-und-tagesabschluss), sind Bonieren, Bezahlen und Stornieren bis Mitternacht gesperrt.

### 6.3 Stornieren an der Kasse

Bei jeder bonierten Position am geöffneten Tisch gibt es **Stornieren**:

1. Stornomenge mit −/+ wählen.
2. Grund antippen (**Falsch boniert**, **Kunde storniert**, **Nicht verfügbar**, **Qualitätsproblem**) oder einen eigenen Grund eingeben.
3. **Stornieren** bestätigen.

Der Bestand wird zurückgebucht. Wird alles storniert, ist der Tisch wieder frei. Nachträgliche Stornos (auch bereits bezahlter Positionen) machst du im Backoffice in der [Bestellung im Detail](#72-bestellung-im-detail).

> **Hinweis:** Hat der Verein eine [RKSV-Kasse](#812-rksv-registrierkasse) in Betrieb, ändert das Storno einer bezahlten Position den ursprünglichen Beleg nicht. Stattdessen wird ein eigener, signierter **Stornobeleg** mit negativem Betrag erstellt und am Belegdrucker gedruckt.

### 6.4 Stationärkasse

Die stationäre Kasse öffnest du unter **Tische → Kasse öffnen** (oder am Kassenbildschirm direkt). Sie hat keine Tischauswahl, nur das Produktraster.

- **Bonieren · Bon drucken** druckt einen Bestellbon auf dem Drucker dieser Kasse (statt auf den Druckern der Arbeitsplätze).
- **Bons einzeln drucken (1 Bon pro Stück)** gilt nur für den aktuellen Vorgang – praktisch für den Verkauf von Getränke- oder Essensbons.
- Ist für die Kasse die **Abholnummer** eingeschaltet, zeigt sie nach dem Bonieren die Nummer groß an (mit **OK** schließen); sie steht auch auf Bestellbon und Beleg (siehe [6.11](#611-abholnummern)).
- **Abrechnen** wie bei der Kellner-Kasse. Die Zahlungsart **Bon** gibt es hier nicht, weil an der Stationärkasse Bons verkauft und nicht eingelöst werden.

### 6.5 Abrechnen

Oben stehen **Gesamt**, **Bezahlt**, **Offen** und **Auswahl**.

- **Teilzahlung:** Unter **Offene Positionen** einzelne Positionen antippen – sie wandern nach **Zu bezahlen**. Die Buttons **Auswahl · …** kassieren nur diese, **Rest · …** den ganzen offenen Betrag.
- **Rechnungsempfänger (optional):** Name/Firma, Adresse und UID-Nummer werden auf den Beleg gedruckt.
- **Zahlungen:** bisherige Zahlungen des Tisches, je mit **🖨 Beleg**.

| Zahlungsart | Button | Voraussetzung |
|---|---|---|
| **Bar** | Auswahl · Bar / Rest · Bar | immer verfügbar |
| **Karte** | Auswahl · Karte / Rest · Karte | Kartenzahlung eingeschaltet, SumUp-Terminal gekoppelt |
| **Tap to Pay** | Auswahl · Tap to Pay / Rest · Tap to Pay (ganz oben) | WolfCash-App am iPhone oder am Android-Handy (ab Android 11, mit NFC), SumUp verbunden; am iPhone einmalig von einem Admin aktiviert |
| **Bon** | Auswahl · Bon / Rest · Bon | „Bon / Gutschein“ eingeschaltet, nicht an der Stationärkasse |
| **Helfer** | Helfer → Auswahl · Helfer / Rest · Helfer | mindestens ein aktiver [Helfer](#610-helfer-und-helferkarten) und die [Funktion](#99-funktionen) **Helfer** eingeschaltet |

**Pfand-Auszahlung:** Ist nur noch Pfand zurückzugeben, steht oben **Auszahlung** statt **Offen**. Ausbezahlt wird nur **bar** (**Rest · Bar**). Karte, Tap to Pay, Bon und Helfer melden „Pfand-Auszahlung nur bar möglich“.

**Rabatt auf Auswahl:** Positionen auswählen, **Rabatt auf Auswahl** tippen, Prozent wählen (**10 %**, **20 %**, **50 %**, **100 %** oder frei) und eine **Begründung** eingeben (Pflicht, z. B. „Reklamation“). **Rabatt geben** senkt den Preis der ausgewählten Stück. Bei einer Teilmenge wird die Position aufgeteilt. **100 %** ist ein Freigetränk: Die Position ist damit erledigt und muss nicht mehr bezahlt werden. Auf Pfand gibt es keinen Rabatt. Jeder Rabatt steht mit Begründung im Tagesabschluss und im [Protokoll](#87-protokoll). Ein Admin kann Rabatte unter [Einstellungen → Zahlungsarten](#94-zahlungsarten) abschalten.

**Trinkgeld bei Kartenzahlung:** Neben den Karten-Buttons steht **Trinkgeld**. Im Fenster schlägt **Aufrunden auf** die nächsten runden Beträge vor (z. B. 14,00 €, 15,00 €, 20,00 €), oder du trägst den Trinkgeld-Betrag selbst ein und tippst **Übernehmen**. **Kein Trinkgeld** entfernt es wieder. Das Terminal bzw. Tap to Pay bucht dann Betrag und Trinkgeld zusammen ab, der Beleg zeigt beides getrennt. Ist in den [Einstellungen](#94-zahlungsarten) **Trinkgeld am Terminal abfragen** eingeschaltet und in der Kasse kein Trinkgeld eingegeben, wählt der Gast am SumUp-Terminal selbst einen Prozentsatz.

Trinkgeld ist **kein Umsatz**. Es gehört dem Kellner, der kassiert hat: Tagesübersicht und Abschluss weisen es je Kellner aus, und der [Kassensturz](#77-kassensturz) zeigt, wie viel Kartentrinkgeld bar auszuzahlen ist. Bei Barzahlung behält der Kellner das Trinkgeld wie bisher direkt.

**Helfer:** **Helfer** öffnet ein Fenster. Dort die Helferkarte oder den vorhandenen QR-Code (z. B. Backstage-Karte) scannen – mit einem Hand-Scanner direkt ins Feld **Code scannen oder Name suchen** oder über **Mit Kamera scannen** – oder den Namen eintippen. Angezeigt wird, wie viel vom Kontingent heute noch übrig ist. **Auswahl · Helfer** bzw. **Rest · Helfer** bucht die Positionen auf den Helfer. Reicht das Kontingent nicht, erscheint z. B. „Kontingent reicht nicht: … hat heute nur noch 1,00 € Guthaben.“ Pfand kann nicht auf Helfer gebucht werden.

> **Hinweis:** Die Kamera funktioniert nur, wenn WolfCash über HTTPS aufgerufen wird. Sonst bleiben Hand-Scanner oder Eintippen.

> **Hinweis:** Meldet die App, dass Tap to Pay gerade nicht geht, steht unter den Buttons **Tap to Pay nicht verfügbar:** mit dem Grund (z. B. SumUp-Anmeldung fehlgeschlagen). **Erneut prüfen** fragt die App noch einmal. Die Tap-to-Pay-Buttons bleiben dabei sichtbar und zeigen beim Antippen den Grund. Ist Tap to Pay am iPhone noch nicht aktiviert, startet der Button die Aktivierung: ein Admin bestätigt mit E-Mail und Passwort, dann folgen Apples Nutzungsbedingungen und eine kurze Anleitung (siehe SUMUP-EINRICHTUNG.md). Am Android-Handy ist keine Aktivierung nötig. Im Kassenmenü ⋮ → **Tap to Pay** stehen Status und Anleitung, am iPhone auch die Aktivierung; am Android-Handy erscheint der Punkt nur, wenn das Gerät Tap to Pay unterstützt.

**Kartenzahlung:** Während die Zahlung läuft, liegt ein Fenster **Kartenzahlung läuft** mit dem Betrag über der Abrechnung. Ist sie durch, erscheint kurz **Kartenzahlung erfolgreich**; wird sie abgebrochen oder abgelehnt, erscheint ein großes rotes X **Zahlung abgebrochen**; bei anderen Problemen **Zahlung nicht abgeschlossen**. Beide bleiben mit dem Grund stehen, bis **OK** getippt wird. WolfCash schickt den Betrag an das Terminal dieses Geräts (oder an das einzige vorhandene) und zeigt „Bitte am Terminal … bezahlen“. Bei Tap to Pay hält der Gast Karte oder Handy an das Kassengerät. **Abbrechen** stoppt den Vorgang. Wird abgebrochen oder abgelehnt, erscheint „Es wurde nichts abgebucht.“ Wurde abgebucht, aber die Buchung schlägt fehl, erstattet WolfCash automatisch oder meldet die Zahlung in der Übersicht unter „Kartenzahlung prüfen“.

**Bon/Gutschein:** Nach der Rückfrage den Papierbon einbehalten. Eingelöste Bons zählen nicht noch einmal zum Umsatz.

Nach vollständiger Zahlung erscheint **Zahlung erfolgreich** mit **Zahlungsbeleg drucken** und **Zurück zur Kasse**.

> **Hinweis:** **Zahlungsbeleg drucken** funktioniert nur, wenn in den Einstellungen **Manueller Belegdruck** eingeschaltet und ein Belegdrucker gewählt ist. Sonst erscheint „Zahlung gebucht, aber der Beleg wurde nicht gedruckt …“.

### 6.6 Küchenmonitor

<!-- seite: production.index -->

Der Küchenmonitor (`/production`) zeigt die Bons zum Abarbeiten. Oben filterst du nach **Arbeitsplatz** (oder **Alle**). Ein grüner Punkt zeigt die Live-Verbindung; ohne sie aktualisiert der Monitor alle 15 Sekunden.

- **Position antippen** = fertig, erneut antippen = zurücksetzen. Bei Einzelbons wird jedes Stück einzeln abgehakt.
- **Gesamten Bon fertigstellen** markiert nach Rückfrage alle Positionen, **Bon abschließen** entfernt einen fertigen Bon.
- Stornierte Mengen erscheinen als „STORNO …“.
- Bons mit Abholnummer zeigen oben **ABHOLNUMMER** und die Nummer. Sobald es Tische mit Abholnummer gibt, führt **Ausgabe** zur [Ausgabe](#611-abholnummern).

> **Wichtig – was erscheint am Monitor?** Nur Bons, die **nicht sofort gedruckt** werden: Der Drucker der Kategorie druckt „Erst wenn der gesamte Bon fertig ist“ oder „Sobald eine Position fertig ist“, oder es gibt keinen (aktiven) Drucker. Mit dem Fertigmelden wird dann gedruckt.

**Druckprobleme:** Konnte ein Bon nicht gedruckt werden oder ist ein Cloud-Drucker offline, erscheint eine rote Leiste mit **Anzeigen** und ein Ton. Je Bon wählst du **Erneut drucken** oder **Am Monitor abarbeiten** (der Bon wird dann nicht mehr gedruckt, sondern hier angezeigt). **Später** schließt den Hinweis.

Alle Aktionen am Monitor stehen im [Protokoll](#87-protokoll). Wie ein eigener Küchenmonitor-Bildschirm eingerichtet wird, steht unter [Geräte](#84-gerate-und-wolfcash-app).

### 6.7 Artikel sperren und Bestand ändern

<!-- seite: production.articles -->

Über **Artikel** im Küchenmonitor (das Badge zeigt die Zahl gesperrter Artikel) steuert die Küche selbst, was verkauft werden kann:

- **Sperren** / **Freigeben** – gesperrte Artikel sind sofort an allen Kassen als „Gesperrt“ markiert und nicht bestellbar.
- **Bestand** mit −/+ oder direkt eingeben; **∞** bzw. leeres Feld = unbegrenzt.
- Status je Artikel: „Gesperrt seit …“, „Unbegrenzt“, „Ausverkauft“ oder „Noch N frei“.

Sperren werden beim **Tagesabschluss** automatisch aufgehoben. Jede Änderung steht im Protokoll.

### 6.8 Nachrichten an Kassen und Küche

<!-- seite: admin.messages -->

Unter **Bestellungen → Nachrichten** schicken Admins und Mitarbeiter kurze Nachrichten an die Geräte, z. B. „Tisch 12 wartet auf die Rechnung“.

1. **Nachricht** eingeben (max. 500 Zeichen).
2. **Empfänger** wählen: **Alle**, einen **Bereich** („Service (Kassen und App)“ oder „Küche/Bar (Arbeitsplatz-Monitore)“) oder **Einzelne Geräte**.
3. **Senden**.

Die Nachricht erscheint sofort als Popup in der geöffneten Kasse bzw. am Küchenmonitor (mit Vibration) und muss dort mit **Gelesen** bestätigt werden. Geräte ohne offene Kasse sehen sie beim nächsten Öffnen – bis 12 Stunden nach dem Senden. Unter **Gesendet** siehst du die letzten 30 Nachrichten und welche Geräte sie gelesen haben. Benutzer mit Verein sehen nur Nachrichten aus dem eigenen Verein und können keine senden, solange er pausiert ist.

### 6.9 Self Ordering für Gäste

Gäste scannen den QR-Code auf der Tischkarte und bestellen auf ihrem Handy:

1. Produkte über die Reiter auswählen, bei Bedarf eine Notiz je Position.
2. Unter **Deine Bestellung** prüfen und zur Bezahlung wechseln.
3. Auf der SumUp-Zahlungsseite online bezahlen.
4. Die Statusseite zeigt „Zahlung wird geprüft“, dann **Bestellung übermittelt**. Mit **Weitere Bestellung aufgeben** geht es zurück zur Karte.

Ist am Tisch die **Abholnummer** eingeschaltet, zeigt die Statusseite **Deine Abholnummer** und aktualisiert sich von selbst: „In Arbeit“, dann grün „Abholbereit – bitte an der Ausgabe abholen“.

Erst nach bestätigter Zahlung entstehen Bestellung, Bons und Zahlung. Die Bestellung erscheint als bezahlte **Self Order** (Zahlungsart Karte) und wird automatisch gedruckt bzw. am Monitor angezeigt. Nicht bezahlte Bestellungen verfallen.

> **Hinweis:** Self Ordering braucht eine SumUp-Verbindung (siehe [Kartenterminals](#85-kartenterminals-und-sumup)) und eine öffentlich per HTTPS erreichbare Adresse.

---

### 6.10 Helfer und Helferkarten

<!-- seite: admin.helpers -->

Unter **Helfer** legst du Helfer mit einem Verpflegungs-Kontingent an. An der Kasse werden sie über die Zahlungsart **Helfer** abgerechnet. Das bewegt kein Geld und zählt nicht in die Vereins-Verrechnung. Tagesübersicht und Abschluss weisen die Helfer-Verpflegung je Helfer getrennt aus. Vereins-Admins sehen und verwalten nur die Helfer ihres Vereins.

![Helfer](screenshots/26-helfer.png)

**So legst du einen Helfer an:**

1. **Name** eingeben, ab zwei Vereinen den **Verein** wählen.
2. **Code:** leer lassen, dann erzeugt WolfCash einen Code für eine eigene Helferkarte. Hat der Helfer schon einen Ausweis mit QR-Code (z. B. eine Backstage-Karte), dessen Code übernehmen: mit **Vorhandenen Code scannen** (Kamera), mit dem Hand-Scanner ins Feld oder durch Eintippen. Jeder Code darf nur einem Helfer gehören.
3. **Kontingent** wählen:
   - **Guthaben in € pro Tag** – z. B. 15 € Verzehrguthaben, gilt für alle Artikel.
   - **Stück je Produktgruppe pro Tag** – z. B. 3 aus „Getränke“ und 1 aus „Essen“; Gruppen ohne Zahl sind nicht erlaubt.
   - **Unbegrenzt** – kein Kontingent, die Buchungen werden nur getrennt ausgewiesen.
4. Optional eine **Notiz** (z. B. „Aufbau“), **Aktiv** angehakt lassen und **Helfer speichern**.

Ein neuer Helfer übernimmt das Kontingent des zuletzt angelegten – praktisch, wenn viele Helfer dasselbe bekommen. Das Kontingent beginnt jeden Geschäftstag neu.

**Liste:** Kontingent, **Heute übrig**, Code und Status (**Aktiv**/**Inaktiv** per Klick umschalten). **Karte** lädt die Helferkarte als PDF, **Alle Helferkarten (PDF)** alle aktiven Helfer zum Ausdrucken und Ausschneiden (Scheckkartenformat mit Name, Kontingent und QR-Code).

> **Hinweis:** Gelöschte Helfer verschwinden aus der Liste, ihre bisherigen Buchungen bleiben in Tagesübersicht und Abschluss erhalten.

### 6.11 Abholnummern

An Ständen ohne Tischservice holen die Gäste ihre Bestellung selbst ab. Dafür bekommt jedes Bonieren eine **Abholnummer**, die auf einem Bildschirm an der Ausgabe erscheint, sobald die Bestellung fertig ist.

**Einschalten:** unter [Tische](#52-spalten-und-schalter-in-der-liste) je Tisch bzw. Stationärkasse **Abholnummer an**. Die Nummern zählen pro Tag ab **1** und gelten für alle Kassen gemeinsam. Jedes Bonieren bekommt eine eigene Nummer, auch wenn am selben Tisch schon bestellt wurde. Reines Pfand (z. B. Becherrückgabe) bekommt keine Nummer.

**Wo die Nummer erscheint:**

- an der Kellner- und Stationärkasse nach dem Bonieren als großes Popup (**OK** schließt es)
- groß oben auf Produktionsbon, Bestellbon der Stationärkasse und Küchenmonitor (**ABHOLNUMMER**), auf dem Zahlungsbeleg als „Abholnummer: …“
- beim Self Ordering auf der Statusseite des Gastes, mit Live-Status

**Wann ist eine Nummer abholbereit?**

- **Automatisch**, sobald die Küche am [Küchenmonitor](#66-kuchenmonitor) alle Bons dieser Nummer fertig gemeldet hat.
- **Von Hand** an der Ausgabe mit **Fertig** – nötig, wenn die Bons sofort gedruckt werden oder nur ein Bestellbon der Stationärkasse entsteht. Dann erscheinen die Bons nicht am Küchenmonitor.

#### Ausgabe (Personal)

<!-- seite: production.pickup -->

Die Ausgabe (`/production/pickup`, im Küchenmonitor über **Ausgabe**) zeigt links **In Arbeit** mit Tisch/Kasse, Uhrzeit und den Positionen, rechts **Abholbereit**. Oben kannst du nach Arbeitsplatz filtern.

- **Fertig** – Nummer ist abholbereit und erscheint grün auf der Abholanzeige.
- **Abgeholt** – der Gast hat abgeholt, die Nummer verschwindet.
- **Zurück in Arbeit** – versehentlich als fertig gemeldet.
- **Zuletzt abgeholt** – eine versehentlich abgehakte Nummer antippen, um sie wieder abholbereit anzuzeigen.

Nicht abgeholte Nummern verschwinden nach der in den [Einstellungen](#98-abholnummern) festgelegten Zeit (Standard 10 Minuten) von selbst. Vollständig stornierte Nummern verschwinden sofort.

#### Abholanzeige (Gäste)

<!-- seite: pickup.display -->

Die Abholanzeige (`/pickup`) ist für einen Bildschirm, den die Gäste sehen: links **In Arbeit**, rechts groß und grün **Abholbereit**. Sie aktualisiert sich live, ohne Verbindung alle 10 Sekunden. Mit `?station=` und der Nummer eines Arbeitsplatzes zeigt sie nur Nummern mit Positionen dieses Arbeitsplatzes (z. B. eigene Anzeige für Bar und Küche).

Als fester Bildschirm wird sie wie ein Küchenmonitor eingerichtet. Beim Installationsskript wählt die Technik als Ansicht **Abholanzeige** (siehe [Geräte](#84-gerate-und-wolfcash-app)). Ein Admin gibt das Gerät unter **Geräte** frei. Alternativ öffnet ein freigegebener Browser die Adresse direkt.

> **Hinweis:** Die Abholanzeige zeigt nur Nummern, keine Namen oder Produkte.

### 6.12 Trainingsmodus

<!-- seite: admin.training -->

Zum Einschulen der Kellner vor dem Fest: Ein Gerät im Trainingsmodus boniert, storniert und kassiert wie gewohnt, aber nichts davon zählt.

**Einschalten:** Unter **Betrieb → Trainingsmodus** (Admins und Mitarbeiter) beim gewünschten Gerät den Schalter umlegen. Benutzer mit Verein sehen nur die Geräte, die gerade für ihren Verein kassieren; ist er pausiert, können sie nichts umstellen. Unter [Geräte](#84-gerate-und-wolfcash-app) trägt das Gerät dann das Kennzeichen **Training**. Wirksam wird der Schalter beim nächsten Tippen an der Kasse.

**Was im Trainingsmodus passiert:**

| Bereich | Verhalten |
|---|---|
| Kasse | oben ein gelber Balken **TRAININGSMODUS**; das Gerät sieht nur seine eigenen Trainingsbestellungen, echte Kassen sehen sie nicht – auch nicht am selben Tisch |
| Bons und Küchenmonitor | werden gedruckt bzw. angezeigt, aber als **Testbon** (statt Produktionsbon) und oben und unten mit „*** TRAINING *** NICHT ZUBEREITEN“ gekennzeichnet |
| Zahlungsbelege | heißen **Testbeleg** (mit RKSV **Trainingsbeleg**) und tragen „*** TRAINING *** KEIN VERKAUF“ |
| Zahlungsarten | Bar, Bon, Helfer, Rabatte und Pfand funktionieren; **Karte** und **Tap to Pay** sind gesperrt, weil echtes Geld fließen würde |
| Bestand und Helfer | Trainingsbuchungen verbrauchen keinen Bestand, kein Helfer-Kontingent und keine Abholnummern |
| Berichte | Übersicht, Bestellungen, Stornos, Tagesübersicht, Tagesabschluss, Kassensturz, Verkaufsstatistik und Veranstaltungen zählen Trainingsdaten nicht mit |
| RKSV | hat der Verein eine [RKSV-Kasse](#812-rksv-registrierkasse), bekommt jede Trainingszahlung einen signierten **Trainingsbeleg**; der Umsatzzähler bleibt unverändert |

**Trainingsdaten löschen:** Beim [Tagesabschluss](#74-tagesubersicht-und-tagesabschluss) werden alle Trainingsbestellungen und -zahlungen automatisch gelöscht. Benutzer ohne Verein können sie vorher mit **Trainingsdaten löschen** entfernen; die Seite zeigt, wie viele Bestellungen und Zahlungen es gibt. RKSV-Trainingsbelege bleiben im DEP erhalten.

> ⚠️ **Achtung:** Nach der Schulung den Trainingsmodus wieder ausschalten. Solange er an ist, zählen die Buchungen dieses Geräts nicht.

## 7. Bestellungen und Auswertungen

Die Seiten in diesem Bereich dienen der Kontrolle. Bestellungen und Zahlungen werden in der Kasse erfasst.

### 7.1 Bestellungen

<!-- seite: admin.orders -->

![Bestellübersicht](screenshots/08-bestellungen.png)

**Filter:** **Zeitraum** (Heute, Gestern, Diese Woche, Dieser Monat, Alle), **Status** (Offen, Boniert, Bezahlt, Storniert) und **Tisch**. **Filter zurücksetzen** stellt alles zurück.

Benutzer mit Verein sehen nur Bestellungen mit Artikeln ihres Vereins, darin nur die eigenen Positionen und Zahlungen; auch die Beträge gelten nur dafür.

**Kennzahlen oben:** Anzahl Bestellungen sowie die Summen *Ursprünglich*, *Storniert* und *Bezahlt*.

> **Hinweis:** Die Summen beziehen sich nur auf die aktuell angezeigte Seite (25 Bestellungen). Für Tagessummen verwende die [Tagesübersicht](#74-tagesubersicht-und-tagesabschluss).

| Begriff | Bedeutung |
|---|---|
| Ursprünglich | Wert aller bonierten Positionen vor Stornos |
| Storniert | Wert der stornierten Positionen |
| Verrechenbar | Ursprünglich minus Storniert – das, was der Gast zahlen muss |
| Bezahlt | Tatsächlich kassierter Betrag |

Je Bestellung steht, mit welchem **Gerät** boniert wurde. Bestellungen von Gästen tragen das Kennzeichen **Self Order**. **Details** öffnet eine Bestellung.

### 7.2 Bestellung im Detail

![Bestelldetails](screenshots/09-bestellung-details.png)

- **Kennzahlen** – Ursprünglich, Storniert, Verrechenbar, Bezahlt, Offen.
- **Positionen** – bonierte, stornierte und verrechenbare Menge, Uhrzeit und Herkunft (Gerät oder Benutzer). Bei Stornos gibt es eine **Stornohistorie** mit Menge, Zeitpunkt, Grund und Mitarbeiter.
- **Zahlungen** – Zahlungsart (Barzahlung, Kartenzahlung, Bon/Gutschein), Gerät bzw. Benutzer, Belegstatus, Zahl der Nachdrucke und **Beleg drucken**.
- **Druckjobs** und **Druckausgaben** – welche Bons und Belege wohin gingen und ob sie gedruckt wurden.

**Beleg nachdrucken:** **Beleg drucken** klicken und die Rückfrage bestätigen. Nachdrucke werden als **Belegkopie** gekennzeichnet. Der Button ist ausgegraut, wenn der manuelle Belegdruck ausgeschaltet ist oder für ältere Zahlungen kein Beleg gespeichert wurde.

**Position nachträglich stornieren:** Bei jeder Position mit offener Menge gibt es **Stornieren**. Stornomenge und Stornogrund eingeben und bestätigen – der Bestand wird zurückgebucht und die Summe neu berechnet. **Stornobon an die Küche drucken** nur anhaken, wenn die Position noch nicht zubereitet wurde.

Ist die Position bereits bezahlt, wird die Zahlung um den stornierten Betrag reduziert. Ein danach gedruckter Beleg zeigt die verbleibenden Positionen, den korrigierten Betrag und das Korrekturdatum. Den Betrag gibst du dem Gast selbst zurück – bei Kartenzahlung über SumUp. Zahlungen eines bereits abgeschlossenen Tages lassen sich nicht mehr stornieren.

### 7.3 Stornos

<!-- seite: admin.cancellations -->

![Stornos](screenshots/10-stornos.png)

Alle stornierten Positionen und Teilmengen. Filter: **Zeitraum**, **Tisch**, **Produkt**, **Mitarbeiter** und **Suche** (Produkt oder Grund). Die Kennzahlen (Stornovorgänge, stornierte Stück, stornierter Wert) gelten für **alle** gefilterten Stornos. Über **Bestellung** springst du zur zugehörigen Bestellung. Benutzer mit Verein sehen nur Stornos ihres Vereins.

### 7.4 Tagesübersicht und Tagesabschluss

<!-- seite: admin.daily-summary -->

![Tagesübersicht eines offenen Tages](screenshots/11-tagesuebersicht.png)

**Tag wählen:** Mit **←** und **→** tageweise blättern, über das Datumsfeld springen, **Heute** kehrt zum aktuellen Tag zurück.

**Kennzahlen:** Verrechenbarer Umsatz, Bezahlt, Noch offen, Storniert, Bar, Karte, Anzahl Zahlungen, Ursprünglicher Wert, **Bons eingelöst – nicht im Umsatz**, Bestellungen gesamt/bezahlt/offen, Vollstornos, Stornovorgänge und stornierte Stück. Darunter stehen die **offenen Bestellungen** und der **Zahlungsverlauf**.

**Festbetrieb:** Gibt es an dem Tag Pfand, Helfer-Buchungen oder Rabatte, zeigt die Seite eigene Abschnitte:

- **Pfand** – **Eingenommen**, **Zurückgegeben** und **Offen**. Pfand zählt nicht zum Umsatz. **Bar** ist aber das echte Bargeld inklusive Pfand und Pfand-Auszahlungen, damit es zur Kassenlade passt.
- **Helfer-Verpflegung** – Summe und Buchungen je Helfer.
- **Rabatte** – jede rabattierte Position mit Prozent, Betrag und Begründung. Der Umsatz enthält bereits den rabattierten Preis.
- **Preisaktionen** – je [Preisaktion](#44-preisaktionen) verkaufte Stück, Umsatz und Nachlass gegenüber dem Normalpreis.
- **Trinkgeld (Karte)** – Kartentrinkgeld je Kellner. Es ist nicht im Umsatz enthalten.

**Umsatz je Steuersatz:** Weist mindestens ein Verein Umsatzsteuer aus, steht über diesen Abschnitten je Satz **Netto**, **USt** und **Brutto** (siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer)).

**Nach Gerät:** Die Tabelle zeigt je Gerät, was boniert und was kassiert wurde („Ohne Gerät“ = z. B. Self Order). Ein Klick auf eine Zeile – oder der Filter **Gerät** – zeigt nur die Werte dieses Geräts: Zahlungen = mit diesem Gerät kassiert, Umsatz und Stornos = mit diesem Gerät boniert. Praktisch für die Abrechnung mit einzelnen Kellnern.

**Je Verein:** Ab zwei Vereinen zeigt die Seite je Verein den **Umsatz** und was er **bar**, mit **Karte**, per **Rechnung** und **Auf Haus** kassiert hat, darunter die **Verrechnung** (z. B. „Feuerwehr zahlt an Musikverein 12,00 €“). Der Filter **Verein** zeigt nur die Werte eines Vereins: Umsatz und Stornos = Positionen dieses Vereins, Zahlungen = vom Verein kassiert, **Bezahlt** = Umsatz des Vereins. Benutzer mit Verein sehen immer nur ihren Verein.

**PDF exportieren** lädt die Tagesübersicht als PDF herunter (mit dem gewählten Filter).

**Tagesabschluss durchführen** (auch Mitarbeiter dürfen das; Benutzer mit Verein nur, wenn an dem Tag allein ihr Verein Umsätze hatte und – beim heutigen Tag – gerade nur er kassiert):

1. Alle **offenen Bestellungen** in der Kasse abkassieren. Solange etwas offen ist, ist der Button gesperrt („Es sind noch N Bestellungen offen.“).
2. Gerätefilter aufheben – abgeschlossen wird immer der ganze Tag.
3. **Tagesabschluss durchführen** klicken und die Rückfrage bestätigen.

Der Abschluss speichert alle Tageswerte **dauerhaft und unveränderlich** und hebt die Artikel-Sperren der Küche auf. Danach zeigt die Seite **✓ Geschäftstag abgeschlossen** mit Nummer, Zeitpunkt und Benutzer sowie den Knöpfen **PDF herunterladen** und **Per E-Mail senden** (siehe [7.5 Tagesabschlüsse](#75-tagesabschlusse)).

![Abgeschlossener Tag](screenshots/12-tagesuebersicht-abgeschlossen.png)

> ⚠️ **Achtung: Heutigen Tag erst nach Betriebsende abschließen!** Danach sind bis Mitternacht **keine weiteren Bestellungen, Zahlungen oder Stornos** möglich – auch nicht über Self Ordering. Ein Abschluss kann nicht rückgängig gemacht werden. Zukünftige Tage lassen sich nicht abschließen.

### 7.5 Tagesabschlüsse

<!-- seite: admin.daily-closings -->

![Tagesabschlüsse](screenshots/13-tagesabschluesse.png)

Liste aller abgeschlossenen Geschäftstage mit Bestellungen, Bezahlt, Bar, Karte, Storniert und dem abschließenden Benutzer. Über **Jahr** filterst du nach Jahr. Die Kennzahlen oben summieren alle angezeigten Abschlüsse. Für die Gesamtabrechnung eines Fests über mehrere Tage gibt es [Veranstaltungen](#78-veranstaltungen).

**Details** öffnet den gespeicherten Abschluss mit allen Bestellungen, Zahlungen und Stornos dieses Tages. Seine Werte werden nie neu berechnet, auch wenn sich später Produktnamen oder Preise ändern.

**Abschluss weitergeben:** In den Details – und direkt nach dem Abschluss in der Tagesübersicht – stehen zwei Knöpfe:

- **PDF herunterladen** – Kennzahlen, verkaufte Produkte, Zahlungen und Stornos des gespeicherten Abschlusses als PDF.
- **Per E-Mail senden** – schickt dieses PDF an die eingetragenen Empfänger (vorbelegt aus [9.6 E-Mail](#96-e-mail), mehrere Adressen durch Komma getrennt). Der Versand steht im Protokoll.

Der Abschluss enthält auch den Umsatz je Steuersatz (bei Vereinen mit Umsatzsteuer), Pfand, Helfer-Verpflegung, Rabatte, Preisaktionen, Kartentrinkgeld und den [Kassensturz](#77-kassensturz) aller Kellner und Kassen des Tages samt Gesamtdifferenz. Noch nicht gezählte Kassen stehen dort als „nicht gezählt“.

Ab zwei Vereinen enthält der Abschluss den Abschnitt **Je Verein** mit der Verrechnung. Links neben den Knöpfen wählst du **Alle Vereine** oder **Nur** *Verein*: Dann enthalten PDF und E-Mail nur die Positionen, Zahlungen und Stornos dieses Vereins samt seiner Verrechnung, und als Empfänger wird die **E-Mail des Kassiers** des Vereins vorgeschlagen. Benutzer mit Verein bekommen immer die Fassung ihres Vereins; auch Liste und Details zeigen ihnen nur dessen Beträge.

> **Hinweis:** An der Kasse mit Bildschirm (Kiosk) landet ein Download auf dem Gerät und ist dort nicht erreichbar – dort den Abschluss **per E-Mail senden**. Dafür muss ein Admin einmal den Mailserver unter **Einstellungen → E-Mail** eintragen; sonst erscheint „E-Mail ist noch nicht eingerichtet“.

![Tagesabschluss im Detail](screenshots/14-tagesabschluss-details.png)

### 7.6 Verkaufsstatistik

<!-- seite: admin.product-reports -->

![Produktauswertung](screenshots/15-verkaufsstatistik.png)

Die Produktauswertung zeigt pro Produkt die bestellte, verkaufte und stornierte Menge, den Durchschnittspreis, den Stornowert und den Umsatz – mit Gesamtzeile und den Kennzahlen Verkaufte Produkte, Verkaufte Stück, Verrechenbarer Umsatz und Storniert.

- **Zeitraum** – Heute, Gestern, Diese Woche, Dieser Monat, Dieses Jahr oder **Benutzerdefiniert** (Von/Bis).
- **Produktgruppe**, **Kategorie** und **Produktsuche** schränken die Liste ein; ab zwei Vereinen auch **Verein** (Verein der Position beim Bonieren).
- Die Spalten **Produkt**, **Verkauft**, **Storniert**, **Stornowert** und **Umsatz** lassen sich per Klick sortieren.
- **PDF exportieren** lädt die aktuelle Auswertung als PDF herunter.

Pfandartikel zählen hier nicht als verkaufte Produkte.

### 7.7 Kassensturz

<!-- seite: admin.cash-counts -->

Der Kassensturz gleicht das Bargeld jedes Kellners (Gerät) bzw. jeder Kasse mit dem System ab. Auch Mitarbeiter dürfen ihn durchführen; Benutzer mit Verein sehen nur Geräte, mit denen ausschließlich für ihren Verein bar kassiert wurde. Hat ein Gerät für mehrere Vereine kassiert, zählt es ein Benutzer ohne Verein.

![Zählfenster beim Kassensturz](screenshots/27-kassensturz.png)

**Tag wählen** wie in der Tagesübersicht. Die Liste zeigt alle freigegebenen Geräte und alle, die an dem Tag bar kassiert haben (eine Kasse ohne Gerät erscheint als „Name (ohne Gerät)“):

- **Wechselgeld** – zu Beginn ausgegebenes Wechselgeld.
- **Bar laut System** – Barzahlungen seit der letzten Zählung, inklusive Pfand und abzüglich Pfand-Auszahlungen.
- **Abgeschöpft** – Bargeld, das der Kellner seit der letzten Zählung schon abgegeben hat.
- **Soll** – Wechselgeld + Bar laut System − Abgeschöpft.
- **Kartentrinkgeld … auszahlen** – steht unter dem Namen, wenn der Kellner an dem Tag Trinkgeld per Karte bekommen hat. Das Geld liegt bei SumUp, nicht in der Kassenlade: Zuerst zählen, dann dem Kellner den Betrag bar aus der Kasse auszahlen.

**Ablauf:**

1. Vor Betriebsbeginn bei jedem Kellner **Wechselgeld ausgeben** und den Betrag eintragen.
2. Zwischendurch bei Bedarf **Abschöpfen** (siehe unten).
3. Bei der Abgabe **Zählen**: je Schein und Münze die **Anzahl** eingeben. Das Fenster zeigt laufend **Soll**, **Ist** und **Differenz**. Optional eine **Notiz**, dann **Abschließen**.
4. **Protokoll (PDF)** lädt das Zählprotokoll mit Stückelung, Abschöpfungen, Abgleich und Unterschriftsfeldern für Kellner und Kassier.

Nach dem Zählen beginnt für das Gerät ein neuer Zeitraum. So ist z. B. ein Schichtwechsel möglich: Der nächste Kellner bekommt neues Wechselgeld, und frühere Barzahlungen zählen nicht mehr mit. Jede Zählung, Abschöpfung und Wechselgeld-Ausgabe steht im [Protokoll](#87-protokoll). Nach dem Tagesabschluss sind die Zählungen nur noch einsehbar.

**Abschöpfen:** Damit kein Kellner zu viel Bargeld bei sich trägt, gibt er zwischendurch einen Teil beim Kassier ab.

1. Unter **Einstellungen → [Abschöpfen](#910-abschopfen)** den Betrag festlegen, z. B. 1000 €.
2. Erreicht ein Kellner den Betrag, erscheint an seiner Kasse nach der Barzahlung das Popup **Bitte Bargeld abschöpfen** mit dem Bargeld laut System. In der Liste steht bei ihm **Abschöpfen fällig**. Mit **Später erinnern** kann er weiterarbeiten; das Popup kommt frühestens nach 15 Minuten wieder.
3. Der Kassier zählt das übergebene Geld, klickt beim Kellner auf **Abschöpfen**, prüft den **übernommenen Betrag** und speichert. Vorgeschlagen wird alles bis auf das Wechselgeld, abgerundet auf ganze 10 €. Liegt der Rest unter dem festgelegten Betrag, schließt sich das Popup beim Kellner von selbst.

Eine falsche Buchung lässt sich im selben Fenster **Zurücknehmen**, solange der Kellner nicht gezählt ist. Abschöpfen geht auch ohne festgelegten Betrag.

> **Hinweis:** Der Kassensturz gilt je Kalendertag. Läuft das Fest über Mitternacht, zählt das Popup bis 6 Uhr auch das noch nicht gezählte Bargeld vom Vortag mit. Zum Abschöpfen dieses Geldes in der Liste den **Vortag** wählen.

### 7.8 Veranstaltungen

<!-- seite: admin.events -->

Eine Veranstaltung fasst mehrere Tage zusammen, z. B. „Zeltfest“ von Freitag bis Sonntag. Ihre **Auswertung** addiert alle Tagesabschlüsse im Zeitraum zu einer Gesamtabrechnung.

![Liste der Veranstaltungen](screenshots/28-veranstaltungen.png)

**Veranstaltung anlegen** (nur Admins ohne Vereinszuordnung): **Name**, **Erster Tag**, **Letzter Tag** und optional eine **Notiz** eintragen, dann **Veranstaltung speichern**. Die Liste zeigt je Veranstaltung den Zeitraum und wie viele Tage schon abgeschlossen sind (z. B. „2 von 3 Tagen“). **Bearbeiten** und **Löschen** ändern nur die Veranstaltung; die Tagesabschlüsse bleiben erhalten.

**Auswertung** öffnet die Gesamtabrechnung:

![Auswertung einer Veranstaltung](screenshots/29-veranstaltung-details.png)

- **Kennzahlen** über alle Tage: Verrechenbarer Umsatz, Bezahlt, Bar, Karte, Storniert, Bons, Helfer-Verpflegung und Kassensturz-Differenz.
- **Tage** – je Tag **abgeschlossen** (Klick öffnet den Abschluss), **noch nicht abgeschlossen** oder **kein Betrieb**.
- **Je Verein** – Umsatz und Kassiertes je Verein und die **Verrechnung über das ganze Fest**: Zahlungen in beide Richtungen werden gegeneinander aufgerechnet, sodass nur noch eine Überweisung je Vereinspaar bleibt.
- **Umsatz je Steuersatz** (bei Vereinen mit Umsatzsteuer), Pfand, Helfer, Preisaktionen, Kartentrinkgeld, **Rabatte nach Begründung**, **Kassensturz** je Tag und Kellner sowie die **verkauften Produkte**.

**PDF herunterladen** und **Per E-Mail senden** funktionieren wie beim [Tagesabschluss](#75-tagesabschlusse). Mit **Alle Vereine** / **Nur** *Verein* wählst du die Fassung für einen Verein; als Empfänger wird dann die E-Mail des Kassiers vorgeschlagen. Benutzer mit Verein sehen immer nur ihren Verein. Der Versand steht im Protokoll.

> ⚠️ **Achtung:** Gezählt werden nur **abgeschlossene** Tage. Steht ein Tag auf „noch nicht abgeschlossen“, fehlt er in der Auswertung – zuerst den [Tagesabschluss](#74-tagesubersicht-und-tagesabschluss) durchführen.

### 7.9 Kellner-Endauswertung

<!-- seite: admin.waiter-reports -->

Unter **Auswertungen → Kellner-Endauswertung** siehst du je Kellner, was er boniert und kassiert hat, z. B. für die Abrechnung am Festende. Kellner ist das Gerät; eine Kasse ohne Gerät erscheint als „Name (ohne Gerät)“, Online-Bestellungen unter „Ohne Gerät (z. B. Self Order)“. Auch Mitarbeiter dürfen die Seite öffnen; Benutzer mit Verein sehen nur ihren Verein.

![Kellner-Endauswertung mit aufgeklapptem Kellner](screenshots/30-kellner-endauswertung.png)

- **Zeitraum** – **Heute**, **Gestern**, eine angelegte [Veranstaltung](#78-veranstaltungen) oder **Benutzerdefiniert** (Von/Bis, höchstens 31 Tage). Ab zwei Vereinen gibt es zusätzlich **Verein**.
- **Kellner anklicken** klappt die Details auf: alle Zahlungsarten, Pfand, gewährte Rabatte, Wechselgeld, Abgeschöpftes und die bonierten Artikel.

| Spalte | Bedeutung |
|---|---|
| **Boniert** | bonierte Artikel ohne Stornos, Pfand und eingelöste Bons |
| **Storniert** | Wert der Stornos auf Positionen, die der Kellner boniert hat |
| **Kassiert** | Umsatz, den der Kellner abgerechnet hat (alle Zahlungsarten, auch Helfer, Auf Haus und Rechnung), ohne Pfand und eingelöste Bons |
| **Bar**, **Karte** | Zahlungen nach Zahlungsart; Bar enthält auch das Pfand |
| **Trinkgeld (Karte)** | steht dem Kellner zu und ist nicht im Umsatz enthalten |
| **Bar abzuliefern** | Wechselgeld + Bar − bereits [Abgeschöpftes](#77-kassensturz) |
| **Kassensturz** | Differenz aller Zählungen im Zeitraum oder „noch nicht gezählt“, solange Bargeld offen ist |

**Bar abzuliefern** und **Kassensturz** erscheinen nur, wenn der [Kassensturz](#77-kassensturz) eingeschaltet ist.

**Excel exportieren** lädt eine Excel-Datei mit eigenen Blättern für **Kellner** (alle Spalten mit Summe), **Artikel** je Kellner, einzelne **Zahlungen**, **Stornos** und **Kassensturz**.

> **Hinweis:** Boniert und Kassiert können sich unterscheiden: Kassiert ein Kollege den Tisch, zählt der Umsatz bei ihm, das Bonieren aber beim ersten Kellner. Auch Tage ohne Tagesabschluss zählen mit, [Trainingsbuchungen](#612-trainingsmodus) nicht.

### 7.10 Buchhaltungs-Export

<!-- seite: admin.accounting-export -->

Unter **Auswertungen → Buchhaltungs-Export** lädst du die Kassenbuchungen als Datei für den Steuerberater herunter, im Format **BMD NTCS** oder **DATEV**. Die Seite ist für Admins; Vereins-Admins sehen nur ihren Verein. Zuerst unter [Funktionen](#99-funktionen) **Buchhaltungs-Export** einschalten.

![Buchhaltungs-Export](screenshots/31-buchhaltungs-export.png)

**Einmal einrichten:** **Format und Konten** öffnen, mit dem Steuerberater durchgehen und **Speichern**. Bei mehreren Vereinen hat jeder seine eigenen Einstellungen.

| Feld | Bedeutung |
|---|---|
| **Format** | BMD NTCS oder DATEV; beim Wechsel passen sich unveränderte Vorschläge an |
| **Konten** | Kontonummern, auf die gebucht wird. Leere Felder brauchst du erst, wenn es dafür Buchungen gibt – die Seite meldet dann **Konto fehlt**. |
| **Kassendifferenzen** | bucht Fehl- und Mehrbeträge aus dem [Kassensturz](#77-kassensturz); leer = nicht buchen |
| **Steuercodes** | Code der Buchhaltung je Steuersatz |
| **Buchungssymbol** (nur BMD) | meist „KA“ für Kassa |
| **Beraternummer**, **Mandantennummer**, **Sachkontenlänge**, **Wirtschaftsjahr beginnt im** (nur DATEV) | nennt dir der Steuerberater; alle Konten müssen so viele Stellen haben wie die Sachkontenlänge |
| **Erlöskonten sind Automatikkonten** (nur DATEV) | DATEV rechnet die Steuer bei Erlösen selbst heraus. Ohne Haken steht der Steuercode in der Datei. |

> ⚠️ **Achtung:** Die vorgeschlagenen Nummern sind nur üblich, nicht verbindlich. Lass den Steuerberater die erste Datei in einen **Test-Mandanten** einlesen, bevor ihr sie echt verwendet.

**Exportieren:** **Zeitraum** wählen (ein Monat oder **Benutzerdefiniert**, höchstens ein Jahr), die Buchungen in der Tabelle prüfen und **Datei herunterladen** klicken. Bei DATEV muss der Zeitraum in einem Wirtschaftsjahr liegen.

**Was gebucht wird**, je Tag zusammengefasst:

- **Umsatz** je Zahlungsart und Steuersatz. Führt der Verein keine Umsatzsteuer ab (**Umsatzsteuer ausweisen** ist aus, siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer)), geht alles auf **Erlöse ohne Umsatzsteuer**.
- **Pfand** als Saldo aus eingenommen und zurückgezahlt, **Trinkgeld (Karte)** ohne Steuer.
- **Zahlungen auf Rechnung** einzeln mit dem Namen des Empfängers.
- **Mehrere Vereine:** Kassiert ein Verein für einen anderen, läuft der Betrag bei beiden über **Verrechnung mit anderen Vereinen**.

**Nicht gebucht** werden eingelöste Bons (der Umsatz zählt schon beim Bonverkauf), Helfer-Verpflegung und „Auf Haus“. Ihre Beträge stehen unter der Tabelle, damit der Steuerberater sie beurteilen kann.

> **Hinweis:** Es zählen nur Tage mit [Tagesabschluss](#74-tagesubersicht-und-tagesabschluss). Fehlt einer, steht er oben unter „Ohne Tagesabschluss, nicht enthalten“.

> **Hinweis:** Dieselbe Datei nicht zweimal einlesen, sonst ist alles doppelt gebucht. **Letzte Exporte** zeigt, welcher Zeitraum schon heruntergeladen wurde. Die Umsatzsteuer wird je Buchung gerundet und kann vom Tagesabschluss um einzelne Cent abweichen.

---

## 8. Technik

### 8.1 Drucker

<!-- seite: admin.printers -->

![Drucker](screenshots/16-drucker.png)

**Drucker im Netzwerk suchen:**

1. Den **IP-Bereich (CIDR)** prüfen – er ist mit dem Netz des Servers vorbelegt, z. B. `192.168.1.0/24`.
2. **Scan starten** klicken. Ein Fortschrittsbalken zeigt den Stand.
3. Gefundene Bondrucker (Port 9100) erscheinen in der Liste. **Übernehmen** trägt sie ins Formular ein; schon angelegte sind als „Bereits angelegt“ markiert.

**Drucker anlegen oder bearbeiten:**

| Feld | Bedeutung |
|---|---|
| Name | z. B. „Küchendrucker“ |
| Anschluss | **Netzwerk** (der Server sendet an die IP-Adresse), **Star CloudPRNT** oder **Epson Server Direct Print** (der Drucker holt seine Bons selbst ab) |
| IP-Adresse | nur bei Netzwerk |
| Druckzeitpunkt | wann der Bon gedruckt wird (siehe unten) |

**Druckzeitpunkt:**

- **Sofort beim Bonieren** – üblich für Schank und Bar (Standard).
- **Erst wenn der gesamte Bon fertig ist** – gedruckt wird, wenn am Küchenmonitor der ganze Bon fertig ist (z. B. als Ausgabebon).
- **Sobald eine Position fertig ist** – gedruckt wird je Position, sobald sie am Küchenmonitor fertig ist.

**Cloud-Drucker** (CloudPRNT/Server Direct Print) müssen nicht im selben Netz wie der Server sein – ideal, wenn der Server in der Cloud läuft. In der Liste stehen ihre geheime **Abruf-URL** (mit **Kopieren**, im Drucker eintragen), Online/Offline, wartende Bons und wann sie sich zuletzt gemeldet haben.

**Aktionen in der Liste:** **Status** (aktiv/inaktiv), **Bearbeiten**, **🖨 Testdruck** (bei Cloud-Druckern wird die Testseite zum Abholen bereitgelegt) und **Löschen** (ohne Rückfrage; nicht möglich, solange eine Kategorie den Drucker verwendet oder er schon gedruckt hat – dann auf inaktiv stellen).

> **Tipp:** Mache nach dem Anlegen immer einen **Testdruck**. Schlägt er fehl, prüfe IP-Adresse, Netzwerkkabel/WLAN und ob der Drucker eingeschaltet ist.

### 8.2 Arbeitsplätze

<!-- seite: admin.production-stations -->

![Arbeitsplätze](screenshots/17-arbeitsplaetze.png)

Arbeitsplätze (Seitentitel „Produktionsstationen“) sind die Stationen, an denen zubereitet wird, z. B. *Schank*, *Küche*, *Grill*. Namen eingeben und **Speichern** klicken; **Bearbeiten** ändert den Namen.

- Sie werden in den [Kategorien](#42-kategorien) zugeordnet.
- Am [Küchenmonitor](#66-kuchenmonitor) erscheinen sie als Filter.
- Löschen (ohne Rückfrage) ist nur möglich, wenn keine Kategorie den Arbeitsplatz verwendet.

### 8.3 Druckjobs

<!-- seite: admin.print-jobs -->

![Druckjobs](screenshots/18-druckjobs.png)

Benutzer mit Verein sehen nur Belege, die ihr Verein kassiert hat, und Bons, auf denen nur eigene Artikel stehen. Bons mit Artikeln mehrerer Vereine sehen nur Benutzer ohne Verein.

Alle Bon- und Belegdrucke mit Zeit, Tisch, Drucker, Typ (Zahlungsbeleg, Selbstbedienung, Produktion), Inhalt und Status. **Eine Zeile anklicken** zeigt die Bon-Vorschau, alle Ausdrucke (automatisch, manuell, Belegkopie, Stornobon, Produktionsbon) und die Rohdaten.

| Status | Bedeutung |
|---|---|
| Ausstehend | Wartet auf den Druck (bzw. auf „fertig“ am Küchenmonitor) |
| Druckt… | Wird gerade gesendet |
| Gedruckt | Erfolgreich gedruckt |
| Fehler | Druck fehlgeschlagen – die Fehlermeldung steht darunter |
| Kein Drucker | Zahlungsbeleg, bei dem beim Kassieren kein aktiver Belegdrucker eingerichtet war. Der Beleg ist gespeichert und kann bei der Bestellung nachgedruckt werden. |
| Nicht gedruckt | Zahlungsbeleg bei ausgeschaltetem automatischem Belegdruck – gespeichert, wird nur bei Bedarf gedruckt. |

**Aktionen:**

- **Erneut** – stellt einen Job erneut in die Warteschlange (z. B. nachdem Papier nachgelegt wurde). Monitor-Bons warten dabei weiter auf die Fertigmeldung.
- **Gedruckt** – markiert einen Job als erledigt, ohne zu drucken.
- **Fehler** – markiert einen hängenden Job manuell als fehlgeschlagen.

### 8.4 Geräte und WolfCash-App

<!-- seite: admin.devices -->

![Geräteverwaltung](screenshots/19-geraete.png)

Jedes Tablet, Handy oder jeder Browser, der Kasse oder Küchenmonitor öffnet, meldet sich hier an und erscheint mit Status **Wartet**. Neben dem Namen steht der vierstellige **Geräte-Code**, den auch das Gerät selbst anzeigt.

| Aktion | Wirkung |
|---|---|
| **Freigeben** | Gerät darf Kasse und Küchenmonitor benutzen. Die WolfCash-App erhält erst jetzt ihren Zugang. |
| **Sperren** | Gerät wird blockiert (z. B. bei Verlust eines Handys) und bleibt in der Liste; auch neu anmelden kann es sich nicht |
| **Löschen** | Gerät verschwindet aus der Liste und verliert sofort seinen Zugang. Öffnet es die Kasse wieder, meldet es sich als neues Gerät mit Status **Wartet** an |
| **Löschsperre setzen** / **Löschsperre aufheben** | nur Gesamt-Admins: schützt Stammgeräte vor dem Löschen, auch beim [Zurücksetzen des Systems](#10-system-zurucksetzen) |
| **Umbenennen** | Sprechenden Namen vergeben, z. B. „Kellner-Handy 1“ (Enter oder **Speichern**) |
| **Kassiert für** | nur ab zwei Vereinen: für welchen Verein das Gerät Bargeld und Tap to Pay kassiert |

**Löschen oder sperren?** Für Leihgeräte nach dem Fest passt **Löschen**. Bei einem verlorenen Handy ist **Sperren** besser, weil es sich sonst wieder in die Warteliste einträgt. Bisherige Umsätze, Kassenstürze und Auswertungen behalten den Namen eines gelöschten Geräts. War ihm ein Kartenterminal zugeordnet, ordnest du das Terminal unter [Kartenterminals](#85-kartenterminals-und-sumup) neu zu.

**Stammgeräte schützen:** Mit **Löschsperre setzen** bekommt ein Gerät das Kennzeichen **Löschsperre**. Es lässt sich dann von niemandem löschen und bleibt auch beim Zurücksetzen samt Freigabe erhalten. Sperren und umbenennen geht weiterhin.

**Vereins-Admins** sehen den QR-Code, die Geräte ihres Vereins und neue Geräte mit Status **Wartet**. Geben sie ein neues Gerät frei, gehört es automatisch ihrem Verein. Solange ihr Verein pausiert ist, können sie nichts freigeben. **Kassiert für** und die Löschsperre bleiben beim Gesamt-Admin; Mitarbeiter sehen die Seite nicht.

**WolfCash-App einrichten:**

1. Den QR-Code im Abschnitt **WolfCash-App einrichten** mit der Handykamera oder in der App scannen.
2. Die App verbindet sich mit diesem Server und erscheint hier mit Status **Wartet**.
3. **Umbenennen**, dann **Freigeben**.

**Browser einrichten:** Am Gerät die Kasse (`/pos`) öffnen, den angezeigten Geräte-Code hier suchen und freigeben.

**Küchenmonitor einrichten:** Ein eigener Küchenmonitor (All-in-One-Gerät mit Touchscreen) zeigt nach dem Einschalten direkt die Bons seines [Arbeitsplatzes](#82-arbeitsplatze). Die Technik richtet ihn mit dem Installationsskript `deploy/install-kuechenmonitor.sh` ein. Dabei meldet sich das Gerät hier als **Küchenmonitor** *Gerätename* **·** *Code* an (z. B. „Küchenmonitor kds-grill · 3F9A“):

1. Unter **Geräte** den Küchenmonitor mit Status **Wartet** suchen. Der Code muss mit dem Code übereinstimmen, der am Gerät angezeigt wird.
2. **Freigeben** – das Skript läuft danach von selbst weiter und fragt nach dem Arbeitsplatz.

Das Skript fragt außerdem nach der **Ansicht**: **Küchenmonitor** oder **Abholanzeige** für die Gäste (siehe [Abholnummern](#611-abholnummern)). Beide melden sich gleich an und werden gleich freigegeben.

> **Hinweis:** Ansicht und Arbeitsplatz eines Küchenmonitors ändert die Technik am Gerät mit `sudo wolfcash-kds-setup --station`. Wird ein Küchenmonitor **gesperrt**, zeigt er keine Bons mehr.

**Kassenbildschirm:** Ein fest installiertes Kassengerät (Vollbild-Browser mit Bildschirmtastatur) richtet die Technik mit `deploy/install.sh --kiosk` ein. Es wird dabei automatisch als „Kasse (Bildschirm)“ angelegt und freigegeben. Für Kassenbildschirm und Küchenmonitore empfiehlt sich die **Löschsperre**: Nach dem Löschen muss die Technik das Installationsskript am Gerät noch einmal ausführen.

Freigaben, Sperren, Umbenennungen, Löschungen und Änderungen der Löschsperre stehen im Protokoll.

### 8.5 Kartenterminals und SumUp

<!-- seite: admin.card-readers -->

Hier verbindest du WolfCash mit SumUp, koppelst SumUp-Solo-Terminals und ordnest sie den Kassengeräten zu. Gibt es nur ein Terminal, verwenden es alle Geräte. Die vollständige Schritt-für-Schritt-Einrichtung im SumUp-Portal steht in der Datei `docs/admin/SUMUP-EINRICHTUNG.md`.

**Mehrere Vereine:** Oben wählst du den **Verein**. Zugangsdaten, Terminals und Tap to Pay gelten dann nur für diesen Verein – so landet jede Kartenzahlung auf dem Konto des Vereins, der kassiert. Ein Terminal gehört dem Verein, für den es gekoppelt wurde. Vereins-Admins sehen nur ihren eigenen Verein.

> **Wichtig:** Händlercode und API-Key werden nie vom Standardverein übernommen – jeder Verein trägt seine eigenen ein. Affiliate- und OAuth-Daten gehören zur WolfCash-App und gelten automatisch für alle Vereine („vom Standardverein“), solange sie leer bleiben.

**SumUp-Zugangsdaten:** Händlercode, API-Key, Affiliate App-ID, Affiliate Key, OAuth Client-ID und OAuth Client-Secret. Neben jedem Feld steht die Herkunft: „im Admin gesetzt“ (mit **zurücksetzen**), „aus .env“ oder „fehlt“. Geheime Werte werden nur maskiert angezeigt – leer lassen behält den gespeicherten Wert. Beim Speichern eines neuen API-Keys oder Händlercodes prüft WolfCash die Daten direkt bei SumUp.

**Terminal koppeln:**

1. Am Solo-Terminal abmelden, dann **Verbindungen → API → Verbinden** wählen. Das Terminal zeigt einen Pairing-Code (5 Minuten gültig).
2. **Pairing-Code** und einen **Namen** (z. B. „Bar“) eintragen und **Koppeln** klicken.
3. In der Liste das **Kassengerät** wählen, das dieses Terminal verwendet. Ein Gerät hat höchstens ein Terminal – bei mehreren Vereinen eines je Verein. Verwendet wird das Terminal eines aktiven Vereins, bei einer gemeinsamen Veranstaltung das des Vereins, für den das Gerät kassiert.

Mit **Status prüfen** siehst du, ob das Terminal online ist und wie voll der Akku ist. **Entfernen** löscht die Kopplung nach Rückfrage.

**Tap to Pay am Handy** (WolfCash-App am iPhone oder an einem Android-Handy ab Android 11 mit NFC): **Mit SumUp verbinden** klicken, mit dem SumUp-Hauptkonto anmelden und bestätigen. Danach steht **Verbunden** mit dem Händlercode. **Trennen** hebt die Verbindung nach Rückfrage auf – Tap to Pay ist dann auf keinem Gerät mehr möglich.

> **Wichtig:** Ein anderer Händlercode trennt die bestehende Tap-to-Pay-Verbindung. Kartenzahlungen lassen sich in den Einstellungen unter [Funktionen](#99-funktionen) ein- und ausschalten.

### 8.6 Benutzer

<!-- seite: admin.users -->

**+ Benutzer anlegen** öffnet das Formular:

| Feld | Bedeutung |
|---|---|
| Name | Anzeigename, erscheint im Protokoll und bei Stornos |
| E-Mail (Anmeldename) | muss eindeutig sein |
| Rolle | **Admin** oder **Mitarbeiter** (siehe [Rollen und Rechte](#12-rollen-und-rechte)) |
| Verein | nur bei mehreren Vereinen: **Alle Vereine** oder ein Verein. Mit Verein sieht der Benutzer Produkte, Bestellungen und Berichte nur für diesen Verein; ein Admin mit Verein ist **Vereins-Admin**. |
| Passwort / Passwort wiederholen | mindestens 8 Zeichen. Beim Anlegen leer lassen = die Person bekommt eine **Einladung** per E-Mail; beim Bearbeiten leer lassen = Passwort bleibt |

**Einladung per E-Mail:** Legst du einen Benutzer ohne Passwort an, bekommt er eine E-Mail mit einem Link und vergibt sein Passwort selbst. Der Link gilt 7 Tage und nur einmal. Bis dahin steht neben dem Namen **Einladung offen**, und die Person kann sich noch nicht anmelden. **Einladung erneut senden** schickt einen neuen Link, der alte gilt dann nicht mehr.

> **Hinweis:** Einladungen brauchen einen eingerichteten [Mailserver](#96-e-mail). Ohne ihn ist das Passwort beim Anlegen Pflicht. Der Link führt immer zur öffentlichen Adresse des Kassensystems.

**Bearbeiten** ändert Name, E-Mail, Rolle oder Passwort. **Passwort-Link senden** schickt der Person nach Rückfrage einen Link, mit dem sie ihr Passwort selbst neu festlegt (siehe [Anmelden](#21-anmelden)) – so musst du kein Passwort weitergeben. Der Knopf erscheint nur, wenn der [Mailserver](#96-e-mail) eingerichtet ist. **Löschen** fragt nach – die Person kann sich danach nicht mehr anmelden, ihre offenen Sitzungen werden sofort beendet. Bestellungen, Zahlungen und Stornos bleiben erhalten, im Protokoll bleibt der Name sichtbar.

Schutzregeln: Du kannst dich nicht selbst löschen und dir die Admin-Rolle nicht selbst entziehen (auch nicht, indem du dich einem Verein zuordnest). Es muss immer mindestens ein Admin **ohne Verein** bleiben. Dein eigener Eintrag ist mit **Du** markiert.

### 8.7 Protokoll

<!-- seite: admin.activity-log -->

Das Protokoll zeigt, wer wann was getan hat. Es wird automatisch geführt und kann nicht verändert werden.

**Filter:** **Zeitraum**, **Ereignis**, **Benutzer**, **Gerät** und **Suche** (Text, Benutzer, Gerät). **Filter zurücksetzen** stellt alles zurück. Ein Klick auf einen Eintrag zeigt Details wie Objekt, IP-Adresse und bei Änderungen die alten und neuen Werte.

| Bereich | Ereignisse |
|---|---|
| Betrieb | Bonierung, Storno, Zahlung, Kartenzahlung erstattet, Tagesabschluss, Tagesabschluss versendet |
| Küche | Position fertig, Position zurückgesetzt, Bon abgeschlossen, Druck wiederholt, Bon ohne Druck übernommen, Artikel gesperrt/Bestand |
| Speisekarte | Produkt angelegt, geändert, gelöscht |
| Geräte und Karten | Gerät freigegeben, gesperrt, umbenannt, gelöscht, Löschsperre geändert; Kartenterminal gekoppelt, entfernt; SumUp verbunden, getrennt |
| Verwaltung | Einstellungen, Buchhaltungs-Export, Benutzer angelegt/geändert/gelöscht, Nachricht gesendet, Software-Update, Fehlgeschlagene Jobs, Datensicherung, System-Reset |
| Anmeldung | Anmeldung, Anmeldung fehlgeschlagen, Abmeldung |

Rot markiert sind Eingriffe (z. B. Storno, Sperre, fehlgeschlagene Anmeldung), grün Geldflüsse. Gelöscht werden Einträge nur über [System zurücksetzen](#10-system-zurucksetzen), Bereich **Protokoll**.

### 8.8 Updates

<!-- seite: admin.updates -->

Neue WolfCash-Versionen werden automatisch geladen. Die Prüfung läuft jede Nacht um 03:00 Uhr.

- **Status** zeigt z. B. „WolfCash ist aktuell“, „Neue Version verfügbar: …“ oder „Letzter Lauf fehlgeschlagen“. Darunter: installierte und neueste Version, zuletzt geprüft/installiert und die Liste der Änderungen.
- **Jetzt prüfen** sucht sofort nach einer neuen Version.
- **… installieren** spielt die neue Version nach Rückfrage ein. Die Kasse ist dabei ein bis zwei Minuten nicht erreichbar; alle offenen Geräte zeigen solange einen Lade-Hinweis und laden danach selbst neu.
- **Automatik:** **Nach Updates suchen** (Standard: ein) und **Updates automatisch installieren** (Standard: aus).
- **Versionsverlauf** listet alle bisherigen Versionen mit Datum, Kurzbeschreibung und den einzelnen Änderungen; die laufende Version ist mit **installiert** markiert. Die fünf neuesten stehen offen, der Rest unter **Ältere Versionen**.
- **Protokoll des letzten Laufs** zeigt die technische Ausgabe zum Aufklappen.

> ⚠️ **Achtung:** Automatisches Installieren nur einschalten, wenn um 03:00 Uhr nicht kassiert wird. Während eines Festes Updates besser erst nach Betriebsende installieren.

### 8.9 Fehlgeschlagene Jobs

<!-- seite: admin.failed-jobs -->

Hintergrundaufgaben – z. B. Druck, Live-Updates an die Geräte oder der Abgleich von Online-Zahlungen –, die auch nach allen Versuchen nicht geklappt haben. Erreichbar über die Kachel **Fehlgeschlagene Jobs** in der [Übersicht](#23-ubersicht-dashboard) (nur Admins).

- Jede Zeile zeigt den Job, die Warteschlange, den Zeitpunkt und die Fehlermeldung. Ein Klick darauf zeigt die **Details** (vollständige Meldung und technischer Verlauf).
- **Erneut versuchen** stellt den Job wieder in die Warteschlange, **Löschen** entfernt ihn endgültig.
- **Alle erneut versuchen** bzw. **Alle löschen** wirken auf die ganze Liste.

Jede dieser Aktionen steht im Protokoll.

> **Hinweis:** Fehlgeschlagene Live-Updates (z. B. während eines Neustarts) sind meist harmlos – die Seiten aktualisieren sich dann selbst. Fehlgeschlagene Drucke besser über [Druckjobs](#83-druckjobs) mit **Erneut** nachdrucken. Erst ansehen, dann löschen: Mit dem Löschen ist die Fehlermeldung weg.

### 8.10 Datensicherung

<!-- seite: admin.backups -->

Jede Nacht um 04:00 Uhr sichert WolfCash die komplette Datenbank (Bestellungen, Zahlungen, Tagesabschlüsse, Speisekarte, Einstellungen, Benutzer). Die letzten 14 Sicherungen bleiben auf dem Server, ältere werden automatisch gelöscht. Ob die Sicherung läuft, zeigt die Kachel **Datensicherung** in der [Übersicht](#23-ubersicht-dashboard).

- **Jetzt sichern** legt sofort eine Sicherung an – z. B. vor einem Update oder vor [System zurücksetzen](#10-system-zurucksetzen).
- **Herunterladen** speichert die Datei auf deinem Gerät.
- **Per E-Mail senden** verschickt die Sicherung als Anhang (bis 10 MB, Mailserver unter [Einstellungen → E-Mail](#96-e-mail)).
- **Löschen** entfernt eine Sicherung nach Rückfrage.

Fehlgeschlagene Sicherungen werden oben rot mit der Fehlermeldung angezeigt. Alle Aktionen stehen im Protokoll.

> ⚠️ **Achtung:** Die Sicherungen liegen auf demselben Server wie die Kasse. Fällt der Server oder seine Festplatte aus, sind auch sie weg. Lade nach jeder Veranstaltung eine Sicherung herunter oder schicke sie per E-Mail an eine sichere Adresse. Die Datei enthält alle Daten der Kasse – nur vertrauenswürdig weitergeben.

> **Hinweis:** Wiederherstellen geht aus Sicherheitsgründen nur auf dem Server (Techniker). Die Kassendienste vorher stoppen, dann: `pg_restore --clean --if-exists --no-owner -h 127.0.0.1 -U <DB_USERNAME> -d <DB_DATABASE> wolfcash-….dump` (Werte aus der `.env`, Dateien unter `storage/app/backups`), danach die Dienste wieder starten.

---

### 8.11 Mehrere Vereine

<!-- seite: admin.clubs -->

> **Hinweis:** Auch mit nur einem Verein findest du hier den Standardverein. Dort stellst du ein, ob die Umsatzsteuer ausgewiesen wird (siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer)).

Nutzen mehrere Vereine dasselbe System – abwechselnd mit eigenen Veranstaltungen oder gemeinsam auf einem Fest (z. B. Bar = Feuerwehr, Küche = Musikverein) –, legst du sie unter **Einstellungen → Vereine** an. Beim Update auf diese Version wurde automatisch ein **Standardverein** angelegt, dem alle bisherigen Daten gehören. Solange es nur einen Verein gibt, bleibt die Kasse unverändert.

**Verein anlegen** öffnet das Formular:

| Feld | Bedeutung |
|---|---|
| Name | z. B. „Freiwillige Feuerwehr Musterdorf“ |
| Kurzname | z. B. „FF“, für enge Tabellen |
| Farbe | Kennfarbe in Listen und in der Abrechnung |
| E-Mail des Kassiers | wird beim Versenden des Tagesabschlusses vorgeschlagen, mehrere mit Komma trennen |
| Belegkopf – Überschrift / Vortext | auf Zahlungsbelegen, die dieser Verein kassiert; leer = aus den [Einstellungen](#93-zahlungsbelege) |
| Umsatzsteuer ausweisen | Belege und Berichte zeigen Steuersätze und Umsatzsteuer (Standard: aus), siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer). Nur mit Haken erscheinen **UID-Nummer** (z. B. ATU12345678) und **Anschrift** – beides steht dann oben auf dem Beleg. Stehen sie schon im Vortext, leer lassen. |

**So wird abgerechnet:**

1. **Wem der Umsatz gehört**, bestimmt die [Kategorie](#42-kategorien) des Produkts (Feld **Verein**). Jede Position merkt sich ihren Verein beim Bonieren – spätere Änderungen an der Kategorie ändern alte Umsätze nicht.
2. **Wer das Geld einnimmt**, bestimmt das Gerät (**Kassiert für** unter [Geräte](#84-gerate-und-wolfcash-app)), das Kartenterminal (gekoppelt für einen Verein unter [Kartenterminals](#85-kartenterminals-und-sumup)) bzw. bei Self Ordering der Tisch oder die [Einstellung](#95-self-ordering).
3. Der Tagesabschluss zeigt **Je Verein** den Umsatz und das Kassierte und rechnet aus, wer wem wie viel schuldet (**Verrechnung**). Jede Zahlung wird dabei anteilig auf die Vereine ihrer Positionen verteilt. Bar, Karte und Rechnung werden verrechnet, Bons und „Auf Haus“ nicht.

> **Hinweis:** SumUp kann eine Zahlung nicht auf zwei Konten aufteilen. Deshalb läuft jede Kartenzahlung über das Konto des kassierenden Vereins, und die Verrechnung gleicht die Differenz aus – genau wie bei Bargeld in der Kassenlade.

**Umschalten – Wer kassiert?** Ab zwei Vereinen steht über der Liste ein Kasten mit den Knöpfen **Nur** *Kurzname* für jeden Verein und **Alle gemeinsam**. Ein Klick und die Bestätigung schalten die ganze Kasse um:

![Vereine mit der Umschaltung „Wer kassiert?“](screenshots/33-vereine.png)

| Auswahl | Kasse und Self Order zeigen | Kassiert wird für |
|---|---|---|
| **Nur** *Kurzname* (**Eigene Veranstaltung**) | nur die Artikel dieses Vereins | diesen Verein – auf allen Geräten, Terminals und bei Online-Zahlungen, egal was dort eingestellt ist |
| **Alle gemeinsam** (**Gemeinsame Veranstaltung**) | die Artikel aller aktiven Vereine | den Verein des Geräts, Terminals bzw. Tisches; der Tagesabschluss weist die Verrechnung aus |

Beispiel: Heute hat die Feuerwehr ihr Fest – **Nur FF**. Morgen macht der Musikverein alles – **Nur MV**. Beide Vereine können ihre Speisekarte vorher in Ruhe anlegen; Artikel eines pausierten Vereins sieht an der Kasse niemand. Umgeschaltet wird immer von Hand, nie automatisch.

**Wer darf umschalten?**

- **Gesamt-Admins** jederzeit. Sind noch Bestellungen offen, weist die Rückfrage darauf hin.
- **Vereins-Admins** nur auf den eigenen Verein und nur, wenn keine Bestellung offen ist. So schaltet niemand einem laufenden Fest die Kasse weg.

Jede Umschaltung steht im [Protokoll](#87-protokoll). Wer gerade kassiert, zeigen die Seitenleiste (**Kassiert: …**) und bei einer eigenen Veranstaltung der Kurzname oben in der Kasse.

> **Hinweis:** Zuerst abkassieren und den Tag abschließen, dann umschalten. Offene Bestellungen lassen sich zwar weiter abrechnen, neue Artikel des pausierten Vereins können aber nicht mehr boniert werden.

**Einzelne Vereine pausieren:** Ab drei Vereinen kann der Gesamt-Admin in der Spalte **An der Kasse** jeden Verein einzeln auf **Aktiv** oder **Pausiert** stellen, z. B. wenn zwei von drei gemeinsam feiern. Mindestens ein Verein bleibt aktiv.

**Was die Vereine voneinander sehen:** nichts. Benutzer mit Verein sehen Produkte, Preisaktionen, Bestellungen, Stornos, Druckjobs, Kassensturz und alle Auswertungen nur vom eigenen Verein – egal, wer gerade kassiert. Während ein anderer Verein allein kassiert, sind für sie außerdem **Kasse** und **Küchenmonitor** gesperrt („Heute kassiert …“); die eigene Speisekarte und die eigenen Auswertungen bleiben erreichbar.

> ⚠️ **Achtung:** Die Trennung hängt am Benutzer. Gib jedem Verein eigene Anmeldungen mit zugeordnetem **Verein** (siehe [Benutzer](#86-benutzer)). Wer dort **alle Vereine** stehen hat, sieht alles. Freigegebene Geräte funktionieren ohne Anmeldung weiter: Wer ein freigegebenes Handy oder Tablet in der Hand hat, kann damit für den Verein kassieren, der gerade dran ist.

**SumUp** öffnet die Kartenterminals dieses Vereins. **Löschen** ist nur möglich, solange der Verein keine Umsätze oder Zahlungen hat und ihm keine Produktgruppen, Kategorien, Geräte, Terminals, Tische oder Benutzer zugeordnet sind. Der Standardverein lässt sich nicht löschen.

Vereins-Admins (Admin mit Verein, siehe [Benutzer](#86-benutzer)) sehen hier nur ihren eigenen Verein und können ihn bearbeiten, aber keine Vereine anlegen oder löschen. Bei **Wer kassiert?** haben sie nur den Knopf für den eigenen Verein.

### 8.12 RKSV (Registrierkasse)

<!-- seite: admin.rksv -->

![RKSV-Kasse in Betrieb](screenshots/32-rksv.png)

Unter **Einstellungen → RKSV** schaltest du die Registrierkassensicherheit (RKSV) **je Verein** ein. Der Menüpunkt erscheint erst, wenn RKSV unter [Funktionen](#99-funktionen) eingeschaltet ist; sobald es eine Kasse gibt, bleibt er immer sichtbar. Jeder Verein mit eingeschalteter RKSV ist eine eigene Registrierkasse mit eigener Kassen-ID; alle Geräte (Kellner-Handys, Stationärkasse, Self Ordering) sind Eingabestationen dieser Kasse. Vereine ohne Kasse kassieren wie bisher ohne Signatur.

Signiert wird über die Cloud-Signatureinheit von **A-Trust** (a.sign RK). Jeder Verein braucht dafür eigene Zugangsdaten von A-Trust, ausgestellt auf seine Steuernummer.

**Kasse einrichten:**

1. Beim Verein **Kasse einrichten** drücken.
2. **Kassen-ID** prüfen (Vorschlag aus dem Vereinsnamen, nur Buchstaben, Ziffern und Bindestriche), **Umgebung** wählen (**A-Trust Produktion**; die **A-Trust Testumgebung** nur zum Ausprobieren), **A-Trust-Benutzername** und **A-Trust-Passwort** eintragen.
3. **Speichern und Verbindung testen** – WolfCash holt das Signaturzertifikat. Klappt das nicht, steht der Fehler (z. B. „Zugangsdaten abgelehnt“) direkt beim Verein.
4. **Startbeleg erstellen** – ab jetzt bekommt jede Zahlung dieses Vereins einen signierten Beleg. Der Startbeleg muss erfolgreich signiert werden, sonst bleibt die Kasse in Einrichtung.
5. Die Kasse mit den **Daten für FinanzOnline** registrieren: **Kassen-ID**, **AES-Schlüssel** (mit **anzeigen** einblenden) und die Signatureinheit (A-Trust, Seriennummer des Zertifikats).
6. Den **Startbeleg** mit der App **BMF Belegcheck** scannen (QR-Code auf der Seite oder über **Beleg drucken**) und danach **Als geprüft markieren**. Bis dahin erinnert die [Übersicht](#23-ubersicht-dashboard) daran.

> ⚠️ **Achtung:** Registrierung bei FinanzOnline und Prüfung des Startbelegs gleich nach der Inbetriebnahme erledigen – für beides gelten Fristen (im Zweifel den Steuerberater fragen). Teste vorher mit der **A-Trust Testumgebung** und einer eigenen Test-Kassen-ID; eine Kasse in Produktion lässt sich nicht zurücksetzen, nur außer Betrieb nehmen.

**Was auf dem Beleg steht:** Statt **Beleg: #** stehen **Kasse** und die fortlaufende **Beleg-Nr.** dieser Kasse, unten der QR-Code mit den signierten Belegdaten (Beträge je Steuersatz, verschlüsselter Umsatzzähler, Verweis auf den vorigen Beleg). Die Beträge kommen aus den [Steuersätzen](#45-steuersatze-und-umsatzsteuer) der Positionen. Eingelöste Bons bekommen keinen eigenen RKSV-Beleg, weil der Bon schon beim Verkauf an der Kassa erfasst wurde; Trinkgeld zählt nicht zum Umsatz.

**Trainingsmodus:** Zahlungen eines Geräts im [Trainingsmodus](#612-trainingsmodus) bekommen einen **Trainingsbeleg**. Er wird signiert und steht im DEP, verändert aber den Umsatzzähler nicht (im Zählerfeld steht „TRA“).

**Storno:** Ein signierter Beleg wird nie geändert. Das Storno einer bezahlten Position erzeugt einen eigenen **Stornobeleg** mit negativem Betrag; ein Nachdruck des ursprünglichen Belegs zeigt ihn unverändert mit dem Hinweis **Storniert: … (Stornobeleg …)**.

**Ausfall der Signatur:** Ist A-Trust nicht erreichbar (kein Internet, Störung), wird **trotzdem weiter kassiert**. Die Belege tragen dann den Vermerk **Sicherheitseinrichtung ausgefallen**, und die Übersicht zeigt **RKSV-Signatur ausgefallen**. Sobald A-Trust wieder antwortet, signiert WolfCash automatisch einen **Sammelbeleg** und die Meldung verschwindet; mit **Jetzt erneut versuchen** geht es sofort.

> ⚠️ **Achtung:** Dauert der Ausfall länger als 48 Stunden, musst du ihn bei FinanzOnline melden. Die Seite weist dann darauf hin.

**Monats- und Jahresbeleg:** Zu Beginn jedes Monats legt WolfCash den **Monatsbeleg** des Vormonats an, der für Dezember ist der **Jahresbeleg**. War der Server ausgeschaltet, werden sie vor der ersten Zahlung nachgeholt. Den Jahresbeleg mit **Beleg drucken** ausdrucken, mit der BMF-Belegcheck-App prüfen, **Als geprüft markieren** und 7 Jahre aufbewahren.

**Weitere Schaltflächen:**

| Schaltfläche | Wirkung |
|---|---|
| **DEP exportieren** | lädt das Datenerfassungsprotokoll (alle Belege der Kasse) als JSON-Datei im Format der RKSV herunter – für die Betriebsprüfung und als Sicherung |
| **Nullbeleg erstellen** | signiert einen Beleg ohne Betrag, z. B. zur Kontrolle mit der Belegcheck-App |
| **Außer Betrieb nehmen** | signiert den **Schlussbeleg**; danach kassiert der Verein ohne RKSV. Die Kasse bei FinanzOnline abmelden. Eine neue Kasse kann mit neuer Kassen-ID eingerichtet werden. |
| **anzeigen** (in der Belegliste) | öffnet den Beleg zum Drucken mit QR-Code |

> **Hinweis:** Die RKSV-Belege (DEP) werden nie geändert oder gelöscht – auch nicht beim [Zurücksetzen](#10-system-zurucksetzen). Sichere das DEP mindestens vierteljährlich auf einem externen Datenträger (**DEP exportieren** oder [Datensicherung](#810-datensicherung)). Ein Verein mit Kasse lässt sich nicht löschen.

> **Hinweis:** Vereins-Admins sehen und bedienen nur die Kasse ihres Vereins.

---

## 9. Einstellungen

<!-- seite: admin.settings -->

**Menü:** Einstellungen (unten links) → Allgemeine Einstellungen. Die Seite ist in Tabs gegliedert:

| Tab | Inhalt |
|---|---|
| **Allgemein** | [Funktionen](#99-funktionen) ein- und ausschalten, [Logo](#97-logo), **Zur Datenbereinigung** ([System zurücksetzen](#10-system-zurucksetzen)) |
| **Kassieren** | [Zahlungsarten](#94-zahlungsarten), Rabatte, Trinkgeld, [Abschöpfen](#910-abschopfen) |
| **Bons** | [Drucker](#91-drucker), [Schriftgröße am Bon](#92-schriftgrosse-am-bon), [Zahlungsbelege](#93-zahlungsbelege) |
| **Bestellen & Abholen** | [Self Ordering](#95-self-ordering), [Abholnummern](#98-abholnummern) |
| **E-Mail** | [Mailserver](#96-e-mail) |

Änderungen werden erst mit **Einstellungen speichern** wirksam und im Protokoll festgehalten. Der Knopf speichert alle Tabs gemeinsam; beim Wechseln des Tabs gehen Eingaben nicht verloren. Ist in einem anderen Tab etwas falsch ausgefüllt, springt die Seite beim Speichern dorthin.

> **Hinweis:** Das Logo und der Tab **E-Mail** haben eigene Knöpfe zum Speichern. Sie speichern nur sich selbst, nicht die übrigen Tabs.

![Einstellungen](screenshots/20-einstellungen.png)

### 9.1 Drucker

**Tab:** Bons

| Einstellung | Bedeutung |
|---|---|
| **Drucker für Zahlungsbelege** | Hier werden die Zahlungsbelege der Kellner-Kassen gedruckt |
| **Standard-Bon-Drucker der stationären Kassen** | Gilt für alle stationären Kassen ohne eigenen Drucker. Unter **Tische** kann jede Kasse einen eigenen Drucker bekommen – dort kommen dann auch ihre Zahlungsbelege heraus. |

### 9.2 Schriftgröße am Bon

**Tab:** Bons

Tischnummer und Produkte auf Produktions-, Storno- und Selbstbedienungsbons lassen sich getrennt vergrößern. Die Vorschau zeigt das Ergebnis schon vor dem Speichern. Zahlungsbelege bleiben unverändert.

| Größe | Zeichen pro Zeile |
|---|---|
| **Normal** (Standard) | 32 |
| **Doppelt hoch** | 32 – gut lesbar, lange Produktnamen bleiben in einer Zeile |
| **Doppelt groß** | 16 |
| **Dreifach groß** | 10 |

### 9.3 Zahlungsbelege

**Tab:** Bons

| Einstellung | Wirkung | Standard |
|---|---|---|
| **Automatischer Belegdruck** | druckt nach jeder Zahlung automatisch einen Beleg | ein |
| **Manueller Belegdruck** | erlaubt **Beleg drucken** an der Kasse und in den Bestelldetails | ein |
| **Überschrift auf dem Zahlungsbeleg** | max. 32 Zeichen, leer = „Zahlungsbeleg“ | – |
| **Vortext** | max. 300 Zeichen, z. B. Veranstaltung, Adresse, UID; Zeilenumbrüche werden übernommen | – |

Bei mehreren Vereinen kann jeder Verein unter [Vereine](#811-mehrere-vereine) einen eigenen **Belegkopf** haben; er ersetzt Überschrift und Vortext auf den Belegen, die dieser Verein kassiert. Ob der Beleg die Umsatzsteuer ausweist, stellst du ebenfalls dort je Verein ein (siehe [Steuersätze](#45-steuersatze-und-umsatzsteuer)).

Die Belegvorschau zeigt das Ergebnis. Empfehlung für Vereinsfeste: automatischen Belegdruck **aus**, manuellen Belegdruck **ein** – so wird nur auf Wunsch des Gastes gedruckt.

### 9.4 Zahlungsarten

**Tab:** Kassieren

Barzahlung ist immer verfügbar. **Kartenzahlung** schaltest du im Tab **Allgemein** unter [Funktionen](#99-funktionen).

| Einstellung | Wirkung | Standard |
|---|---|---|
| **Bon / Gutschein** | Kellner können an der Stationärkasse gekaufte Bons als Zahlung annehmen. Eingelöste Bons zählen nicht noch einmal zum Umsatz. | ein |
| **Rabatte an der Kasse** | Kellner können beim Abrechnen einen Rabatt in Prozent oder ein Freigetränk (100 %) geben, immer mit Begründung | ein |
| **Trinkgeld in der Kasse** | zeigt beim Abrechnen den Button **Trinkgeld** für Karte und Tap to Pay (siehe [6.5](#65-abrechnen)) | ein |
| **Trinkgeld am Terminal abfragen** | das SumUp-Terminal fragt den Gast nach einem Trinkgeld, wenn in der Kasse keines eingegeben wurde. Braucht eine aktuelle Terminal-Software (Solo). | aus |
| **Prozentsätze am Terminal** | genau drei verschiedene Prozentsätze von 1 bis 100, durch Komma getrennt | 5, 10, 15 |

### 9.5 Self Ordering

**Tab:** Bestellen & Abholen

| Einstellung | Bedeutung |
|---|---|
| **Überschrift auf der QR-Tischkarte** | max. 80 Zeichen, Standard „Direkt bestellen“ |
| **Untertitel auf der QR-Tischkarte** | max. 120 Zeichen, Standard „Scannen · Bestellen · Bezahlen“ |
| **Kassierender Verein (Online-Zahlung)** | nur ab zwei Vereinen: über wessen SumUp-Konto die Gäste zahlen. Einzelne Tische können unter [Tische](#52-spalten-und-schalter-in-der-liste) abweichen. |

Ein- und ausgeschaltet wird **Self Ordering** im Tab **Allgemein** unter [Funktionen](#99-funktionen). Beim Speichern mit aktivem Self Ordering werden fehlende QR-Codes automatisch erzeugt („Für N Tische wurden QR-Codes erzeugt.“).

### 9.6 E-Mail

**Tab:** E-Mail

Mailserver für den Versand des Tagesabschlusses, der Veranstaltungsauswertung, der Einladungen neuer Benutzer und der Links zum Zurücksetzen des Passworts. Der Bereich hat einen eigenen Knopf **E-Mail-Einstellungen speichern**. Die Zugangsdaten (SMTP) bekommst du von deinem E-Mail-Anbieter.

| Einstellung | Bedeutung |
|---|---|
| **SMTP-Server** | z. B. smtp.world4you.com |
| **Verschlüsselung** / **Port** | **STARTTLS (Port 587)** oder **SSL/TLS (Port 465)** – wie vom Anbieter angegeben |
| **Benutzername** / **Passwort** | Anmeldung am Mailserver. Das Passwort wird verschlüsselt gespeichert und nie wieder angezeigt; leer lassen behält das gespeicherte, **Gespeichertes Passwort entfernen** löscht es. |
| **Absender-Adresse** / **Absender-Name** | Von wem die E-Mail kommt. Ohne Absender-Adresse wird nichts versendet. |
| **Empfänger für den Tagesabschluss** | wird beim Versand vorgeschlagen und kann dort geändert werden |

Oben rechts steht **Eingerichtet** bzw. **Nicht eingerichtet**. Ist der Mailserver eingerichtet, prüft **Test-Mail senden** den Versand sofort; ein Fehler (z. B. falsches Passwort) wird direkt angezeigt.

### 9.7 Logo

**Tab:** Allgemein

Das Logo des Vereins erscheint auf der Startseite über den Buttons **zum Administrationsbereich** und **zum Bonieren** sowie auf der Anmeldeseite (auch bei **Passwort vergessen?** und beim Festlegen eines Passworts).

1. Unter **Bilddatei** ein Bild auswählen – PNG, JPG oder WebP, höchstens 2 MB, am besten mit transparentem Hintergrund. Die Vorschau zeigt es sofort.
2. **Logo hochladen** klicken. Das Logo gilt sofort, **Einstellungen speichern** ist dafür nicht nötig.

Ein neues Logo ersetzt das alte. **Logo entfernen** zeigt Startseite und Anmeldung wieder ohne Logo. Hochladen und Entfernen stehen im [Protokoll](#87-protokoll).

> **Hinweis:** SVG-Dateien werden aus Sicherheitsgründen nicht angenommen. Ein Logo als SVG vorher als PNG exportieren.

### 9.8 Abholnummern

**Tab:** Bestellen & Abholen

**Abholbereite Nummern ausblenden nach (Minuten)** – nicht abgeholte Nummern verschwinden nach dieser Zeit von Abholanzeige und Ausgabe (Standard **10**, höchstens 240). Mit **0** verschwinden sie nur durch **Abgeholt** an der Ausgabe. Eingeschaltet werden Abholnummern je Tisch unter [Tische](#52-spalten-und-schalter-in-der-liste), siehe [6.11](#611-abholnummern).

### 9.9 Funktionen

**Tab:** Allgemein

Hier schaltest du ganze Funktionen ein und aus. Was ausgeschaltet ist, verschwindet aus dem Menü, die Seite ist gesperrt und die Funktion wirkt nicht mehr. Die Daten bleiben erhalten: Beim Einschalten ist alles wieder da. Wirksam wird die Änderung mit **Einstellungen speichern**.

| Funktion | Ausgeschaltet bedeutet |
|---|---|
| **Kartenzahlung** | kein Menüpunkt **Kartenterminals**; an der Kasse keine Buttons für Karte und Tap to Pay |
| **Self Ordering** | Gäste können nicht per QR-Code bestellen (Standard: aus). Texte und Verein siehe [Self Ordering](#95-self-ordering). |
| **Helfer** | kein Menüpunkt [Helfer](#610-helfer-und-helferkarten); an der Kasse kein **Als Helfer buchen** |
| **Preisaktionen** | kein Menüpunkt [Preisaktionen](#44-preisaktionen); es gelten immer die Normalpreise, auch wenn Aktionen angelegt sind |
| **Veranstaltungen** | kein Menüpunkt [Veranstaltungen](#78-veranstaltungen) |
| **Kassensturz** | kein Menüpunkt [Kassensturz](#77-kassensturz), kein Hinweis zum [Abschöpfen](#910-abschopfen) |
| **RKSV (Registrierkasse)** | kein Menüpunkt [RKSV](#812-rksv-registrierkasse) (Standard: aus). Sobald es eine RKSV-Kasse gibt, bleibt die Funktion immer an. |
| **Buchhaltungs-Export** | kein Menüpunkt [Buchhaltungs-Export](#710-buchhaltungs-export) (Standard: aus) |

Neu eingerichtet sind alle Funktionen außer Self Ordering, RKSV und Buchhaltungs-Export eingeschaltet.

### 9.10 Abschöpfen

**Tab:** Kassieren

**Hinweis ab Bargeld in der Geldtasche (€)** – hat ein Kellner laut System mindestens so viel Bargeld (Wechselgeld zählt mit), fordert ihn ein Popup an der Kasse zum Abschöpfen auf. Leer oder **0** = kein Hinweis (Standard). Der Betrag gilt für alle Kellner und Kassen, auch für Stationärkassen. Der Abschnitt erscheint nur, wenn die Funktion **Kassensturz** eingeschaltet ist. Ablauf siehe [Kassensturz](#77-kassensturz).

---

## 10. System zurücksetzen

<!-- seite: admin.system-reset -->

![System zurücksetzen](screenshots/21-system-zuruecksetzen.png)

Dieser Bereich ist für das Ende einer Veranstaltung gedacht oder wenn das System an einen anderen Verein weitergegeben wird.

**Wessen Daten?** Ab zwei Vereinen wählt der Gesamt-Admin oben bei **Daten löschen von**:

- **Alle Vereine** – die ausgewählten Bereiche des ganzen Systems.
- **Nur** *Kurzname* – nur Daten dieses Vereins, siehe [Nur einen Verein zurücksetzen](#101-nur-einen-verein-zurucksetzen).

**Vereins-Admins** finden die Seite unter **Vereinsdaten zurücksetzen** und können nur Daten ihres eigenen Vereins löschen. Mitarbeiter haben keinen Zugriff.

> ⚠️ **Achtung: Gelöschte Daten sind endgültig weg.** Exportiere vorher die Daten und prüfe, ob Aufbewahrungspflichten bestehen (z. B. für Tagesabschlüsse).

| Bereich | Was wird gelöscht |
|---|---|
| Umsätze & Bestellungen | Bestellungen, Positionen, Stornos, Zahlungen, Kartenzahlungen, Self-Order-Bestellungen, Druckaufträge, Nachrichten, Kassenstürze, Veranstaltungen, Abholnummern, **Tagesabschlüsse** und **alle QR-Codes** |
| Tische | Alle Tische |
| Nur Speisekarte (Produkte) | Alle Produkte und Preisaktionen, die danach für nichts mehr gelten. **Kategorien, Produktgruppen und Umsätze bleiben**; alte Bestellungen und Berichte zeigen die Produkte weiterhin. Geht auch mit einer RKSV-Kasse in Betrieb |
| Produkte & Speisekarte | Produkte, Kategorien, Produktgruppen, Preisaktionen |
| Drucker & Arbeitsplätze | Drucker und Arbeitsplätze, auch die Druckerauswahl in den Einstellungen |
| Geräte | Alle registrierten Geräte außer jenen mit [Löschsperre](#84-gerate-und-wolfcash-app) – gelöschte müssen danach neu freigegeben werden |
| Einstellungen | Alle Einstellungen auf Standardwerte (auch die Update-Automatik, der Mailserver und das Logo der Startseite) |
| Protokoll | Alle Protokolleinträge; der Reset selbst wird als erster neuer Eintrag festgehalten |

> ⚠️ **Achtung:** Solange eine [RKSV-Kasse](#812-rksv-registrierkasse) in Betrieb ist, lässt sich *Umsätze & Bestellungen* nicht löschen (Aufbewahrungspflicht 7 Jahre). Die RKSV-Belege (DEP) werden bei keinem Reset gelöscht.

> **Hinweis:** **Vereine** (samt Aktiv/Pausiert), **Helfer**, Benutzer und die SumUp-Zugangsdaten der Vereine bleiben bei jedem Reset erhalten. Mit *Produkte & Speisekarte* entfallen bei Helfern die Stück-Kontingente der gelöschten Produktgruppen.

Neben jedem Bereich steht, wie viele Einträge betroffen sind. Wählst du *Tische*, *Produkte & Speisekarte* oder *Drucker*, wird *Umsätze & Bestellungen* automatisch mit einbezogen. **Nie gelöscht werden** Benutzerkonten, SumUp-Zugangsdaten und -Verbindung, gekoppelte Kartenterminals sowie die [Datensicherungen](#810-datensicherung). Die fortlaufenden Nummern beginnen wieder bei **#1**.

**Ablauf:**

1. Bereiche anhaken (oder **Alle auswählen** / **Alle abwählen**). Am besten vorher unter [Datensicherung](#810-datensicherung) **Jetzt sichern** drücken.
2. **Daten exportieren** – lädt eine JSON-Datei mit den ausgewählten Daten herunter. Gut aufbewahren; ein Wiederherstellen über die Oberfläche ist nicht möglich.
3. Im Bestätigungsfeld exakt `LÖSCHEN` eintippen.
4. **Ausgewählte Daten endgültig löschen** klicken und die Rückfrage bestätigen.

> **Hinweis:** Beim Zurücksetzen von *Umsätze & Bestellungen* bleiben die QR-Codes der Tische gültig – gedruckte Tischkarten können weiter verwendet werden. Neue QR-Codes braucht es nur, wenn auch *Tische* gelöscht werden.

### 10.1 Nur einen Verein zurücksetzen

![Nur die Daten eines Vereins zurücksetzen](screenshots/35-verein-zuruecksetzen.png)

Für einen einzelnen Verein gibt es vier Bereiche. Tische, Drucker, Arbeitsplätze, Einstellungen, Veranstaltungen und Protokoll gelten für alle und bleiben.

| Bereich | Was wird gelöscht |
|---|---|
| Umsätze & Bestellungen | Bestellungen, Zahlungen, Kassenstürze und Tagesabschlüsse von Tagen, an denen **nur dieser Verein** Umsätze hatte |
| Nur Speisekarte (Produkte) | Die Produkte des Vereins; Kategorien und Gruppen bleiben |
| Produkte & Speisekarte | Produkte, Kategorien und eigene Produktgruppen des Vereins. Gemeinsame Gruppen bleiben, ebenso eigene, in denen ein anderer Verein Kategorien hat. Umsätze bleiben, in alten Auswertungen fehlen dann aber Kategorie und Gruppe |
| Geräte | Die Geräte des Vereins ohne Löschsperre; wartende Geräte bleiben |

**Gemeinsame Tage bleiben:** Haben an einem Tag mehrere Vereine verkauft oder kassiert, gehören Bestellungen, Tagesabschluss und Verrechnung zusammen. Solche Tage löscht nur der Gesamt-Admin mit **Alle Vereine**. Wie viele Bestellungen deshalb bleiben, steht bei **Bleiben (gemeinsame Tage)**.

> **Hinweis:** Die RKSV-Sperre gilt hier je Verein: *Umsätze & Bestellungen* lassen sich nicht löschen, solange die RKSV-Kasse **dieses** Vereins in Betrieb ist.

---

## 11. Automatische Abläufe im Hintergrund

Diese Vorgänge laufen ohne Zutun:

| Ablauf | Wann |
|---|---|
| Hängende Druckaufträge erneut anstoßen (älter als 2 Minuten) | alle 30 Sekunden |
| Abgelaufene Warenkorb-Reservierungen freigeben | jede Minute |
| Offene SumUp-Kartenzahlungen und Self-Order-Zahlungen abgleichen, abschließen oder nach Ablauf abbrechen bzw. erstatten | jede Minute |
| Einmal-Anmeldecodes der App löschen | täglich |
| Nach Software-Updates suchen (ggf. installieren) | täglich 03:00 Uhr |
| Datensicherung der Datenbank (die letzten 14 bleiben) | täglich 04:00 Uhr |
| Lebenszeichen für die Kachel **Zeitplaner** | jede Minute |
| RKSV: nach einem Ausfall den Sammelbeleg signieren, Monats- und Jahresbelege anlegen | jede Minute |
| Artikel-Sperren der Küche aufheben | beim Tagesabschluss |
| Trainingsdaten löschen (siehe [Trainingsmodus](#612-trainingsmodus)) | beim Tagesabschluss |
| Nicht abgeholte Abholnummern ausblenden | nach der eingestellten Zeit (Standard 10 Minuten) |

**Live-Updates:** Bestand und Sperren, Küchenmonitor, Abholnummern, Nachrichten und der Update-Hinweis werden sofort an alle Geräte übertragen (Reverb). Fällt das aus, aktualisieren sich die Seiten selbst: Kasse alle 10 s, Küchenmonitor alle 15 s, Übersicht alle 30 s, Nachrichten spätestens nach 60 s.

---

## 12. Täglicher Ablauf – Checkliste

**Vor Betriebsbeginn**

- Drucker eingeschaltet, Papier eingelegt – bei Bedarf **Testdruck** unter *Drucker*
- Kartenterminals geladen, unter *Kartenterminals* **Status prüfen**
- Neue Kassengeräte unter *Geräte* freigegeben
- Ausverkaufte oder neue Produkte aktiviert/deaktiviert, Bestände gesetzt
- Self Ordering in den *Einstellungen* ein- bzw. ausgeschaltet
- Bei mehreren Vereinen: unter *Vereine* bei **Wer kassiert?** den heutigen Verein bzw. **Alle gemeinsam** wählen
- Mit RKSV: in der *Übersicht* keine Meldung **RKSV-Signatur ausgefallen**; der Server braucht Internet
- Unter *Kassensturz* jedem Kellner **Wechselgeld ausgeben**
- Bei Becherpfand: Pfandartikel angelegt und bei den Getränken als **Pfand** gewählt
- Helfer unter *Helfer* angelegt und **Alle Helferkarten (PDF)** gedruckt (oder Backstage-Codes übernommen)
- Unter *Preisaktionen* prüfen, welche Aktionen heute laufen (z. B. Happy Hour)
- Für ein mehrtägiges Fest unter *Veranstaltungen* die Veranstaltung anlegen
- Nach der Kellnerschulung unter *Trainingsmodus* alle Geräte wieder auf Normalbetrieb
- Bei Selbstabholung: unter *Tische* die **Abholnummer** der betroffenen Kassen eingeschaltet, Abholanzeige läuft

**Während des Betriebs**

- Die *Übersicht* im Blick behalten: offene Bestellungen, fehlgeschlagene Drucke, „Kartenzahlung prüfen“
- *Druckjobs* mit **Fehler** über **Erneut** nachdrucken
- Ausverkauftes am Küchenmonitor unter **Artikel** sperren
- An der **Ausgabe** abgeholte Nummern mit **Abgeholt** abhaken
- Hinweise an Kellner und Küche über *Nachrichten* schicken

**Nach Betriebsende**

- *Tagesübersicht*: alle **offenen Bestellungen** abkassieren
- Unter *Kassensturz* das Bargeld jedes Kellners **zählen** und das **Protokoll (PDF)** unterschreiben lassen, danach angezeigtes **Kartentrinkgeld** bar auszahlen
- Kellner abrechnen: unter *Kellner-Endauswertung* prüfen, ob alle gezählt sind, ggf. **Excel exportieren**
- **Tagesabschluss durchführen**, ggf. **PDF exportieren**
- Bei mehreren Vereinen: die **Verrechnung** im Abschluss begleichen und jedem Kassier die Fassung **Nur** *Verein* per E-Mail senden
- Am letzten Festtag: unter *Veranstaltungen* die **Auswertung** prüfen und das PDF per E-Mail an die Kassiere senden
- Für den Steuerberater: nach dem letzten Tagesabschluss unter *Buchhaltungs-Export* die **Datei herunterladen**
- Nach der letzten Veranstaltung: unter *Datensicherung* **Jetzt sichern** und die Datei herunterladen oder per E-Mail senden

---

## 13. Wichtige Hinweise und bekannte Einschränkungen

- **Löschen ohne Rückfrage:** Produktgruppen, Kategorien, Produkte, Drucker und Arbeitsplätze werden ohne Sicherheitsabfrage gelöscht.
- **Produkt löschen verändert die Historie:** Die Bestellpositionen des Produkts werden mitgelöscht. Besser **Inaktiv** setzen.
- **Tisch löschen löscht dessen Bestellungen.** Tische lassen sich nicht umbenennen.
- **Tagesabschluss sperrt den aktuellen Tag** bis Mitternacht.
- **Storno einer Kartenzahlung:** Der Betrag wird nicht automatisch an die Karte erstattet – bitte über SumUp zurückzahlen.
- **Registrierkassen-Signatur (RKSV):** Signierte Belege gibt es nur für Vereine, die unter [RKSV](#812-rksv-registrierkasse) eine Kasse in Betrieb genommen haben. Die Registrierung bei FinanzOnline machst du selbst mit den angezeigten Daten. Der Tagesabschluss ist ein interner Bericht. Ob Helfer-Verpflegung, „Auf Haus“ und Zahlungen auf Rechnung einen RKSV-Beleg brauchen (WolfCash signiert sie mit), klärst du mit deinem Steuerberater.
- **Anmeldung:** Keine Zwei-Faktor-Anmeldung. **Passwort vergessen?** funktioniert nur mit eingerichtetem Mailserver.
- **Bestellübersicht:** Die Summen oben gelten nur für die aktuelle Seite.

---

## 14. Anhang: Technische Voraussetzungen

*Für Techniker und Betreiber des Servers.*

**Installation:** `deploy/install.sh` richtet alle Dienste als systemd-Dienste ein. Mit `--kiosk` wird zusätzlich ein Kassenbildschirm eingerichtet, `deploy/install-kuechenmonitor.sh` richtet einen Küchenmonitor ein.

**Dienste** – müssen dauerhaft laufen, sonst wird nicht gedruckt bzw. nichts live übertragen:

| Dienst | Aufgabe |
|---|---|
| `kassensystem-scheduler` (`schedule:work`) | zeitgesteuerte Abläufe (Kapitel 11) |
| `wolfcash-print-worker` (`queue:work --queue=printing`) | Druckaufträge und Druckersuche |
| `kassensystem-worker` (`queue:work --queue=broadcasts,default`) | Live-Übertragung und sonstige Aufträge |
| `kassensystem-reverb` (`reverb:start`) | Echtzeit-Verbindung zu den Geräten |
| `wolfcash-update-check.timer` / `wolfcash-update.path` | nächtliche Update-Prüfung und Updates aus dem Admin |

**Wichtige `.env`-Einstellungen**

| Variable | Bedeutung |
|---|---|
| `APP_URL` | Öffentliche Adresse des Systems |
| `PRINT_DRIVER` | `escpos_network` für echte Drucker; `simulation` druckt nichts (Test) |
| `PRINT_RECEIPT_PRINTER_ID`, `PRINT_STATIONARY_PRINTER_ID` | nur noch Rückfall – die Drucker werden in den Einstellungen gewählt |
| `PRINT_NETWORK_TIMEOUT` | Timeout für Netzwerkdrucker in Sekunden (Standard 5) |
| `SELF_ORDER_BASE_URL` | Adresse in den QR-Codes – muss öffentlich per HTTPS erreichbar sein |
| `SUMUP_*` | SumUp-Zugangsdaten (können auch im Admin gepflegt werden, das hat Vorrang) |
| `SUMUP_WEBHOOK_BASE_URL` | öffentliche Adresse für SumUp-Webhook und OAuth-Rücksprung, falls abweichend von `APP_URL` |
| `MOBILE_WEB_URL` | Basisadresse für die Anmeldung der WolfCash-App (Standard: `APP_URL`) |
| `WOLFCASH_SERVER_ID`, `WOLFCASH_SERVER_SECRET_KEY`, `WOLFCASH_SERVER_NAME` | Server-Identität für den Einrichtungs-QR der App |
| `WOLFCASH_DEMO_MODE` | Demo-Modus: neue Geräte werden automatisch freigegeben, Einrichtungs-QR öffentlich unter `/demo` |

Nach Änderungen an der `.env`: `php artisan config:cache`.

**SumUp:** Webhook `https://<adresse>/api/sumup/webhook`, OAuth-Redirect `https://<adresse>/sumup/oauth/callback`. Details in `docs/admin/SUMUP-EINRICHTUNG.md`.

**Nützliche Befehle**

| Befehl | Zweck |
|---|---|
| `php artisan wolfcash:server-identity` | Server-Identität für den App-QR erzeugen (`--force`, `--avahi`) |
| `php artisan wolfcash:change-domain` | Adresse des Systems ändern |
| `php artisan wolfcash:kiosk-device` | Gerät für einen Kassenbildschirm anlegen und freigeben |
| `php artisan print:process` | hängende Druckaufträge sofort anstoßen |

**Ersten Admin anlegen** (weitere Benutzer dann unter *Einstellungen → Benutzer*):

```bash
php artisan tinker
>>> App\Models\User::create(['name' => 'Max Muster', 'email' => 'max@verein.at', 'password' => 'SicheresPasswort', 'role' => 'admin']);
```
