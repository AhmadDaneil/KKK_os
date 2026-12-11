<?php

namespace App\Services\DigitalDesigner;

use App\Models\Order;
use App\Models\User;
use App\Services\Workflow\ResolveAutomaticAssigneeService;
use Illuminate\Support\Facades\DB;

class AssignDigitalDesignerForOrderService
{
    public function __construct(private ResolveAutomaticAssigneeService $assignees) {}

    public function assign(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->booking_payment_status !== 'PAID'
                || $order->isAssignmentLocked()
                || $order->digital_designer_assigned_user_id !== null
                || $order->digital_design_completed_at !== null) {
                return $order;
            }

            $designer = $this->assignees->firstActiveStaff(User::ROLE_DIGITAL_DESIGNER);
            if ($designer === null) {
                return $order;
            }

            $order->update(['digital_designer_assigned_user_id' => $designer->id]);
            $order->statusEvents()->create([
                'event_type' => 'DIGITAL_DESIGNER_AUTO_ASSIGNED',
                'from_status' => $order->status,
                'to_status' => $order->status,
                'occurred_at' => now(),
                'metadata' => ['assigned_user_id' => $designer->id],
            ]);

            return $order->fresh();
        }, 3);
    }

    public function assignPendingPaidOrders(): void
    {
        Order::query()
            ->where('booking_payment_status', 'PAID')
            ->whereNull('digital_designer_assigned_user_id')
            ->whereNull('digital_design_completed_at')
            ->where('status', '!=', 'COMPLETED')
            ->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES)
            ->select('id')
            ->chunkById(100, function ($orders): void {
                foreach ($orders as $order) {
                    $this->assign($order);
                }
            });
    }
}
