<?php

namespace App\Livewire\Pos;

use App\Exceptions\CardPaymentException;
use App\Exceptions\PaymentRejectedException;
use App\Models\Helper;
use App\Services\DiscountService;
use App\Services\HelperService;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\Club;
use App\Models\CardPayment;
use App\Models\CardReader;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Table;
use App\Services\CardPaymentService;
use App\Services\PaymentReceiptService;
use App\Services\PaymentService;
use App\Services\SumUp\SumUpOAuth;
use App\Services\SumUp\SumUpSettings;
use Illuminate\Support\Collection;
use Livewire\Component;
use Throwable;

class Checkout extends Component
{
    use Concerns\UsesTrainingMode;

    public Table $table;

    public ?Order $order = null;

    /**
     * OrderItem-ID => ausgewählte Menge
     *
     * @var array<int|string, int>
     */
    public array $selectedForPayment = [];

    public bool $paymentFinished = false;

    public ?Payment $lastPayment = null;

    /*
     * Laufende Kartenzahlung (CardPayment-ID), solange die App
     * die Karte einliest.
     */
    public ?int $pendingCardPaymentId = null;

    /*
     * Von der App gemeldet: SumUp Tap to Pay ist auf diesem Gerät
     * einsatzbereit.
     */
    public bool $tapToPayAvailable = false;

    /*
     * Von der App gemeldet: das Gerät kann grundsätzlich Tap to Pay
     * (iPhone oder Android mit SumUp-SDK). Dann bleibt der Knopf immer sichtbar,
     * wie Apple es verlangt, auch wenn Tap to Pay gerade nicht geht.
     */
    public bool $tapToPaySupported = false;

    /*
     * Apples Nutzungsbedingungen sind akzeptiert. Sonst startet der
     * Knopf die Aktivierung (mit Admin-Freigabe in der App). Unter
     * Android gibt es keine Aktivierung: ist das SDK bereit, gilt es als aktiviert.
     */
    public bool $tapToPayActivated = true;

    /*
     * Von der App gemeldeter Grund, warum Tap to Pay nicht geht
     * (z. B. SumUp-Anmeldung fehlgeschlagen). Nur zur Anzeige.
     */
    public ?string $tapToPayUnavailableReason = null;

    /*
     * Die Kartenzahlung wurde abgebrochen oder abgelehnt: der Fehler
     * erscheint dann als eigenes Popup „Zahlung abgebrochen“.
     */
    public bool $cardPaymentCanceled = false;

    /*
     * Meldung fürs Zahlungs-Popup. Eigenes Feld statt nur Fehlerbeutel:
     * Livewire leert den bei der nächsten Anfrage (z. B. Rückkehr aus
     * dem SumUp-Fenster), das Popup soll aber bis „OK“ stehen bleiben.
     */
    public ?string $paymentErrorMessage = null;

    public string $invoiceRecipientName = '';

    public string $invoiceRecipientAddress = '';

    public string $invoiceRecipientVatId = '';

    public ?int $printingReceiptPaymentId = null;

    /*
     * Trinkgeld für die nächste Kartenzahlung (zusätzlich abgebucht).
     */
    public float $tip = 0.0;

    public bool $showTip = false;

    public string $tipInput = '';

    /*
     * Rabatt-Popup (auf die aktuelle Auswahl).
     */
    public bool $showDiscount = false;

    public string $discountPercent = '';

    public string $discountReason = '';

    /*
     * Helfer-Popup: Suche per Name oder gescanntem Code.
     */
    public bool $showHelper = false;

    public string $helperSearch = '';

    public ?int $helperId = null;

    public function mount(Table $table): void
    {
        $this->table = $table;

        $this->loadOrder();
    }

    public function loadOrder(): void
    {
        $this->order = Order::query()
            ->with([
                'items.product',
                'payments',
            ])
            ->where('table_id', $this->table->id)
            ->where('status', Order::STATUS_OPEN)
            ->first();

        /*
         * Auswahl nach einem Reload bereinigen.
         */
        $this->sanitizeSelection();
    }

