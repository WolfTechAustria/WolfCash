<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ChangeDomainCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path('framework/testing/change-domain-'.uniqid());
        File::ensureDirectoryExists($this->directory);
        $this->app->useEnvironmentPath($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function writeEnv(string $content): void
    {
        File::put($this->directory.'/.env', $content);
    }

    private function env(): string
    {
        return File::get($this->directory.'/.env');
    }

    private function installerEnv(array $extra = []): string
    {
        return implode("\n", array_merge([
            'APP_NAME=WolfCash',
            'APP_KEY=base64:geheim',
            'APP_URL=https://kassa-dev.wolftech.cloud',
            'SELF_ORDER_BASE_URL=https://kassa-dev.wolftech.cloud',
            'REVERB_HOST=127.0.0.1',
            'VITE_REVERB_HOST=kassa-dev.wolftech.cloud',
            'VITE_REVERB_PORT=443',
            'VITE_REVERB_SCHEME=https',
        ], $extra))."\n";
    }

    public function test_switches_all_public_urls(): void
    {
        $this->writeEnv($this->installerEnv());

        $this->artisan('wolfcash:change-domain', ['domain' => 'dreicash.wolftech.cloud'])
            ->expectsOutputToContain('https://kassa-dev.wolftech.cloud → https://dreicash.wolftech.cloud')
            ->expectsOutputToContain('Tisch-QR-Codes neu drucken')
            ->expectsOutputToContain('https://dreicash.wolftech.cloud/sumup/oauth/callback')
            ->assertSuccessful();

        $env = $this->env();
        $this->assertStringContainsString("APP_URL=https://dreicash.wolftech.cloud\n", $env);
        $this->assertStringContainsString("SELF_ORDER_BASE_URL=https://dreicash.wolftech.cloud\n", $env);
        $this->assertStringContainsString("VITE_REVERB_HOST=dreicash.wolftech.cloud\n", $env);
        // Unbeteiligtes bleibt, wie es war.
        $this->assertStringContainsString("REVERB_HOST=127.0.0.1\n", $env);
        $this->assertStringContainsString("APP_KEY=base64:geheim\n", $env);
        $this->assertStringContainsString("VITE_REVERB_PORT=443\n", $env);
        $this->assertStringNotContainsString('kassa-dev', $env);
    }

    public function test_keeps_a_backup_with_the_same_permissions(): void
    {
        $this->writeEnv($this->installerEnv());
        @chmod($this->directory.'/.env', 0640);

        $this->artisan('wolfcash:change-domain', ['domain' => 'dreicash.wolftech.cloud'])->assertSuccessful();

        $backups = File::glob($this->directory.'/.env.bak-*');
        $this->assertCount(1, $backups);
        $this->assertStringContainsString('APP_URL=https://kassa-dev.wolftech.cloud', File::get($backups[0]));

        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame(0640, fileperms($backups[0]) & 0777);
        }
    }

    public function test_accepts_url_input_and_normalizes_it(): void
    {
        $this->writeEnv($this->installerEnv());

        $this->artisan('wolfcash:change-domain', ['domain' => 'HTTPS://DreiCash.WolfTech.Cloud/'])->assertSuccessful();

        $this->assertStringContainsString("APP_URL=https://dreicash.wolftech.cloud\n", $this->env());
    }

    public function test_rejects_invalid_domains_without_touching_env(): void
    {
        $this->writeEnv($this->installerEnv());

        foreach (['', 'kasse', 'drei cash.at', 'https://', '-x.wolftech.cloud', 'a..b.at'] as $domain) {
            $this->artisan('wolfcash:change-domain', ['domain' => $domain])->assertFailed();
        }

        $this->assertSame($this->installerEnv(), $this->env());
        $this->assertSame([], File::glob($this->directory.'/.env.bak-*'));
    }

    public function test_following_urls_change_only_when_they_pointed_to_old_address(): void
    {
        $this->writeEnv($this->installerEnv([
            'MOBILE_WEB_URL=https://kassa-dev.wolftech.cloud/',
            'SUMUP_WEBHOOK_BASE_URL=https://hooks.example.at',
        ]));

        $this->artisan('wolfcash:change-domain', ['domain' => 'dreicash.wolftech.cloud'])
            ->expectsOutputToContain('SUMUP_WEBHOOK_BASE_URL=https://hooks.example.at zeigt nicht auf die alte Adresse')
            ->assertSuccessful();

        $env = $this->env();
        $this->assertStringContainsString("MOBILE_WEB_URL=https://dreicash.wolftech.cloud\n", $env);
        $this->assertStringContainsString("SUMUP_WEBHOOK_BASE_URL=https://hooks.example.at\n", $env);
    }

    public function test_adds_missing_keys_and_prefers_active_lines(): void
    {
        $this->writeEnv("APP_URL=http://kasse.local\n#VITE_REVERB_HOST=alt\n");

        $this->artisan('wolfcash:change-domain', ['domain' => 'dreicash.wolftech.cloud', '--scheme' => 'https'])
            ->assertSuccessful();

        $env = $this->env();
        $this->assertStringContainsString("APP_URL=https://dreicash.wolftech.cloud\n", $env);
        $this->assertStringContainsString("VITE_REVERB_HOST=dreicash.wolftech.cloud\n", $env);
        $this->assertStringNotContainsString('#VITE_REVERB_HOST', $env);
        $this->assertStringContainsString("SELF_ORDER_BASE_URL=https://dreicash.wolftech.cloud\n", $env);
        $this->assertStringContainsString("VITE_REVERB_SCHEME=https\n", $env);
        $this->assertStringContainsString("VITE_REVERB_PORT=443\n", $env);
    }

    public function test_running_twice_changes_nothing_the_second_time(): void
    {
        $this->writeEnv($this->installerEnv());

        $this->artisan('wolfcash:change-domain', ['domain' => 'dreicash.wolftech.cloud', '--no-checklist' => true])->assertSuccessful();
        $this->artisan('wolfcash:change-domain', ['domain' => 'dreicash.wolftech.cloud', '--no-checklist' => true])
            ->expectsOutputToContain('bereits auf https://dreicash.wolftech.cloud eingestellt')
            ->doesntExpectOutputToContain('Noch von Hand')
            ->assertSuccessful();

        $this->assertCount(1, File::glob($this->directory.'/.env.bak-*'));
    }

    public function test_checklist_mode_mentions_old_domain_when_kept(): void
    {
        $this->writeEnv(str_replace('APP_URL=https://kassa-dev.', 'APP_URL=https://dreicash.', $this->installerEnv()));
        $before = $this->env();

        $this->artisan('wolfcash:change-domain', [
            '--checklist' => true,
            '--from' => 'kassa-dev.wolftech.cloud',
            '--keep-old' => true,
        ])
            ->expectsOutputToContain('solange kassa-dev.wolftech.cloud erreichbar bleibt')
            ->expectsOutputToContain('change-domain.sh dreicash.wolftech.cloud ohne --keep-old')
            ->assertSuccessful();

        $this->assertSame($before, $this->env());
    }
}
