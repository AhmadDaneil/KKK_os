<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Packing\InitializePackingJobForOrderService;
use App\Services\Printing\MarkPrintJobPrintedService;
use App\Services\Printing\StartPrintingService;
use App\Services\Printing\SyncOrderPrintStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class StaffPrintingWorkflowController extends Controller
{
    public function start(
        Request $request,
        PrintJob $printJob,
        StartPrintingService $service,
        SyncOrderPrintStatusService $syncService
    ): RedirectResponse {
        $this->authorizeAssignedPrintingStaff($request, $printJob);
        $startedBothPackages = false;

        try {
            DB::transaction(function () use ($request, $printJob, $service, $syncService, &$startedBothPackages): void {
                $order = $printJob->order()->lockForUpdate()->firstOrFail();
                $jobs = PrintJob::query()->where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
                $clickedJob = $jobs->firstWhere('id', $printJob->id);
                abort_unless($clickedJob !== null, 404);
                $this->authorizeAssignedPrintingStaff($request, $clickedJob);

                if ($order->isTerminalOperationalStatus()) {
                    throw new RuntimeException('Printing cannot start for a completed or closed order.');
                }

                $startedBothPackages = (int) $order->package_count === 2
                    && $jobs->count() === 2
                    && $jobs->every(fn (PrintJob $job): bool => $job->assigned_user_id === $request->user()->id
                        && in_array($job->status, ['READY_FOR_PRINT', 'PRINTING'], true));
                $jobsToStart = $startedBothPackages ? $jobs : collect([$clickedJob]);
                foreach ($jobsToStart as $job) {
                    $service->start($job, $request->user());
                }

                $syncService->sync($order);
            }, 3);
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'print_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            $startedBothPackages
                ? 'Production started successfully for both packages.'
                : 'Production started successfully.'
        );
    }

    public function markPrinted(
        Request $request,
        PrintJob $printJob,
        MarkPrintJobPrintedService $service,
        SyncOrderPrintStatusService $syncService,
        InitializePackingJobForOrderService $initializePacking
    ): RedirectResponse {
        $this->authorizeAssignedPrintingStaff($request, $printJob);

        try {
            $service->markPrinted(
                $printJob,
                $request->user()
            );

            $order = $syncService->sync(
                $printJob->order
            );

            if ($order->status === 'PRINTED') {
                $initializePacking->initialize($order);
            }
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'print_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            'Production completed successfully.'
        );
    }

    public function markBothPrinted(
        Request $request,
        Order $order,
        MarkPrintJobPrintedService $service,
        SyncOrderPrintStatusService $syncService,
        InitializePackingJobForOrderService $initializePacking,
    ): RedirectResponse {
        abort_unless($request->user()->hasStaffRole(User::ROLE_PRODUCTION), 403);

        try {
            DB::transaction(function () use ($request, $order, $service, $syncService, $initializePacking): void {
                $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $jobs = PrintJob::query()->where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
                abort_unless($jobs->isNotEmpty()
                    && $jobs->every(fn (PrintJob $job): bool => $job->assigned_user_id === $request->user()->id), 404);

                if ($order->isTerminalOperationalStatus()) {
                    throw new RuntimeException('Printing cannot be completed for a completed or closed order.');
                }
                if ((int) $order->package_count !== 2 || $jobs->count() !== 2) {
                    throw new RuntimeException('Mark Both as Complete requires an order with two package print jobs.');
                }
                if ($jobs->every(fn (PrintJob $job): bool => $job->status === 'PRINTED')) {
                    return;
                }
                if ($jobs->contains(fn (PrintJob $job): bool => $job->status !== 'PRINTING')) {
                    throw new RuntimeException('Both packages must be printing before they can be completed together.');
                }

                foreach ($jobs as $job) {
                    $service->markPrinted($job, $request->user());
                }
                $order = $syncService->sync($order);
                $initializePacking->initialize($order);
            }, 3);
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return back()->withErrors(['print_job' => $exception->getMessage()]);
        }

        return back()->with('status', 'Production completed successfully for both packages.');
    }

    public function showProgressFile(
        Request $request,
        PrintJob $printJob,
        int $file
    ): StreamedResponse {
        $user = $request->user();

        abort_unless(
            $user->isOperationManagement()
                || ($user->hasStaffRole(User::ROLE_PRODUCTION)
                    && $printJob->assigned_user_id === $user->id),
            404
        );

        $progressFile = data_get($printJob->progress_files ?? [], $file);
        $path = data_get($progressFile, 'path');

        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response(
            $path,
            data_get($progressFile, 'original_name', 'printing-progress'),
            ['Content-Type' => data_get($progressFile, 'mime_type', 'application/octet-stream')]
        );
    }

    private function authorizeAssignedPrintingStaff(
        Request $request,
        PrintJob $printJob
    ): void {
        abort_unless(
            $request->user()->hasStaffRole(User::ROLE_PRODUCTION)
                && $printJob->assigned_user_id === $request->user()->id,
            404
        );
    }
}
