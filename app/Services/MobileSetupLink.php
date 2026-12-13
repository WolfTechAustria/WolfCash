<?php

namespace App\Services;

/**
 * Einrichtungs-Link für die Mobile-App (als QR-Code im Admin).
 *
 * Enthält die öffentliche API-Adresse und die Identität dieser
 * Installation. Die App merkt sich beides beim Scannen; damit ist
 * eine App für beliebig viele Betriebe möglich, und lokale Server
 * lassen sich auch ohne Internet prüfen.
 *
 * Alle Werte sind öffentlich (kein Geheimnis): Ein Gerät muss danach
 * trotzdem im Admin freigegeben werden.
 */
class MobileSetupLink
{
    public const SCHEME = 'wolfcash';

    public const VERSION = 1;

    public function __construct(
        private readonly ServerIdentity $identity,
    ) {}

    public function isAvailable(): bool
    {
        return $this->identity->isConfigured();
    }

    public function apiUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/api';
    }

    public function serverName(): string
    {
        return $this->identity->name();
    }

    public function url(): string
    {
        return self::SCHEME.'://setup?'.http_build_query(
            [
                'v' => self::VERSION,
                'url' => $this->apiUrl(),
                'id' => $this->identity->serverId(),
                'key' => $this->identity->publicKey(),
                'name' => $this->identity->name(),
            ],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
    }
}
