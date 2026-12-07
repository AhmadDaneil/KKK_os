<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\Fulfilment\InitializeFulfilmentJobForOrderService;
use App\Services\Fulfilment\MarkPickupCollectedService;
use App\Services\Orders\BuildCustomerProgressService;
use App\Services\Orders\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class PickupPackingProgressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
    }

    #[TestWith([1])]
    #[TestWith([2])]
    public function test_completed_packing_moves_pickup_to_the_delivery_stage(int $packageCount): void
    {
        $order = $this->packedOrder('PICKUP', $packageCount);

        $job = app(InitializeFulfilmentJobForOrderService::class)->initialize($order);

        $this->assertSame('READY_FOR_PICKUP', $order->fresh()->status);
        $this->assertSame('PACKED', $order->packingJob->fresh()->status);
        $this->assertSame('READY', $job->status);
        $progress = app(BuildCustomerProgressService::class)->build($order->fresh());
        $this->assertSame('complete', $progress['stages'][4]['state']);
        $this->assertSame('current', $progress['stages'][5]['state']);
        $this->assertSame('pending', $progress['stages'][6]['state']);
    }

    public function test_pickup_initialization_does_not_duplicate_jobs_or_status_events(): void
    {
        $order = $this->packedOrder();
        $service = app(InitializeFulfilmentJobForOrderService::class);

        $first = $service->initialize($order);
        $second = $service->initialize($order);

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('fulfilment_jobs', 1);
        $this->assertSame(1, $order->statusEvents()->where('event_type', 'PICKUP_READY')->count());
    }

    public function test_existing_ready_pickup_job_repairs_a_packed_order(): void
    {
        $order = $this->packedOrder();
        $existing = $order->fulfilmentJob()->create([
            'order_fulfilment_id' => $order->fulfilment->id,
            'packing_job_id' => $order->packingJob->id,
            'method' => 'PICKUP',
            'status' => 'READY',
        ]);

        $job = app(InitializeFulfilmentJobForOrderService::class)->initialize($order);

        $this->assertSame($existing->id, $job->id);
        $this->assertSame('READY_FOR_PICKUP', $order->fresh()->status);
        $this->assertDatabaseCount('fulfilment_jobs', 1);
    }

    public function test_courier_waits_for_handover_after_packing(): void
    {
        $order = $this->packedOrder('COURIER');

        $job = app(InitializeFulfilmentJobForOrderService::class)->initialize($order);

        $this->assertSame('COURIER', $job->method);
        $this->assertSame('PACKED', $order->fresh()->status);
        $this->assertSame(0, $order->statusEvents()->where('event_type', 'PICKUP_READY')->count());
    }

    public function test_pickup_completes_only_after_collection(): void
    {
        $order = $this->packedOrder();
        $job = app(InitializeFulfilmentJobForOrderService::class)->initialize($order);

        app(MarkPickupCollectedService::class)->collect($job, 'COLLECTED-TEST');

        $this->assertSame('COMPLETED', $order->fresh()->status);
        $this->assertSame('COLLECTED', $job->fresh()->status);
    }

    #[TestWith(['PACKING'])]
    #[TestWith(['COMPLETED'])]
    #[TestWith(['CANCELLED'])]
    public function test_other_order_states_cannot_be_moved_to_pickup(string $status): void
    {
        $order = $this->packedOrder();
        $order->update(['status' => $status]);

        $this->expectException(RuntimeException::class);

        app(InitializeFulfilmentJobForOrderService::class)->initialize($order);
    }

    public function test_unfinished_packing_cannot_be_moved_to_pickup(): void
    {
        $order = $this->packedOrder();
        $order->packingJob->update(['status' => 'PACKING']);

        $this->expectException(RuntimeException::class);

        app(InitializeFulfilmentJobForOrderService::class)->initialize($order);
    }

    private function packedOrder(string $method = 'PICKUP', int $packageCount = 1): Order
    {
        $order = app(CreateOrderService::class)->create([
            'package_count' => $packageCount,
            'side' => 'LELAKI',
            'customer_name' => 'Pickup Progress Test',
        ]);
        $order->update(['status' => 'PACKED']);
        $order->fulfilment()->update([
            'method' => $method,
            'recipient_name' => 'Test Recipient',
            'recipient_phone' => '0123456789',
            'shipping_address' => 'Test Address',
        ]);
        $order->packingJob()->create(['status' => 'PACKED', 'packed_at' => now()]);

        return $order->fresh(['packingJob', 'fulfilment']);
    }
}
