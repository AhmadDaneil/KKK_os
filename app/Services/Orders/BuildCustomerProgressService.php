<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\PrintJobEvent;
use App\Services\Payments\CreateBillplzBalancePaymentService;
use Carbon\Carbon;

class BuildCustomerProgressService
{
    public function build(Order $order, ?string $statusOverride = null): array
    {
        $status = $statusOverride ?? $this->resolveStatus($order);

        [$percentage, $label, $message] = match ($status) {
            'BOOKING_PENDING' => [5, 'Order Processing', 'Your order is being processed.'],
            'BOOKED', 'DEPOSIT_PAID' => [10, 'Order Received', 'Your order has been received.'],
            'DETAILS_INCOMPLETE' => [20, 'Details Incomplete', 'Complete the required details before confirming your order.'],
            'DETAILS_CONFIRMED' => [35, 'Details Received', 'Your details have been received. Your order will proceed when payment is confirmed.'],
            'READY_FOR_DESIGN' => [40, 'Awaiting Design', 'Your details have been received and are ready for design.'],
            'DESIGN_IN_PROGRESS' => [50, ...$this->designProgressCopy($order)],
            'DESIGN_READY' => [60, 'Design in Progress', 'Our team is preparing your design for the next step.'],
            'CORRECTION_REQUESTED' => [60, 'Design Corrections in Progress', 'Your correction request has been received.'],
            'DESIGN_APPROVED' => [70, 'Design Approved', 'The design has been approved internally. Please pay the remaining balance to proceed to printing.'],
            'BALANCE_PENDING' => [75, 'Awaiting Balance Payment', 'The remaining balance is required before the next step.'],
            'PAID' => [80, 'Payment Complete', 'Your order has been paid in full.'],
            'READY_FOR_PRINT' => [82, 'Awaiting Printing', 'Your order is in the printing queue.'],
            'PRINTING' => [86, 'Printing in Progress', 'Your order is being printed.'],
            'PRINTED' => [88, 'Printing Complete', 'Your order has been printed and will proceed to packing.'],
            'READY_FOR_PACKING' => [90, 'Awaiting Packing', 'Your order is waiting to be packed.'],
            'PACKING' => [92, 'Packing in Progress', 'Your order is being packed.'],
            'PACKED' => [95, 'Packing Complete', 'Your order has been packed.'],
            'READY_FOR_PICKUP' => [95, 'Ready for Pickup', 'Your order is ready for collection.'],
            'SHIPPED' => [95, 'Shipped', 'Your order has been handed to the courier.'],
            'COMPLETED' => [100, 'Order Complete', 'Your order is complete.'],
            'CANCELLED' => [0, 'CANCELLED', 'This order has been cancelled.'],
            'ARCHIVED' => [100, 'Order Archived', 'This order has been archived.'],
            default => [0, 'Order Status', 'Your order status is being updated.'],
        };

        if ($status !== 'DESIGN_IN_PROGRESS' && app()->bound('translator')) {
            $translationStatus = $status === 'DEPOSIT_PAID' ? 'BOOKED' : $status;
            $translations = __('ui.progress');
            [$label, $message] = $translations[array_key_exists($translationStatus, $translations) ? $translationStatus : 'DEFAULT'];
        }

        if ($this->isConfirmedDesignOrder($order, $status)) {
            if ($this->isFullyPaidConfirmedDesignOrder($order, $status)) {
                $percentage = 80;
                [$label, $message] = ['Awaiting Printing', 'Your balance is paid. Your design is being prepared before printing.'];
            } else {
                [$label, $message] = ['Awaiting Balance Payment', 'Your details are confirmed. Pay the remaining balance while your design is being prepared.'];
            }
        }

        $stages = $this->stages($order, $status);
        $activeStage = collect($stages)->first(
            fn (array $stage) => $stage['state'] === 'current' && isset($stage['day_counter']),
        );

        return [
            'percentage' => $percentage,
            'tone' => $this->tone($percentage),
            'label' => $label,
            'message' => $message,
            'active_day_counter' => $activeStage['day_counter'] ?? null,
            'stages' => $stages,
        ];
    }

    public function resolveStatus(Order $order): string
    {
        if (! in_array($order->status, ['DESIGN_APPROVED', 'BALANCE_PENDING'], true)) {
            return $order->status;
        }

        $snapshot = $order->relationLoaded('pricingSnapshot')
            ? $order->pricingSnapshot
            : ($order->exists ? $order->pricingSnapshot()->first() : null);

        if ($snapshot === null || (float) $snapshot->outstanding_amount > 0) {
            return $order->status;
        }

        return 'PAID';
    }

    /**
     * @return array{string, string}
     */
    private function designProgressCopy(Order $order): array
    {
        $jobs = $order->relationLoaded('designJobs')
            ? $order->designJobs
            : $order->designJobs()->get();

        $sides = $jobs->mapWithKeys(fn ($job) => [strtoupper((string) $job->side) => $job->status])->all();
        $labels = ['LELAKI' => "groom's side", 'PEREMPUAN' => "bride's side"];
        $active = collect($labels)->filter(fn ($label, $side) => isset($sides[$side]))->values();

        if ($active->isEmpty()) {
            return ['Design in Progress', 'Our designer is preparing your order.'];
        }

        $subject = $active->count() > 1 ? "the groom's and bride's sides" : $active->first();

        return ["Design in Progress: {$subject}", "Our designer is preparing {$subject} for your order."];
    }

