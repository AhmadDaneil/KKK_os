<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateBillplzBalancePaymentService
{
    public const PAYABLE_STATUSES = ['DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING', 'PRINTED', 'READY_FOR_PACKING'];

    public function __construct(private BillplzPaymentGateway $gateway) {}

    public function create(Order $order, string $paymentMethod = BillplzPaymentMethod::BILLPLZ): string
    {
        if (! config('services.billplz.enabled')) {
            throw ValidationException::withMessages([
                'billplz' => 'Billplz payments are not enabled.',
            ]);
        }

        BillplzPaymentMethod::assertEnabled($paymentMethod);

        $checkout = DB::transaction(function () use ($order, $paymentMethod): array {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedOrder->status, self::PAYABLE_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'billplz' => 'The balance can only be paid after the artwork is approved.',
                ]);
            }

            $snapshot = $lockedOrder->pricingSnapshot()->lockForUpdate()->first();
            if ($snapshot === null || $snapshot->currency !== 'MYR') {
                throw ValidationException::withMessages([
                    'billplz' => 'The order price snapshot is unavailable for the balance payment.',
                ]);
            }

            $amount = (string) $snapshot->outstanding_amount;
            if ($this->toSen($amount) <= 0) {
                throw ValidationException::withMessages([
                    'billplz' => 'There is no remaining balance for this order.',
                ]);
            }

            $existing = PaymentTransaction::query()
                ->where('order_id', $lockedOrder->id)
                ->where('payment_type', 'BALANCE')
                ->where('status', 'PENDING')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($existing !== null) {
                if ($existing->currency !== $snapshot->currency || $this->toSen((string) $existing->amount) <= 0 || $this->toSen((string) $existing->amount) > $this->toSen($amount)) {
                    throw ValidationException::withMessages(['billplz' => 'The pending payment amount does not match the current remaining balance. Please contact Customer Service.']);
                }
                if ($existing->provider !== 'BILLPLZ') {
                    throw ValidationException::withMessages([
                        'billplz' => 'An existing balance payment is awaiting review. Please use that transaction.',
                    ]);
                }

                if (BillplzPaymentMethod::fromPayment($existing) !== $paymentMethod) {
                    throw ValidationException::withMessages([
                        'billplz' => 'A balance payment is already in progress with a different method. Continue that payment or wait for it to expire.',
                    ]);
                }

                $paymentUrl = $existing->metadata['billplz']['checkout_url'] ?? null;
                if (is_string($paymentUrl) && $paymentUrl !== '') {
                    return [
                        'payment' => $existing,
                        'payment_url' => $paymentUrl,
                        'should_create_bill' => false,
                    ];
                }

                throw ValidationException::withMessages([
                    'billplz' => 'The bill is being prepared. Please resume shortly.',
                ]);
            }

            $payment = $lockedOrder->payments()->create([
                'payment_type' => 'BALANCE',
                'provider' => 'BILLPLZ',
                'public_reference' => Str::random(48),
                'amount' => $amount,
                'currency' => $snapshot->currency,
                'status' => 'PENDING',
                'metadata' => [
                    'preserve_workflow_status' => ! in_array($lockedOrder->status, ['DESIGN_APPROVED', 'BALANCE_PENDING'], true),
                    'billplz' => [
                        'checkout_status' => 'CREATING',
                        'payment_method' => $paymentMethod,
                    ],
                ],
            ]);

            $payment->events()->create([
                'event_type' => 'BALANCE_PAYMENT_CREATED',
                'payload' => [
                    'provider' => 'BILLPLZ',
                    'amount' => $amount,
                    'currency' => $snapshot->currency,
                    'payment_method' => $paymentMethod,
                ],
                'occurred_at' => now(),
            ]);

            if (in_array($lockedOrder->status, ['DESIGN_APPROVED', 'BALANCE_PENDING'], true)) {
                $lockedOrder->update(['status' => 'BALANCE_PENDING']);
            }

            return [
                'payment' => $payment,
                'payment_url' => null,
                'should_create_bill' => true,
            ];
        }, 3);

        if (! $checkout['should_create_bill']) {
            return $checkout['payment_url'];
        }

        /** @var PaymentTransaction $payment */
        $payment = $checkout['payment'];

        try {
            $bill = $this->gateway->createPayment($payment);
        } catch (BillplzPaymentException $exception) {
            DB::transaction(function () use ($payment): void {
                $lockedPayment = PaymentTransaction::query()
                    ->whereKey($payment->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $metadata = $lockedPayment->metadata ?? [];
                $metadata['billplz']['checkout_status'] = 'FAILED';

                $lockedPayment->update([
                    'status' => 'FAILED',
                    'metadata' => $metadata,
                ]);
                $lockedPayment->events()->create([
                    'event_type' => 'BILLPLZ_BILL_CREATION_FAILED',
                    'occurred_at' => now(),
                ]);
            });

            throw ValidationException::withMessages([
                'billplz' => 'The payment could not be started. Please try again.',
            ]);
        }

        return DB::transaction(function () use ($payment, $bill): string {
            $lockedPayment = PaymentTransaction::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();
            $metadata = $lockedPayment->metadata ?? [];
            $metadata['billplz'] = array_merge($metadata['billplz'] ?? [], [
                'checkout_status' => 'READY',
                'checkout_url' => $bill['payment_url'],
            ]);

            $lockedPayment->update([
                'provider_reference' => $bill['provider_reference'],
                'metadata' => $metadata,
            ]);
            $lockedPayment->events()->create([
                'event_type' => 'BILLPLZ_BILL_CREATED',
                'payload' => ['bill_id' => $bill['provider_reference']],
                'occurred_at' => now(),
            ]);

            return $bill['payment_url'];
        }, 3);
    }

    private function toSen(string $amount): int
    {
        if (! preg_match('/^(0|[1-9]\d*)\.([0-9]{2})$/', $amount, $matches)) {
            throw ValidationException::withMessages([
                'billplz' => 'The balance amount in the price snapshot is invalid.',
            ]);
        }

        return ((int) $matches[1] * 100) + (int) $matches[2];
    }
}
