<?php

namespace Tests\Feature\Staff;

use App\Models\User;
use App\Services\Design\ApproveArtworkService;
use App\Services\Design\CreateArtworkVersionService;
use App\Services\Design\InitializeDesignJobsForOrderService;
use App\Services\Design\MarkDesignReadyService;
use App\Services\Design\StartDesignJobService;
use App\Services\Merge\GenerateMergeJobsForOrderService;
use App\Services\Orders\ConfirmOrderDetailsService;
use App\Services\Orders\CreateOrderService;
use App\Services\Orders\SaveOrderDraftService;
use App\Services\Packing\InitializePackingJobForOrderService;
use App\Services\Printing\InitializePrintJobsForOrderService;
use App\Services\Printing\SyncOrderPrintStatusService;
use App\Services\Workflow\ResolveAutomaticAssigneeService;
use Database\Seeders\KkkPackagePriceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderProductionAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_om_cannot_view_assignment_controls_or_assign_orders(): void
    {
        $om = $this->staff(User::ROLE_OM);
        $order = $this->approvedOrder();
        $production = $this->staff(User::ROLE_PRODUCTION);
        $this->actingAs($om)->get(route('staff.orders.show', $order->order_id))
            ->assertOk()->assertDontSee('Assign Production Staff')->assertDontSee('Assign OM');
        $this->actingAs($om)->post(route('staff.orders.assign-printing', $order), ['assigned_user_id' => $production->id])->assertForbidden();
        $this->actingAs($om)->post(route('staff.orders.assign-packing-fulfilment', $order), ['assigned_user_id' => $om->id])->assertForbidden();
        $this->assertNull($order->fresh()->printing_assigned_user_id);
        $this->assertNull($order->fresh()->packing_assigned_user_id);
    }

    public function test_admin_can_assign_production_staff_after_design_approval_and_assignees_can_view_read_only_order(): void
    {
        $operationManagement = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);
        $production = $this->staff(User::ROLE_PRODUCTION);
        $otherProduction = $this->staff(User::ROLE_PRODUCTION);
        $packingOperationManagement = $this->staff(User::ROLE_OM);
        $order = $this->approvedOrder();

        $this->actingAs($operationManagement)
            ->get(route('admin.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Assign Production Staff')
            ->assertSee('Assign OM');

        $this->actingAs($operationManagement)
            ->post(route('admin.orders.assign-printing', $order), ['assigned_user_id' => $production->id])
            ->assertRedirect();

        $this->actingAs($operationManagement)
            ->post(route('admin.orders.assign-packing-fulfilment', $order), ['assigned_user_id' => $packingOperationManagement->id])
            ->assertRedirect();

        $this->assertSame($production->id, $order->fresh()->printing_assigned_user_id);
        $this->assertSame($packingOperationManagement->id, $order->fresh()->packing_assigned_user_id);

        $managementView = $this->actingAs($operationManagement)
            ->get(route('admin.orders.show', $order->order_id));
        $managementView->assertOk()
            ->assertSee('Reassign Production Staff')
            ->assertSee('Reassign OM')
            ->assertDontSee(route('staff.print-jobs.assign', $order->printJobs->first()));

        $this->actingAs($production)
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee($order->order_id);

        $this->actingAs($packingOperationManagement)
            ->get(route('staff.orders.index', ['workstream' => 'packing']))
            ->assertOk()
            ->assertSee($order->order_id);

        foreach ([$production] as $assignee) {
            $this->actingAs($assignee)
                ->get(route('staff.orders.index'))
                ->assertOk()
                ->assertSee($order->order_id);

            $this->actingAs($assignee)
                ->get(route('staff.orders.show', $order->order_id))
                ->assertOk()
                ->assertDontSee('Assign Production Staff')
                ->assertSee($order->order_id);
        }

        $this->actingAs($otherProduction)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertNotFound();
    }

    public function test_order_assignments_are_inherited_when_printing_and_packing_jobs_are_created(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $production = $this->staff(User::ROLE_PRODUCTION);
        $packingOperationManagement = $this->staff(User::ROLE_OM);
        $order = $this->approvedOrder();

        $this->actingAs($admin)
            ->post(route('admin.orders.assign-printing', $order), ['assigned_user_id' => $production->id])
            ->assertRedirect();
        $this->actingAs($admin)
            ->post(route('admin.orders.assign-packing-fulfilment', $order), ['assigned_user_id' => $packingOperationManagement->id])
            ->assertRedirect();

        $order->update(['status' => 'PAID']);
        $printJobs = app(InitializePrintJobsForOrderService::class)->initialize($order->fresh());

        $this->assertTrue($printJobs->every(fn ($job) => $job->assigned_user_id === $production->id));
        $this->assertTrue($printJobs->every(fn ($job) => $job->status === 'READY_FOR_PRINT'));

        $printJobs->each(fn ($job) => $job->update(['status' => 'PRINTED']));
        $order->update(['status' => 'PRINTED']);
        $packingOperationManagementJob = app(InitializePackingJobForOrderService::class)->initialize($order->fresh());

        $this->assertSame($packingOperationManagement->id, $packingOperationManagementJob->assigned_user_id);
    }

    public function test_design_jobs_are_auto_assigned_to_a_physical_designer(): void
    {
        $order = $this->confirmedOrder();
        $this->staff(User::ROLE_DIGITAL_DESIGNER);
        $designer = $this->staff(User::ROLE_DESIGNER);

        app(GenerateMergeJobsForOrderService::class)->generate($order);
        $designJobs = app(InitializeDesignJobsForOrderService::class)->initialize($order->fresh());

        $this->assertTrue($designJobs->every(fn ($job) => $job->assigned_user_id === $designer->id));
        $this->assertSame(1, $designJobs->first()->events()->where('event_type', 'DESIGNER_AUTO_ASSIGNED')->count());
    }

    public function test_design_jobs_use_first_active_physical_designer_when_multiple_exist(): void
    {
        $order = $this->confirmedOrder();
        $designer = $this->staff(User::ROLE_DESIGNER);
        $this->staff(User::ROLE_DESIGNER);
        $this->staff(User::ROLE_DIGITAL_DESIGNER);

        app(GenerateMergeJobsForOrderService::class)->generate($order);
        $designJobs = app(InitializeDesignJobsForOrderService::class)->initialize($order->fresh());

        $this->assertTrue($designJobs->every(fn ($job) => $job->assigned_user_id === $designer->id));
        $this->assertSame(1, $designJobs->first()->events()->where('event_type', 'DESIGNER_AUTO_ASSIGNED')->count());
    }

    public function test_printing_order_is_auto_assigned_when_one_active_production_account_exists(): void
    {
        $order = $this->approvedOrder();
        $productionStaff = User::query()
            ->where('role', User::ROLE_PRODUCTION)
            ->where('is_active', true)
            ->firstOrFail();

        $printJobs = app(InitializePrintJobsForOrderService::class)->initialize($order);

        $this->assertSame($productionStaff->id, $order->fresh()->printing_assigned_user_id);
        $this->assertTrue($printJobs->every(fn ($job) => $job->assigned_user_id === $productionStaff->id));
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->id,
            'event_type' => 'PRINTING_STAFF_AUTO_ASSIGNED',
        ]);
    }

    public function test_printing_order_is_auto_assigned_when_multiple_active_production_accounts_exist(): void
    {
        $order = $this->approvedOrder();
        $this->staff(User::ROLE_PRODUCTION);
        $productionStaff = app(ResolveAutomaticAssigneeService::class)->firstActiveStaff(User::ROLE_PRODUCTION);

        $printJobs = app(InitializePrintJobsForOrderService::class)->initialize($order);

        $this->assertNotNull($productionStaff);
        $this->assertSame($productionStaff->id, $order->fresh()->printing_assigned_user_id);
        $this->assertTrue($printJobs->every(fn ($job) => $job->assigned_user_id === $productionStaff->id));
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->id,
            'event_type' => 'PRINTING_STAFF_AUTO_ASSIGNED',
        ]);
    }

    public function test_printing_jobs_can_be_created_when_no_active_production_account_exists(): void
    {
        $order = $this->approvedOrder();
        User::query()
            ->where('role', User::ROLE_PRODUCTION)
            ->update(['is_active' => false]);

        $printJobs = app(InitializePrintJobsForOrderService::class)->initialize($order->fresh());

        $this->assertNull($order->fresh()->printing_assigned_user_id);
        $this->assertTrue($printJobs->every(fn ($job) => $job->assigned_user_id === null));
        $this->assertDatabaseMissing('order_status_events', [
            'order_id' => $order->id,
            'event_type' => 'PRINTING_STAFF_AUTO_ASSIGNED',
        ]);
    }

    public function test_auto_assigned_completed_design_waiting_for_payment_alerts_its_production_staff(): void
    {
        $order = $this->approvedOrder();
        $otherProductionStaff = $this->staff(User::ROLE_PRODUCTION);
        $productionStaff = app(ResolveAutomaticAssigneeService::class)->firstActiveStaff(User::ROLE_PRODUCTION);

        $printJobs = app(InitializePrintJobsForOrderService::class)->initialize($order->fresh());

        $this->assertNotNull($productionStaff);
        $this->assertTrue($printJobs->every(fn ($job) => $job->status === 'WAITING_FOR_PAYMENT' && $job->assigned_user_id === $productionStaff->id));

        $this->actingAs($productionStaff)
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertSee($order->order_id);

        $this->actingAs($productionStaff)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee($productionStaff->name)
            ->assertSee('Awaiting full payment confirmation before printing can begin.');

        $this->actingAs($productionStaff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Design Complete')
            ->assertSee('is-pulsing', false)
            ->assertSee('1', false);

        $this->actingAs($otherProductionStaff)
            ->get(route('staff.orders.index', ['workstream' => 'printing']))
            ->assertOk()
            ->assertDontSee($order->order_id);
    }

    public function test_auto_assigned_ready_print_jobs_can_be_started_by_production_staff(): void
    {
        $order = $this->approvedOrder();
        $this->staff(User::ROLE_PRODUCTION);
        $order->update(['status' => 'PAID']);
        $productionStaff = app(ResolveAutomaticAssigneeService::class)->firstActiveStaff(User::ROLE_PRODUCTION);

        $printJobs = app(InitializePrintJobsForOrderService::class)->initialize($order->fresh());
        app(SyncOrderPrintStatusService::class)->sync($order->fresh());

        $this->assertNotNull($productionStaff);
        $this->assertTrue($printJobs->every(fn ($job) => $job->status === 'READY_FOR_PRINT' && $job->assigned_user_id === $productionStaff->id));

        $this->actingAs($productionStaff)
            ->get(route('staff.orders.index', ['workstream' => 'printing', 'status' => 'READY_FOR_PRINT']))
            ->assertOk()
            ->assertSee($order->order_id);

        $this->actingAs($productionStaff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Printing Not Started')
            ->assertSee('is-pulsing', false);

        $this->actingAs($productionStaff)
            ->get(route('staff.orders.show', $order->order_id))
            ->assertOk()
            ->assertSee('Start Printing');

        $this->actingAs($productionStaff)
            ->post(route('staff.print-jobs.start', $printJobs->first()))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('PRINTING', $printJobs->first()->fresh()->status);
    }

    public function test_packing_order_is_auto_assigned_only_when_one_active_om_account_exists(): void
    {
        $order = $this->printedOrder();
        $operationManagement = $this->staff(User::ROLE_OM);

        $packingJob = app(InitializePackingJobForOrderService::class)->initialize($order);

        $this->assertSame($operationManagement->id, $order->fresh()->packing_assigned_user_id);
        $this->assertSame($operationManagement->id, $packingJob->assigned_user_id);
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->id,
            'event_type' => 'PACKING_FULFILMENT_STAFF_AUTO_ASSIGNED',
        ]);
    }

    public function test_packing_order_is_auto_assigned_when_multiple_active_om_accounts_exist(): void
    {
        $order = $this->printedOrder();
        $firstOperationManager = $this->staff(User::ROLE_OM);
        $this->staff(User::ROLE_OM);

        $packingJob = app(InitializePackingJobForOrderService::class)->initialize($order);

        $this->assertSame($firstOperationManager->id, $order->fresh()->packing_assigned_user_id);
        $this->assertSame($firstOperationManager->id, $packingJob->assigned_user_id);
        $this->assertDatabaseHas('order_status_events', [
            'order_id' => $order->id,
            'event_type' => 'PACKING_FULFILMENT_STAFF_AUTO_ASSIGNED',
        ]);
    }

    public function test_production_assignment_rejects_wrong_staff_role_and_unapproved_design(): void
    {
        $operationManagement = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);
        $approvedOrder = $this->approvedOrder();

        $this->actingAs($operationManagement)
            ->from(route('admin.orders.show', $approvedOrder->order_id))
            ->post(route('admin.orders.assign-printing', $approvedOrder), ['assigned_user_id' => $designer->id])
            ->assertRedirect(route('admin.orders.show', $approvedOrder->order_id))
            ->assertSessionHasErrors('assigned_user_id');

        $unapprovedOrder = $this->confirmedOrder();

        $this->actingAs($operationManagement)
            ->post(route('admin.orders.assign-packing-fulfilment', $unapprovedOrder), ['assigned_user_id' => $designer->id])
            ->assertUnprocessable();
    }

    public function test_completed_order_cannot_be_reassigned(): void
    {
        $manager = $this->staff(User::ROLE_ADMIN);
        $designer = $this->staff(User::ROLE_DESIGNER);
        $production = $this->staff(User::ROLE_PRODUCTION);
        $order = $this->approvedOrder();
        $designJob = $order->designJobs()->firstOrFail();
        $order->update(['status' => 'COMPLETED']);

        $this->actingAs($manager)
            ->get(route('admin.orders.show', $order->order_id))
            ->assertOk()
            ->assertDontSee('Assign Production Staff')
            ->assertDontSee('Reassign Designer');

        $this->actingAs($manager)
            ->post(route('admin.design-jobs.assign', $designJob), ['assigned_user_id' => $designer->id])
            ->assertUnprocessable();

        $this->actingAs($manager)
            ->post(route('admin.orders.assign-printing', $order), ['assigned_user_id' => $production->id])
            ->assertUnprocessable();
    }

    public function test_specialist_staff_cannot_assign_production_staff(): void
    {
        $designer = $this->staff(User::ROLE_DESIGNER);
        $production = $this->staff(User::ROLE_PRODUCTION);
        $order = $this->approvedOrder();

        $this->actingAs($designer)
            ->post(route('staff.orders.assign-printing', $order), [
                'assigned_user_id' => $production->id,
            ])
            ->assertForbidden();

        $this->assertNull($order->fresh()->printing_assigned_user_id);
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function approvedOrder()
    {
        $order = $this->confirmedOrder();

        User::factory()->create([
            'role' => User::ROLE_DESIGNER,
            'is_active' => true,
            'is_design_lead' => true,
        ]);

        User::factory()->create([
            'role' => User::ROLE_PRODUCTION,
            'is_active' => true,
            'is_primary_production' => true,
        ]);

        app(GenerateMergeJobsForOrderService::class)->generate($order);
        $designJobs = app(InitializeDesignJobsForOrderService::class)->initialize($order->fresh());

        foreach ($designJobs as $designJob) {
            $designJob = app(StartDesignJobService::class)->start($designJob);
            app(CreateArtworkVersionService::class)->create($designJob, [
                'storage_path' => "artworks/{$designJob->side}/v1.pdf",
                'preview_storage_path' => "artworks/{$designJob->side}/v1-preview.png",
                'original_filename' => "{$designJob->side}-v1.pdf",
                'mime_type' => 'application/pdf',
            ]);
            $designJob = app(MarkDesignReadyService::class)->markReady($designJob->fresh());
            app(ApproveArtworkService::class)->approve($designJob);
        }

        $order->update(['status' => 'DESIGN_APPROVED']);

        return $order->fresh();
    }

    private function printedOrder()
    {
        $order = $this->approvedOrder();
        $order->update(['status' => 'PAID']);

        $printJobs = app(InitializePrintJobsForOrderService::class)->initialize($order->fresh());
        $printJobs->each(fn ($job) => $job->update(['status' => 'PRINTED']));
        $order->update(['status' => 'PRINTED']);

        return $order->fresh();
    }

    private function confirmedOrder()
    {
        $this->seed(KkkPackagePriceCatalogSeeder::class);
        $order = app(CreateOrderService::class)->create([
            'package_count' => 1,
            'package_type' => 'PUTERI_MANIS',
            'side' => 'LELAKI',
            'customer_name' => 'Production Assignment Test',
        ]);

        app(SaveOrderDraftService::class)->save($order, [
            'card_quantity' => 200,
            'couple' => ['groom_name' => 'Muhammad Syafiq', 'bride_name' => 'Nur Awanis'],
            'sides' => [
                'LELAKI' => [
                    'card_quantity' => 200,
                    'design' => ['design_code' => 'L101'],
                    'parents' => ['father_name' => 'Bapa Lelaki', 'mother_name' => 'Ibu Lelaki'],
                    'event' => [
                        'event_date' => '2026-12-20',
                        'meal_time' => '12:00',
                        'meal_end_time' => '16:00',
                        'venue_name' => 'Dewan Lelaki',
                        'full_address' => 'Alamat Test',
                        'google_maps_url' => 'https://maps.app.goo.gl/example',
                        'contacts' => [
                            1 => ['contact_name' => 'Contact 1', 'contact_phone' => '0111111111'],
                            2 => ['contact_name' => 'Contact 2', 'contact_phone' => '0122222222'],
                            3 => ['contact_name' => 'Contact 3', 'contact_phone' => '0133333333'],
                        ],
                    ],
                ],
            ],
            'fulfilment' => ['method' => 'PICKUP'],
        ]);

        return app(ConfirmOrderDetailsService::class)->confirm($order->fresh());
    }
}
