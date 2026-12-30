<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentTransaction extends Model
{
    protected $fillable = [
        'order_id',
        'payment_type',
        'provider',
        'provider_reference',
        'public_reference',
        'amount',
        'currency',
        'status',
        'metadata',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'metadata' => 'array',
        'paid_at' => 'datetime',
    ];

    public function billplzReceiptUrl(): ?string
    {
        if ($this->provider !== 'BILLPLZ' || $this->status !== 'PAID'
            || ! is_string($this->provider_reference)
            || preg_match('/\A[A-Za-z0-9]{1,128}\z/', $this->provider_reference) !== 1) {
            return null;
        }

        $sourceUrl = data_get($this->metadata, 'billplz.checkout_url')
            ?: config('services.billplz.base_url');

        if (! is_string($sourceUrl) || parse_url($sourceUrl, PHP_URL_SCHEME) !== 'https') {
            return null;
        }

        $host = parse_url($sourceUrl, PHP_URL_HOST);
        if (! in_array($host, ['www.billplz.com', 'www.billplz-sandbox.com'], true)) {
            return null;
        }

        return "https://{$host}/bills/{$this->provider_reference}";
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function events()
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
