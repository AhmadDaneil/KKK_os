<?php

namespace Tests\Feature;

use App\Models\DesignJob;
use App\Models\MergeJob;
use App\Models\Order;
use App\Models\User;
use App\Services\Design\InitializeDesignJobsForOrderService;
use App\Services\Orders\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DesignerLeaderAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_leader_can_hand_off_an_automatically_assigned_order_to_an_active_designer(): void
    {
        [$order, $job, $leader, $designer] = $this->assignedOrder();
        $this->assertSame($leader->id, $job->assigned_user_id);
        $this->actingAs($leader, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertSee('Assign Design')
            ->assertSee('value="'.$designer->id.'"', false)
            ->assertDontSee('value="'.$leader->id.'"', false);

        $this->post(route('staff.design-jobs.assign', $job), ['assigned_user_id' => $designer->id])
            ->assertRedirect(route('staff.orders.index', ['workstream' => 'design']))
            ->assertSessionHasNoErrors();

        $this->assertSame($designer->id, $job->fresh()->assigned_user_id);
        $this->assertSame('READY_FOR_DESIGN', $job->fresh()->status);
        $event = $job->events()->where('event_type', 'DESIGNER_ASSIGNED')->sole();
        $this->assertSame($leader->id, $event->actor_user_id);
        $this->assertSame($leader->id, $event->metadata['previous_assigned_user_id']);
        $this->assertSame($designer->id, $event->metadata['assigned_user_id']);
        $this->actingAs($designer, 'staff')->get(route('staff.orders.index', ['workstream' => 'design']))->assertSee($order->order_id);
        $this->get(route('staff.orders.show', $order->order_id))->assertOk()->assertDontSee('Assign Design');
        $this->actingAs($leader, 'staff')->get(route('staff.orders.show', $order->order_id))->assertNotFound();
        $this->post(route('staff.design-jobs.assign', $job), ['assigned_user_id' => $designer->id])->assertForbidden();
        $this->assertSame(1, $job->events()->where('event_type', 'DESIGNER_ASSIGNED')->count());
    }

    #[DataProvider('nonLeaderRoles')]
    public function test_other_staff_cannot_reassign_designs_even_with_leader_flag(string $role): void
    {
        [$order, $job, $leader, $designer] = $this->assignedOrder();
        $actor = User::factory()->create(['role' => $role, 'is_active' => true, 'is_design_lead' => $role !== User::ROLE_DESIGNER]);
        if ($role === User::ROLE_DESIGNER) {
            $job->update(['assigned_user_id' => $actor->id]);
        }

        $this->actingAs($actor, 'staff')->post(route('staff.design-jobs.assign', $job), ['assigned_user_id' => $designer->id])
            ->assertForbidden();

        $this->assertSame($role === User::ROLE_DESIGNER ? $actor->id : $leader->id, $job->fresh()->assigned_user_id);
        $this->assertDatabaseMissing('design_job_events', ['design_job_id' => $job->id, 'event_type' => 'DESIGNER_ASSIGNED']);
    }

    public static function nonLeaderRoles(): array
    {
        return [[User::ROLE_DESIGNER], [User::ROLE_DIGITAL_DESIGNER], [User::ROLE_CUSTOMER_SERVICE], [User::ROLE_PRODUCTION]];
    }

    public function test_leader_cannot_reassign_another_designers_job(): void
    {
        [, $job, $leader, $designer] = $this->assignedOrder();
        $job->update(['assigned_user_id' => $designer->id]);

        $this->actingAs($leader, 'staff')->post(route('staff.design-jobs.assign', $job), ['assigned_user_id' => $designer->id])
            ->assertForbidden();

        $this->assertSame($designer->id, $job->fresh()->assigned_user_id);
        $this->assertDatabaseMissing('design_job_events', ['design_job_id' => $job->id, 'event_type' => 'DESIGNER_ASSIGNED']);
    }

    public function test_leader_can_only_choose_active_non_leader_physical_designers(): void
    {
        [$order, $job, $leader, $designer] = $this->assignedOrder();
        $digital = User::factory()->create(['role' => User::ROLE_DIGITAL_DESIGNER, 'is_active' => true]);
        $inactive = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => false, 'is_design_lead' => false]);
        $otherLeader = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true, 'is_design_lead' => true]);
        $this->actingAs($leader, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertDontSee('value="'.$digital->id.'"', false)
            ->assertDontSee('value="'.$inactive->id.'"', false)
            ->assertDontSee('value="'.$otherLeader->id.'"', false);

        foreach ([$digital, $inactive, $otherLeader] as $invalidAssignee) {
            $this->post(route('staff.design-jobs.assign', $job), ['assigned_user_id' => $invalidAssignee->id])
                ->assertSessionHasErrors('assigned_user_id');
            $this->assertSame($leader->id, $job->fresh()->assigned_user_id);
        }
        $this->assertDatabaseMissing('design_job_events', ['design_job_id' => $job->id, 'event_type' => 'DESIGNER_ASSIGNED']);
    }

    public function test_closed_orders_cannot_be_reassigned_by_the_leader(): void
    {
        [$order, $job, $leader, $designer] = $this->assignedOrder();
        $order->update(['status' => 'COMPLETED']);

        $this->actingAs($leader, 'staff')->post(route('staff.design-jobs.assign', $job), ['assigned_user_id' => $designer->id])
            ->assertUnprocessable();

        $this->assertSame($leader->id, $job->fresh()->assigned_user_id);
    }

    public function test_leader_sees_an_explanation_when_no_non_leader_designer_is_active(): void
    {
        [$order, , $leader, $designer] = $this->assignedOrder();
        $designer->update(['is_active' => false]);

        $this->actingAs($leader, 'staff')->get(route('staff.orders.show', $order->order_id))
            ->assertSee('No active designers are available.');
    }

    /** @return array{Order, DesignJob, User, User} */
    private function assignedOrder(): array
    {
        $leader = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true, 'is_design_lead' => true]);
        $designer = User::factory()->create(['role' => User::ROLE_DESIGNER, 'is_active' => true, 'is_design_lead' => false]);
        $order = app(CreateOrderService::class)->create(['package_count' => 1, 'side' => 'PEREMPUAN', 'customer_name' => 'Leader Assignment Customer']);
        $order->update(['status' => 'DETAILS_CONFIRMED']);
        MergeJob::create([
            'job_id' => 'LEADER-ASSIGNMENT', 'order_id' => $order->id,
            'order_package_side_id' => $order->packageSides->first()->id, 'side' => 'PEREMPUAN',
            'canonical_payload' => [], 'generated_at' => now(),
        ]);
        $job = app(InitializeDesignJobsForOrderService::class)->initialize($order)->first();

        return [$order->fresh(), $job, $leader, $designer];
    }
}
