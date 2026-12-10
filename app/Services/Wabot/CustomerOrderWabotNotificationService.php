<?php

namespace App\Services\Wabot;

use App\Jobs\SendCustomerWabotProgressNotification;
use App\Models\Order;
use App\Models\WabotMessageLog;
use App\Services\Orders\CustomerOrderLinkService;
use App\Services\Orders\NormalizeCustomerPhoneService;
use Illuminate\Validation\ValidationException;

class CustomerOrderWabotNotificationService
{
    private const MILESTONES = [
        'READY_FOR_DESIGN' => 'DETAILS_COMPLETE',
        'DESIGN_APPROVED' => 'DESIGN_COMPLETE',
        'BALANCE_PENDING' => 'DESIGN_COMPLETE',
        'PAID' => 'PAYMENT_COMPLETE',
        'ADDON_PAID' => 'ADDON_PAYMENT_COMPLETE',
        'READY_FOR_PRINT' => 'PAYMENT_COMPLETE',
        'PRINTED' => 'PRINT_COMPLETE',
        'READY_FOR_PACKING' => 'PRINT_COMPLETE',
        'PACKED' => 'PACK_COMPLETE',
        'READY_FOR_FULFILMENT' => 'PACK_COMPLETE',
        'READY_FOR_PICKUP' => 'PICKUP_READY',
        'SHIPPED' => 'SHIPPED',
        'COMPLETED' => 'COMPLETE',
    ];

    private const MESSAGES = [
        'ADDON_PAYMENT_COMPLETE' => 'Bayaran Add-On anda telah diterima dan disahkan. Terima kasih.',
        'DETAILS_COMPLETE' => 'Maklumat tempahan dan deposit telah disahkan. Tempahan anda sedia untuk proses design.',
        'DESIGN_COMPLETE' => 'Proses design telah selesai. Sila semak tempahan untuk tindakan dan bayaran baki jika masih ada.',
        'PAYMENT_COMPLETE' => 'Bayaran penuh telah disahkan. Tempahan anda sedia untuk proses cetakan.',
        'PRINT_COMPLETE' => 'Cetakan telah selesai. Tempahan anda akan diteruskan ke bahagian packing.',
        'PACK_COMPLETE' => 'Packing telah selesai. Tempahan anda sedang disediakan untuk penghantaran atau pengambilan.',
        'PICKUP_READY' => 'Tempahan anda telah siap dan sedia untuk diambil.',
        'SHIPPED' => 'Tempahan anda telah diserahkan kepada pihak kurier untuk penghantaran.',
        'COMPLETE' => 'Tempahan anda telah selesai. Terima kasih kerana menempah dengan kami.',
    ];

    public function __construct(
        private readonly WabotService $wabot,
        private readonly NormalizeCustomerPhoneService $phones,
        private readonly CustomerOrderLinkService $links,
    ) {}

    public function queueStatusUpdate(Order $order, string $status, ?int $paymentId = null): bool
    {
        $milestone = self::MILESTONES[$status] ?? null;
        $channel = (string) ($order->wabot_channel ?: 'kingkadkahwin');
        if ($milestone === null || ! $this->isReady($channel) || $order->booking_payment_status !== 'PAID') {
            return false;
        }
        try {
            $phone = $this->phones->normalize((string) $order->customer_phone);
        } catch (ValidationException) {
            return false;
        }

        $payment = $order->payments()
            ->when($paymentId !== null, fn ($query) => $query->whereKey($paymentId),
                fn ($query) => $query->where('payment_type', 'BOOKING_DEPOSIT'))
            ->where('status', 'PAID')->orderBy('id')->first();
        if ($payment === null) {
            return false;
        }

        $log = WabotMessageLog::query()->firstOrCreate([
            'payment_transaction_id' => $payment->id,
            'message_type' => 'ORDER_PROGRESS_'.$milestone,
        ], [
            'order_id' => $order->id,
            'phone' => $phone,
            'status' => 'PENDING',
        ]);
        if (! $log->wasRecentlyCreated) {
            return false;
        }

        SendCustomerWabotProgressNotification::dispatch($log->id)->afterCommit();

        return true;
    }

