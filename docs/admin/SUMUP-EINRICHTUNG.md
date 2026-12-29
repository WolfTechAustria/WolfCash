# SumUp einrichten (Kartenterminals und Tap to Pay)

Diese Anleitung verbindet WolfCash mit einem SumUp-Konto. Danach kann die Kasse Kartenzahlungen über SumUp-Solo-Terminals annehmen und – mit der WolfCash-App – direkt am iPhone oder Android-Handy über **Tap to Pay**.

Alle Einstellungen in WolfCash liegen unter **Admin → Kartenterminals**.

> Die Menünamen im SumUp-Portal können sich ändern. Die Schritte bleiben gleich.

## Voraussetzungen

- Ein SumUp-**Hauptkonto**. Mit Unterkonten (Mitarbeiterkonten) lehnt SumUp Tap to Pay ab.
- Alle SumUp-Daten (Händlercode, API-Key, OAuth-App, Verbindung) gehören zum **selben Konto**. Die App kassiert mit Tap to Pay nur auf dem Konto, das unter **Tap to Pay am Handy** verbunden ist, und die Kasse sucht die Zahlung genau dort. Testzahlungen mit echten Karten werden echt abgebucht: kleine Beträge verwenden und danach in SumUp erstatten.
- WolfCash ist über eine öffentliche **HTTPS-Adresse** erreichbar (z. B. `https://kasse.example.at`). SumUp leitet nach der Anmeldung dorthin zurück und schickt Zahlungsmeldungen (Webhooks) dorthin.
- In der `.env` des Servers ist `APP_URL` auf diese Adresse gesetzt. Läuft die Kasse unter einer anderen öffentlichen Adresse, `SUMUP_WEBHOOK_BASE_URL` setzen. Nach Änderungen an der `.env`: `php artisan config:cache`.

## 1. Redirect-URL nachsehen

In WolfCash unter **Admin → Kartenterminals** steht im Bereich Tap to Pay die **Redirect-URL der OAuth-App**, z. B.:

```
https://kasse.example.at/sumup/oauth/callback
```

Diese Adresse brauchst du gleich im SumUp-Portal. Sie muss mit `https://` beginnen; steht dort nur `/sumup/oauth/callback`, ist `APP_URL` nicht gesetzt (siehe Voraussetzungen).

## 2. OAuth-App bei SumUp anlegen