    public function getSelectedTotalProperty(): float
    {
        if (! $this->order) {
            return 0.0;
        }

        $total = 0.0;

        foreach ($this->selectedForPayment as $itemId => $quantity) {
            $item = $this->order->items
                ->firstWhere('id', (int) $itemId);

            if (! $item || $item->paid_at) {
                continue;
            }

            $payableQuantity = min(
                max(0, (int) $quantity),
                $item->open_quantity
            );

            $total += (float) $item->price
                * $payableQuantity;
        }

        return round($total, 2);
    }

    public function getOpenItemsProperty(): Collection
    {
        if (! $this->order) {
            return collect();
        }

        return $this->order->items
            ->filter(
                fn ($item) =>
                    $item->paid_at === null
                    && $item->open_quantity > 0
            )
            ->values();
    }

    public function addToPayment(int $itemId): void
    {
        $item = $this->openItems
            ->firstWhere('id', $itemId);

        if (! $item) {
            return;
        }

        $current = (int) (
            $this->selectedForPayment[$itemId] ?? 0
        );

        /*
         * Stornierte Mengen dürfen nicht ausgewählt werden.
         */
        if ($current >= $item->open_quantity) {
            return;
        }

        $this->selectedForPayment[$itemId] =
            $current + 1;

        $this->clearPaymentError();
    }

    public function removeFromPayment(int $itemId): void
    {
        if (! isset($this->selectedForPayment[$itemId])) {
            return;
        }

        $newQuantity =
            (int) $this->selectedForPayment[$itemId] - 1;

        if ($newQuantity <= 0) {
            unset($this->selectedForPayment[$itemId]);

            return;
        }

        $this->selectedForPayment[$itemId] =
            $newQuantity;
    }

    public function paySelected(
        string $method,
        PaymentService $paymentService
    ): void {
        if (! $this->order || ! $this->ensureDirectMethodAllowed($method)) {
            return;
        }

        $this->sanitizeSelection();

        if ($this->selectedForPayment === []) {
            $this->paymentError('Bitte mindestens eine Position auswählen.');

            return;
        }

        try {
            $payment = $paymentService->paySelection(
                $this->order,
                $this->selectedForPayment,
                $method,
                $this->invoiceRecipientPayload()
            );
        } catch (PaymentRejectedException $exception) {
            $this->paymentError($exception->getMessage());

            return;
        }

        if (! $payment) {
            $this->paymentError('Die Zahlung konnte nicht erstellt werden.');

            return;
        }

        $this->afterPayment($payment);
    }

    public function payOpen(
        string $method,
        PaymentService $paymentService
    ): void {
        if (! $this->order || ! $this->ensureDirectMethodAllowed($method)) {
            return;
        }

        try {
            $payment = $paymentService->payRemaining(
                $this->order,
                $method,
                $this->invoiceRecipientPayload()
            );
        } catch (PaymentRejectedException $exception) {
            $this->paymentError($exception->getMessage());

            return;
        }

        if (! $payment) {
            $this->paymentError('Es sind keine verrechenbaren Positionen mehr offen.');

            return;
        }

        $this->afterPayment($payment);
    }

    /**
     * Ob die Bestellung damit abgeschlossen ist, entscheidet der
     * PaymentService unter Tischsperre; hier wird nur das Ergebnis
     * übernommen. Die bezahlte Bestellung bleibt geladen, damit der
     * Beleg auf dem Erfolgsbildschirm noch gedruckt werden kann.
     */
    private function afterPayment(Payment $payment): void
    {
        $this->lastPayment = $payment;

        if ($payment->payment_method === Payment::CASH) {
            // Prüft, ob abgeschöpft werden soll (CashSkimReminder)
            $this->dispatch('cash-payment-booked');
        }

        if (PaymentReceiptService::automaticPrintFailed($payment)) {
            $this->addError(
                'receiptPrint',
                'Zahlung gebucht, aber der Beleg wurde nicht gedruckt: '
                .'Es ist kein aktiver Belegdrucker eingerichtet. '
                .'Bitte in den Einstellungen einen Belegdrucker wählen und den Beleg nachdrucken.'
            );
        }

        $this->selectedForPayment = [];

        $order = Order::query()
            ->with(['items.product', 'payments'])
            ->find($payment->order_id);

        if ($order?->status === Order::STATUS_PAID) {
            $this->order = $order;
            $this->paymentFinished = true;

            return;
        }

        $this->loadOrder();
    }

