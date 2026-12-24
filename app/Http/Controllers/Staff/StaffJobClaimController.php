<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DesignJob;
use App\Models\Order;
use App\Models\PackingJob;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Workflow\ClaimOperationalWorkService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class StaffJobClaimController extends Controller
{
    public function claimDesign(Request $request, DesignJob $designJob, ClaimOperationalWorkService $claims): RedirectResponse
    {
        return $this->handleClaim(
            fn () => $claims->claimDesign($designJob, $request->user()),
            'Design task claimed successfully.',
        );
    }

    public function claimPrint(Request $request, PrintJob $printJob, ClaimOperationalWorkService $claims): RedirectResponse
    {
        return $this->handleClaim(
            fn () => $claims->claimPrint($printJob, $request->user()),
            'Production task claimed successfully.',
        );
    }

    public function claimPacking(Request $request, PackingJob $packingJob, ClaimOperationalWorkService $claims): RedirectResponse
    {
        return $this->handleClaim(
            fn () => $claims->claimPacking($packingJob, $request->user()),
            'Packing task claimed successfully.',
        );
    }

    public function bulkClaim(Request $request, ClaimOperationalWorkService $claims): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [User::ROLE_DESIGNER, User::ROLE_PRODUCTION, User::ROLE_OM], true), 403);
        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:30'],
            'order_ids.*' => ['required', 'integer', 'distinct', 'exists:orders,id'],
        ]);
        try {
            DB::transaction(function () use ($validated, $claims, $user): void {
                $orders = Order::query()->whereKey($validated['order_ids'])->orderBy('id')->lockForUpdate()->get();
                foreach ($orders as $order) {
                    if ($user->role === User::ROLE_OM) {
                        $job = $order->packingJob()->first();
                        if (! $job) {
                            throw new RuntimeException('A selected order has no packing task.');
                        }
                        $claims->claimPacking($job, $user);

                        continue;
                    }
                    $jobs = $user->role === User::ROLE_DESIGNER ? $order->designJobs()->orderBy('id')->get() : $order->printJobs()->orderBy('id')->get();
                    if ($jobs->count() !== (int) $order->package_count) {
                        throw new RuntimeException('A selected order does not have all tasks available.');
                    }
                    foreach ($jobs as $job) {
                        if ($user->role === User::ROLE_DESIGNER) {
                            $claims->claimDesign($job, $user);
                        } else {
                            $claims->claimPrint($job, $user);
                        }
                    }
                }
            }, 3);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['message' => 'Selected tasks claimed successfully.']);
    }

    private function handleClaim(Closure $claim, string $message): RedirectResponse
    {
        try {
            $claim();
        } catch (RuntimeException $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            return back()->withErrors(['claim' => $exception->getMessage()]);
        }

        return back()->with('status', $message);
    }
}
