<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DesignerName;
use App\Models\Order;
use App\Models\User;
use App\Services\Workflow\ClaimOperationalWorkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class StaffDesignerNameController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureDesigner($request);

        return view('staff.designers.index', [
            'designers' => DesignerName::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureDesigner($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('designer_names', 'name')->whereNull('deleted_at')],
        ]);

        DesignerName::create(['name' => trim($validated['name'])]);

        return back()->with('status', 'Designer added.');
    }

    public function destroy(Request $request, DesignerName $designerName): RedirectResponse
    {
        $this->ensureDesigner($request);
        $designerName->delete();

        return back()->with('status', 'Designer removed from the assignment list. Existing orders keep the name.');
    }

    public function assign(Request $request, Order $order, ClaimOperationalWorkService $claims): RedirectResponse
    {
        $this->ensureDesigner($request);
        $validated = $request->validate([
            'designer_name_id' => ['required', 'integer', Rule::exists('designer_names', 'id')->whereNull('deleted_at')],
        ]);

        try {
            $result = DB::transaction(function () use ($order, $validated, $request, $claims): ?string {
                $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $jobs = $order->designJobs()->orderBy('id')->lockForUpdate()->get();
                if ($order->isAssignmentLocked() || $jobs->count() !== (int) $order->package_count
                    || ! $jobs->contains(fn ($job) => in_array($job->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED'], true))
                    || $jobs->contains(fn ($job) => ! in_array($job->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED', 'DESIGN_APPROVED'], true))) {
                    return 'This order is no longer available for design assignment.';
                }

                $designer = DesignerName::query()->find($validated['designer_name_id']);
                if (! $designer) {
                    return 'This designer is no longer available.';
                }
                if ($order->designer_name_id !== null && $order->designer_name_id !== $designer->id
                    && $jobs->contains(fn ($job) => $job->started_at !== null || in_array($job->status, ['DESIGN_IN_PROGRESS', 'DESIGN_APPROVED'], true))) {
                    return 'A design task that has started cannot be reassigned.';
                }
                $previousId = $order->designer_name_id;
                $needsAssignmentEvent = $previousId !== $designer->id || ! $order->designer_claimed_at;
                $order->update(['designer_name_id' => $designer->id]);
                foreach ($jobs as $job) {
                    if ($job->status !== 'DESIGN_APPROVED') {
                        $claims->claimDesign($job, $request->user());
                    }
                }
                $order->update(['designer_claimed_at' => now()]);
                if ($needsAssignmentEvent) {
                    $jobs->first()->events()->create([
                        'event_type' => 'DESIGNER_NAME_ASSIGNED',
                        'from_status' => $jobs->first()->status,
                        'to_status' => $jobs->first()->status,
                        'actor_user_id' => $request->user()->id,
                        'occurred_at' => now(),
                        'metadata' => [
                            'previous_designer_name_id' => $previousId,
                            'designer_name_id' => $designer->id,
                            'designer_name' => $designer->name,
                        ],
                    ]);
                }

                return null;
            }, 3);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['orders' => $exception->getMessage()]);
        }

        return $result ? back()->withErrors(['orders' => $result]) : back()->with('status', 'Design task assigned.');
    }

    private function ensureDesigner(Request $request): void
    {
        abort_unless($request->user()?->role === User::ROLE_DESIGNER, 403);
    }
}
