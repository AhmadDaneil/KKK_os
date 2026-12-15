<?php

namespace Tests\Feature\Admin;

use App\Models\PriceCatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerFormPreviewTest extends TestCase
{
    use RefreshDatabase;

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
            ->assertSee('if (true)', false);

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
