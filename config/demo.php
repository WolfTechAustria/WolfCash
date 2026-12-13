<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Demo-Modus (z. B. für die Prüfung im Google Play Store)
    |--------------------------------------------------------------------------
    |
    | Neue Geräte, die sich über die App registrieren, werden sofort
    | freigegeben, und /demo zeigt den Einrichtungs-QR-Code öffentlich an.
    | Damit kann jeder mit dem QR-Code die Kasse bedienen: NUR auf einer
    | Demo-Installation ohne echte Betriebsdaten einschalten.
    |
    */

    'enabled' => (bool) env('WOLFCASH_DEMO_MODE', false),
];
