<?php

namespace App\Services\Wabot;

use App\Models\Order;
use App\Models\User;
use App\Models\WabotMessageLog;
use App\Services\Orders\AddStaffOrderAddOnService;
use App\Services\Orders\CustomerOrderLinkService;
use App\Services\Orders\NormalizeCustomerPhoneService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SendCustomerPaymentReminderService
{
    public function __construct(
        private WabotService $wabot,
        private NormalizeCustomerPhoneService $phones,
        private SynchronizeOrderFinancialsService $financials,
        private AddStaffOrderAddOnService $addOns,
        private CustomerOrderLinkService $links,
    ) {}

    public function send(Order $order, User $actor, string $requestId): WabotMessageLog
    {
        return $this->deliver($order, $actor, $requestId, false);
    }

    public function sendAddOnReminder(Order $order, User $actor, string $requestId): WabotMessageLog
    {
        return $this->deliver($order, $actor, $requestId, true);
    }

    private function deliver(Order $order, User $actor, string $requestId, bool $forAddOn): WabotMessageLog
    {
        abort_unless($actor->isCustomerService(), 403);
        $errorField = $forAddOn ? 'add_on_reminder' : 'payment_reminder';
        $testMode = (bool) config('services.wabot.payment_reminders.test_mode');
        $channel = $testMode ? 'royalicious' : (string) config('services.wabot.payment_reminders.channel', 'kingkadkahwin');
        if (! config('services.wabot.payment_reminders.enabled')
            || ! filled(config("services.wabot.channels.{$channel}.instance_id"))
            || ! filled(config("services.wabot.channels.{$channel}.access_token"))) {
            $this->reject('Sambungan Wabot untuk Payment Reminder belum diaktifkan.', $errorField);
        }

        $template = trim((string) config("services.wabot.payment_reminders.templates.{$channel}"));
        if ($template === '') {
            $this->reject('Template reminder baki yang diluluskan belum dikonfigurasi untuk bot ini.', $errorField);
        }
        $publicUrl = rtrim(trim((string) config('services.wabot.payment_reminders.public_url')), '/');
        $host = strtolower((string) parse_url($publicUrl, PHP_URL_HOST));
        if (parse_url($publicUrl, PHP_URL_SCHEME) !== 'https'
            || $host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
            || in_array($host, ['127.0.0.1', '::1'], true)
            || parse_url($publicUrl, PHP_URL_USER) !== null || parse_url($publicUrl, PHP_URL_PASS) !== null
            || parse_url($publicUrl, PHP_URL_QUERY) !== null || parse_url($publicUrl, PHP_URL_FRAGMENT) !== null) {
            $this->reject('Alamat awam HTTPS untuk pautan Payment Reminder belum dikonfigurasi dengan betul.', $errorField);
        }

        $prepared = DB::transaction(function () use ($order, $actor, $requestId, $testMode, $channel, $template, $publicUrl, $forAddOn, $errorField): array {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $typePrefix = $forAddOn ? 'ADDON_PAYMENT_REMINDER_' : 'PAYMENT_REMINDER_';
            $type = $typePrefix.str_replace('-', '', $requestId);
            $existing = WabotMessageLog::query()->where('order_id', $order->id)->where('message_type', $type)->first();
            if ($existing !== null) {
                return ['log' => $existing, 'send' => false];
            }

            if (! $forAddOn && ($order->isAssignmentLocked() || $order->payment_plan !== 'DEPOSIT' || $order->booking_payment_status !== 'PAID')) {
                $this->reject('Reminder hanya untuk tempahan deposit yang masih aktif.', $errorField);
            }
            $deposit = $order->payments()->where('payment_type', 'BOOKING_DEPOSIT')->where('status', 'PAID')
                ->where('currency', 'MYR')->where('amount', '>', 0)->first();
            if (! $forAddOn && $deposit === null) {
                $this->reject('Bayaran deposit belum disahkan.', $errorField);
            }

            $addOnItems = collect();
            if ($forAddOn) {
                if ($this->addOns->blockingReason($order) !== null) {
                    $this->reject('Add-On hanya boleh dihantar semasa tempahan aktif dan sebelum packing bermula.', $errorField);
                }
                $addOnItems = $order->items()->where('item_type', 'ADDON')->orderBy('id')->get();
                if ($addOnItems->isEmpty()) {
                    $this->reject('Tiada Add-On untuk dihantar kepada customer.', $errorField);
                }
            } else {
                $jobs = $order->designJobs()->with('events')->get();
                $eligibleStatuses = [
                    'DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING', 'PRINTED',
                    'READY_FOR_PACKING', 'PACKING', 'PACKED', 'READY_FOR_FULFILMENT', 'READY_FOR_PICKUP', 'SHIPPED',
                ];
                if ($jobs->count() !== (int) $order->package_count
                    || $jobs->contains(fn ($job): bool => $job->status !== 'DESIGN_APPROVED')
                    || ! in_array($order->status, $eligibleStatuses, true)) {
                    $this->reject('Reminder hanya boleh dihantar selepas semua design diluluskan atau Mark as Done.', $errorField);
                }
                $approvalTimes = $jobs->map(fn ($job) => $job->events->where('to_status', 'DESIGN_APPROVED')->sortByDesc('occurred_at')->first()?->occurred_at)->filter();
                if (! $testMode && ($approvalTimes->count() !== $jobs->count()
                    || CarbonImmutable::parse($approvalTimes->max())->addHours(48)->isFuture())) {
                    $this->reject('Reminder boleh dihantar selepas 48 jam daripada semua design diluluskan.', $errorField);
                }
            }

            $paymentTransaction = $forAddOn
                ? $order->payments()->latest('id')->first()
                : $deposit;
            if ($paymentTransaction === null) {
                $this->reject('Rekod pembayaran tempahan belum tersedia untuk menghantar mesej.', $errorField);
            }

            $this->financials->synchronize($order);
            $snapshot = $order->pricingSnapshot()->first();
            if ($snapshot === null || $snapshot->currency !== 'MYR' || (float) $snapshot->outstanding_amount <= 0) {
                $this->reject('Tiada baki bayaran untuk diingatkan.', $errorField);
            }
            $recent = WabotMessageLog::query()->where('order_id', $order->id)
                ->where(fn ($query) => $query->where('message_type', 'like', 'PAYMENT_REMINDER_%')
                    ->orWhere('message_type', 'like', 'ADDON_PAYMENT_REMINDER_%'))
                ->where(function ($query): void {
                    $query->whereIn('status', ['PENDING', 'SENDING', 'UNKNOWN'])
                        ->orWhere('sent_at', '>', now()->subMinute());
                })->exists();
            if ($recent) {
                $this->reject('Reminder baru dihantar atau sedang disemak. Sila semak rekod penghantaran sebelum mencuba lagi.', $errorField);
            }

            $phone = $this->phones->normalize((string) $order->customer_phone);
            $amount = (string) $snapshot->outstanding_amount;
            $amountForTemplate = number_format((float) $amount, 2, '.', '');
            $addOnSummary = $addOnItems
                ->map(fn ($item): string => $item->description.' ('.$item->quantity.' × RM '.number_format((float) $item->line_total, 2, '.', '').')')
                ->implode('; ');
            if ($forAddOn) {
                $amountForTemplate .= ' (termasuk Add-On: '.Str::limit($addOnSummary, 260).')';
            }
            $reference = $order->displayCustomerReference() ?: $order->order_id;
            $url = $this->links->shortProgressUrl($reference, $publicUrl);
            $variables = [(string) $order->customer_name, $reference, $amountForTemplate, $url];
            $log = WabotMessageLog::create([
                'order_id' => $order->id, 'payment_transaction_id' => $paymentTransaction->id, 'phone' => $phone,
                'message_type' => $type, 'status' => 'SENDING', 'attempts' => 1, 'requested_at' => now(),
            ]);
            $order->statusEvents()->create([
                'event_type' => $forAddOn ? 'WABOT_ADDON_PAYMENT_REMINDER_REQUESTED' : 'WABOT_PAYMENT_REMINDER_REQUESTED',
                'from_status' => $order->status, 'to_status' => $order->status,
                'actor_user_id' => $actor->id, 'source' => 'STAFF', 'occurred_at' => now(),
                'metadata' => [
                    'message_log_id' => $log->id, 'channel' => $channel, 'test_mode' => $testMode,
                    'balance' => $amount, 'template' => $template,
                    'add_ons' => $forAddOn ? $addOnItems->map(fn ($item): array => [
                        'description' => $item->description, 'quantity' => $item->quantity, 'line_total' => $item->line_total,
                    ])->all() : [],
                ],
            ]);

            return ['log' => $log, 'send' => true, 'channel' => $channel, 'template' => $template,
                'button_template' => trim((string) config("services.wabot.payment_reminders.button_templates.{$channel}")),
                'url' => $url, 'public_url' => $publicUrl, 'variables' => $variables];
        });

        $log = $prepared['log'];
        if (! $prepared['send']) {
            return $log;
        }
        if ($prepared['channel'] === 'royalicious' && $prepared['button_template'] !== '') {
            $result = $this->wabot->sendTemplateWithUrlButton(
                $prepared['channel'],
                $log->phone,
                $prepared['button_template'],
                'ms',
                array_slice($prepared['variables'], 0, 3),
                $prepared['url'],
                $prepared['public_url'].'/',
            );

            if (! $result['success'] && ! $result['retryable']) {
                $result = $this->wabot->sendTemplate($prepared['channel'], $log->phone, $prepared['template'], $prepared['variables']);
            }
        } else {
            $result = $this->wabot->sendTemplate($prepared['channel'], $log->phone, $prepared['template'], $prepared['variables']);
        }
        $body = json_decode((string) $result['response'], true);
        $accepted = $result['success'] && is_array($body)
            && (in_array($body['status'] ?? null, ['success', true], true)
                || ($body['success'] ?? null) === true
                || filled($body['messages'][0]['id'] ?? null));
        $rejected = is_array($body) && (in_array($body['status'] ?? null, ['error', 'failed', false], true) || ($body['success'] ?? null) === false);
        $unknown = $result['retryable'] || ($result['success'] && ! $accepted && ! $rejected);
        $log->update([
            'status' => $accepted ? 'ACCEPTED' : ($unknown ? 'UNKNOWN' : 'FAILED'),
            'http_status' => $result['http_status'], 'provider_response' => $result['response'],
            'error_code' => $accepted ? null : ($result['error_code'] ?: 'PROVIDER_NOT_CONFIRMED'),
            'sent_at' => $accepted ? now() : null,
        ]);

        return $log->fresh();
    }

    private function reject(string $message, string $field = 'payment_reminder'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
