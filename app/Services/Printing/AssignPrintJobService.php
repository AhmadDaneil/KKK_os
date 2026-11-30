<?php

namespace App\Services\Printing;

use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignPrintJobService
{
    public static function canAssignForOrder(Order $order): bool
    {
        return ! $order->isAssignmentLocked()
            && in_array($order->status, ['DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING'], true);
    }

    public static function canAssign(PrintJob $printJob, Order $order): bool
    {
        return self::canAssignForOrder($order)
            && in_array($printJob->status, ['WAITING_FOR_PAYMENT', 'READY_FOR_PRINT', 'PRINTING'], true);
    }

    public function assign(
        PrintJob $printJob,
        User $assignee,
        ?User $actor = null
    ): PrintJob {
        $actor ??= $assignee;

        return DB::transaction(function () use ($printJob, $assignee, $actor) {
            $order = Order::query()->whereKey($printJob->order_id)->lockForUpdate()->firstOrFail();
            $printJob = PrintJob::query()->whereKey($printJob->id)->lockForUpdate()->firstOrFail();
            abort_unless(self::canAssign($printJob, $order), 422, 'Assignment is only available while this stage is active.');
            $previousUserId = $printJob->assigned_user_id;

            $printJob->update([
                'assigned_user_id' => $assignee->id,
                'assigned_at' => now(),
            ]);

            $printJob->events()->create([
                'event_type' => 'PRINT_JOB_ASSIGNED',
                'actor_user_id' => $actor->id,
                'occurred_at' => now(),
                'metadata' => [
                    'previous_assigned_user_id' => $previousUserId,
                    'assigned_user_id' => $assignee->id,
                ],
            ]);

            return $printJob->fresh();
        });
    }
}
