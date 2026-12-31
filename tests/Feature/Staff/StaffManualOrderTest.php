<?php

namespace Tests\Feature\Staff;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\BuildOrderPricingService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffManualOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_service_creates_one_package_order_without_billplz_payment(): void
    {
        Storage::fake('local');
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);

        $this->actingAs($staff, 'staff')->get(route('staff.orders.create'))
            ->assertOk()->assertSee('Create New Order')->assertSee('Package side');

        $response = $this->post(route('staff.orders.store'), $this->orderData());

        $order = Order::query()->firstOrFail();
        $response->assertRedirect(route('staff.orders.show', $order->order_id));
        $this->assertMatchesRegularExpression('/^KKK-\d{6}-\d{4}$/', $order->order_id);
        $this->assertSame('STAFF', $order->source);
        $this->assertSame('DETAILS_INCOMPLETE', $order->status);
        $this->assertSame('PENDING', $order->booking_payment_status);
        $this->assertSame('PUTERI_MANIS', $order->package_type);
        $this->assertSame('Test Customer', $order->customer_name);
        $this->assertSame('test@example.com', $order->customer_email);
        $this->assertSame('60123456789', $order->customer_phone);
        $this->assertSame(['LELAKI'], $order->packageSides()->pluck('side')->all());
        $this->assertSame(0, $order->payments()->count());
        $this->assertSame($staff->id, $order->statusEvents()->firstOrFail()->actor_user_id);

        $this->post(route('orders.access.store'), [
            'customer_reference' => $order->order_id,
            'customer_phone' => '0123456789',
        ])->assertSessionHasErrors('customer_reference');

        $this->get(route('staff.orders.show', $order->order_id))
            ->assertOk()->assertSee($order->order_id)->assertSee('Manual Payment Approval');

        $this->post(route('staff.payments.manual.store', $order->id), [
            'payment_type' => 'BOOKING_DEPOSIT',
            'method' => 'QR Payment',
            'payment_date' => now(config('app.display_timezone'))->subMinute()->format('Y-m-d\TH:i'),
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('PAID', $order->fresh()->booking_payment_status);
        $this->assertSame('MANUAL', $order->payments()->firstOrFail()->provider);
        $this->post(route('orders.access.store'), [
            'customer_reference' => $order->order_id,
            'customer_phone' => '0123456789',
        ])->assertRedirect(route('orders.dashboard', $order->order_id));
    }

    public function test_two_packages_create_both_sides_without_requesting_a_side(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);

        $data = $this->orderData([
            'package_count' => 2,
            'package_type' => 'JELATA',
        ]);
        unset($data['side']);

        $this->actingAs($staff, 'staff')->post(route('staff.orders.store'), $data)->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame(2, $order->package_count);
        $this->assertSame('JELATA', $order->package_type);
        $this->assertEqualsCanonicalizing(['LELAKI', 'PEREMPUAN'], $order->packageSides()->pluck('side')->all());
        $this->assertSame(0, $order->payments()->count());
    }

    public function test_customer_service_can_record_full_payment_before_customer_completes_the_order(): void
    {
        Storage::fake('local');
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $this->actingAs($staff, 'staff')->post(route('staff.orders.store'), $this->orderData())->assertRedirect();
        $order = Order::query()->firstOrFail();

        $this->get(route('staff.orders.show', $order->order_id))
            ->assertOk()->assertSee('Deposit')->assertSee('Full Payment')->assertSee('Balance Payment');

        $this->post(route('staff.payments.manual.store', $order->id), [
            'payment_type' => 'FULL_PAYMENT',
            'full_payment_amount' => '188.00',
            'method' => 'QR Payment',
            'payment_date' => '2020-01-01 10:00',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order->refresh();
        $payment = $order->payments()->firstOrFail();
        $this->assertSame('FULL', $order->payment_plan);
        $this->assertSame('PAID', $order->booking_payment_status);
        $this->assertSame('BOOKING_DEPOSIT', $payment->payment_type);
        $this->assertSame('188.00', $payment->amount);
        $this->assertSame('FULL_PAYMENT', $payment->metadata['manual_payment_selection']);

        $order->packageSides()->firstOrFail()->update(['card_quantity' => 200]);
        $order->forceFill(['card_quantity' => 200])->save();
        $quote = app(BuildOrderPricingService::class)->quote($order->fresh());
        $this->assertSame('188.00', $quote['deposit_amount']);
        $this->assertSame('188.00', $quote['total_amount']);
    }

    public function test_full_payment_below_the_required_deposit_is_rejected(): void
    {
        Storage::fake('local');
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $staff = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $this->actingAs($staff, 'staff')->post(route('staff.orders.store'), $this->orderData())->assertRedirect();
        $order = Order::query()->firstOrFail();

        $this->post(route('staff.payments.manual.store', $order->id), [
            'payment_type' => 'FULL_PAYMENT',
            'full_payment_amount' => '40.00',
            'method' => 'QR Payment',
            'payment_date' => '2020-01-01 10:00',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors('full_payment_amount');

        $this->assertSame('PENDING', $order->fresh()->booking_payment_status);
        $this->assertSame(0, $order->payments()->count());
    }

    public function test_invalid_fields_and_other_staff_roles_cannot_create_orders(): void
    {
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $this->actingAs($designer, 'staff')->get(route('staff.orders.create'))->assertForbidden();
        $this->post(route('staff.orders.store'), $this->orderData())->assertForbidden();

        $customerService = User::factory()->create(['role' => User::ROLE_CUSTOMER_SERVICE, 'is_active' => true]);
        $this->actingAs($customerService, 'staff')->post(route('staff.orders.store'), $this->orderData([
            'package_count' => 2,
            'side' => 'LELAKI',
            'customer_email' => 'invalid-email',
        ]))->assertSessionHasErrors(['side', 'customer_email']);

        $this->assertSame(0, Order::query()->count());
    }

    private function orderData(array $changes = []): array
    {
        return array_replace([
            'package_count' => 1,
            'package_type' => 'PUTERI_MANIS',
            'side' => 'LELAKI',
            'customer_name' => 'Test Customer',
            'customer_email' => 'TEST@example.com',
            'customer_phone' => '0123456789',
        ], $changes);
    }
}