    private function tone(int $percentage): string
    {
        return match (true) {
            $percentage <= 39 => 'red',
            $percentage <= 79 => 'yellow',
            default => 'green',
        };
    }

    private function stages(Order $order, string $status): array
    {
        $currentStage = match ($status) {
            'BOOKING_PENDING' => 0,
            'BOOKED', 'DEPOSIT_PAID', 'DETAILS_INCOMPLETE', 'DETAILS_CONFIRMED' => 1,
            'READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED' => 1,
            'DESIGN_APPROVED', 'BALANCE_PENDING' => 2,
            'PAID', 'READY_FOR_PRINT', 'PRINTING' => 3,
            'PRINTED', 'READY_FOR_PACKING', 'PACKING', 'PACKED', 'READY_FOR_FULFILMENT' => 4,
            'READY_FOR_PICKUP', 'SHIPPED' => 5,
            'COMPLETED', 'ARCHIVED' => 6,
            default => null,
        };

        if ($this->isConfirmedDesignOrder($order, $status)) {
            $currentStage = $this->isFullyPaidConfirmedDesignOrder($order, $status) ? 3 : 2;
        }

        $stageLabels = app()->bound('translator')
            ? __('ui.stages')
            : ['Order', 'Details', 'Balance Payment', 'Printing', 'Packing', 'Delivery / Pickup', 'Complete'];

        $productionDays = $currentStage === 3 && in_array($status, ['READY_FOR_PRINT', 'PRINTING'], true)
            ? $this->elapsedWorkingDays($this->productionStartedAt($order))
            : null;

        return collect([
            ['label' => 'Order', 'description' => 'Order received'],
            ['label' => 'Details', 'description' => 'Details confirmed'],
            ['label' => 'Balance Payment', 'description' => 'Full payment'],
            ['label' => 'Printing', 'description' => 'Cards printed'],
            ['label' => 'Packing', 'description' => 'Cards packed'],
            ['label' => 'Delivery / Pickup', 'description' => 'Shipped or collected'],
            ['label' => 'Complete', 'description' => 'Order complete'],
        ])->map(function (array $stage, int $index) use ($currentStage, $stageLabels, $productionDays) {
            $stage['label'] = $stageLabels[$index];
            $stage['number'] = $index + 1;
            $stage['state'] = match (true) {
                $currentStage === null => 'pending',
                $currentStage === 6 && $index === 6 => 'complete',
                $index < $currentStage => 'complete',
                $index === $currentStage => 'current',
                default => 'pending',
            };

            if ($stage['state'] === 'current' && $index === 3 && $productionDays !== null) {
                $elapsedDays = $productionDays;
                $stage['day_counter'] = [
                    'day' => $elapsedDays,
                    'min' => 7,
                    'max' => 14,
                    'percentage' => (int) round(min($elapsedDays, 14) / 14 * 100),
                    'tone' => match (true) {
                        $elapsedDays <= 4 => 'red',
                        $elapsedDays <= 10 => 'yellow',
                        default => 'green',
                    },
                ];
            }

            return $stage;
        })->all();
    }

    private function isConfirmedDesignOrder(Order $order, string $status): bool
    {
        return in_array($status, CreateBillplzBalancePaymentService::CONFIRMED_DESIGN_STATUSES, true)
            && $order->details_confirmed_at !== null
            && $order->booking_payment_status === 'PAID';
    }

    private function isFullyPaidConfirmedDesignOrder(Order $order, string $status): bool
    {
        if (! $this->isConfirmedDesignOrder($order, $status)) {
            return false;
        }

        $snapshot = $order->relationLoaded('pricingSnapshot')
            ? $order->pricingSnapshot
            : ($order->exists ? $order->pricingSnapshot()->first() : null);

        return $snapshot !== null && (float) $snapshot->outstanding_amount <= 0;
    }

    private function productionStartedAt(Order $order): ?string
    {
        $printJobIds = $order->printJobs()->select('id');
        $startedAt = PrintJobEvent::query()
            ->whereIn('print_job_id', $printJobIds)
            ->where('to_status', 'READY_FOR_PRINT')
            ->orderBy('occurred_at')
            ->value('occurred_at');

        if ($startedAt !== null) {
            return $startedAt;
        }

        $startedAt = $order->payments()
            ->where('payment_type', 'BALANCE')
            ->where('status', 'PAID')
            ->whereNotNull('paid_at')
            ->orderBy('paid_at')
            ->get()
            ->first(fn ($payment) => ! (bool) data_get($payment->metadata, 'early_balance_payment', false))?->paid_at;

        return $startedAt ?? $order->printJobs()->min('created_at');
    }

    private function elapsedWorkingDays(?string $startedAt): ?int
    {
        if ($startedAt === null || trim($startedAt) === '') {
            return null;
        }

        $timezone = config('app.display_timezone', 'Asia/Kuala_Lumpur');
        $startDate = Carbon::parse($startedAt, config('app.timezone', 'UTC'))
            ->timezone($timezone)
            ->startOfDay();
        $today = now()->timezone($timezone)->startOfDay();
        $workingDays = 0;

        for ($date = $startDate->copy(); $date->lessThanOrEqualTo($today); $date->addDay()) {
            if ($date->isWeekday()) {
                $workingDays++;
            }
        }

        return $workingDays;
    }
}
