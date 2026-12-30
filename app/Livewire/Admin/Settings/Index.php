<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\AdminOnly;
use App\Enums\PrintTextSize;
use App\Models\ActivityLog;
use App\Models\Printer;
use App\Models\Club;
use App\Models\Setting;
use App\Printing\PrintLine;
use App\Printing\RenderedPrint;
use App\Services\ActivityLogger;
use App\Services\TableOrderSessionService;
use App\Support\Features;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    use AdminOnly;

    /** @var array<string, string> */
    public const TABS = [
        'allgemein' => 'Allgemein',
        'kassieren' => 'Kassieren',
        'bons' => 'Bons',
        'bestellen' => 'Bestellen & Abholen',
        'email' => 'E-Mail',
    ];

    /** In welchem Tab ein geprüftes Feld steht (für Fehler in einem anderen Tab). */
    private const FIELD_TABS = [
        'cashSkimLimit' => 'kassieren',
        'terminalTipRates' => 'kassieren',
        'receiptTitle' => 'bons',
        'receiptIntro' => 'bons',
        'receiptPrinterId' => 'bons',
        'stationaryPrinterId' => 'bons',
        'printTableTextSize' => 'bons',
        'printProductTextSize' => 'bons',
        'selfOrderingTitle' => 'bestellen',
        'selfOrderingSubtitle' => 'bestellen',
        'pickupReadyMinutes' => 'bestellen',
    ];

    #[Url(except: 'allgemein')]
    public string $tab = 'allgemein';

    public bool $selfOrderingEnabled = false;

    /**
     * Zuschaltbare Funktionen (Features::TOGGLES), steuern auch das Menü.
     *
     * @var array<string, bool>
     */
    public array $features = [];

    public bool $automaticReceiptPrintingEnabled = true;

    public bool $receiptReprintingEnabled = true;

    public bool $cardPaymentEnabled = true;

    public bool $voucherPaymentEnabled = true;

    public bool $discountsEnabled = true;

    public bool $tipsEnabled = true;

    public bool $terminalTipsEnabled = false;

    public string $terminalTipRates = '5, 10, 15';

    public int $pickupReadyMinutes = 10;

    /** Hinweis zum Abschöpfen ab diesem Betrag in € (leer = aus). */
    public string $cashSkimLimit = '';

    public string $selfOrderingTitle = 'Direkt bestellen';

    public string $selfOrderingSubtitle = 'Scannen · Bestellen · Bezahlen';

    /** Verein, der Online-Zahlungen der Self-Order kassiert ('' = Standardverein). */
    public string $selfOrderClubId = '';

    public string $receiptTitle = '';

    public string $receiptIntro = '';

    public ?int $receiptPrinterId = null;

    public ?int $stationaryPrinterId = null;

    public string $printTableTextSize = 'normal';

    public string $printProductTextSize = 'normal';

    public function mount(): void
    {
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'allgemein';
        }

        foreach (array_keys(Features::TOGGLES) as $feature) {
            $this->features[$feature] = Features::enabled($feature);
        }

        $this->printTableTextSize = Setting::printTableTextSize()->value;

        $this->printProductTextSize = Setting::printProductTextSize()->value;

        $this->automaticReceiptPrintingEnabled =
            Setting::automaticReceiptPrintingEnabled();

        $this->receiptReprintingEnabled =
            Setting::receiptReprintingEnabled();

        $this->cardPaymentEnabled =
            Setting::cardPaymentEnabled();

        $this->voucherPaymentEnabled =
            Setting::voucherPaymentEnabled();

        $this->discountsEnabled =
            Setting::discountsEnabled();

        $this->tipsEnabled = Setting::tipsEnabled();
        $this->terminalTipsEnabled = Setting::terminalTipsEnabled();
        $this->terminalTipRates = implode(', ', Setting::terminalTipRates());

        $this->pickupReadyMinutes = Setting::pickupReadyMinutes();

        $this->cashSkimLimit = (string) (Setting::cashSkimLimit() ?: '');

        $this->selfOrderingEnabled =
            Setting::selfOrderingEnabled();

        $this->selfOrderingTitle =
            Setting::selfOrderingTitle();

        $this->selfOrderingSubtitle =
            Setting::selfOrderingSubtitle();

        $this->selfOrderClubId = (string) (Setting::selfOrderClubId() ?? '');

        $this->receiptTitle = Setting::receiptTitle();

        $this->receiptIntro = Setting::receiptIntro();

        // Veraltete IDs (z. B. aus der .env) nicht vorauswählen, sonst blockiert die Validierung das Speichern.
        $this->receiptPrinterId = Printer::query()
            ->whereKey(Setting::receiptPrinterId())
            ->value('id');

        $this->stationaryPrinterId = Printer::query()
            ->whereKey(Setting::stationaryPrinterId())
            ->value('id');
    }

    public function save(): void
    {
        /*
         * Erst validieren, dann speichern: sonst werden die
         * vorherigen Einstellungen bereits übernommen, obwohl
         * das Formular als Ganzes fehlschlägt.
         */
        try {
            $this->validate([
                'selfOrderingTitle' => [
                    'required',
                    'string',
                    'max:80',
                ],
                'selfOrderingSubtitle' => [
                    'required',
                    'string',
                    'max:120',
                ],
                'receiptTitle' => [
                    'nullable',
                    'string',
                    'max:32',
                ],
                'receiptIntro' => [
                    'nullable',
                    'string',
                    'max:300',
                ],
                'receiptPrinterId' => [
                    'nullable',
                    'integer',
                    Rule::exists('printers', 'id'),
                ],
                'stationaryPrinterId' => [
                    'nullable',
                    'integer',
                    Rule::exists('printers', 'id'),
                ],
                'pickupReadyMinutes' => [
                    'required',
                    'integer',
                    'min:0',
                    'max:240',
                ],
                'cashSkimLimit' => [
                    'nullable',
                    'integer',
                    'min:0',
                    'max:100000',
                ],
                'printTableTextSize' => [
                    'required',
                    Rule::enum(PrintTextSize::class),
                ],
                'printProductTextSize' => [
                    'required',
                    Rule::enum(PrintTextSize::class),
                ],
            ], messages: [
                'required' => ':attribute: bitte ausfüllen.',
                'integer' => ':attribute: bitte eine ganze Zahl eingeben.',
                'min' => ':attribute: mindestens :min.',
                'max' => ':attribute: höchstens :max Zeichen.',
                'pickupReadyMinutes.max' => ':attribute: höchstens :max.',
                'cashSkimLimit.max' => ':attribute: höchstens :max.',
            ], attributes: [
                'receiptTitle' => 'Überschrift',
                'receiptIntro' => 'Vortext',
                'cashSkimLimit' => 'Betrag',
                'pickupReadyMinutes' => 'Minuten',
                'selfOrderingTitle' => 'Überschrift',
                'selfOrderingSubtitle' => 'Untertitel',
            ]);
        } catch (ValidationException $exception) {
            $this->showTabOf(array_keys($exception->errors()));

            throw $exception;
        }

        $tipRates = Setting::parseTipRates($this->terminalTipRates);

        if ($tipRates === null) {
            $this->showTabOf(['terminalTipRates']);
            $this->addError('terminalTipRates', 'Bitte genau drei verschiedene Prozentsätze zwischen 1 und 100 angeben, z. B. 5, 10, 15.');

            return;
        }

        $before = Setting::query()->pluck('value', 'key');

        Setting::putValue(
            Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED,
            $this->automaticReceiptPrintingEnabled
        );

        Setting::putValue(
            Setting::RECEIPT_REPRINTING_ENABLED,
            $this->receiptReprintingEnabled
        );

        Setting::putValue(
            Setting::CARD_PAYMENT_ENABLED,
            $this->cardPaymentEnabled
        );

        Setting::putValue(
            Setting::VOUCHER_PAYMENT_ENABLED,
            $this->voucherPaymentEnabled
        );

        Setting::putValue(
            Setting::DISCOUNTS_ENABLED,
            $this->discountsEnabled
        );

        foreach (array_keys(Features::TOGGLES) as $feature) {
            // gesperrte Funktionen (z. B. RKSV mit Kasse) bleiben an
            $enabled = Features::lockedReason($feature) !== null || (bool) ($this->features[$feature] ?? false);
            $this->features[$feature] = $enabled;

            Setting::putValue(Features::settingKey($feature), $enabled);
        }

        Setting::putValue(Setting::TIPS_ENABLED, $this->tipsEnabled);
        Setting::putValue(Setting::TERMINAL_TIPS_ENABLED, $this->terminalTipsEnabled);
        Setting::putValue(Setting::TERMINAL_TIP_RATES, implode(',', $tipRates));
        $this->terminalTipRates = implode(', ', $tipRates);

        Setting::putValue(Setting::PICKUP_READY_MINUTES, $this->pickupReadyMinutes);
        Setting::putValue(Setting::CASH_SKIM_LIMIT, (int) $this->cashSkimLimit);

        Setting::putValue(
            Setting::SELF_ORDERING_ENABLED,
            $this->selfOrderingEnabled
        );

        Setting::putValue(
            Setting::SELF_ORDERING_TITLE,
            trim($this->selfOrderingTitle)
        );

        Setting::putValue(
            Setting::SELF_ORDERING_SUBTITLE,
            trim(
                $this->selfOrderingSubtitle
            )
        );

        Setting::putValue(
            Setting::RECEIPT_TITLE,
            trim($this->receiptTitle)
        );

        Setting::putValue(
            Setting::RECEIPT_INTRO,
            trim($this->receiptIntro)
        );

        Setting::putValue(
            Setting::RECEIPT_PRINTER_ID,
            $this->receiptPrinterId
        );

        Setting::putValue(
            Setting::STATIONARY_PRINTER_ID,
            $this->stationaryPrinterId
        );

        Setting::putValue(
            Setting::PRINT_TABLE_TEXT_SIZE,
            $this->printTableTextSize
        );

        Setting::putValue(
            Setting::PRINT_PRODUCT_TEXT_SIZE,
            $this->printProductTextSize
        );

        Setting::putValue(
            Setting::SELF_ORDER_CLUB_ID,
            (string) (Club::normalizeId($this->selfOrderClubId) ?? '')
        );

        $changes = Setting::query()
            ->pluck('value', 'key')
            ->filter(fn (?string $value, string $key) => $before->get($key) !== $value)
            ->map(fn (?string $value, string $key) => [
                'old' => $before->get($key),
                'new' => $value,
            ]);

        if ($changes->isNotEmpty()) {
            app(ActivityLogger::class)->log(
                ActivityLog::SETTINGS_UPDATED,
                'Einstellungen geändert: '.$changes->keys()->implode(', '),
                properties: ['changes' => $changes->all()],
            );
        }

        /*
         * Mit aktivierter Selbstbestellung braucht jeder Tisch einen
         * QR-Code: fehlende werden erzeugt, bestehende bleiben gültig.
         */
        $createdQrCodes = $this->selfOrderingEnabled
            ? app(TableOrderSessionService::class)->ensureForSelfOrderTables()
            : 0;

        session()->flash(
            'settingsSaved',
            'Die Einstellungen wurden gespeichert.'
            .match (true) {
                $createdQrCodes === 1 => ' Für 1 Tisch wurde ein QR-Code erzeugt.',
                $createdQrCodes > 1 => " Für {$createdQrCodes} Tische wurden QR-Codes erzeugt.",
                default => '',
            }
        );
    }

    /**
     * Wechselt zum Tab des ersten fehlerhaften Felds, außer der offene
     * Tab zeigt selbst schon einen Fehler.
     *
     * @param  list<string>  $fields
     */
    private function showTabOf(array $fields): void
    {
        $tabs = array_values(array_intersect_key(self::FIELD_TABS, array_flip($fields)));

        if ($tabs !== [] && ! in_array($this->tab, $tabs, true)) {
            $this->tab = $tabs[0];
        }
    }

    /**
     * Beispiel-Produktionsbon mit den noch ungespeicherten Größen,
     * damit die Auswirkung schon vor dem Speichern sichtbar ist.
     */
    private function productionPreview(): RenderedPrint
    {
        $tableSize = PrintTextSize::tryFrom($this->printTableTextSize)
            ?? PrintTextSize::Normal;

        $productSize = PrintTextSize::tryFrom($this->printProductTextSize)
            ?? PrintTextSize::Normal;

        return new RenderedPrint(
            title: 'Produktionsbon',
            lines: [
                new PrintLine('TISCH 12', bold: true, center: true, size: $tableSize),
                'SCHANK',
                now()->format('d.m.Y H:i'),
                str_repeat('-', 32),
                new PrintLine('2x Bier', bold: true, size: $productSize),
                new PrintLine('1x Spritzer weiß sauer', bold: true, size: $productSize),
                '  > ohne Eis',
                str_repeat('-', 32),
                'Bon #123',
            ],
        );
    }

    public function render()
    {
        return view(
            'livewire.admin.settings.index',
            [
                'tabs' => self::TABS,
                'printers' => Printer::query()
                    ->orderBy('name')
                    ->get(),
                'textSizes' => PrintTextSize::cases(),
                'productionPreview' => $this->productionPreview(),
                'clubs' => Club::isMulti() ? Club::ordered() : collect(),
                'featureToggles' => collect(Features::TOGGLES)->map(fn (array $toggle, string $key) => [
                    ...$toggle,
                    'locked' => Features::lockedReason($key),
                ])->all(),
            ]
        )->layout('components.layouts.app');
    }
}
