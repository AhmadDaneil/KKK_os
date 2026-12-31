<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DesignerName;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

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

    public function assign(Request $request, Order $order): RedirectResponse
    {
        $this->ensureDesigner($request);
        $validated = $request->validate([
            'designer_name_id' => ['required', 'integer', Rule::exists('designer_names', 'id')->whereNull('deleted_at')],
        ]);

        $result = DB::transaction(function () use ($order, $validated, $request): ?string {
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
            if ($order->designer_claimed_at && $order->designer_name_id !== $designer->id) {
                return 'A claimed task cannot be reassigned to another designer.';
            }
            if ($order->designer_name_id === $designer->id) {
                return null;
            }

            $previousId = $order->designer_name_id;
            $alreadyClaimed = $jobs->contains(fn ($job) => $job->events()->where('event_type', 'DESIGNER_CLAIMED')->exists());
            $order->update([
                'designer_name_id' => $designer->id,
                'designer_claimed_at' => $alreadyClaimed ? now() : null,
            ]);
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

            return null;
        }, 3);

        return $result ? back()->withErrors(['orders' => $result]) : back()->with('status', 'Design task assigned.');
    }

    private function ensureDesigner(Request $request): void
    {
        abort_unless($request->user()?->role === User::ROLE_DESIGNER, 403);
    }
}