1. Mit dem Hauptkonto bei [me.sumup.com](https://me.sumup.com) anmelden.
2. Im Profil bzw. in den Einstellungen den Bereich **Entwickler** (Developers) öffnen, dann **OAuth2-Anwendungen**.
3. **Anwendung erstellen**: Name z. B. „WolfCash“, als Website die Adresse des Betriebs oder `https://wolftech.at`.
4. In der neuen Anwendung **Client-Zugangsdaten erstellen**:
   - Typ: **Web**
   - Redirect-URL: genau die Adresse aus Schritt 1 (mit `https://`, ohne Schrägstrich am Ende)
5. Speichern und **Client-ID** und **Client-Secret** kopieren (oder als JSON herunterladen). Das Secret wie ein Passwort behandeln.

**Scope `payments`:** WolfCash fragt die Berechtigungen `payments transactions.history user.profile_readonly` an. Den Scope `payments` schaltet SumUp in der Regel nicht automatisch frei. Meldet SumUp bei der Anmeldung einen Scope-Fehler (z. B. `invalid_scope`), beim SumUp-Integrationsteam die Freischaltung für die Anwendung beantragen.

## 3. Affiliate Key anlegen (für Tap to Pay)

Die App braucht einen Affiliate Key, der an ihre Kennung gebunden ist.

1. Im SumUp-Portal unter **Entwickler → Affiliate Keys** einen Key anlegen.
2. Als Application-ID **`at.wolftech.wolfcash`** eintragen.
3. Den Key kopieren.

## 4. In WolfCash eintragen und verbinden

1. **Admin → Kartenterminals → SumUp-Zugangsdaten** öffnen.
2. **OAuth Client-ID** und **Client-Secret** aus Schritt 2 eintragen.
3. **Affiliate Key** aus Schritt 3 und **App-ID** `at.wolftech.wolfcash` eintragen.
4. Speichern.
5. **Mit SumUp verbinden** klicken. Du wirst zu SumUp weitergeleitet, meldest dich mit dem Hauptkonto an und bestätigst den Zugriff.
6. Zurück in WolfCash steht bei Tap to Pay **Verbunden** mit dem Händlercode des Kontos.

Die Verbindung gilt dauerhaft; WolfCash erneuert die Zugriffe selbst. Über **Trennen** wird sie wieder aufgehoben.

## 5. Tap to Pay am iPhone

- iPhone XS oder neuer mit aktuellem iOS, WolfCash-App installiert und mit der Kasse verbunden.
- Beim ersten Start zeigt die App einmal den Hinweis **Tap to Pay auf dem iPhone**. **Jetzt aktivieren** (oder später im Kassenmenü ⋮ → **Tap to Pay** bzw. über den Tap-to-Pay-Knopf beim Abrechnen) startet die Aktivierung.
- Die Aktivierung darf nur ein **Admin** bestätigen (Vorgabe von Apple): E-Mail und Passwort eines WolfCash-Admins eingeben (bei mehreren Vereinen auch ein Vereins-Admin). Die Freigabe steht im Aktivitätsprotokoll (**Tap-to-Pay-Freigabe**). Danach erklärt die App den Standort-Zugriff, Apple zeigt die Nutzungsbedingungen und anschließend eine kurze Anleitung.
- Die Bedingungen gelten für das ganze SumUp-Konto: weitere iPhones desselben Betriebs sind danach sofort bereit.
- iOS fragt nach dem Standort: SumUp verlangt ihn für Kartenzahlungen.
- Beim Abrechnen stehen **Auswahl · Tap to Pay** und **Rest · Tap to Pay** ganz oben. Geht Tap to Pay gerade nicht, nennt der Knopf den Grund (z. B. iOS aktualisieren).
- Die Anleitung (Karte antippen, Wallets, PIN-Eingabe) gibt es jederzeit im Kassenmenü ⋮ → **Tap to Pay**.

## 6. Tap to Pay am Android-Handy

- Handy mit NFC und Android 11 oder neuer, WolfCash-App installiert und mit der Kasse verbunden. Auf anderen Android-Geräten bietet die Kasse Tap to Pay nicht an.
- Eine Aktivierung wie am iPhone gibt es nicht: Ist SumUp verbunden, ist das Handy bereit.
- **NFC** muss eingeschaltet sein, **USB-Debugging** und die **Entwickleroptionen** müssen ausgeschaltet sein, sonst kann SumUp die Zahlung ablehnen.
- Beim Abrechnen stehen **Auswahl · Tap to Pay** und **Rest · Tap to Pay** ganz oben. Der Gast hält die Karte an die Rückseite des Handys, dort wo die NFC-Antenne sitzt.
- SumUp prüft die Sicherheit des Geräts. Stuft es ein Handy als nicht sicher ein (z. B. gerootet), ist Tap to Pay darauf nicht möglich.

## Fehlersuche

| Problem | Ursache / Lösung |
| --- | --- |
| Redirect-URL zeigt nur `/sumup/oauth/callback` | `APP_URL` bzw. `SUMUP_WEBHOOK_BASE_URL` in der `.env` setzen, `php artisan config:cache`. |
| SumUp meldet „redirect_uri mismatch“ | Redirect-URL bei SumUp und in WolfCash zeichengenau vergleichen (https, Domain, kein `/` am Ende). |
| SumUp meldet einen Scope-Fehler | Scope `payments` bei SumUp für die Anwendung freischalten lassen. |
| „Das angemeldete SumUp-Konto (…) ist nicht das eingerichtete Konto (…)“ | Mit dem Konto anmelden, dessen Händlercode unter SumUp-Zugangsdaten eingetragen ist (dem Konto der Kartenterminals). |
| „Kartenzahlung läuft“ bleibt stehen, obwohl am iPhone „Zahlung erfolgreich“ kam | Die Zahlung liegt auf einem anderen SumUp-Konto als dem verbundenen. Im SumUp-Dashboard nach dem Transaktionscode vom Beleg suchen; Händlercode, API-Key und Verbindung auf dieses Konto vereinheitlichen. Die Zahlung in SumUp erstatten. |
| „SumUp am iPhone ist mit Konto … angemeldet, die Kasse mit …“ | Das SumUp-Konto am iPhone passt nicht zum verbundenen Konto, die App kassiert deshalb nicht. App ganz schließen und neu öffnen; bleibt die Meldung, die Verbindung trennen und mit dem richtigen Konto neu verbinden. |
| Tap to Pay wird in der Kasse nicht angeboten | Verbindung, Affiliate Key und App-ID prüfen; iPhone-Modell und iOS-Version bzw. NFC und Android-Version (ab 11) prüfen; Unterkonten werden nicht unterstützt. |
