<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Audit-Eintrag: wer (Benutzer/Gerät) hat wann was getan.
 * Einträge werden ausschließlich über den ActivityLogger angelegt
 * und sind danach unveränderlich.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const ORDER_BOOKED = 'order.booked';

    public const ITEM_CANCELLED = 'order_item.cancelled';

    public const PAYMENT_CREATED = 'payment.created';

    public const CARD_PAYMENT_REFUNDED = 'card_payment.refunded';

    public const DAILY_CLOSING_CREATED = 'daily_closing.created';

    public const DAILY_CLOSING_SENT = 'daily_closing.sent';

    public const DEVICE_APPROVED = 'device.approved';

    public const DEVICE_BLOCKED = 'device.blocked';

    public const DEVICE_RENAMED = 'device.renamed';

    public const DEVICE_DELETED = 'device.deleted';

    public const DEVICE_PROTECTION_CHANGED = 'device.protection';

    public const CARD_READER_PAIRED = 'card_reader.paired';

    public const CARD_READER_REMOVED = 'card_reader.removed';

    public const SUMUP_CONNECTED = 'sumup.connected';

    public const SUMUP_DISCONNECTED = 'sumup.disconnected';

    public const TAP_TO_PAY_ACTIVATION = 'sumup.tap_to_pay_activation';

    public const PRODUCT_CREATED = 'product.created';

    public const PRODUCT_UPDATED = 'product.updated';

    public const PRODUCT_DELETED = 'product.deleted';

    public const PRODUCT_AVAILABILITY_CHANGED = 'product.availability';

    public const PRODUCTION_ITEM_COMPLETED = 'production.item_completed';

    public const PRODUCTION_ITEM_REOPENED = 'production.item_reopened';

    public const PRODUCTION_JOB_COMPLETED = 'production.job_completed';

    public const PRODUCTION_PRINT_RETRIED = 'production.print_retried';

    public const PRODUCTION_PRINT_TAKEN_OVER = 'production.print_taken_over';

    public const SETTINGS_UPDATED = 'settings.updated';

    public const USER_CREATED = 'user.created';

    public const USER_UPDATED = 'user.updated';

    public const USER_DELETED = 'user.deleted';

    public const SYSTEM_RESET = 'system.reset';

    public const UPDATE_REQUESTED = 'system.update_requested';

    public const FAILED_JOBS_HANDLED = 'system.failed_jobs';

    public const BACKUP_CREATED = 'system.backup';

    public const STAFF_MESSAGE_SENT = 'staff_message.sent';

    public const DISCOUNT_GRANTED = 'order_item.discount';

    public const CASH_FLOAT_ISSUED = 'cash_count.float';

    public const CASH_COUNTED = 'cash_count.counted';

    public const CASH_SKIMMED = 'cash_count.skimmed';

    public const HELPER_CHANGED = 'helper.changed';

    public const TRAINING_CHANGED = 'training.changed';

    public const PRICE_PROMOTION_CHANGED = 'price_promotion.changed';

    public const EVENT_CHANGED = 'event.changed';

    public const EVENT_REPORT_SENT = 'event.report_sent';

    public const RKSV = 'rksv.changed';

    public const ACCOUNTING = 'accounting.export';

    public const LOGIN = 'auth.login';

    public const LOGIN_FAILED = 'auth.failed';

    public const PASSWORD_RESET_REQUESTED = 'auth.password_reset_requested';

    public const PASSWORD_RESET = 'auth.password_reset';

    public const LOGOUT = 'auth.logout';

    /**
     * Anzeigenamen je Ereignistyp, zugleich die Filterliste im Admin.
     *
     * @return array<string, string>
     */
    public static function eventLabels(): array
    {
        return [
            self::ORDER_BOOKED => 'Bonierung',
            self::ITEM_CANCELLED => 'Storno',
            self::PAYMENT_CREATED => 'Zahlung',
            self::CARD_PAYMENT_REFUNDED => 'Kartenzahlung erstattet',
            self::DAILY_CLOSING_CREATED => 'Tagesabschluss',
            self::DAILY_CLOSING_SENT => 'Tagesabschluss versendet',
            self::DEVICE_APPROVED => 'Gerät freigegeben',
            self::DEVICE_BLOCKED => 'Gerät gesperrt',
            self::DEVICE_RENAMED => 'Gerät umbenannt',
            self::DEVICE_DELETED => 'Gerät gelöscht',
            self::DEVICE_PROTECTION_CHANGED => 'Löschsperre geändert',
            self::CARD_READER_PAIRED => 'Kartenterminal gekoppelt',
            self::CARD_READER_REMOVED => 'Kartenterminal entfernt',
            self::SUMUP_CONNECTED => 'SumUp verbunden',
            self::SUMUP_DISCONNECTED => 'SumUp getrennt',
            self::TAP_TO_PAY_ACTIVATION => 'Tap-to-Pay-Freigabe',
            self::PRODUCT_CREATED => 'Produkt angelegt',
            self::PRODUCT_UPDATED => 'Produkt geändert',
            self::PRODUCT_DELETED => 'Produkt gelöscht',
            self::PRODUCT_AVAILABILITY_CHANGED => 'Artikel gesperrt/Bestand',
            self::PRODUCTION_ITEM_COMPLETED => 'Küche: Position fertig',
            self::PRODUCTION_ITEM_REOPENED => 'Küche: Position zurückgesetzt',
            self::PRODUCTION_JOB_COMPLETED => 'Küche: Bon abgeschlossen',
            self::PRODUCTION_PRINT_RETRIED => 'Küche: Druck wiederholt',
            self::PRODUCTION_PRINT_TAKEN_OVER => 'Küche: Bon ohne Druck übernommen',
            self::SETTINGS_UPDATED => 'Einstellungen',
            self::USER_CREATED => 'Benutzer angelegt',
            self::USER_UPDATED => 'Benutzer geändert',
            self::USER_DELETED => 'Benutzer gelöscht',
            self::SYSTEM_RESET => 'System-Reset',
            self::UPDATE_REQUESTED => 'Software-Update',
            self::FAILED_JOBS_HANDLED => 'Fehlgeschlagene Jobs',
            self::BACKUP_CREATED => 'Datensicherung',
            self::STAFF_MESSAGE_SENT => 'Nachricht gesendet',
            self::DISCOUNT_GRANTED => 'Rabatt',
            self::CASH_FLOAT_ISSUED => 'Wechselgeld ausgegeben',
            self::CASH_COUNTED => 'Kassensturz',
            self::CASH_SKIMMED => 'Abschöpfung',
            self::HELPER_CHANGED => 'Helfer geändert',
            self::TRAINING_CHANGED => 'Trainingsmodus',
            self::PRICE_PROMOTION_CHANGED => 'Preisaktion geändert',
            self::EVENT_CHANGED => 'Veranstaltung geändert',
            self::EVENT_REPORT_SENT => 'Veranstaltungsbericht gesendet',
            self::RKSV => 'RKSV',
            self::ACCOUNTING => 'Buchhaltungs-Export',
            self::LOGIN => 'Anmeldung',
            self::LOGIN_FAILED => 'Anmeldung fehlgeschlagen',
            self::PASSWORD_RESET_REQUESTED => 'Passwort-Link gesendet',
            self::PASSWORD_RESET => 'Passwort zurückgesetzt',
            self::LOGOUT => 'Abmeldung',
        ];
    }

    public static function eventLabel(string $event): string
    {
        return self::eventLabels()[$event] ?? $event;
    }

    protected $fillable = [
        'event',
        'description',
        'subject_type',
        'subject_id',
        'user_id',
        'user_name',
        'device_id',
        'device_name',
        'ip_address',
        'properties',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Audit-Einträge sind unveränderlich.');
        });

        static::deleting(function (): void {
            throw new LogicException('Audit-Einträge sind unveränderlich.');
        });
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    public function getActorLabelAttribute(): string
    {
        return collect([$this->user_name, $this->device_name])
            ->filter()
            ->implode(' · ') ?: 'System';
    }
}
