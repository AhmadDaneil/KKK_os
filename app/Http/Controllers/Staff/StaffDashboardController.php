<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DesignJob;
use App\Models\FulfilmentJob;
use App\Models\Order;
use App\Models\PackingJob;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Dashboard\BuildAttentionPulseService;
use App\Services\DigitalDesigner\AssignDigitalDesignerForOrderService;
use Illuminate\View\View;

class StaffDashboardController extends Controller
{
    public function index(BuildAttentionPulseService $attentionPulseBuilder, AssignDigitalDesignerForOrderService $digitalAssignments): View
    {
        $user = auth()->user();
        $attention = [];
        $attentionPulse = ['pending_orders' => false, 'design_queue' => false, 'printing_queue' => false, 'total' => false];
        $designerAttention = 0;
        $designerStartAttention = 0;
        $digitalDesignerQueue = 0;
        $productionAttention = ['ready' => 0, 'printing' => 0];
        $packingAttention = ['ready' => 0, 'packing' => 0, 'fulfilment' => 0];

        if ($user->canMonitorAllDepartments()) {
            $attention = [
                'pending_orders' => Order::awaitingDesignerAssignment()->count(),
                'design_queue' => DesignJob::whereIn('status', ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED'])->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))->count(),
                'printing_queue' => PrintJob::whereIn('status', ['READY_FOR_PRINT', 'PRINTING'])->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))->count(),
                'unassigned_packing' => PackingJob::whereNull('assigned_user_id')->where('status', 'READY_FOR_PACKING')->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))->count(),
            ];
            $attentionPulse = [
                'pending_orders' => $attention['pending_orders'] > 0,
                'design_queue' => $attentionPulseBuilder->hasOverdueDesignTasks(),
                'printing_queue' => $attentionPulseBuilder->hasOverdueProductionTasks(),
            ];
            $attentionPulse['total'] = in_array(true, $attentionPulse, true);
        }

        if ($user->hasStaffRole(User::ROLE_DESIGNER)) {
            $designerStartAttention = DesignJob::where('assigned_user_id', $user->id)
                ->where('status', 'READY_FOR_DESIGN')
                ->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))
                ->count();
            $designerAttention = DesignJob::where('assigned_user_id', $user->id)
                ->whereIn('status', ['READY_FOR_DESIGN', 'CORRECTION_REQUESTED'])
                ->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))
                ->count();
        }

        if ($user->hasStaffRole(User::ROLE_DIGITAL_DESIGNER)) {
            $digitalAssignments->assignPendingPaidOrders();
            $digitalDesignerQueue = Order::query()
                ->where('booking_payment_status', 'PAID')
                ->where('digital_designer_assigned_user_id', $user->id)
                ->whereNull('digital_design_completed_at')
                ->where('status', '!=', 'COMPLETED')
                ->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES)
                ->count();
        }

        if ($user->hasStaffRole(User::ROLE_PRODUCTION)) {
            $productionJobs = PrintJob::query()
                ->where(fn ($query) => $query
                    ->where('assigned_user_id', $user->id)
                    ->orWhere(fn ($unassignedQuery) => $unassignedQuery
                        ->whereNull('assigned_user_id')
                        ->whereHas('order', fn ($orderQuery) => $orderQuery
                            ->whereNull('printing_assigned_user_id'))))
                ->whereIn('status', ['WAITING_FOR_PAYMENT', 'READY_FOR_PRINT', 'PRINTING'])
                ->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))
                ->select('status')
                ->get();
            $productionAttention = [
                'awaiting_payment' => $productionJobs->where('status', 'WAITING_FOR_PAYMENT')->count(),
                'ready' => $productionJobs->where('status', 'READY_FOR_PRINT')->count(),
                'printing' => $productionJobs->where('status', 'PRINTING')->count(),
            ];
        }

        if ($user->canMonitorAllDepartments()) {
            $packingJobs = PackingJob::whereIn('status', ['READY_FOR_PACKING', 'PACKING'])
                ->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))
                ->select('status')
                ->get();
            $packingAttention = [
                'ready' => $packingJobs->where('status', 'READY_FOR_PACKING')->count(),
                'packing' => $packingJobs->where('status', 'PACKING')->count(),
                'fulfilment' => FulfilmentJob::whereIn('status', ['READY', 'IN_TRANSIT'])
                    ->whereHas('order', fn ($query) => $query->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES))
                    ->count(),
            ];
        }

        return view('staff.dashboard', compact('attention', 'attentionPulse', 'designerAttention', 'designerStartAttention', 'digitalDesignerQueue', 'productionAttention', 'packingAttention'));
    }
}
