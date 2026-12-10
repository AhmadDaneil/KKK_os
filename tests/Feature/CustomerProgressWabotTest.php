<?php

namespace Tests\Feature;

use App\Jobs\SendCustomerWabotProgressNotification;
use App\Models\Order;
use App\Models\WabotMessageLog;
use App\Services\Wabot\CustomerOrderWabotNotificationService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CustomerProgressWabotTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'customer_reminders.enabled' => false,
            'queue.default' => 'sync',
            'services.wabot.base_url' => 'https://wabot.example.test',
            'services.wabot.progress_notifications.enabled' => true,
            'services.wabot.progress_notifications.public_url' => 'https://order.kingkadkahwin.com',
            'services.wabot.progress_notifications.templates.royalicious' => 'order_progress_update',
            'services.wabot.channels.royalicious.instance_id' => 'test-instance',
            'services.wabot.channels.royalicious.access_token' => 'test-token',
        ]);
    }

    #[TestWith(['READY_FOR_DESIGN', 'DETAILS_COMPLETE'])]
    #[TestWith(['DESIGN_APPROVED', 'DESIGN_COMPLETE'])]
    #[TestWith(['BALANCE_PENDING', 'DESIGN_COMPLETE'])]
    #[TestWith(['PAID', 'PAYMENT_COMPLETE'])]
    #[TestWith(['READY_FOR_PRINT', 'PAYMENT_COMPLETE'])]
    #[TestWith(['PRINTED', 'PRINT_COMPLETE'])]
    #[TestWith(['READY_FOR_PACKING', 'PRINT_COMPLETE'])]
    #[TestWith(['PACKED', 'PACK_COMPLETE'])]
    #[TestWith(['READY_FOR_FULFILMENT', 'PACK_COMPLETE'])]
    #[TestWith(['READY_FOR_PICKUP', 'PICKUP_READY'])]
    #[TestWith(['SHIPPED', 'SHIPPED'])]
    #[TestWith(['COMPLETED', 'COMPLETE'])]
    public function test_completed_progress_sends_the_approved_template(string $status, string $milestone): void
    {
        Http::fake(['wabot.example.test/api/send' => Http::response(['status' => 'success'])]);
        $order = $this->order();

        $order->update(['status' => $status]);

        $log = WabotMessageLog::query()->sole();
        $this->assertSame('ACCEPTED', $log->status);
        $this->assertSame('ORDER_PROGRESS_'.$milestone, $log->message_type);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['type'] === 'template'
            && $request['template'] === 'order_progress_update'
            && $request['number'] === '60123456789'
            && $request['instance_id'] === 'test-instance'
            && $request['variables'][1] === 'RYL261201-001'
            && $request['variables'][3] === 'https://order.kingkadkahwin.com/p/RYL261201-001'
            && count($request['variables']) === 4);
    }

    #[TestWith(['BOOKED'])]
    #[TestWith(['DETAILS_CONFIRMED'])]
    #[TestWith(['DESIGN_IN_PROGRESS'])]
    #[TestWith(['PRINTING'])]
    #[TestWith(['PACKING'])]
    #[TestWith(['CANCELLED'])]
    public function test_incomplete_or_internal_progress_does_not_send(string $status): void
    {
        $order = $this->order();
        $order->update(['status' => $status]);
        $this->assertDatabaseCount('wabot_message_logs', 0);
        Http::assertNothingSent();
    }

    public function test_alias_statuses_and_repeat_events_do_not_duplicate_a_milestone(): void
    {
        Queue::fake([SendCustomerWabotProgressNotification::class]);
        $order = $this->order();
        foreach (['DESIGN_APPROVED', 'BALANCE_PENDING', 'DESIGN_APPROVED', 'PRINTED', 'READY_FOR_PACKING'] as $status) {
            $order->update(['status' => $status]);
        }
        $this->assertDatabaseCount('wabot_message_logs', 2);
        Queue::assertPushed(SendCustomerWabotProgressNotification::class, 2);
        Http::assertNothingSent();
    }

    public function test_notification_is_dispatched_only_after_commit_and_rollback_sends_nothing(): void
    {
        config(['queue.default' => 'database']);
        $order = $this->order();
        DB::beginTransaction();
        $order->update(['status' => 'PRINTED']);
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('wabot_message_logs', 0);
        $this->assertDatabaseCount('jobs', 0);

        DB::beginTransaction();
        $order->refresh()->update(['status' => 'PRINTED']);
        $this->assertDatabaseCount('jobs', 0);
        DB::commit();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('wabot_message_logs', 1);
        Http::assertNothingSent();
    }

    #[TestWith(['unpaid'])]
    #[TestWith(['invalid_phone'])]
    #[TestWith(['disabled'])]
    #[TestWith(['no_template'])]
    #[TestWith(['other_brand'])]
    public function test_ineligible_orders_never_send(string $reason): void
    {
        $order = $this->order();
        if ($reason === 'unpaid') {
            $order->update(['booking_payment_status' => 'PENDING']);
        } elseif ($reason === 'invalid_phone') {
            $order->update(['customer_phone' => 'invalid']);
        } elseif ($reason === 'disabled') {
            config(['services.wabot.progress_notifications.enabled' => false]);
        } elseif ($reason === 'no_template') {
            config(['services.wabot.progress_notifications.templates.royalicious' => '']);
        } else {
            $order->update(['wabot_channel' => 'cetaking']);
        }
        $order->update(['status' => 'PRINTED']);
        $this->assertDatabaseCount('wabot_message_logs', 0);
        Http::assertNothingSent();
    }

    #[TestWith(['success', 'ACCEPTED'])]
    #[TestWith(['error', 'FAILED'])]
    #[TestWith(['unrecognized', 'UNKNOWN'])]
    public function test_delivery_result_is_recorded_and_never_resent_automatically(string $providerStatus, string $expected): void
    {
        Http::fake(['wabot.example.test/api/send' => Http::response(['status' => $providerStatus])]);
        $order = $this->order();
        $order->update(['status' => 'PRINTED']);
        $log = WabotMessageLog::query()->sole();
        app(CustomerOrderWabotNotificationService::class)->send($log->id);
        $this->assertSame($expected, $log->fresh()->status);
        $this->assertSame(1, $log->fresh()->attempts);
        Http::assertSentCount(1);
    }

    public function test_a_timeout_is_unknown_and_is_not_retried_as_a_second_message(): void
    {
        Http::fake(['wabot.example.test/api/send' => Http::failedConnection()]);
        $order = $this->order();
        $order->update(['status' => 'PRINTED']);
        $log = WabotMessageLog::query()->sole();
        app(CustomerOrderWabotNotificationService::class)->send($log->id);
        $this->assertSame('UNKNOWN', $log->fresh()->status);
        $this->assertSame(1, $log->fresh()->attempts);
        Http::assertSentCount(1);
    }

    public function test_cancelled_orders_are_skipped_before_delivery(): void
    {
        config(['queue.default' => 'database']);
        $order = $this->order();
        $order->update(['status' => 'PRINTED']);
        $log = WabotMessageLog::query()->sole();
        $order->update(['status' => 'CANCELLED']);
        app()->call([new SendCustomerWabotProgressNotification($log->id), 'handle']);
        $this->assertSame('SKIPPED', $log->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_addon_payments_each_notify_once_without_rewinding_production(): void
    {
        Http::fake(['wabot.example.test/api/send' => Http::response(['status' => 'success'])]);
        $order = $this->order();
        $order->updateQuietly(['status' => 'PRINTED']);
        $payment = $order->payments()->create([
            'payment_type' => 'BALANCE', 'provider' => 'BILLPLZ',
            'provider_reference' => 'addon-test', 'amount' => '39.00',
            'currency' => 'MYR', 'status' => 'PAID', 'paid_at' => now(),
        ]);
        $notifications = app(CustomerOrderWabotNotificationService::class);
        $this->assertTrue($notifications->queueStatusUpdate($order, 'ADDON_PAID', $payment->id));
        $this->assertFalse($notifications->queueStatusUpdate($order, 'ADDON_PAID', $payment->id));
        $this->assertSame('PRINTED', $order->fresh()->status);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => str_contains($request['variables'][2], 'Add-On'));
    }

    private function order(): Order
    {
        $order = Order::create([
            'order_id' => 'KKK-261201-0001', 'customer_reference' => 'RYL261201-001',
            'source' => 'WABOT', 'wabot_channel' => 'royalicious', 'package_count' => 1,
            'customer_name' => 'Pelanggan Ujian', 'customer_phone' => '0123456789',
            'status' => 'DETAILS_INCOMPLETE', 'booking_payment_status' => 'PAID',
        ]);
        $order->payments()->create([
            'payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'BILLPLZ',
            'provider_reference' => 'progress-test-deposit', 'amount' => '50.00',
            'currency' => 'MYR', 'status' => 'PAID', 'paid_at' => now(),
        ]);

        return $order;
    }
}
