<?php

namespace Tests\Feature;

use App\Services\Orders\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RoyaliciousOrderProgressTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['DESIGN_IN_PROGRESS', 50])]
    #[TestWith(['PRINTING', 86])]
    #[TestWith(['PRINTED', 88])]
    #[TestWith(['PACKING', 92])]
    #[TestWith(['SHIPPED', 95])]
    #[TestWith(['COMPLETED', 100])]
    public function test_returns_only_public_progress_for_a_paid_royalicious_reference(string $status, int $percentage): void
    {
        $order = app(CreateOrderService::class)->create(['package_count' => 1, 'side' => 'LELAKI', 'source' => 'WABOT', 'wabot_channel' => 'royalicious']);
        $order->update(['customer_reference' => 'RYL261130-001', 'booking_payment_status' => 'PAID', 'status' => $status]);

        $response = $this->getJson('/api/v1/public/royalicious/order-progress?order_reference=ryl261130-001')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('order_reference', 'RYL261130-001')
            ->assertJsonPath('status_code', $status)
            ->assertJsonPath('progress_percentage', $percentage)
            ->assertJsonPath('tracking_url', route('public.orders.progress', ['order_id' => 'RYL261130-001']));
        $this->assertSame([
            'success', 'order_reference', 'status_code', 'progress_percentage',
            'status_label', 'status_message', 'tracking_url',
        ], array_keys($response->json()));
    }

    #[TestWith(['royalicious', 'PENDING'])]
    #[TestWith(['cetaking', 'PAID'])]
    public function test_hides_unpaid_orders_and_other_brands(string $brand, string $paymentStatus): void
    {
        $order = app(CreateOrderService::class)->create(['package_count' => 1, 'side' => 'LELAKI', 'source' => 'WABOT', 'wabot_channel' => $brand]);
        $order->update(['customer_reference' => 'RYL261130-001', 'booking_payment_status' => $paymentStatus]);
        $this->getJson('/api/v1/public/royalicious/order-progress?order_reference=RYL261130-001')->assertNotFound();
    }

    public function test_accepts_legacy_royalicious_reference_without_changing_the_order(): void
    {
        $order = app(CreateOrderService::class)->create(['package_count' => 1, 'side' => 'LELAKI', 'source' => 'WABOT', 'wabot_channel' => 'royalicious']);
        $order->update(['customer_reference' => 'RYC261130-001', 'booking_payment_status' => 'PAID']);
        $this->getJson('/api/v1/public/royalicious/order-progress?order_reference=RYL261130-001')
            ->assertOk()->assertJsonPath('order_reference', 'RYL261130-001');
        $this->assertSame('RYC261130-001', $order->fresh()->customer_reference);
    }

    public function test_rejects_invalid_missing_and_unknown_references(): void
    {
        $this->getJson('/api/v1/public/royalicious/order-progress')->assertUnprocessable()->assertJsonValidationErrors('order_reference');
        $this->getJson('/api/v1/public/royalicious/order-progress?order_reference=KKK-261130-0004')->assertUnprocessable();
        $this->getJson('/api/v1/public/royalicious/order-progress?order_reference=RYL261130-999')->assertNotFound();
        $this->postJson('/api/v1/public/royalicious/order-progress')->assertStatus(405);
        $this->assertDatabaseCount('orders', 0);
    }
}
