<?php

namespace App\Services\Packing;

use App\Models\Order;
use App\Models\PackingJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignPackingJobService
{
    public static function canAssignForOrder(Order $order): bool
    {
        return ! $order->isAssignmentLocked()
            && in_array($order->status, ['DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING', 'PRINTED', 'PACKING'], true);
    }

    public static function canAssign(PackingJob $packingJob, Order $order): bool
    {
        return self::canAssignForOrder($order)
            && in_array($packingJob->status, ['READY_FOR_PACKING', 'PACKING'], true);
    }

    public function assign(
        PackingJob $packingJob,
        User $assignee,
        ?User $actor = null
    ): PackingJob {
        $actor ??= $assignee;

        return DB::transaction(function () use ($packingJob, $assignee, $actor) {
            $order = Order::query()->whereKey($packingJob->order_id)->lockForUpdate()->firstOrFail();
            $packingJob = PackingJob::query()->whereKey($packingJob->id)->lockForUpdate()->firstOrFail();
            abort_unless(self::canAssign($packingJob, $order), 422, 'Assignment is only available while this stage is active.');
            $previousUserId = $packingJob->assigned_user_id;

            $packingJob->update([
                'assigned_user_id' => $assignee->id,
                'assigned_at' => now(),
            ]);

            $packingJob->events()->create([
                'event_type' => 'PACKING_JOB_ASSIGNED',
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => [
                    'previous_assigned_user_id' => $previousUserId,
                    'assigned_user_id' => $assignee->id,
                ],
            ]);

            return $packingJob->fresh();
        });
    }
}
