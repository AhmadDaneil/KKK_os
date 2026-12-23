<?php

namespace App\Services\Printing;

use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Workflow\ResolveAutomaticAssigneeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InitializePrintJobsForOrderService
{
    public function __construct(private ResolveAutomaticAssigneeService $assignees) {}

    public function initialize(Order $order): Collection
    {
        return DB::transaction(function () use ($order) {
            $order->refresh();
            $order->load([
                'designJobs.artworkVersions',
            ]);

            if (! in_array($order->status, ['DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID'], true)) {
                throw new RuntimeException(
                    "Order {$order->order_id} must have approved artwork before print jobs can be initialized."
                );
            }

            $initialStatus = $order->status === 'PAID'
                ? 'READY_FOR_PRINT'
                : 'WAITING_FOR_PAYMENT';

            if ($order->designJobs->count() !== (int) $order->package_count) {
                throw new RuntimeException(
                    "Order {$order->order_id} does not have the expected number of design jobs."
                );
            }

            $productionStaff = null;

            if ($order->printing_assigned_user_id === null) {
                $productionStaff = $this->assignees->firstActiveStaff(User::ROLE_PRODUCTION);

                if ($productionStaff) {
                    $order->update(['printing_assigned_user_id' => $productionStaff->id]);
                    $order->statusEvents()->create([
                        'event_type' => 'PRINTING_STAFF_AUTO_ASSIGNED',
                        'from_status' => $order->status,
                        'to_status' => $order->status,
                        'occurred_at' => now(),
                        'metadata' => [
                            'assigned_user_id' => $productionStaff->id,
                            'assignment_mode' => 'AUTOMATIC_PRODUCTION_HANDOFF',
                        ],
                    ]);
                    $order->refresh();
                }
            }

            $jobs = collect();

            foreach ($order->designJobs as $designJob) {
                if ($designJob->status !== 'DESIGN_APPROVED') {
                    throw new RuntimeException(
                        "Design job {$designJob->id} must be DESIGN_APPROVED before printing."
                    );
                }

                $latestArtwork = $designJob->artworkVersions
                    ->sortByDesc('version_number')
                    ->first();

                $printJob = PrintJob::firstOrCreate(
                    [
                        'design_job_id' => $designJob->id,
                    ],
                    [
                        'order_id' => $order->id,
                        'order_package_side_id' => $designJob->order_package_side_id,
                        'artwork_version_id' => $latestArtwork?->id,
                        'side' => $designJob->side,
                        'status' => $initialStatus,
                        'quantity' => $order->card_quantity,
                        'assigned_user_id' => $order->printing_assigned_user_id,
                        'assigned_at' => $order->printing_assigned_user_id ? now() : null,
                    ]
                );

                if ($printJob->wasRecentlyCreated) {
                    $printJob->events()->create([
                        'event_type' => 'PRINT_JOB_CREATED',
                        'from_status' => null,
                        'to_status' => $initialStatus,
                        'occurred_at' => now(),
                        'metadata' => [
                            'design_job_id' => $designJob->id,
                            'artwork_version_id' => $latestArtwork?->id,
                            'artwork_version_number' => $latestArtwork?->version_number,
                        ],
                    ]);

                    if ($productionStaff) {
                        $printJob->events()->create([
                            'event_type' => 'PRINT_JOB_AUTO_ASSIGNED',
                            'to_status' => $printJob->status,
                            'occurred_at' => now(),
                            'metadata' => [
                                'assigned_user_id' => $productionStaff->id,
                                'assignment_mode' => 'AUTOMATIC_PRODUCTION_HANDOFF',
                            ],
                        ]);
                    }
                } elseif ($productionStaff && $printJob->assigned_user_id === null) {
                    $printJob->update([
                        'assigned_user_id' => $productionStaff->id,
                        'assigned_at' => now(),
                    ]);
                    $printJob->events()->create([
                        'event_type' => 'PRINT_JOB_AUTO_ASSIGNED',
                        'to_status' => $printJob->status,
                        'occurred_at' => now(),
                        'metadata' => [
                            'assigned_user_id' => $productionStaff->id,
                            'assignment_mode' => 'AUTOMATIC_PRODUCTION_HANDOFF',
                        ],
                    ]);
                } elseif ($order->status === 'PAID' && $printJob->status === 'WAITING_FOR_PAYMENT') {
                    $printJob->update(['status' => 'READY_FOR_PRINT']);
                    $printJob->events()->create([
                        'event_type' => 'PAYMENT_CLEARED_FOR_PRINTING',
                        'from_status' => 'WAITING_FOR_PAYMENT',
                        'to_status' => 'READY_FOR_PRINT',
                        'occurred_at' => now(),
                    ]);
                }

                $jobs->push($printJob);
            }

            return $jobs->sortBy('side')->values();
        });
    }
}
