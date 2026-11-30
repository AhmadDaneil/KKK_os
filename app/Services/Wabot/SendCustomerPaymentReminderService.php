<?php

namespace App\Services\Wabot;

use App\Models\Order;
use App\Models\User;
use App\Models\WabotMessageLog;
use App\Services\Orders\NormalizeCustomerPhoneService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SendCustomerPaymentReminderService
{
    public function __construct(
        private WabotService $wabot,
        private NormalizeCustomerPhoneService $phones,
        private SynchronizeOrderFinancialsService $financials,
    ) {}

    public function send(Order $order, User $actor, string $requestId): WabotMessageLog
    {
        abort_unless($actor->isCustomerService(), 403);
        $testMode = (bool) config('services.wabot.payment_reminders.test_mode');
        $channel = $testMode ? 'royalicious' : (string) config('services.wabot.payment_reminders.channel', 'kingkadkahwin');
        if (! config('services.wabot.payment_reminders.enabled')
            || ! filled(config("services.wabot.channels.{$channel}.instance_id"))
            || ! filled(config("services.wabot.channels.{$channel}.access_token"))) {
            $this->reject('Sambungan Wabot untuk Payment Reminder belum diaktifkan.');
        }

        $prepared = DB::transaction(function () use ($order, $actor, $requestId, $testMode, $channel): array {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $type = 'PAYMENT_REMINDER_'.str_replace('-', '', $requestId);
            $existing = WabotMessageLog::query()->where('order_id', $order->id)->where('message_type', $type)->first();
            if ($existing !== null) {
                return ['log' => $existing, 'send' => false];
            }

            if ($order->isAssignmentLocked() || $order->payment_plan !== 'DEPOSIT' || $order->booking_payment_status !== 'PAID') {
                $this->reject('Reminder hanya untuk tempahan deposit yang masih aktif.');
            }
            $deposit = $order->payments()->where('payment_type', 'BOOKING_DEPOSIT')->where('status', 'PAID')
                ->where('currency', 'MYR')->where('amount', '>', 0)->first();
            if ($deposit === null) {
                $this->reject('Bayaran deposit belum disahkan.');
            }
            $jobs = $order->designJobs()->with('events')->get();
            if ($jobs->count() !== (int) $order->package_count || $jobs->contains(fn ($job): bool => $job->status !== 'DESIGN_APPROVED')
                || ! in_array($order->status, ['DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING', 'PRINTED', 'READY_FOR_PACKING', 'PACKING', 'PACKED', 'READY_FOR_FULFILMENT', 'READY_FOR_PICKUP', 'SHIPPED'], true)) {
                $this->reject('Reminder hanya boleh dihantar selepas semua design diluluskan atau Mark as Done.');
            }
            $approvalTimes = $jobs->map(fn ($job) => $job->events->where('to_status', 'DESIGN_APPROVED')->sortByDesc('occurred_at')->first()?->occurred_at)->filter();
            if (! $testMode && ($approvalTimes->count() !== $jobs->count()
                || CarbonImmutable::parse($approvalTimes->max())->addHours(48)->isFuture())) {
                $this->reject('Reminder boleh dihantar selepas 48 jam daripada semua design diluluskan.');
            }

            $this->financials->synchronize($order);
            $snapshot = $order->pricingSnapshot()->first();
            if ($snapshot === null || $snapshot->currency !== 'MYR' || (float) $snapshot->outstanding_amount <= 0) {
                $this->reject('Tiada baki bayaran untuk diingatkan.');
            }
            $recent = WabotMessageLog::query()->where('order_id', $order->id)
                ->where('message_type', 'like', 'PAYMENT_REMINDER_%')
                ->where(function ($query): void {
                    $query->whereIn('status', ['PENDING', 'SENDING', 'UNKNOWN'])
                        ->orWhere('sent_at', '>', now()->subMinute());
                })->exists();
            if ($recent) {
                $this->reject('Reminder baru dihantar atau sedang disemak. Sila semak rekod penghantaran sebelum mencuba lagi.');
            }

            $phone = $this->phones->normalize((string) $order->customer_phone);
            $amount = (string) $snapshot->outstanding_amount;
            $reference = $order->displayCustomerReference() ?: $order->order_id;
            $url = route('public.orders.progress', ['order_id' => $order->order_id]);
            $message = ($testMode ? "[UJIAN ROYALICIOUS]\n\n" : '')
                ."Salam {$order->customer_name}, design tempahan anda telah siap.\n\n"
                ."No. tempahan: {$reference}\n"
                .'Baki bayaran: RM '.number_format((float) $amount, 2)." (termasuk Add-On, jika ada).\n\n"
                ."Deposit anda telah diterima. Mohon jelaskan baki melalui pautan berikut:\n{$url}\n\n"
                .'Jika anda sudah membuat bayaran, sila abaikan mesej ini sementara pengesahan diproses. Terima kasih daripada KingKadKahwin.';
            $log = WabotMessageLog::create([
                'order_id' => $order->id, 'payment_transaction_id' => $deposit->id, 'phone' => $phone,
                'message_type' => $type, 'status' => 'SENDING', 'attempts' => 1, 'requested_at' => now(),
            ]);
            $order->statusEvents()->create([
                'event_type' => 'WABOT_PAYMENT_REMINDER_REQUESTED', 'from_status' => $order->status, 'to_status' => $order->status,
                'actor_user_id' => $actor->id, 'source' => 'STAFF', 'occurred_at' => now(),
                'metadata' => ['message_log_id' => $log->id, 'channel' => $channel, 'test_mode' => $testMode, 'balance' => $amount],
            ]);

            return ['log' => $log, 'send' => true, 'channel' => $channel, 'message' => $message];
        });

        $log = $prepared['log'];
        if (! $prepared['send']) {
            return $log;
        }
        $result = $this->wabot->sendText($prepared['channel'], $log->phone, $prepared['message']);
        $body = json_decode((string) $result['response'], true);
        $accepted = $result['success'] && is_array($body)
            && (in_array($body['status'] ?? null, ['success', true], true) || ($body['success'] ?? null) === true);
        $rejected = is_array($body) && (in_array($body['status'] ?? null, ['error', 'failed', false], true) || ($body['success'] ?? null) === false);
        $unknown = $result['retryable'] || ($result['success'] && ! $accepted && ! $rejected);
        $log->update([
            'status' => $accepted ? 'SENT' : ($unknown ? 'UNKNOWN' : 'FAILED'),
            'http_status' => $result['http_status'], 'provider_response' => $result['response'],
            'error_code' => $accepted ? null : ($result['error_code'] ?: 'PROVIDER_NOT_CONFIRMED'),
            'sent_at' => $accepted ? now() : null,
        ]);

        return $log->fresh();
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['payment_reminder' => $message]);
    }
}
