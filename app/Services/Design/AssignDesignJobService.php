<?php

namespace App\Services\Design;

use App\Models\DesignJob;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignDesignJobService
{
    public static function canAssign(DesignJob $designJob, Order $order): bool
    {
        return ! $order->isAssignmentLocked()
            && in_array($designJob->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED'], true)
            && in_array($order->status, ['DETAILS_CONFIRMED', 'READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED'], true);
    }

    public function assign(
        DesignJob $designJob,
        User $assignee,
        ?User $actor = null
    ): DesignJob {
        $actor ??= $assignee;

        return DB::transaction(function () use ($designJob, $assignee, $actor) {
            $order = Order::query()->whereKey($designJob->order_id)->lockForUpdate()->firstOrFail();
            $designJob = DesignJob::query()->whereKey($designJob->id)->lockForUpdate()->firstOrFail();
            if ($actor->isDesignLeader()) {
                abort_unless((int) $designJob->assigned_user_id === (int) $actor->id
                    && $assignee->isActiveStaff()
                    && $assignee->role === User::ROLE_DESIGNER
                    && ! $assignee->is_design_lead, 403);
            }
            abort_unless(self::canAssign($designJob, $order), 422, 'Design assignment is only available while design work is active.');
            $previousUserId = $designJob->assigned_user_id;

            $designJob->update([
                'assigned_user_id' => $assignee->id,
                'assigned_at' => now(),
            ]);

            $designJob->events()->create([
                'event_type' => 'DESIGNER_ASSIGNED',
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => [
                    'previous_assigned_user_id' => $previousUserId,
                    'assigned_user_id' => $assignee->id,
                ],
            ]);

            return $designJob->fresh();
        });
    }
}
