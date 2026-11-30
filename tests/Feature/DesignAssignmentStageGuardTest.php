<?php

namespace Tests\Feature;

use App\Models\MergeJob;
use App\Models\Order;
use App\Models\User;
use App\Services\Design\InitializeDesignJobsForOrderService;
use App\Services\Orders\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DesignAssignmentStageGuardTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('finishedStages')]
    public function test_assignment_is_hidden_and_rejected_after_the_design_stage(string $portal, string $role, string $orderStatus, string $jobStatus): void
    {
        [$order, $leader, $target] = $this->designOrder();
        $actor = $role === User::ROLE_DESIGNER ? $leader : User::factory()->create(['role' => $role, 'is_active' => true]);
        $order->update(['status' => $orderStatus]);
        $order->designJobs()->update(['status' => $jobStatus]);
        $job = $order->designJobs()->firstOrFail();

        $this->actingAs($actor, $portal)->get(route($portal.'.orders.show', $order->order_id))
            ->assertDontSee('Assign Design')
            ->assertDontSee('Assign design to');
        $this->post(route($portal.'.design-jobs.assign', $job), ['assigned_user_id' => $target->id])
            ->assertUnprocessable();

        $this->assertSame($leader->id, $job->fresh()->assigned_user_id);
        $this->assertSame($orderStatus, $order->fresh()->status);
        $this->assertDatabaseMissing('design_job_events', ['design_job_id' => $job->id, 'event_type' => 'DESIGNER_ASSIGNED']);
    }

    public static function finishedStages(): array
    {
        $cases = [];
        foreach ([['admin', User::ROLE_ADMIN], ['staff', User::ROLE_OM], ['staff', User::ROLE_DESIGNER]] as [$portal, $role]) {
            foreach ([
                ['DESIGN_APPROVED', 'DESIGN_APPROVED'],
                ['PAID', 'READY_FOR_DESIGN'],
                ['PRINTING', 'DESIGN_IN_PROGRESS'],
                ['PRINTED', 'DESIGN_APPROVED'],
                ['PACKING', 'DESIGN_APPROVED'],
                ['COMPLETED', 'READY_FOR_DESIGN'],
            ] as [$orderStatus, $jobStatus]) {
                $cases[$role.' '.$orderStatus] = [$portal, $role, $orderStatus, $jobStatus];
            }
        }

        return $cases;
    }

    #[DataProvider('activeStages')]
    public function test_management_can_still_assign_active_design_work(string $status): void
    {
        [$order, , $target] = $this->designOrder();
        $om = User::factory()->create(['role' => User::ROLE_OM, 'is_active' => true]);
        $order->update(['status' => $status]);
        $order->designJobs()->update(['status' => $status]);
        $job = $order->designJobs()->firstOrFail();

        $this->actingAs($om, 'staff')->get(route('staff.orders.show', $order->order_id))->assertSee('Assign Design');
        $this->post(route('staff.design-jobs.assign', $job), ['assigned_user_id' => $target->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($target->id, $job->fresh()->assigned_user_id);
        $this->assertSame($status, $job->fresh()->status);
    }

    public static function activeStages(): array
    {
        return [['READY_FOR_DESIGN'], ['DESIGN_IN_PROGRESS'], ['DESIGN_READY'], ['CORRECTION_REQUESTED']];
    }

    /** @return array{Order, User, User} */
    private function designOrder(): array
    {
        $leader = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true, 'is_design_lead' => true]);
        $target = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true, 'is_design_lead' => false]);
        $order = app(CreateOrderService::class)->create(['package_count' => 2, 'package_type' => 'PUTERI_MANIS', 'customer_name' => 'Design Stage Guard Customer']);
        $order->update(['status' => 'DETAILS_CONFIRMED']);
        foreach ($order->packageSides as $side) {
            MergeJob::create([
                'job_id' => 'DESIGN-GUARD-'.$side->id, 'order_id' => $order->id,
                'order_package_side_id' => $side->id, 'side' => $side->side,
                'canonical_payload' => [], 'generated_at' => now(),
            ]);
        }
        app(InitializeDesignJobsForOrderService::class)->initialize($order);

        return [$order->fresh(), $leader, $target];
    }
}