    /**
     * Druckt den Zahlungsbeleg für eine bereits erfasste Zahlung
     * sofort aus, unabhängig davon, ob der automatische Belegdruck
     * global deaktiviert ist. Damit muss dafür nicht erst die
     * Admin-Oberfläche geöffnet werden.
     */
    public function printReceipt(
        int $paymentId,
        PaymentReceiptService $receiptService
    ): void {
        $this->resetErrorBag('receiptPrint');

        $payment = $this->order?->payments
            ->firstWhere('id', $paymentId);

        if (! $payment) {
            $this->addError(
                'receiptPrint',
                'Die ausgewählte Zahlung gehört nicht zu dieser Bestellung.'
            );

            return;
        }

        $this->printingReceiptPaymentId = $payment->id;

        try {
            $output = $receiptService->reprint($payment);

            $isCopy = (bool) data_get($output->payload, 'is_copy', false);

            session()->flash(
                'success',
                ($isCopy ? 'Die Belegkopie' : 'Der Zahlungsbeleg')
                .' wurde an die Druckwarteschlange übergeben.'
            );
        } catch (Throwable $exception) {
            report($exception);

            $this->addError(
                'receiptPrint',
                $exception->getMessage()
            );
        } finally {
            $this->printingReceiptPaymentId = null;
        }
    }

    public function getTotalAmountProperty(): float
    {
        if (! $this->order) {
            return 0.0;
        }

        /*
         * Ursprünglich verrechenbarer Gesamtbetrag:
         * stornierte Mengen werden nicht eingerechnet.
         */
        return round(
            $this->order->items->sum(
                fn ($item) =>
                    (float) $item->price
                    * $item->open_quantity
            ),
            2
        );
    }

    public function getPaidAmountProperty(): float
    {
        if (! $this->order) {
            return 0.0;
        }

        /*
         * Zahlungen sind die verlässlichste Quelle
         * für den bereits bezahlten Betrag.
         */
        return round(
            (float) $this->order->payments->sum('amount'),
            2
        );
    }

    /**
     * Negativ, wenn nur noch Pfand auszuzahlen ist.
     */
    public function getOpenAmountProperty(): float
    {
        $open = round($this->totalAmount - $this->paidAmount, 2);

        // Ohne offene Pfandrückgabe nie negativ (z. B. Altdaten)
        if ($open < 0 && ! $this->openItems->contains(fn ($item) => (float) $item->price < 0)) {
            return 0.0;
        }

        return $open;
    }

    /**
     * @return array{name: ?string, address: ?string, vat_id: ?string}|null
     */
    private function invoiceRecipientPayload(): ?array
    {
        $name = trim($this->invoiceRecipientName) ?: null;
        $address = trim($this->invoiceRecipientAddress) ?: null;
        $vatId = trim($this->invoiceRecipientVatId) ?: null;

        if ($name === null && $address === null && $vatId === null) {
            return null;
        }

        return [
            'name' => $name,
            'address' => $address,
            'vat_id' => $vatId,
        ];
    }

    private function sanitizeSelection(): void
    {
        if (! $this->order) {
            $this->selectedForPayment = [];

            return;
        }

        $sanitized = [];

        foreach ($this->selectedForPayment as $itemId => $quantity) {
            $item = $this->order->items
                ->firstWhere('id', (int) $itemId);

            if (
                ! $item
                || $item->paid_at
                || $item->open_quantity <= 0
            ) {
                continue;
            }

            $quantity = min(
                max(0, (int) $quantity),
                $item->open_quantity
            );

            if ($quantity > 0) {
                $sanitized[(int) $itemId] = $quantity;
            }
        }

        $this->selectedForPayment = $sanitized;
    }

