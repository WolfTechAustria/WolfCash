<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Software-Updates
    |--------------------------------------------------------------------------
    |
    | Die Web-App läuft als www-data und installiert Updates nicht selbst.
    | Sie legt im Update-Verzeichnis eine Anforderungsdatei ab; die
    | systemd-Unit wolfcash-update.path startet daraufhin als root
    | /usr/local/bin/wolfcash-update, das den Status als JSON zurückschreibt.
    | Eingerichtet wird das von deploy/install.sh.
    |
    */

    'directory' => env('WOLFCASH_UPDATE_DIR', storage_path('app/updates')),

    /*
     * Ist das Hilfsprogramm nicht installiert (z. B. lokale Entwicklung),
     * zeigt die Admin-Seite nur einen Hinweis.
     */
    'helper' => env('WOLFCASH_UPDATE_HELPER', '/usr/local/bin/wolfcash-update'),

    /*
     * Läuft eine Anforderung länger als das, gilt sie als verloren
     * (z. B. Path-Unit nicht aktiv) und darf neu gestellt werden.
     */
    'request_timeout_minutes' => 30,
];
