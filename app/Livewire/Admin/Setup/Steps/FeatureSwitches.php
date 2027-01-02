<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Livewire\Concerns\AdminOnly;
use App\Models\Setting;
use App\Services\SettingsWriter;
use App\Services\SetupProgress;
use App\Services\TableCreation;
use App\Support\Features;

/**
 * Zahlungsarten und zuschaltbare Funktionen.
 */
class FeatureSwitches extends Step
{
    use AdminOnly;

    /** Schlüssel in settings => Beschriftung und Erklärung */
    private const SWITCHES = [
        Setting::CARD_PAYMENT_ENABLED => ['Kartenzahlung', 'Mit SumUp-Terminal oder Tap to Pay. Barzahlung geht immer.'],
        Setting::VOUCHER_PAYMENT_ENABLED => ['Bon / Gutschein', 'Vorher gekaufte Bons an der Kasse einlösen.'],
        Setting::DISCOUNTS_ENABLED => ['Rabatte', 'Rabatte und Freigetränke, immer mit Begründung.'],
        Setting::TIPS_ENABLED => ['Trinkgeld', 'Trinkgeld bei Kartenzahlung eingeben.'],
        Setting::SELF_ORDERING_ENABLED => ['Self Ordering', 'Gäste bestellen und bezahlen am Tisch über einen QR-Code.'],
    ];

    /** @var array<string, bool> */
    public array $values = [];

    /** @var array<string, bool> */
    public array $features = [];

    protected function key(): string
    {
        return SetupProgress::FEATURES;
    }

    public function mount(): void
    {
        $this->values = [
            Setting::CARD_PAYMENT_ENABLED => Setting::cardPaymentEnabled(),
            Setting::VOUCHER_PAYMENT_ENABLED => Setting::voucherPaymentEnabled(),
            Setting::DISCOUNTS_ENABLED => Setting::discountsEnabled(),
            Setting::TIPS_ENABLED => Setting::tipsEnabled(),
            Setting::SELF_ORDERING_ENABLED => Setting::selfOrderingEnabled(),
        ];

        foreach (array_keys(Features::TOGGLES) as $feature) {
            $this->features[$feature] = Features::enabled($feature);
        }
    }

    protected function persist(): void
    {
        $settings = [];

        foreach (array_keys(self::SWITCHES) as $key) {
            $settings[$key] = (bool) ($this->values[$key] ?? false);
        }

        foreach (array_keys(Features::TOGGLES) as $feature) {
            // gesperrte Funktionen (z. B. RKSV mit Kasse) bleiben an
            $settings[Features::settingKey($feature)] = Features::lockedReason($feature) !== null
                || (bool) ($this->features[$feature] ?? false);
        }

        app(SettingsWriter::class)->save($settings);
        app(TableCreation::class)->ensureQrCodes();
    }

    public function render()
    {
        return view('livewire.admin.setup.steps.feature-switches', [
            'switches' => self::SWITCHES,
            'toggles' => collect(Features::TOGGLES)->map(fn (array $toggle, string $key) => [
                ...$toggle,
                'locked' => Features::lockedReason($key),
            ])->all(),
        ]);
    }
}