    /* ---------------- Rabatt ---------------- */

    public function getDiscountsEnabledProperty(): bool
    {
        return Setting::discountsEnabled();
    }

    public function openDiscount(): void
    {
        $this->sanitizeSelection();

        if ($this->selectedForPayment === []) {
            $this->paymentError('Für einen Rabatt zuerst die Positionen auswählen.');

            return;
        }

        $this->resetErrorBag(['discountPercent', 'discountReason']);
        $this->discountPercent = '';
        $this->discountReason = '';
        $this->showDiscount = true;
    }

    public function closeDiscount(): void
    {
        $this->showDiscount = false;
    }

    public function applyDiscount(DiscountService $discountService): void
    {
        if (! $this->order || ! $this->discountsEnabled) {
            return;
        }

        $percent = (int) $this->discountPercent;

        if ($percent < 1 || $percent > 100) {
            $this->addError('discountPercent', 'Bitte 1 bis 100 % angeben.');

            return;
        }

        if (mb_strlen(trim($this->discountReason)) < 3) {
            $this->addError('discountReason', 'Bitte eine Begründung angeben.');

            return;
        }

        $this->sanitizeSelection();

        try {
            $discountService->apply(
                $this->order,
                $this->selectedForPayment,
                $percent,
                $this->discountReason,
                EnsureFloorDevice::resolveDevice(request())?->id,
                auth()->id(),
            );
        } catch (PaymentRejectedException $exception) {
            $this->addError('discountReason', $exception->getMessage());

            return;
        }

        $this->showDiscount = false;
        $this->selectedForPayment = [];

        $order = Order::query()->with(['items.product', 'payments'])->find($this->order->id);

        // 100 % auf alles Offene: Bestellung ist damit erledigt
        if ($order?->status === Order::STATUS_PAID) {
            $this->order = $order;
            $this->paymentFinished = true;

            return;
        }

        $this->loadOrder();
    }

    /* ---------------- Helfer ---------------- */

    public function getHelpersAvailableProperty(): bool
    {
        return \App\Support\Features::enabled(\App\Support\Features::HELPERS)
            && Helper::query()->where('is_active', true)->exists();
    }

    public function openHelper(): void
    {
        if (! $this->helpersAvailable) {
            return;
        }

        $this->helperSearch = '';
        $this->helperId = null;
        $this->resetErrorBag('helper');
        $this->showHelper = true;
    }

    public function closeHelper(): void
    {
        $this->showHelper = false;
    }

    /**
     * Gescannter Code (Kamera, Hand-Scanner per Enter) oder Name: ein
     * exakter Code-Treffer wählt den Helfer direkt aus.
     */
    public function findHelper(?string $value = null): void
    {
        $value = Helper::normalizeCode($value ?? $this->helperSearch);
        $this->helperSearch = $value;
        $this->resetErrorBag('helper');

        $helper = Helper::findByCode($value);

        if ($helper) {
            $this->selectHelper($helper->id);

            return;
        }

        $matches = $this->helperMatches;

        if ($matches->count() === 1) {
            $this->selectHelper($matches->first()->id);
        } elseif ($matches->isEmpty() && $value !== '') {
            $this->addError('helper', 'Kein Helfer mit diesem Code oder Namen gefunden.');
        }
    }

    public function selectHelper(int $helperId): void
    {
        $helper = Helper::query()->find($helperId);

        if (! $helper || ! $helper->is_active) {
            $this->addError('helper', 'Dieser Helfer ist nicht aktiv.');

            return;
        }

        $this->helperId = $helper->id;
    }

    public function clearHelper(): void
    {
        $this->helperId = null;
        $this->helperSearch = '';
    }

