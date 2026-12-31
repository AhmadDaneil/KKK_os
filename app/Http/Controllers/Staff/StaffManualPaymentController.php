<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\Orders\ActivateCustomerDashboardService;
use App\Services\Orders\AdvancePaidConfirmedOrderToDesignService;
use App\Services\Orders\ResolveBookingAmountService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use App\Services\Printing\InitializePrintJobsForOrderService;
use App\Services\Printing\SyncOrderPrintStatusService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StaffManualPaymentController extends Controller
{
    public function store(
        Request $request,
        Order $order,
        ResolveBookingAmountService $bookingAmount,
        ActivateCustomerDashboardService $dashboard,
        SynchronizeOrderFinancialsService $financials,
        AdvancePaidConfirmedOrderToDesignService $design,
        InitializePrintJobsForOrderService $initializePrint,
        SyncOrderPrintStatusService $syncPrint,
    ): RedirectResponse {
        $this->authorizeStaff($request);
        $validated = $request->validate([
            'payment_type' => ['required', 'in:BOOKING_DEPOSIT,FULL_PAYMENT,BALANCE'],
            'full_payment_amount' => ['required_if:payment_type,FULL_PAYMENT', 'nullable', 'regex:/\A(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/'],
            'method' => ['required', 'in:QR Payment,Online Transaction'],
            'payment_date' => ['required', 'date'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);

        $paymentDate = Carbon::parse($validated['payment_date'], config('app.display_timezone'))->utc();
        if ($paymentDate->isFuture()) {
            throw ValidationException::withMessages([
                'payment_date' => 'The payment date must be now or earlier in the displayed time zone.',
            ]);
        }

        $file = $request->file('receipt');
        $path = $file->store('manual-payment-receipts', 'local');

        try {
            DB::transaction(function () use ($request, $order, $validated, $paymentDate, $file, $path, $bookingAmount, $dashboard, $financials, $design, $initializePrint, $syncPrint): void {
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $selection = $validated['payment_type'];
                $type = $selection === 'FULL_PAYMENT'
                    ? ($locked->booking_payment_status === 'PAID' ? 'BALANCE' : 'BOOKING_DEPOSIT')
                    : $selection;

                $existing = $locked->payments()->where('payment_type', $type)
                    ->whereIn('status', $type === 'BOOKING_DEPOSIT' ? ['PAID', 'PENDING'] : ['PENDING'])->lockForUpdate()->get();
                if ($locked->isTerminalOperationalStatus() || $existing->count() > 1 || $existing->contains('status', 'PAID')) {
                    throw ValidationException::withMessages(['payment' => 'This payment cannot be approved again.']);
                }

                if ($type === 'BOOKING_DEPOSIT') {
                    abort_unless($locked->booking_payment_status !== 'PAID' && in_array($locked->status, ['DETAILS_INCOMPLETE', 'DETAILS_CONFIRMED'], true), 422);
                    $amount = $bookingAmount->resolve($locked);
                    if ($selection === 'FULL_PAYMENT') {
                        $fullAmount = number_format((float) $validated['full_payment_amount'], 2, '.', '');
                        if ((int) round((float) $fullAmount * 100) < (int) round((float) $amount['amount'] * 100)) {
                            throw ValidationException::withMessages(['full_payment_amount' => 'Full payment must be at least the required booking deposit.']);
                        }
                        $snapshot = $locked->pricingSnapshot()->lockForUpdate()->first();
                        if ($snapshot && $fullAmount !== (string) $snapshot->outstanding_amount) {
                            throw ValidationException::withMessages(['full_payment_amount' => 'Full payment must match the outstanding order balance.']);
                        }
                        $amount['amount'] = $fullAmount;
                    }
                } else {
                    $snapshot = $locked->pricingSnapshot()->lockForUpdate()->firstOrFail();
                    abort_unless($locked->booking_payment_status === 'PAID' && in_array($locked->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED', 'DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING', 'PRINTED', 'READY_FOR_PACKING', 'PACKING', 'PACKED', 'READY_FOR_FULFILMENT', 'READY_FOR_PICKUP', 'READY_TO_SHIP', 'SHIPPED', 'COMPLETED'], true) && (float) $snapshot->outstanding_amount > 0, 422);
                    $amount = ['amount' => $snapshot->outstanding_amount, 'currency' => $snapshot->currency];
                    if ($selection === 'FULL_PAYMENT' && number_format((float) $validated['full_payment_amount'], 2, '.', '') !== (string) $amount['amount']) {
                        throw ValidationException::withMessages(['full_payment_amount' => 'Full payment must match the outstanding order balance.']);
                    }
                }

                $payment = $existing->first();
                if ($payment && $payment->provider !== 'MANUAL') {
                    throw ValidationException::withMessages(['payment' => 'An online payment is pending. Resolve it before approving a manual payment.']);
                }
                if ($payment && ($payment->currency !== $amount['currency'] || (float) $payment->amount !== (float) $amount['amount'])) {
                    throw ValidationException::withMessages(['payment' => 'The pending payment amount does not match the required amount.']);
                }
                $metadata = array_merge($payment?->metadata ?? [], [
                    'manual_payment_selection' => $selection,
                    'manual_method' => $validated['method'],
                    'receipt_path' => $path,
                    'receipt_original_name' => $file->getClientOriginalName(),
                    'receipt_mime_type' => $file->getMimeType(),
                    'reviewed_by_user_id' => $request->user()->id,
                    'reviewed_at' => now()->toIso8601String(),
                ]);
                $values = [
                    'status' => 'PAID',
                    'paid_at' => $paymentDate,
                    'metadata' => $metadata,
                ];
                if ($payment) {
                    $payment->update($values);
                } else {
                    $payment = $locked->payments()->create([
                        'payment_type' => $type,
                        'provider' => 'MANUAL',
                        'public_reference' => Str::random(48),
                        'amount' => $amount['amount'],
                        'currency' => $amount['currency'],
                        ...$values,
                    ]);
                }
                $payment->events()->create(['event_type' => 'MANUAL_PAYMENT_APPROVED', 'payload' => ['actor_user_id' => $request->user()->id], 'occurred_at' => now()]);

                if ($type === 'BOOKING_DEPOSIT') {
                    $locked->update([
                        'booking_payment_status' => 'PAID',
                        'payment_plan' => $selection === 'FULL_PAYMENT' ? 'FULL' : 'DEPOSIT',
                        'wabot_active_booking_key' => null,
                    ]);
                    $dashboard->activate($locked, $payment);
                    $financials->synchronize($locked);
                    $design->advance($locked, 'MANUAL_PAYMENT_APPROVED', $request->user()->id, $request->routeIs('admin.*') ? 'ADMIN' : 'STAFF', ['payment_transaction_id' => $payment->id]);
                } else {
                    $financials->synchronize($locked);
                    if (in_array($locked->status, ['DESIGN_APPROVED', 'BALANCE_PENDING'], true)) {
                        $locked->update(['status' => 'PAID']);
                        $initializePrint->initialize($locked->fresh());
                        $syncPrint->sync($locked->fresh());
                    }
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Manual payment approved.');
    }

    public function receipt(Request $request, PaymentTransaction $payment): StreamedResponse
    {
        $this->authorizeStaff($request);
        abort_unless(! empty($payment->metadata['manual_method']), 404);
        $metadata = $payment->metadata ?? [];
        $path = $metadata['receipt_path'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'receipt', [
            'Content-Type' => $metadata['receipt_mime_type'] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()?->isAdmin() || $request->user()?->isCustomerService(), 403);
    }
}
