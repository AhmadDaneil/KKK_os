<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\DigitalDesigner\GenerateDigitalDesignerCsvForOrderService;
use App\Services\Orders\OrderAddOnCatalogService;
use App\Services\Workflow\ClaimOperationalWorkService;
use App\Support\DigitalDesigner\DigitalDesignerCsvContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class StaffDigitalDesignerController extends Controller
{
    private const PAGE_SIZE = 20;

    private const SIDE_BATCH_SIZE = 30;

    private const SIDE_FILTERS = ['bride' => 'PEREMPUAN', 'groom' => 'LELAKI'];

    private const CSV_EXPORTS = [
        'alive-card-page' => [DigitalDesignerCsvContract::ALIVE_CARD, null],
        'motion-video-page' => [DigitalDesignerCsvContract::MOTION_VIDEO, null],
        'alive-card-side' => [DigitalDesignerCsvContract::ALIVE_CARD, 30],
        'motion-video-side' => [DigitalDesignerCsvContract::MOTION_VIDEO, 30],
    ];

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = in_array($status, ['not_started', 'in_process', 'completed'], true) ? $status : null;
        $search = is_string($request->query('search'))
            ? trim($request->query('search')) : '';
        $side = $request->routeIs('staff.digital-designer.orders.index') && is_string($request->query('side'))
            && array_key_exists($request->query('side'), self::SIDE_FILTERS) ? $request->query('side') : null;
        $query = $status === 'completed'
            ? $this->digitalOrdersQuery()->whereNotNull('digital_design_completed_at')
            : $this->paidOrdersQuery();

        $orders = $query
            ->when($side !== null, fn (Builder $orders) => $this->filterBySide($orders, self::SIDE_FILTERS[$side]))
            ->when($request->query('sort') === 'newest', fn (Builder $orders) => $orders->reorder('id', 'desc'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $normalizedId = str_replace(['-', ' '], '', $search);
                $query->where(function (Builder $matches) use ($search, $normalizedId): void {
                    $matches->where('order_id', 'like', "%{$search}%")
                        ->orWhere('customer_reference', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                    foreach (Order::customerReferenceLookupCandidates($search) as $reference) {
                        $matches->orWhere('customer_reference', 'like', "%{$reference}%");
                    }
                    if ($normalizedId !== '') {
                        $matches->orWhereRaw("REPLACE(REPLACE(order_id, '-', ''), ' ', '') like ?", ["%{$normalizedId}%"]);
                    }
                });
            })
            ->when($status === 'not_started', fn (Builder $query) => $query->digitalDesignNotStarted())
            ->when($status === 'in_process', fn (Builder $query) => $query->digitalDesignInProcess())
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();

        return view('staff.digital-designer.orders.index', compact('orders', 'status', 'search', 'side'));
    }

    public function claim(Request $request, Order $order, ClaimOperationalWorkService $claims): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->role === User::ROLE_DIGITAL_DESIGNER, 403);

        try {
            $claims->claimDigitalOrder($order, $user);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['orders' => $exception->getMessage()]);
        }

        return back()->with('status', 'Digital design task claimed successfully.');
    }

    public function bulkClaim(Request $request, ClaimOperationalWorkService $claims): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === User::ROLE_DIGITAL_DESIGNER, 403);
        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:30'],
            'order_ids.*' => ['required', 'integer', 'distinct', 'exists:orders,id'],
        ]);
        try {
            DB::transaction(function () use ($validated, $claims, $user): void {
                $orders = Order::query()->whereKey($validated['order_ids'])->orderBy('id')->lockForUpdate()->get();
                foreach ($orders as $order) {
                    $claims->claimDigitalOrder($order, $user);
                }
            }, 3);
        } catch (RuntimeException $exception) {
            return $request->expectsJson()
                ? response()->json(['message' => $exception->getMessage()], 422)
                : back()->withErrors(['orders' => $exception->getMessage()]);
        }
        $message = 'Selected digital design orders claimed successfully.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('status', $message);
    }

    public function bulkComplete(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->role === User::ROLE_DIGITAL_DESIGNER, 403);

        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:30'],
            'order_ids.*' => ['required', 'integer', 'distinct', 'exists:orders,id'],
        ]);
        $orderIds = collect($validated['order_ids'])->map(fn ($id): int => (int) $id)->sort()->values();

        try {
            DB::transaction(function () use ($orderIds, $user): void {
                $orders = Order::query()->whereKey($orderIds->all())->orderBy('id')->lockForUpdate()->get();
                abort_unless($orders->count() === $orderIds->count(), 404);

                foreach ($orders as $order) {
                    if ($order->digital_designer_assigned_user_id !== $user->id
                        || $order->booking_payment_status !== 'PAID') {
                        abort(404);
                    }
                    if ($order->isAssignmentLocked() || $order->digital_design_completed_at !== null) {
                        throw new RuntimeException('A selected digital design task is no longer available. Refresh the list and try again.');
                    }

                    $order->update(['digital_design_completed_at' => now()]);
                    $order->statusEvents()->create([
                        'event_type' => 'DIGITAL_DESIGN_COMPLETED',
                        'from_status' => $order->status,
                        'to_status' => $order->status,
                        'actor_user_id' => $user->id,
                        'occurred_at' => now(),
                    ]);
                }
            }, 3);
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['orders' => $exception->getMessage()]);
        }

        $message = $orderIds->count().' digital '.($orderIds->count() === 1 ? 'order' : 'orders').' marked as done.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'completed_order_ids' => $orderIds])
            : back()->with('status', $message);
    }

    public function downloadPageCsv(
        Request $request,
        GenerateDigitalDesignerCsvForOrderService $service,
    ): BinaryFileResponse|RedirectResponse {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'confirmed' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'string', 'in:newest'],
            'side' => ['sometimes', 'string', 'in:bride,groom'],
            'batch' => ['sometimes', 'integer', 'in:30'],
            'format' => ['sometimes', 'string', 'in:alive-card,motion-video'],
            'export' => ['sometimes', 'string', 'in:'.implode(',', array_keys(self::CSV_EXPORTS))],
        ]);
        [$format, $batch] = isset($validated['export'])
            ? self::CSV_EXPORTS[$validated['export']]
            : [$validated['format'] ?? DigitalDesignerCsvContract::ALIVE_CARD, $validated['batch'] ?? null];
        $page = (int) ($validated['page'] ?? 1);
        $sort = $validated['sort'] ?? null;
        $side = $request->routeIs('staff.digital-designer.orders.page-csv') ? ($validated['side'] ?? null) : null;
        abort_if($batch !== null && ! $request->routeIs('staff.digital-designer.orders.page-csv'), 422);
        $sideBatch = $batch !== null;
        abort_if($sideBatch && $side === null, 422);
        if ($sideBatch) {
            $page = 1;
        }
        $orders = $this->paidOrdersQuery()
            ->when($side !== null, fn (Builder $orders) => $this->filterBySide($orders, self::SIDE_FILTERS[$side]))
            ->when($sort === 'newest', fn (Builder $orders) => $orders->reorder('id', 'desc'))
            ->paginate($sideBatch ? self::SIDE_BATCH_SIZE : self::PAGE_SIZE, ['*'], 'page', $page);

        abort_if($orders->isEmpty(), 404);

        if ($request->routeIs('staff.digital-designer.orders.page-csv') && ! $request->boolean('confirmed')) {
            $designerId = $request->user()->id;
            $ordersWithoutClaim = $orders->getCollection()->filter(
                fn (Order $order): bool => (int) $order->digital_designer_assigned_user_id !== (int) $designerId
                    || ($order->has_auto_digital_assignment && ! $order->has_digital_claim)
            )->count();

            if ($ordersWithoutClaim > 0) {
                return redirect()->route('staff.digital-designer.orders.index', array_filter(['page' => $page, 'sort' => $sort, 'side' => $side]))
                    ->with('digital_csv_confirmation', ['page' => $page, 'sort' => $sort, 'side' => $side, 'batch' => $sideBatch ? self::SIDE_BATCH_SIZE : null, 'format' => isset($validated['export']) ? $format : ($validated['format'] ?? null), 'count' => $ordersWithoutClaim]);
            }
        }

        $relativePath = 'digital-designer-downloads/'.Str::uuid().'.csv';
        Storage::disk('local')->makeDirectory(dirname($relativePath));
        $absolutePath = Storage::disk('local')->path($relativePath);

        try {
            $service->generateForOrders(
                new EloquentCollection($orders->items()),
                $absolutePath,
                $sideBatch ? self::SIDE_FILTERS[$side] : null,
                $format,
            );
        } catch (RuntimeException $exception) {
            Storage::disk('local')->delete($relativePath);

            return back()->withErrors(['digital_designer' => $exception->getMessage()]);
        }

        $downloadName = $sideBatch
            ? 'ALIVE_CARD_MOTION_30_'.strtoupper($side).'.csv'
            : 'ALIVE_CARD_MOTION_CUSTOMERS_PAGE_'.$page.'.csv';

        if ($format === DigitalDesignerCsvContract::MOTION_VIDEO) {
            $downloadName = 'MOTION_VIDEO_V4_'.($sideBatch ? '30_'.strtoupper($side) : 'PAGE_'.$page).'.csv';
        }

        return response()
            ->download($absolutePath, $downloadName, ['Content-Type' => 'text/csv; charset=UTF-8'])
            ->deleteFileAfterSend(true);
    }

    public function downloadCsv(
        Request $request,
        Order $order,
        GenerateDigitalDesignerCsvForOrderService $service,
    ): BinaryFileResponse|RedirectResponse {
        $validated = $request->validate(['format' => ['sometimes', 'string', 'in:alive-card,motion-video']]);
        abort_unless(
            $order->booking_payment_status === 'PAID'
                && ! $order->isTerminalOperationalStatus(),
            404,
        );

        $relativePath = 'digital-designer-downloads/'.Str::uuid().'.csv';
        Storage::disk('local')->makeDirectory(dirname($relativePath));
        $absolutePath = Storage::disk('local')->path($relativePath);

        try {
            $service->generate($order, $absolutePath, $validated['format'] ?? DigitalDesignerCsvContract::ALIVE_CARD);
        } catch (RuntimeException $exception) {
            Storage::disk('local')->delete($relativePath);

            return back()->withErrors(['digital_designer' => $exception->getMessage()]);
        }

        $reference = $order->displayCustomerReference() ?: $order->order_id;
        $suffix = ($validated['format'] ?? null) === DigitalDesignerCsvContract::MOTION_VIDEO ? '_MOTION_VIDEO_V4.csv' : '_DIGITAL_DESIGNER.csv';
        $downloadName = (Str::slug($reference) ?: $order->order_id).$suffix;

        return response()
            ->download($absolutePath, $downloadName, ['Content-Type' => 'text/csv; charset=UTF-8'])
            ->deleteFileAfterSend(true);
    }

    private function filterBySide(Builder $orders, string $side): Builder
    {
        return $orders->where(function (Builder $matches) use ($side): void {
            $matches->whereHas('packageSides', fn (Builder $sides) => $sides->where('side', $side))
                ->orWhere(function (Builder $legacy) use ($side): void {
                    $legacy->whereDoesntHave('packageSides')->where('first_event_side', $side);
                });
        });
    }

    private function paidOrdersQuery(): Builder
    {
        return $this->digitalOrdersQuery()
            ->whereNull('digital_design_completed_at')
            ->where('status', '!=', 'COMPLETED');
    }

    private function digitalOrdersQuery(): Builder
    {
        return Order::query()
            ->with('digitalDesignerAssignedUser:id,name')
            ->withExists([
                'items as has_priority_processing' => fn (Builder $items) => $items
                    ->where('item_type', 'ADDON')
                    ->where('item_code', 'like', OrderAddOnCatalogService::PRIORITY_PROCESSING_CODE.'%'),
                'statusEvents as has_auto_digital_assignment' => fn (Builder $events) => $events->where('event_type', 'DIGITAL_DESIGNER_AUTO_ASSIGNED'),
                'statusEvents as has_digital_claim' => fn (Builder $events) => $events->where('event_type', 'DIGITAL_DESIGNER_CLAIMED'),
            ])
            ->where('booking_payment_status', 'PAID')
            ->whereNotIn('status', Order::TERMINAL_OPERATIONAL_STATUSES)
            ->orderByDesc('has_priority_processing')
            ->latest('id');
    }
}
