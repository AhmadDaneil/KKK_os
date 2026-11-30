<?php

namespace App\Services\Design;

use App\Models\DesignJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignDesignJobService
{
    public function assign(
        DesignJob $designJob,
        User $assignee,
        ?User $actor = null
    ): DesignJob {
        $actor ??= $assignee;

        return DB::transaction(function () use ($designJob, $assignee, $actor) {
            $designJob = DesignJob::query()->whereKey($designJob->id)->lockForUpdate()->firstOrFail();
            if ($actor->isDesignLeader()) {
                abort_unless((int) $designJob->assigned_user_id === (int) $actor->id
                    && $assignee->isActiveStaff()
                    && $assignee->role === User::ROLE_DESIGNER
                    && ! $assignee->is_design_lead, 403);
            }
            abort_if($designJob->order->isAssignmentLocked(), 422, 'Completed or closed orders cannot be reassigned.');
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
