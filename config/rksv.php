<?php

/*
 * RKSV (Registrierkassensicherheitsverordnung): Signatur der Belege
 * über die Cloud-Signaturerstellungseinheit von A-Trust (a.sign RK).
 *
 * Die Adressen der Schnittstelle stehen hier, damit sie bei einer
 * Änderung durch A-Trust ohne Update angepasst werden können.
 */
return [

    // atrust | simulation (lokaler Testschlüssel, nur für Tests)
    'driver' => env('RKSV_DRIVER', 'atrust'),

    // Kennung des Vertrauensdiensteanbieters im Beleg (A-Trust = AT1)
    'zda' => env('RKSV_ZDA', 'AT1'),

    'atrust' => [
        'production' => env('RKSV_ATRUST_URL', 'https://www.a-trust.at/asignrkonline/v2'),
        'test' => env('RKSV_ATRUST_TEST_URL', 'https://hs-abnahme.a-trust.at/asignrkonline/v2'),
        // Sekunden; länger darf eine Zahlung nicht auf die Signatur warten
        'timeout' => (int) env('RKSV_ATRUST_TIMEOUT', 5),
    ],

    // Ortszeit im Beleg (Datum-Uhrzeit ohne Zeitzone)
    'timezone' => env('RKSV_TIMEZONE', 'Europe/Vienna'),

    // Ab so vielen Stunden Ausfall ist die Meldung an FinanzOnline nötig
    'failure_report_hours' => 48,
];
