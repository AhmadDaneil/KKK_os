<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DesignJob;
use App\Models\PackingJob;
use App\Models\PrintJob;
use App\Services\Workflow\ClaimOperationalWorkService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
