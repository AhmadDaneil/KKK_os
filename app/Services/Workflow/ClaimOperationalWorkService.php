<?php

namespace App\Services\Workflow;

use App\Models\DesignJob;
use App\Models\Order;
use App\Models\PackingJob;
use App\Models\PrintJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClaimOperationalWorkService
{
    public function claimDesign(DesignJob $designJob, User $actor): DesignJob
    {
        return DB::transaction(function () use ($designJob, $actor): DesignJob {
            $this->assertRole($actor, User::ROLE_DESIGNER);

            $order = Order::query()->whereKey($designJob->order_id)->lockForUpdate()->firstOrFail();
            $designJob = DesignJob::query()->whereKey($designJob->id)->lockForUpdate()->firstOrFail();

            if ($order->isAssignmentLocked() || ! in_array($designJob->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED'], true)) {
                throw new RuntimeException('This design task is no longer available to claim.');
            }

            $previousAssigneeId = $designJob->assigned_user_id;
            $this->assertAvailable($previousAssigneeId, $actor, [User::ROLE_DESIGNER]);

            $automaticAssignmentNeedsClaim = $designJob->status === 'READY_FOR_DESIGN'
                && $designJob->events()->where('event_type', 'DESIGNER_AUTO_ASSIGNED')->exists()
                && ! $designJob->events()->whereIn('event_type', ['DESIGNER_CLAIMED', 'DESIGNER_ASSIGNED', 'DESIGN_STARTED'])->exists();

            if ($previousAssigneeId === $actor->id && ! $automaticAssignmentNeedsClaim) {
                if ($order->designer_name_id && ! $order->designer_claimed_at
                    && $designJob->events()->where('event_type', 'DESIGNER_CLAIMED')->exists()) {
                    $order->update(['designer_claimed_at' => now()]);
                }

                return $designJob;
            }

            if ($previousAssigneeId !== $actor->id) {
                $designJob->update([
                    'assigned_user_id' => $actor->id,
                    'assigned_at' => now(),
                ]);
            }
            $designJob->events()->create([
                'event_type' => 'DESIGNER_CLAIMED',
                'from_status' => $designJob->status,
                'to_status' => $designJob->status,
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => [
                    'previous_assigned_user_id' => $previousAssigneeId,
                    'assigned_user_id' => $actor->id,
                    'assignment_mode' => 'STAFF_CLAIM',
                ],
            ]);

            if ($order->designer_name_id && ! $order->designer_claimed_at) {
                $order->update(['designer_claimed_at' => now()]);
            }

            return $designJob->fresh();
        }, 3);
    }

    public function claimPrint(PrintJob $printJob, User $actor): PrintJob
    {
        return DB::transaction(function () use ($printJob, $actor): PrintJob {
            $this->assertRole($actor, User::ROLE_PRODUCTION);

            $order = Order::query()->whereKey($printJob->order_id)->lockForUpdate()->firstOrFail();
            $printJob = PrintJob::query()->whereKey($printJob->id)->lockForUpdate()->firstOrFail();

            if ($order->isAssignmentLocked() || ! in_array($printJob->status, ['READY_FOR_PRINT', 'PRINTING'], true)) {
                throw new RuntimeException('This production task is not ready to claim. Confirm the balance payment first.');
            }

            $this->assertAvailable($order->printing_assigned_user_id, $actor, [User::ROLE_PRODUCTION]);
            $previousAssigneeId = $printJob->assigned_user_id;
            $this->assertAvailable($previousAssigneeId, $actor, [User::ROLE_PRODUCTION]);

            if ($previousAssigneeId === $actor->id) {
                return $printJob;
            }

            $printJob->update([
                'assigned_user_id' => $actor->id,
                'assigned_at' => now(),
            ]);

            if ($order->printing_assigned_user_id === null || ! $this->hasActiveRole($order->printing_assigned_user_id, [User::ROLE_PRODUCTION])) {
                $order->update(['printing_assigned_user_id' => $actor->id]);
            }

            $printJob->events()->create([
                'event_type' => 'PRINT_JOB_CLAIMED',
                'from_status' => $printJob->status,
                'to_status' => $printJob->status,
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => [
                    'previous_assigned_user_id' => $previousAssigneeId,
                    'assigned_user_id' => $actor->id,
                    'assignment_mode' => 'STAFF_CLAIM',
                ],
            ]);
            $order->statusEvents()->create([
                'event_type' => 'PRINTING_STAFF_CLAIMED',
                'from_status' => $order->status,
                'to_status' => $order->status,
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => ['print_job_id' => $printJob->id],
            ]);

            return $printJob->fresh();
        }, 3);
    }

    public function claimPacking(PackingJob $packingJob, User $actor): PackingJob
    {
        return DB::transaction(function () use ($packingJob, $actor): PackingJob {
            $this->assertRole($actor, User::ROLE_OM);

            $order = Order::query()->whereKey($packingJob->order_id)->lockForUpdate()->firstOrFail();
            $packingJob = PackingJob::query()->whereKey($packingJob->id)->lockForUpdate()->firstOrFail();

            if ($order->isAssignmentLocked() || ! in_array($packingJob->status, ['READY_FOR_PACKING', 'PACKING'], true)) {
                throw new RuntimeException('This packing task is no longer available to claim.');
            }

            $this->assertAvailable($order->packing_assigned_user_id, $actor, [User::ROLE_OM]);
            $previousAssigneeId = $packingJob->assigned_user_id;
            $this->assertAvailable($previousAssigneeId, $actor, [User::ROLE_OM]);

            if ($previousAssigneeId === $actor->id) {
                return $packingJob;
            }

            $packingJob->update([
                'assigned_user_id' => $actor->id,
                'assigned_at' => now(),
            ]);

            if ($order->packing_assigned_user_id === null || ! $this->hasActiveRole($order->packing_assigned_user_id, [User::ROLE_OM])) {
                $order->update(['packing_assigned_user_id' => $actor->id]);
            }

            $packingJob->events()->create([
                'event_type' => 'PACKING_JOB_CLAIMED',
                'from_status' => $packingJob->status,
                'to_status' => $packingJob->status,
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => [
                    'previous_assigned_user_id' => $previousAssigneeId,
                    'assigned_user_id' => $actor->id,
                    'assignment_mode' => 'STAFF_CLAIM',
                ],
            ]);
            $order->statusEvents()->create([
                'event_type' => 'PACKING_STAFF_CLAIMED',
                'from_status' => $order->status,
                'to_status' => $order->status,
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => ['packing_job_id' => $packingJob->id],
            ]);

            return $packingJob->fresh();
        }, 3);
    }

    public function claimDigitalOrder(Order $order, User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $this->assertRole($actor, User::ROLE_DIGITAL_DESIGNER);

            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->booking_payment_status !== 'PAID' || $order->isAssignmentLocked() || $order->digital_design_completed_at !== null) {
                throw new RuntimeException('This digital design task is no longer available to claim.');
            }

            $previousAssigneeId = $order->digital_designer_assigned_user_id;
            $this->assertAvailable($previousAssigneeId, $actor, [User::ROLE_DIGITAL_DESIGNER]);

            $automaticAssignmentNeedsClaim = $order->statusEvents()->where('event_type', 'DIGITAL_DESIGNER_AUTO_ASSIGNED')->exists()
                && ! $order->statusEvents()->where('event_type', 'DIGITAL_DESIGNER_CLAIMED')->exists();

            if ($previousAssigneeId === $actor->id && ! $automaticAssignmentNeedsClaim) {
                return $order;
            }

            $order->update(['digital_designer_assigned_user_id' => $actor->id]);
            $order->statusEvents()->create([
                'event_type' => 'DIGITAL_DESIGNER_CLAIMED',
                'from_status' => $order->status,
                'to_status' => $order->status,
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => [
                    'previous_assigned_user_id' => $previousAssigneeId,
                    'assigned_user_id' => $actor->id,
                    'assignment_mode' => 'STAFF_CLAIM',
                ],
            ]);

            return $order->fresh();
        }, 3);
    }

    /** @param list<string> $roles */
    private function assertRole(User $actor, string $role): void
    {
        abort_unless($actor->isActiveStaff() && $actor->role === $role, 403);
    }

    /** @param list<string> $roles */
    private function assertAvailable(?int $assignedUserId, User $actor, array $roles): void
    {
        if ($assignedUserId === null || $assignedUserId === $actor->id || ! $this->hasActiveRole($assignedUserId, $roles)) {
            return;
        }

        throw new RuntimeException('Another active staff member has already claimed this task.');
    }

    /** @param list<string> $roles */
    private function hasActiveRole(int $userId, array $roles): bool
    {
        return User::query()
            ->whereKey($userId)
            ->where('is_active', true)
            ->whereIn('role', $roles)
            ->exists();
    }
}