    public function send(int $messageLogId): void
    {
        $log = WabotMessageLog::query()->with('order')->find($messageLogId);
        if ($log === null || $log->status !== 'PENDING' || ! str_starts_with($log->message_type, 'ORDER_PROGRESS_')) {
            return;
        }
        $order = $log->order;
        $channel = (string) ($order->wabot_channel ?: 'kingkadkahwin');
        $milestone = substr($log->message_type, strlen('ORDER_PROGRESS_'));
        if (! isset(self::MESSAGES[$milestone]) || ! $this->isReady($channel)
            || $order->booking_payment_status !== 'PAID' || $order->status === 'CANCELLED') {
            $log->update(['status' => 'SKIPPED', 'error_code' => 'PROGRESS_NOT_DELIVERABLE']);

            return;
        }

        $claimed = WabotMessageLog::query()->whereKey($log->id)->where('status', 'PENDING')->update([
            'status' => 'SENDING',
            'attempts' => $log->attempts + 1,
            'requested_at' => now(),
        ]);
        if ($claimed !== 1) {
            return;
        }
        $reference = $order->displayCustomerReference() ?: $order->order_id;
        $publicUrl = rtrim((string) config('services.wabot.progress_notifications.public_url'), '/');
        $url = $this->links->shortProgressUrl($reference, $publicUrl);
        $name = preg_replace('/\\s+/u', ' ', trim((string) $order->customer_name)) ?: 'Pelanggan';
        $message = self::MESSAGES[$milestone];
        if ($milestone === 'COMPLETE' && $order->fulfilmentJob?->method === 'COURIER' && $order->fulfilmentJob->shipped_at) {
            $message = self::MESSAGES['SHIPPED'].' Nombor tracking: '.$order->fulfilmentJob->tracking_number;
        }
        $template = (string) config("services.wabot.progress_notifications.templates.{$channel}");
        $buttonTemplate = trim((string) config("services.wabot.progress_notifications.button_templates.{$channel}"));
        if ($channel === 'royalicious' && $buttonTemplate !== '') {
            $result = $this->wabot->sendTemplateWithUrlButton(
                $channel,
                $log->phone,
                $buttonTemplate,
                'ms',
                [$name, $reference, $message],
                $url,
                $publicUrl.'/',
            );

            if (! $result['success'] && ! $result['retryable']) {
                $result = $this->wabot->sendTemplate($channel, $log->phone, $template, [$name, $reference, $message, $url]);
            }
        } else {
            $result = $this->wabot->sendTemplate($channel, $log->phone, $template, [$name, $reference, $message, $url]);
        }
        $body = json_decode((string) $result['response'], true);
        $accepted = $result['success'] && is_array($body)
            && (in_array($body['status'] ?? null, ['success', true], true)
                || ($body['success'] ?? null) === true
                || filled($body['messages'][0]['id'] ?? null));
        $rejected = is_array($body)
            && (in_array($body['status'] ?? null, ['error', 'failed', false], true) || ($body['success'] ?? null) === false);
        $unknown = $result['retryable'] || ($result['success'] && ! $accepted && ! $rejected);
        $log->update([
            'status' => $accepted ? 'ACCEPTED' : ($unknown ? 'UNKNOWN' : 'FAILED'),
            'http_status' => $result['http_status'],
            'provider_response' => $result['response'],
            'error_code' => $accepted ? null : ($result['error_code'] ?: 'PROVIDER_NOT_CONFIRMED'),
            'sent_at' => $accepted ? now() : null,
        ]);
    }

    private function isReady(string $channel): bool
    {
        $baseUrl = (string) config('services.wabot.progress_notifications.public_url');

        return (bool) config('services.wabot.progress_notifications.enabled')
            && filled(config("services.wabot.progress_notifications.templates.{$channel}"))
            && filled(config("services.wabot.channels.{$channel}.instance_id"))
            && filled(config("services.wabot.channels.{$channel}.access_token"))
            && parse_url($baseUrl, PHP_URL_SCHEME) === 'https'
            && filled(parse_url($baseUrl, PHP_URL_HOST));
    }
}