    public function getHelperMatchesProperty(): Collection
    {
        $search = trim($this->helperSearch);

        if (mb_strlen($search) < 2) {
            return collect();
        }

        return Helper::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($search).'%'])
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    public function getSelectedHelperProperty(): ?Helper
    {
        return $this->helperId ? Helper::query()->find($this->helperId) : null;
    }

    public function getHelperRemainingProperty(): ?string
    {
        $helper = $this->selectedHelper;

        return $helper ? app(HelperService::class)->remainingLabel($helper) : null;
    }

    /**
     * Auswahl (selected) bzw. alles Offene (remaining) auf den Helfer buchen.
     */
    public function payHelper(string $mode, PaymentService $paymentService): void
    {
        if (! $this->order || ! $this->helperId) {
            $this->addError('helper', 'Bitte zuerst einen Helfer auswählen.');

            return;
        }

        $this->sanitizeSelection();

        if ($mode === 'selected' && $this->selectedForPayment === []) {
            $this->addError('helper', 'Bitte mindestens eine Position auswählen.');

            return;
        }

        try {
            $payment = $mode === 'selected'
                ? $paymentService->paySelection($this->order, $this->selectedForPayment, Payment::HELPER, helperId: $this->helperId)
                : $paymentService->payRemaining($this->order, Payment::HELPER, helperId: $this->helperId);
        } catch (PaymentRejectedException $exception) {
            $this->addError('helper', $exception->getMessage());

            return;
        }

        if (! $payment) {
            $this->addError('helper', 'Es sind keine verrechenbaren Positionen offen.');

            return;
        }

        $this->showHelper = false;
        $this->helperId = null;
        $this->helperSearch = '';

        $this->afterPayment($payment);
    }

    public function getCardPaymentEnabledProperty(): bool
    {
        // Im Trainingsmodus fließt kein echtes Geld
        return Setting::cardPaymentEnabled() && ! \App\Support\Training::active();
    }

    /*
     * Trinkgeld-Eingabe in der Kassa (nur bei Kartenzahlung).
     */
    public function getTipsEnabledProperty(): bool
    {
        return $this->cardPaymentEnabled && Setting::tipsEnabled();
    }

    /**
     * Betrag, auf den sich die Vorschläge beziehen: Auswahl, sonst Rest.
     */
    public function getTipBaseProperty(): float
    {
        return $this->selectedForPayment !== [] && $this->selectedTotal > 0
            ? round($this->selectedTotal, 2)
            : round(max(0, $this->openAmount), 2);
    }

    /**
     * „Aufrunden auf“: nächster ganzer, Fünfer- und Zehner-Betrag.
     *
     * @return list<float>
     */
    public function getTipRoundUpOptionsProperty(): array
    {
        $base = $this->tipBase;

        if ($base <= 0) {
            return [];
        }

        return collect([1, 5, 10])
            ->map(function (int $step) use ($base): float {
                $total = ceil(round($base / $step, 6)) * $step;

                return (float) ($total - $base < 0.005 ? $total + $step : $total);
            })
            ->unique()
            ->values()
            ->all();
    }

    public function openTip(): void
    {
        if (! $this->tipsEnabled) {
            return;
        }

        $this->resetErrorBag('tipInput');
        $this->tipInput = $this->tip > 0 ? number_format($this->tip, 2, ',', '') : '';
        $this->showTip = true;
    }

    public function closeTip(): void
    {
        $this->showTip = false;
    }

    /**
     * Gast nennt den Gesamtbetrag („mach 50“): Trinkgeld = Differenz.
     */
    public function setTipTotal(float $total): void
    {
        $this->storeTip(round($total - $this->tipBase, 2));
    }

    public function applyTip(): void
    {
        $value = str_replace(',', '.', trim($this->tipInput));

        if ($value === '') {
            $this->storeTip(0);

            return;
        }

        if (! is_numeric($value)) {
            $this->addError('tipInput', 'Bitte einen Betrag eingeben, z. B. 2,50.');

            return;
        }

        $this->storeTip(round((float) $value, 2));
    }

    public function clearTip(): void
    {
        $this->storeTip(0);
    }

    private function storeTip(float $tip): void
    {
        if ($tip < 0 || $tip > 500) {
            $this->addError('tipInput', 'Das Trinkgeld muss zwischen 0 und 500 € liegen.');

            return;
        }

        $this->tip = $tip;
        $this->showTip = false;
    }

    /*
     * An der stationären Kassa werden Bons verkauft, nicht eingelöst.
     */
    public function getVoucherPaymentEnabledProperty(): bool
    {
        return Setting::voucherPaymentEnabled()
            && ! $this->table->is_stationary;
    }

    /**
     * Kartenzahlungen laufen über das Terminal (startXCardPayment);
     * direkt verbuchen lassen sich nur Bar und – falls erlaubt – Bon.
     */
    private function ensureDirectMethodAllowed(string $method): bool
    {
        $allowed = $method === Payment::CASH
            || ($method === Payment::VOUCHER && $this->voucherPaymentEnabled);

        if (! $allowed) {
            $this->paymentError('Diese Zahlungsart ist nicht verfügbar.');
        }

        return $allowed;
    }

    private function ensureCardPaymentEnabled(): bool
    {
        if ($this->cardPaymentEnabled) {
            return true;
        }

        $this->paymentError('Kartenzahlung ist derzeit deaktiviert.');

        return false;
    }

    /**
     * Am Terminal zahlen geht nur, wenn dem Gerät eines zugeordnet ist
     * (bzw. genau eines existiert).
     */
    public function getCardReaderAvailableProperty(): bool
    {
        return CardReader::forDevice(
            EnsureFloorDevice::resolveDevice(request())
        ) !== null;
    }

    /**
     * Meldet die App (SumUp-SDK bereit). Steuert nur die Anzeige;
     * ob gezahlt wurde, prüft der Server immer selbst bei SumUp.
     */
    public function nativeTapToPayStatus(
        bool $available,
        ?string $message = null,
        ?bool $supported = null,
        ?bool $activated = null,
    ): void {
        $this->tapToPayAvailable = $available;
        // Ältere App-Versionen melden nur "available".
        $this->tapToPaySupported = $supported ?? $available;
        $this->tapToPayActivated = $activated ?? true;

        $reason = trim(strip_tags((string) $message));

        $this->tapToPayUnavailableReason = ! $available && $reason !== ''
            ? mb_substr($reason, 0, 200)
            : null;
    }

    /**
     * Tap to Pay ist am Server eingerichtet (Affiliate Key und SumUp
     * verbunden). Nur dann zeigt die Kasse den Knopf.
     */
    public function getTapToPayConfiguredProperty(): bool
    {
        if (! $this->cardPaymentEnabled) {
            return false;
        }

        try {
            // SumUp-Konto des Vereins, für den dieses Gerät kassiert
            $clubId = Club::collectorId(EnsureFloorDevice::resolveDevice(request())?->club_id);
            $oauth = app(SumUpOAuth::class)->forClub($clubId);

            return (string) app(SumUpSettings::class)->forClub($clubId)->get('affiliate_key') !== ''
                && $oauth->isConfigured()
                && $oauth->isConnected();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * Tap-to-Pay-Knopf, obwohl Tap to Pay gerade nicht geht: Grund
     * anzeigen und die App neu prüfen lassen (Apple: der Knopf wird
     * nie ausgeblendet oder ausgegraut).
     */
    public function tapToPayUnavailable(): void
    {
        $reason = $this->tapToPayUnavailableReason
            ?? 'Tap to Pay ist auf diesem Gerät gerade nicht bereit.';

        $this->paymentError('Tap to Pay nicht verfügbar: '.$reason);

        $this->dispatch('tap-to-pay-recheck');
    }

    public function startSelectedCardPayment(
        CardPaymentService $cardPaymentService,
        string $channel = CardPayment::CHANNEL_READER,
    ): void {
        if (! $this->order || ! $this->ensureCardPaymentEnabled()) {
            return;
        }

        $this->sanitizeSelection();

        if ($this->selectedForPayment === []) {
            $this->paymentError('Bitte mindestens eine Position auswählen.');

            return;
        }

        $amount = $this->selectedTotal;

        if ($amount < 0) {
            $this->paymentError('Pfand-Auszahlung nur bar möglich. Bitte „Bar“ wählen oder weitere Positionen dazunehmen.');

            return;
        }

        if ($amount == 0) {
            $this->paymentError('Der Zahlungsbetrag ist ungültig.');

            return;
        }

        $this->startCardPayment(
            $cardPaymentService,
            $channel,
            CardPayment::MODE_SELECTED,
            $this->selectedForPayment,
            $amount
        );
    }

    public function startRemainingCardPayment(
        CardPaymentService $cardPaymentService,
        string $channel = CardPayment::CHANNEL_READER,
    ): void {
        if (! $this->order || ! $this->ensureCardPaymentEnabled()) {
            return;
        }

        $amount = $this->openAmount;

        if ($amount < 0) {
            $this->paymentError('Pfand-Auszahlung nur bar möglich. Bitte „Rest · Bar“ wählen.');

            return;
        }

        if ($amount == 0) {
            $this->paymentError('Es sind keine offenen Positionen vorhanden.');

            return;
        }

        $this->startCardPayment(
            $cardPaymentService,
            $channel,
            CardPayment::MODE_REMAINING,
            [],
            $amount
        );
    }

    /**
     * Legt die Kartenzahlung an. Betrag und Positionen stehen damit
     * serverseitig fest. Terminal: der Betrag geht an das Solo.
     * Tap to Pay: die App startet das SumUp-SDK (Event an die WebView).
     * Das Ergebnis holt pollCardPayment() ab.
     *
     * @param  array<int|string, int>  $selection
     */
    private function startCardPayment(
        CardPaymentService $cardPaymentService,
        string $channel,
        string $mode,
        array $selection,
        float $amount
    ): void {
        $this->clearPaymentError();

        $tapToPay = $channel === CardPayment::CHANNEL_TAP_TO_PAY;

        try {
            $cardPayment = $tapToPay
                ? $cardPaymentService->startTapToPay(
                    $this->order,
                    $mode,
                    $selection,
                    $amount,
                    $this->invoiceRecipientPayload(),
                    tip: $this->tipsEnabled ? $this->tip : 0.0,
                )
                : $cardPaymentService->start(
                    $this->order,
                    $mode,
                    $selection,
                    $amount,
                    $this->invoiceRecipientPayload(),
                    tip: $this->tipsEnabled ? $this->tip : 0.0,
                );
        } catch (CardPaymentException $exception) {
            $this->paymentError($exception->getMessage());

            return;
        }

        $this->pendingCardPaymentId = $cardPayment->id;

        if ($tapToPay) {
            $this->dispatch(
                'tap-to-pay-start',
                payment: [
                    'requestId' => (string) $cardPayment->id,
                    'amountCents' => $cardPayment->chargeInCents(),
                    'currency' => $cardPayment->currency,
                    'foreignTransactionId' => $cardPayment->foreign_transaction_id,
                ],
            );
        }
    }

    /**
     * Die App meldet das Ende des Tap-to-Pay-Ablaufs.
     */
    public function tapToPayFinished(
        int $cardPaymentId,
        string $outcome,
        ?string $message,
        ?string $transactionCode,
        CardPaymentService $cardPaymentService
    ): void {
        $cardPayment = $this->pendingCardPayment;

        if (! $cardPayment || $cardPayment->id !== $cardPaymentId) {
            return;
        }

        if (! in_array($outcome, ['success', 'failed', 'canceled', 'unknown'], true)) {
            $outcome = 'unknown';
        }

        $cardPaymentService->reportTapToPayResult(
            $cardPayment,
            $outcome,
            $message !== null ? mb_substr($message, 0, 150) : null,
            $transactionCode
        );

        $this->pollCardPayment($cardPaymentService);
    }

    public function getPendingCardPaymentProperty(): ?CardPayment
    {
        if (! $this->pendingCardPaymentId || ! $this->order) {
            return null;
        }

        return CardPayment::query()
            ->with('cardReader')
            ->where('order_id', $this->order->id)
            ->find($this->pendingCardPaymentId);
    }

    /**
     * Wird während einer Kartenzahlung regelmäßig aufgerufen. Bei
     * Erfolg ist die Zahlung verbucht; bei Abbruch, Ablehnung oder
     * Erstattung bleiben die Positionen offen (z. B. für Bar).
     */
    public function pollCardPayment(
        CardPaymentService $cardPaymentService
    ): void {
        $cardPayment = $this->pendingCardPayment;

        if (! $cardPayment) {
            $this->pendingCardPaymentId = null;

            return;
        }

        $cardPayment = $cardPaymentService->sync($cardPayment);

        if ($cardPayment->isPending()) {
            return;
        }

        $this->pendingCardPaymentId = null;

        match ($cardPayment->status) {
            CardPayment::STATUS_COMPLETED => $this->cardPaymentSucceeded($cardPayment),

            CardPayment::STATUS_REFUNDED => $this->paymentError($cardPayment->failure_message ?? 'Die Kartenzahlung wurde erstattet.'),

            CardPayment::STATUS_REQUIRES_ATTENTION => $this->paymentError('Die Kartenzahlung wurde abgebucht, konnte aber nicht verbucht werden. Bitte Admin informieren (Übersicht im Admin).'),

            default => $this->cardPaymentFailed($cardPayment),
        };

        if ($cardPayment->status !== CardPayment::STATUS_COMPLETED) {
            $this->loadOrder();
        }
    }

    /** Fehler-Popup schließen. */
    public function dismissPaymentError(): void
    {
        $this->clearPaymentError();
    }

    private function clearPaymentError(): void
    {
        $this->resetErrorBag('payment');

        $this->paymentErrorMessage = null;
        $this->cardPaymentCanceled = false;
    }

    private function paymentError(string $message): void
    {
        $this->paymentErrorMessage = $message;

        $this->addError('payment', $message);
    }

    /**
     * Kurzes Erfolgs-Popup, damit der Kellner sieht, dass die
     * Kartenzahlung durch ist, auch wenn noch Positionen offen sind.
     */
    private function cardPaymentSucceeded(CardPayment $cardPayment): void
    {
        $tip = (float) ($cardPayment->payment?->tip_amount ?? 0);

        $this->dispatch(
            'card-payment-succeeded',
            amount: number_format((float) $cardPayment->amount + $tip, 2, ',', '.'),
            tip: $tip > 0 ? number_format($tip, 2, ',', '.') : null,
        );

        // Trinkgeld gilt nur für diese Zahlung
        $this->tip = 0.0;

        $this->afterPayment($cardPayment->payment);
    }

    private function cardPaymentFailed(CardPayment $cardPayment): void
    {
        $this->cardPaymentCanceled = true;

        $this->paymentError(
            ($cardPayment->failure_message ?? 'Kartenzahlung abgebrochen.')
            .' Es wurde nichts abgebucht.'
        );
    }

    public function cancelCardPayment(
        CardPaymentService $cardPaymentService
    ): void {
        if ($cardPayment = $this->pendingCardPayment) {
            $cardPaymentService->cancel($cardPayment);
        }
    }

    public function backToPos()
    {
        return redirect($this->backUrl);
    }

    /**
     * Rücksprung zur richtigen Kasse: stationäre Kassen zurück auf
     * ihr eigenes Produktraster, Kellner zur Tischauswahl.
     */
    public function getBackUrlProperty(): string
    {
        return $this->table->is_stationary
            ? route('pos.stationary', $this->table, false)
            : route('pos.index', [], false);
    }

    public function render()
    {
        return view('livewire.pos.checkout')
            ->layout('components.layouts.app');
    }
}
