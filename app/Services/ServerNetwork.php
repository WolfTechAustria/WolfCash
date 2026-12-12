<?php

namespace App\Services;

/**
 * Ermittelt das lokale IP-Netz, in dem der Server steht, um die
 * Druckersuche vorzubelegen.
 *
 * SERVER_ADDR allein reicht nicht: Hinter einem Tunnel (FRP) oder Proxy
 * ist das 127.0.0.1. Deshalb wird die Adresse der Netzwerkkarte gesucht,
 * über die der Server ins Netz geht, und unter Linux die echte Netzmaske
 * aus der Routing-Tabelle gelesen.
 */
class ServerNetwork
{
    /*
     * Größere Netze als /22 würden die Suche sprengen
     * (PrinterNetworkScanner::MAX_HOSTS); dann wird das /24 um den
     * Server vorgeschlagen.
     */
    private const MIN_PREFIX = 22;

    private const FALLBACK_PREFIX = 24;

    public function __construct(
        private readonly string $routeTablePath = '/proc/net/route',
    ) {
    }

    /**
     * @return array{ip: string, cidr: string}|null null, wenn kein privates IPv4-Netz gefunden wurde
     */
    public function detect(?string $requestServerAddr = null): ?array
    {
        $ip = $this->serverIp($requestServerAddr);

        if ($ip === null) {
            return null;
        }

        $prefix = $this->prefixFromRouteTable($ip) ?? self::FALLBACK_PREFIX;

        if ($prefix < self::MIN_PREFIX) {
            $prefix = self::FALLBACK_PREFIX;
        }

        return [
            'ip' => $ip,
            'cidr' => $this->networkAddress($ip, $prefix).'/'.$prefix,
        ];
    }

    private function serverIp(?string $requestServerAddr): ?string
    {
        foreach ([$requestServerAddr, $this->outboundIp(), $this->hostnameIp()] as $candidate) {
            if ($this->isPrivateIpv4($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Adresse der Netzwerkkarte mit der Standardroute. Ein UDP-"connect"
     * sendet keine Pakete, legt aber die lokale Absenderadresse fest.
     */
    protected function outboundIp(): ?string
    {
        $socket = @stream_socket_client('udp://192.0.2.1:9', $errno, $errstr, 1);

        if ($socket === false) {
            return null;
        }

        $name = stream_socket_get_name($socket, false);

        fclose($socket);

        if (! is_string($name)) {
            return null;
        }

        return substr($name, 0, (int) strrpos($name, ':')) ?: null;
    }

    protected function hostnameIp(): ?string
    {
        $hostname = gethostname();

        if (! is_string($hostname) || $hostname === '') {
            return null;
        }

        $ip = gethostbyname($hostname);

        return $ip !== $hostname ? $ip : null;
    }

    /**
     * Sucht in /proc/net/route das direkt angeschlossene Netz, das die
     * Adresse enthält. Werte stehen dort hexadezimal in Little Endian.
     */
    private function prefixFromRouteTable(string $ip): ?int
    {
        if (! is_readable($this->routeTablePath)) {
            return null;
        }

        $lines = @file($this->routeTablePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return null;
        }

        $ipLong = ip2long($ip);
        $best = null;

        foreach (array_slice($lines, 1) as $line) {
            $columns = preg_split('/\s+/', trim($line));

            if (! is_array($columns) || count($columns) < 8) {
                continue;
            }

            $destination = $this->littleEndianHex($columns[1]);
            $gateway = $this->littleEndianHex($columns[2]);
            $mask = $this->littleEndianHex($columns[7]);

            if ($destination === null || $mask === null || $mask === 0 || $gateway !== 0) {
                continue;
            }

            if (($ipLong & $mask) !== $destination) {
                continue;
            }

            $prefix = substr_count(decbin($mask), '1');

            if ($best === null || $prefix > $best) {
                $best = $prefix;
            }
        }

        return $best;
    }

    private function littleEndianHex(string $hex): ?int
    {
        if (! preg_match('/^[0-9A-Fa-f]{8}$/', $hex)) {
            return null;
        }

        $value = unpack('V', (string) hex2bin($hex));

        return $value === false ? null : $value[1];
    }

    private function networkAddress(string $ip, int $prefix): string
    {
        $mask = $prefix === 0 ? 0 : (0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF;

        return long2ip(ip2long($ip) & $mask);
    }

    /**
     * Nur private Netze (10/8, 172.16/12, 192.168/16) – ein öffentliches
     * Netz des Rechenzentrums soll nie gescannt werden.
     */
    private function isPrivateIpv4(?string $ip): bool
    {
        if (! is_string($ip) || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
