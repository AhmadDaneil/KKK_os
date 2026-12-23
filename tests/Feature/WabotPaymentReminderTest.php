<?php

namespace Tests\Feature;

use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use App\Services\Payments\SynchronizeOrderFinancialsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WabotPaymentReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.wabot.payment_reminders.enabled' => true,
            'services.wabot.payment_reminders.test_mode' => true,
            'services.wabot.payment_reminders.channel' => 'kingkadkahwin',
            'services.wabot.payment_reminders.public_url' => 'https://order.kingkadkahwin.com',
            'services.wabot.payment_reminders.templates.royalicious' => 'payment_balance_reminder',
            'services.wabot.payment_reminders.templates.kingkadkahwin' => 'payment_balance_reminder',
            'services.wabot.base_url' => 'https://app.wabot.my',
            'services.wabot.channels.royalicious' => ['instance_id' => 'royalicious-test-bot', 'access_token' => 'royalicious-test-secret'],
            'services.wabot.channels.kingkadkahwin' => ['instance_id' => 'kkk-live-bot', 'access_token' => 'kkk-live-secret'],
        ]);
    }

    public function test_cs_click_sends_current_balance_through_royalicious_once(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        Http::preventStrayRequests();
        Http::fake(['app.wabot.my/api/send' => Http::response(['status' => 'success'], 200)]);
        $this->actingAs($cs, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Payment Reminder')->assertSee(route('staff.orders.payment-reminder', $order), false);
        Http::assertNothingSent();
        $data = ['request_id' => (string) Str::uuid(), 'amount' => '0.01', 'phone' => '60199999999', 'channel' => 'kingkadkahwin'];

        $this->post(route('staff.orders.payment-reminder', $order), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('staff.orders.payment-reminder', $order), $data)->assertRedirect()->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['instance_id'] === 'royalicious-test-bot'
            && $request['number'] === '60123456789'
            && $request['type'] === 'template'
            && $request['template'] === 'payment_balance_reminder'
            && $request['variables'] === ['Reminder Customer', $order->displayCustomerReference(), '148.00', 'https://order.kingkadkahwin.com/p/'.$order->displayCustomerReference()]
            && ! isset($request['message']));
        $this->assertDatabaseHas('wabot_message_logs', ['order_id' => $order->id, 'status' => 'ACCEPTED', 'attempts' => 1]);
        $event = $order->statusEvents()->where('event_type', 'WABOT_PAYMENT_REMINDER_REQUESTED')->sole();
        $this->assertSame($cs->id, $event->actor_user_id);
        $this->assertSame('royalicious', $event->metadata['channel']);
    }

    public function test_real_mode_waits_48_hours_after_the_last_package_design_approval(): void
    {
        $this->freezeTime();
        [$order, $cs] = $this->approvedDepositOrder(2);
        $jobs = $order->designJobs()->with('events')->orderBy('id')->get();
        $jobs[0]->events()->update(['occurred_at' => now()->subHours(49)]);
        $jobs[1]->events()->update(['occurred_at' => now()->subHours(47)]);
        config(['services.wabot.payment_reminders.test_mode' => false]);
        Http::preventStrayRequests();
        Http::fake(['app.wabot.my/api/send' => Http::response(['status' => 'success'], 200)]);

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid(), 'test_mode' => true])
            ->assertSessionHasErrors('payment_reminder');
        Http::assertNothingSent();
        $jobs[1]->events()->update(['occurred_at' => now()->subHours(48)]);
        $this->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['instance_id'] === 'kkk-live-bot'
            && $request['type'] === 'template' && $request['template'] === 'payment_balance_reminder');
    }

    #[DataProvider('ineligibleOrders')]
    public function test_ineligible_orders_never_send_a_reminder(string $state): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        if ($state === 'full-plan') {
            $order->update(['payment_plan' => 'FULL']);
        } elseif ($state === 'paid') {
            $order->payments()->create(['payment_type' => 'BALANCE', 'provider' => 'TEST', 'amount' => '148.00', 'currency' => 'MYR', 'status' => 'PAID']);
        } elseif ($state === 'no-deposit') {
            $order->payments()->update(['status' => 'PENDING']);
        } elseif ($state === 'design') {
            $order->designJobs()->update(['status' => 'DESIGN_IN_PROGRESS']);
        } else {
            $order->update(['status' => $state]);
        }
        Http::preventStrayRequests();

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('wabot_message_logs', ['order_id' => $order->id]);
    }

    public static function ineligibleOrders(): array
    {
        return [['full-plan'], ['paid'], ['no-deposit'], ['design'], ['CANCELLED'], ['COMPLETED']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_staff_cannot_send_cs_payment_reminders(string $role): void
    {
        [$order] = $this->approvedDepositOrder();
        $actor = User::factory()->create(['role' => $role, 'is_active' => true]);
        Http::preventStrayRequests();

        $this->actingAs($actor, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseMissing('wabot_message_logs', ['order_id' => $order->id]);
    }

    public static function otherRoles(): array
    {
        return [[User::ROLE_OM], [User::ROLE_DESIGNER], [User::ROLE_PRODUCTION], [User::ROLE_ADMIN]];
    }

    public function test_provider_rejection_is_not_reported_as_success_even_on_http_200(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        Http::preventStrayRequests();
        Http::fake(['app.wabot.my/api/send' => Http::response(['status' => 'error', 'message' => 'Bot offline'], 200)]);

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');

        $this->assertDatabaseHas('wabot_message_logs', ['order_id' => $order->id, 'status' => 'FAILED', 'error_code' => 'PROVIDER_NOT_CONFIRMED']);
        Http::assertSentCount(1);
    }

    public function test_an_uncertain_send_is_not_automatically_retried_by_another_click(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        Http::preventStrayRequests();
        Http::fake(['app.wabot.my/api/send' => Http::response('temporary failure', 503)]);

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');
        $this->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');

        Http::assertSentCount(1);
        $this->assertDatabaseHas('wabot_message_logs', ['order_id' => $order->id, 'status' => 'UNKNOWN']);
    }

    public function test_missing_configuration_does_not_send_or_create_a_message_log(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        config(['services.wabot.payment_reminders.enabled' => false]);
        Http::preventStrayRequests();

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('wabot_message_logs', ['order_id' => $order->id]);
    }

    public function test_unrecognized_provider_response_is_left_unconfirmed(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        Http::preventStrayRequests();
        Http::fake(['app.wabot.my/api/send' => Http::response(['status' => 'queued-without-confirmation'], 200)]);

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');

        Http::assertSentCount(1);
        $this->assertDatabaseHas('wabot_message_logs', ['order_id' => $order->id, 'status' => 'UNKNOWN']);
    }

    public function test_an_invalid_customer_phone_never_reaches_wabot(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        $order->update(['customer_phone' => '123']);
        Http::preventStrayRequests();

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('customer_phone');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('wabot_message_logs', ['order_id' => $order->id]);
    }

    public function test_tunnel_request_host_never_appears_in_customer_payment_link(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        Http::preventStrayRequests();
        Http::fake(['app.wabot.my/api/send' => Http::response([
            'status' => 'success',
            'message' => 'Message sent successfully via Official API',
            'details' => ['provider' => 'wabot_pro', 'queue_id' => 'test-queue-id', 'message_id' => 'test-message-id'],
        ], 200)]);

        $this->actingAs($cs, 'staff')->post('http://localhost:8080/staff/orders/'.$order->id.'/payment-reminder', ['request_id' => (string) Str::uuid()])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Payment Reminder diterima oleh Wabot untuk penghantaran. Penerimaan oleh customer belum disahkan; semak Queue Message di Wabot.');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['variables'][3] === 'https://order.kingkadkahwin.com/p/'.$order->displayCustomerReference());
        $this->assertDatabaseHas('wabot_message_logs', ['order_id' => $order->id, 'status' => 'ACCEPTED']);
        $this->assertDatabaseMissing('wabot_message_logs', ['order_id' => $order->id, 'status' => 'SENT']);
    }

    public function test_reminder_does_not_fall_back_to_freeform_without_an_approved_template(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        config(['services.wabot.payment_reminders.templates.royalicious' => '']);
        Http::preventStrayRequests();

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('wabot_message_logs', ['order_id' => $order->id]);
    }

    public function test_a_local_payment_url_blocks_the_reminder_before_sending(): void
    {
        [$order, $cs] = $this->approvedDepositOrder();
        config(['services.wabot.payment_reminders.public_url' => 'https://localhost:8080']);
        Http::preventStrayRequests();

        $this->actingAs($cs, 'staff')->post(route('staff.orders.payment-reminder', $order), ['request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('payment_reminder');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('wabot_message_logs', ['order_id' => $order->id]);
    }

    /** @return array{Order, User} */
    private function approvedDepositOrder(int $count = 1): array
    {
        $cs = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $order = app(CreateOrderService::class)->create([
            'package_count' => $count, 'side' => 'LELAKI', 'package_type' => 'PUTERI_MANIS',
            'customer_name' => 'Reminder Customer', 'customer_phone' => '0123456789',
        ]);
        $order->update(['status' => 'BALANCE_PENDING', 'booking_payment_status' => 'PAID']);
        foreach ($order->packageSides as $side) {
            $merge = MergeJob::create(['job_id' => 'REMINDER-'.$side->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'canonical_payload' => [], 'generated_at' => now()]);
            $job = DesignJob::create(['merge_job_id' => $merge->id, 'order_id' => $order->id, 'order_package_side_id' => $side->id, 'side' => $side->side, 'status' => 'DESIGN_APPROVED']);
            $job->events()->create(['event_type' => 'DESIGN_APPROVED', 'from_status' => 'DESIGN_READY', 'to_status' => 'DESIGN_APPROVED', 'occurred_at' => now()]);
        }
        $order->pricingSnapshot()->create([
            'currency' => 'MYR', 'subtotal' => '198.00', 'total_amount' => '198.00',
            'booking_amount' => '50.00', 'paid_amount' => '50.00', 'outstanding_amount' => '148.00', 'calculation_snapshot' => ['add_on_amount' => '10.00'],
        ]);
        $order->payments()->create(['payment_type' => 'BOOKING_DEPOSIT', 'provider' => 'TEST', 'amount' => '50.00', 'currency' => 'MYR', 'status' => 'PAID']);
        app(SynchronizeOrderFinancialsService::class)->synchronize($order);

        return [$order->fresh(), $cs];
    }
}
