<?php

namespace App\Services\Packing;

use App\Models\Order;
use App\Models\PackingJob;
use App\Models\User;
use App\Services\Workflow\ResolveAutomaticAssigneeService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InitializePackingJobForOrderService
{
    public function __construct(private ResolveAutomaticAssigneeService $assignees) {}

    public function initialize(Order $order): PackingJob
    {
        return DB::transaction(function () use ($order) {
            $order->refresh();
            $order->load('printJobs');

            if ($order->status !== 'PRINTED') {
                throw new RuntimeException(
                    "Order {$order->order_id} must be PRINTED before packing can be initialized."
                );
            }

            if ($order->printJobs->count() !== (int) $order->package_count) {
                throw new RuntimeException(
                    "Order {$order->order_id} does not have the expected number of print jobs."
                );
            }

            if ($order->printJobs->contains(fn ($job) => $job->status !== 'PRINTED')) {
                throw new RuntimeException(
                    "All print jobs for order {$order->order_id} must be PRINTED before packing."
                );
            }

            $operationManager = null;

            if ($order->packing_assigned_user_id === null) {
                $operationManager = $this->assignees->soleActiveStaff(User::ROLE_OM);

                if ($operationManager) {
                    $order->update(['packing_assigned_user_id' => $operationManager->id]);
                    $order->statusEvents()->create([
                        'event_type' => 'PACKING_FULFILMENT_STAFF_AUTO_ASSIGNED',
                        'from_status' => $order->status,
                        'to_status' => $order->status,
                        'occurred_at' => now(),
                        'metadata' => [
                            'assigned_user_id' => $operationManager->id,
                            'assignment_mode' => 'AUTOMATIC_SINGLE_ACTIVE_OM',
                        ],
                    ]);
                    $order->refresh();
                }
            }

            $packingJob = PackingJob::firstOrCreate(
                ['order_id' => $order->id],
                [
                    'status' => 'READY_FOR_PACKING',
                    'assigned_user_id' => $order->packing_assigned_user_id,
                    'assigned_at' => $order->packing_assigned_user_id ? now() : null,
                ]
            );

            if ($packingJob->wasRecentlyCreated) {
                foreach ($order->printJobs as $printJob) {
                    $packingJob->items()->create([
                        'print_job_id' => $printJob->id,
                        'order_package_side_id' => $printJob->order_package_side_id,
                        'side' => $printJob->side,
                    ]);
                }

                $packingJob->events()->create([
                    'event_type' => 'PACKING_JOB_CREATED',
                    'from_status' => null,
                    'to_status' => 'READY_FOR_PACKING',
                    'occurred_at' => now(),
                    'metadata' => [
                        'item_count' => $order->printJobs->count(),
                    ],
                ]);
            } elseif ($operationManager && $packingJob->assigned_user_id === null) {
                $packingJob->update([
                    'assigned_user_id' => $operationManager->id,
                    'assigned_at' => now(),
                ]);
                $packingJob->events()->create([
                    'event_type' => 'PACKING_JOB_AUTO_ASSIGNED',
                    'to_status' => $packingJob->status,
                    'occurred_at' => now(),
                    'metadata' => [
                        'assigned_user_id' => $operationManager->id,
                        'assignment_mode' => 'AUTOMATIC_SINGLE_ACTIVE_OM',
                    ],
                ]);
            }

            return $packingJob->fresh(['items', 'events']);
        });
    }
}
