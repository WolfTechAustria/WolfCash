<?php

namespace Tests\Unit;

use App\Services\ServerNetwork;
use PHPUnit\Framework\TestCase;

class ServerNetworkTest extends TestCase
{
    private ?string $routeFile = null;

    protected function tearDown(): void
    {
        if ($this->routeFile && is_file($this->routeFile)) {
            unlink($this->routeFile);
        }

        parent::tearDown();
    }

    /**
     * /proc/net/route mit Standardroute und einem direkt angeschlossenen
     * Netz (Werte hexadezimal, Little Endian).
     */
    private function routeTable(string $destination, string $mask): string
    {
        $this->routeFile = tempnam(sys_get_temp_dir(), 'route');

        file_put_contents($this->routeFile, implode("\n", [
            "Iface\tDestination\tGateway \tFlags\tRefCnt\tUse\tMetric\tMask\t\tMTU\tWindow\tIRTT",
            "eth0\t00000000\t01015B0A\t0003\t0\t0\t0\t00000000\t0\t0\t0",
            "eth0\t{$destination}\t00000000\t0001\t0\t0\t0\t{$mask}\t0\t0\t0",
        ]));

        return $this->routeFile;
    }

    private function network(?string $outbound, string $routeTable = '/nonexistent'): ServerNetwork
    {
        return new class($routeTable, $outbound) extends ServerNetwork
        {
            public function __construct(string $routeTable, private readonly ?string $outbound)
            {
                parent::__construct($routeTable);
            }

            protected function outboundIp(): ?string
            {
                return $this->outbound;
            }

            protected function hostnameIp(): ?string
            {
                return null;
            }
        };
    }

    public function test_uses_request_server_address_when_private(): void
    {
        $result = $this->network(null)->detect('192.168.20.17');

        $this->assertSame(['ip' => '192.168.20.17', 'cidr' => '192.168.20.0/24'], $result);
    }

    public function test_behind_tunnel_falls_back_to_outbound_interface(): void
    {
        // 10.91.8.0/22 → Destination 00085B0A, Maske 00FCFFFF
        $result = $this->network('10.91.10.132', $this->routeTable('00085B0A', '00FCFFFF'))
            ->detect('127.0.0.1');

        $this->assertSame(['ip' => '10.91.10.132', 'cidr' => '10.91.8.0/22'], $result);
    }

    public function test_too_large_network_is_narrowed_to_24(): void
    {
        // 10.91.0.0/16
        $result = $this->network('10.91.10.132', $this->routeTable('00005B0A', '0000FFFF'))
            ->detect(null);

        $this->assertSame('10.91.10.0/24', $result['cidr']);
    }

    public function test_public_address_is_never_suggested(): void
    {
        $this->assertNull($this->network('85.215.133.76')->detect('85.215.133.76'));
    }
}
