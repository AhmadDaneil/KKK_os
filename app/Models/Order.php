<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class Order extends Model
{
    use HasFactory;

    public function scopeDigitalDesignNotStarted(Builder $query): Builder
    {
        return $query->whereDoesntHave('statusEvents', fn ($events) => $events->where('event_type', 'DIGITAL_DESIGNER_CLAIMED'))
            ->where(fn ($orders) => $orders->whereNull('digital_designer_assigned_user_id')
                ->orWhereHas('statusEvents', fn ($events) => $events->where('event_type', 'DIGITAL_DESIGNER_AUTO_ASSIGNED')));
    }

    public function scopeDigitalDesignInProcess(Builder $query): Builder
    {
        return $query->whereNotNull('digital_designer_assigned_user_id')
            ->where(fn ($orders) => $orders->whereDoesntHave('statusEvents', fn ($events) => $events->where('event_type', 'DIGITAL_DESIGNER_AUTO_ASSIGNED'))
                ->orWhereHas('statusEvents', fn ($events) => $events->where('event_type', 'DIGITAL_DESIGNER_CLAIMED')));
    }

    public const STATUS_FILTER_NOT_COMPLETED = 'NOT_COMPLETED';

    public const TERMINAL_OPERATIONAL_STATUSES = [
        'CANCELLED',
        'ARCHIVED',
    ];

    protected $fillable = [
        'order_id',
        'customer_reference',
        'source',
        'source_reference',
        'wabot_conversation_id',
        'wabot_active_booking_key',
        'wabot_channel',
        'serving_phone_number',
        'wabot_idempotency_key',
        'wabot_package_code',
        'package_count',
        'has_second_couple',
        'payment_plan',
        'package_type',
        'package_format',
        'first_event_side',
        'jumlah_hantaran',
        'customer_name',
        'customer_email',
        'customer_phone',
        'booking_payment_status',
        'status',
        'printing_assigned_user_id',
        'packing_assigned_user_id',
        'digital_designer_assigned_user_id',
        'designer_name_id',
        'designer_claimed_at',
        'digital_design_completed_at',
        'details_confirmed_at',
        'dashboard_activated_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (Order $order): void {
            if (! $order->isDirty('status')) {
                return;
            }

            $fromStatus = (string) $order->getOriginal('status');
            $toStatus = (string) $order->status;

            if (in_array($fromStatus, self::TERMINAL_OPERATIONAL_STATUSES, true) && $toStatus !== $fromStatus) {
                throw new RuntimeException(
                    "Order {$order->order_id} is {$fromStatus} and cannot transition to {$toStatus}."
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'package_count' => 'integer',
            'has_second_couple' => 'boolean',
            'details_confirmed_at' => 'datetime',
            'dashboard_activated_at' => 'datetime',
            'digital_design_completed_at' => 'datetime',
            'designer_claimed_at' => 'datetime',
            'card_quantity' => 'integer',
        ];
    }

    public function isTerminalOperationalStatus(): bool
    {
        return in_array($this->status, self::TERMINAL_OPERATIONAL_STATUSES, true);
    }

    public function isUnpaidBooking(): bool
    {
        return in_array($this->source, ['WABOT', 'STAFF'], true)
            && $this->booking_payment_status !== 'PAID';
    }

    public function isAssignmentLocked(): bool
    {
        return $this->status === 'COMPLETED' || $this->isTerminalOperationalStatus();
    }

    public function scopeAwaitingDesignQueue(Builder $query): Builder
    {
        return $query
            ->where('status', 'DETAILS_CONFIRMED')
            ->where('booking_payment_status', 'PAID')
            ->whereDoesntHave('designJobs');
    }

    public function scopeAwaitingDesignerAssignment(Builder $query): Builder
    {
        return $query
            ->whereIn('status', ['BOOKED', 'DEPOSIT_PAID', 'DETAILS_CONFIRMED', 'READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED'])
            ->where(function (Builder $pendingOrders): void {
                $pendingOrders->whereDoesntHave('designJobs')
                    ->orWhereHas('designJobs', fn (Builder $designJobs) => $designJobs
                        ->whereNull('assigned_user_id')
                        ->whereIn('status', ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED']));
            });
    }

    public function customerBrand(): string
    {
        $channel = (string) $this->wabot_channel;

        return array_key_exists($channel, (array) config('kingkadkahwin.booking.whatsapp_channels', []))
            ? $channel
            : 'kingkadkahwin';
    }

    public function displayCustomerReference(): ?string
    {
        $reference = strtoupper(trim((string) $this->customer_reference));

        if ($reference === '') {
            return null;
        }

        $channel = (string) ($this->wabot_channel ?: '');
        $channels = array_values(array_unique(array_filter([
            $channel,
            ...array_keys((array) config('kingkadkahwin.booking.reference_prefix_aliases', [])),
        ])));

        foreach ($channels as $candidateChannel) {
            $prefix = strtoupper((string) config("kingkadkahwin.booking.reference_prefixes.{$candidateChannel}", ''));

            foreach ((array) config("kingkadkahwin.booking.reference_prefix_aliases.{$candidateChannel}", []) as $legacyPrefix) {
                $legacyPrefix = strtoupper((string) $legacyPrefix);

                if ($prefix !== '' && preg_match('/^'.preg_quote($legacyPrefix, '/').'((?:\\d{6}-\\d{3}))$/', $reference, $matches) === 1) {
                    return $prefix.$matches[1];
                }
            }
        }

        return $reference;
    }

    /** @return list<string> */
    public static function customerReferenceLookupCandidates(string $reference): array
    {
        $reference = strtoupper(trim($reference));
        $candidates = [$reference];

        foreach ((array) config('kingkadkahwin.booking.reference_prefixes', []) as $channel => $prefix) {
            $prefix = strtoupper((string) $prefix);

            if ($prefix !== '' && preg_match('/^'.preg_quote($prefix, '/').'((?:\\d{6}-\\d{3}))$/', $reference, $matches) === 1) {
                foreach ((array) config("kingkadkahwin.booking.reference_prefix_aliases.{$channel}", []) as $legacyPrefix) {
                    $candidates[] = strtoupper((string) $legacyPrefix).$matches[1];
                }
            }

            foreach ((array) config("kingkadkahwin.booking.reference_prefix_aliases.{$channel}", []) as $legacyPrefix) {
                $legacyPrefix = strtoupper((string) $legacyPrefix);

                if (preg_match('/^'.preg_quote($legacyPrefix, '/').'((?:\\d{6}-\\d{3}))$/', $reference, $matches) === 1) {
                    $candidates[] = $prefix.$matches[1];
                }
            }
        }

        return array_values(array_unique($candidates));
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(OrderAccessToken::class, 'order_fk');
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class);
    }

    public function couples()
    {
        return $this->hasMany(OrderCouple::class);
    }

    public function packageSides()
    {
        return $this->hasMany(OrderPackageSide::class);
    }

    public function fulfilment()
    {
        return $this->hasOne(OrderFulfilment::class);
    }

    public function confirmation()
    {
        return $this->hasOne(OrderConfirmation::class);
    }

    public function mergeJobs()
    {
        return $this->hasMany(MergeJob::class);
    }

    public function designJobs()
    {
        return $this->hasMany(DesignJob::class);
    }

    public function designerName()
    {
        return $this->belongsTo(DesignerName::class)->withTrashed();
    }

    public function payments()
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function pricingSnapshot()
    {
        return $this->hasOne(OrderPricingSnapshot::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function printJobs()
    {
        return $this->hasMany(PrintJob::class);
    }

    public function printingAssignedUser()
    {
        return $this->belongsTo(User::class, 'printing_assigned_user_id');
    }

    public function packingAssignedUser()
    {
        return $this->belongsTo(User::class, 'packing_assigned_user_id');
    }

    public function digitalDesignerAssignedUser()
    {
        return $this->belongsTo(User::class, 'digital_designer_assigned_user_id');
    }

    public function packingJob()
    {
        return $this->hasOne(PackingJob::class);
    }

    public function fulfilmentJob()
    {
        return $this->hasOne(FulfilmentJob::class);
    }

    public function progressUpdates()
    {
        return $this->hasMany(OrderProgressUpdate::class);
    }
}
