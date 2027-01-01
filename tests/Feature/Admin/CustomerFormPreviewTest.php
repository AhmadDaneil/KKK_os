<?php

namespace Tests\Feature\Admin;

use App\Models\OrderPricingProfile;
use App\Models\PriceCatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerFormPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_view_opens_the_selected_preview_document_or_summary_in_a_new_tab(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $selection = ['brand' => 'cetaking', 'package' => 'PUTERI_MANIS', 'packages' => 2, 'side' => 'PEREMPUAN'];

        $this->actingAs($admin, 'admin')
            ->get(route('admin.customer-form-preview', $selection + ['view' => 'form']))
            ->assertOk()
            ->assertSee('Full View (new tab)')
            ->assertSee('formaction="'.route('admin.customer-form-preview.document').'" formtarget="_blank"', false)
            ->assertSee('value="cetaking" selected', false);

        $this->get(route('admin.customer-form-preview', $selection + ['view' => 'summary', 'payment' => 'pending']))
            ->assertOk()
            ->assertSee('formaction="'.route('admin.customer-form-preview.summary').'" formtarget="_blank"', false)
            ->assertSee('value="pending" selected', false);

        $this->get(route('admin.customer-form-preview.document', $selection))
            ->assertOk()->assertSee('Event 1 – Bride')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<button type="button" class="preview-navigation-disabled" disabled>Track Progress</button>', false)
            ->assertSee('<button type="button" class="preview-navigation-disabled" disabled>← Back to home</button>', false)
            ->assertSee('<button type="button" class="back-home-button preview-navigation-disabled" disabled>', false);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    public function test_guests_and_non_admin_staff_cannot_open_the_preview(): void
    {
        $this->get(route('admin.customer-form-preview'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.customer-form-preview.document'))->assertRedirect(route('admin.login'));

        $staff = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);

        $this->actingAs($staff, 'admin')
            ->get(route('admin.customer-form-preview.document'))
            ->assertForbidden();
    }

    public function test_admin_can_inspect_sample_forms_without_creating_an_order_or_payment(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.customer-form-preview', ['packages' => 2, 'side' => 'PEREMPUAN']))
            ->assertOk()
            ->assertSee('Customer Form Preview')
            ->assertSee('No order is created')
            ->assertSee('packages=2', false);

        $this->get(route('admin.customer-form-preview.document', ['packages' => 2, 'side' => 'PEREMPUAN']))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Couple Details')
            ->assertSee('Two-Package Settings')
            ->assertSee('Event 1 – Bride')
            ->assertSee('Event 2 – Groom')
            ->assertSee('Preview only — changes are not saved')
            ->assertSee('disabled>Save Draft', false);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    public function test_preview_uses_active_package_quantities_from_the_catalog(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        PriceCatalogItem::create([
            'code' => 'PREVIEW-TEST-50',
            'item_type' => 'PACKAGE_TIER',
            'name' => 'Jelata 50',
            'unit_price' => 100,
            'is_active' => true,
            'metadata' => ['package_type' => 'JELATA', 'card_quantity' => 50, 'package_counts' => [1]],
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.customer-form-preview.document', ['package' => 'JELATA']))
            ->assertOk()
            ->assertHeader('Content-Security-Policy', "sandbox allow-scripts allow-same-origin; form-action 'none'; object-src 'none'; frame-ancestors 'self'")
            ->assertSee('50 cards');
    }

    public function test_order_summary_preview_is_admin_only_and_does_not_create_orders(): void
    {
        $this->get(route('admin.customer-form-preview.summary'))->assertRedirect(route('admin.login'));

        $staff = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true]);
        $this->actingAs($staff, 'admin')
            ->get(route('admin.customer-form-preview.summary'))
            ->assertForbidden();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        PriceCatalogItem::create([
            'code' => 'JELATA_CARD_200',
            'item_type' => 'PACKAGE_TIER',
            'name' => 'Jelata 200',
            'unit_price' => 109,
            'is_active' => true,
            'metadata' => ['package_type' => 'JELATA', 'card_quantity' => 200, 'package_counts' => [1]],
        ]);
        OrderPricingProfile::create([
            'code' => 'V1_ONE_PACKAGE',
            'name' => 'One package',
            'currency' => 'MYR',
            'deposit_method' => 'FIXED',
            'deposit_value' => 50,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.customer-form-preview', ['view' => 'summary']))
            ->assertOk()
            ->assertSee(route('admin.customer-form-preview.summary', ['brand' => 'kingkadkahwin', 'package' => 'JELATA', 'packages' => 1, 'side' => 'LELAKI', 'payment' => 'paid']));

        $this->get(route('admin.customer-form-preview.summary'))
            ->assertOk()
            ->assertSee('<button type="button" class="preview-navigation-disabled" disabled>Track Progress</button>', false)
            ->assertSee('ORDER SUMMARY')
            ->assertSee('Muhammad Syafiq Bin Rahim')
            ->assertSee('RM 109.00')
            ->assertSee('RM 50.00')
            ->assertSee('Admin preview')
            ->assertHeader('Content-Security-Policy', "sandbox allow-scripts allow-same-origin; form-action 'none'; object-src 'none'; frame-ancestors 'self'");

        $this->get(route('admin.customer-form-preview.summary', ['payment' => 'pending']))
            ->assertOk()
            ->assertSee('Pending Payment')
            ->assertSee('Deposit Due Now')
            ->assertSee('Continue to Payment RM 50.00')
            ->assertDontSee('Open order dashboard');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    public function test_summary_preview_explains_missing_pricing_configuration(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.customer-form-preview.summary'))
            ->assertUnprocessable()
            ->assertSee('Order Summary preview unavailable');
    }

    public function test_single_package_preview_uses_the_selected_side(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.customer-form-preview.document', ['packages' => 1, 'side' => 'PEREMPUAN']))
            ->assertOk()
            ->assertSee("Package – Bride's Side")
            ->assertDontSee('Two-Package Settings');
    }
}
