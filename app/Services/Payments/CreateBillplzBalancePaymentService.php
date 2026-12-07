<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateBillplzBalancePaymentService
{
    public const CONFIRMED_DESIGN_STATUSES = ['DETAILS_CONFIRMED', 'READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED'];

    public const PAYABLE_STATUSES = [...self::CONFIRMED_DESIGN_STATUSES, 'DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING', 'PRINTED', 'READY_FOR_PACKING'];

    public static function canStartFor(Order $order): bool
    {
        if (! in_array($order->status, self::PAYABLE_STATUSES, true)) {
            return false;
        }

        if (in_array($order->status, self::CONFIRMED_DESIGN_STATUSES, true)) {
            return $order->details_confirmed_at !== null && $order->booking_payment_status === 'PAID';
        }

        return true;
    }

    public function __construct(private BillplzPaymentGateway $gateway, private HandlePaymentCallbackService $callbacks) {}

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

            if (! self::canStartFor($lockedOrder)) {
                throw ValidationException::withMessages([
                    'billplz' => 'Confirm your order details and complete the deposit before paying the balance.',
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

            $pendingPayments = $lockedOrder->payments()
                ->where('payment_type', 'BALANCE')
                ->where('status', 'PENDING')
                ->lockForUpdate()
                ->get();

            foreach ($pendingPayments as $existing) {
                if ($existing->provider !== 'BILLPLZ') {
                    throw ValidationException::withMessages(['billplz' => 'An existing balance payment is pending. Please use that transaction.']);
                }
                if ($existing->currency !== $snapshot->currency || $this->toSen((string) $existing->amount) <= 0) {
                    throw ValidationException::withMessages(['billplz' => 'The pending payment currency or amount is invalid. Please contact Customer Service.']);
                }
                $paymentUrl = data_get($existing->metadata, 'billplz.checkout_url');
                if ($pendingPayments->count() === 1 && (string) $existing->amount === $amount
                    && BillplzPaymentMethod::fromPayment($existing) === $paymentMethod
                    && is_string($paymentUrl) && $paymentUrl !== '') {
                    return ['payment' => $existing, 'payment_url' => $paymentUrl, 'should_create_bill' => false];
                }
                if (blank($existing->provider_reference)) {
                    throw ValidationException::withMessages(['billplz' => 'The bill is being prepared. Please resume shortly.']);
                }

                try {
                    $verified = $this->gateway->retrievePaymentStatus($existing);
                    if ($verified['status'] === 'PAID') {
                        $this->callbacks->handle($verified);
                        $snapshot->refresh();
                        $amount = (string) $snapshot->outstanding_amount;
                        if ($this->toSen($amount) <= 0) {
                            return [
                                'payment' => $existing,
                                'payment_url' => route('payments.balance.return', ['reference' => $existing->public_reference]),
                                'should_create_bill' => false,
                            ];
                        }

                        continue;
                    }
                    if ($verified['status'] !== 'CANCELLED') {
                        $this->gateway->cancelUnpaidPayment($existing);
                    }
                } catch (BillplzPaymentException) {
                    throw ValidationException::withMessages(['billplz' => 'The existing payment could not be refreshed. Please try again shortly.']);
                }

                $metadata = $existing->metadata ?? [];
                $metadata['billplz']['checkout_status'] = 'SUPERSEDED';
                $existing->update(['status' => 'FAILED', 'metadata' => $metadata]);
                $existing->events()->create([
                    'event_type' => 'BALANCE_PAYMENT_SUPERSEDED',
                    'payload' => ['replacement_amount' => $amount, 'payment_method' => $paymentMethod],
                    'occurred_at' => now(),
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
                    'early_balance_payment' => in_array($lockedOrder->status, self::CONFIRMED_DESIGN_STATUSES, true),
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
