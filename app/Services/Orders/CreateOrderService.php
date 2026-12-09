<?php

namespace App\Services\Orders;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

class CreateOrderService
{
    public function __construct(
        private GenerateOrderIdService $orderIdGenerator,
        private InitializeOrderStructureService $structureInitializer,
    ) {}

    public function create(array $data): Order
    {
        return DB::transaction(function () use ($data) {
            $channel = $data['wabot_channel'] ?? 'kingkadkahwin';
            $source = $data['source'] ?? 'DIRECT';
            $orderIdPrefix = $source === 'WABOT'
                ? (string) config("kingkadkahwin.booking.order_id_prefixes.{$channel}", 'KKK')
                : 'KKK';
            $servingPhone = $data['serving_phone_number']
                ?? config("kingkadkahwin.booking.whatsapp_channels.{$channel}.number");

            $order = Order::create([
                'order_id' => $this->orderIdGenerator->generate($orderIdPrefix),
                'source' => $source,
                'source_reference' => $data['source_reference'] ?? null,
                'wabot_conversation_id' => $data['wabot_conversation_id'] ?? null,
                'wabot_active_booking_key' => $data['wabot_active_booking_key'] ?? null,
                'wabot_channel' => $data['wabot_channel'] ?? null,
                'serving_phone_number' => is_string($servingPhone)
                    ? preg_replace('/\\D+/', '', $servingPhone)
                    : null,
                'wabot_idempotency_key' => $data['wabot_idempotency_key'] ?? null,
                'wabot_package_code' => $data['wabot_package_code'] ?? null,
                'package_count' => $data['package_count'],
                'payment_plan' => $data['payment_plan'] ?? 'DEPOSIT',
                'package_type' => $data['package_type'] ?? null,
                'package_format' => (int) $data['package_count'] === 2
                    ? ($data['package_format'] ?? 'SEPARATE')
                    : null,
                'first_event_side' => (int) $data['package_count'] === 2
                    ? ($data['first_event_side'] ?? 'PEREMPUAN')
                    : null,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_email' => isset($data['customer_email'])
                    ? strtolower(trim($data['customer_email']))
                    : null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'booking_payment_status' => 'PENDING',
                'status' => 'DETAILS_INCOMPLETE',
            ]);

            $this->structureInitializer->initialize(
                $order,
                $data['side'] ?? null
            );

            if (in_array($order->source, ['TEST', 'WABOT'], true) && ! empty($data['side_quantities'])) {
                foreach ((array) $data['side_quantities'] as $side => $quantity) {
                    $order->packageSides()->where('side', $side)->update(['card_quantity' => (int) $quantity]);
                }
                $order->forceFill(['card_quantity' => array_sum(array_map('intval', $data['side_quantities']))])->save();
            }

            return $order->fresh();
        });
    }
}
