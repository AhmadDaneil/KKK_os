@php
    $isAdminPortal = request()->routeIs('admin.digital-designer.orders.*');
    $indexRoute = $isAdminPortal ? 'admin.digital-designer.orders.index' : 'staff.digital-designer.orders.index';
    $pageCsvRoute = $isAdminPortal ? 'admin.digital-designer.orders.page-csv' : 'staff.digital-designer.orders.page-csv';
    $orderCsvRoute = $isAdminPortal ? 'admin.digital-designer.orders.csv' : 'staff.digital-designer.orders.csv';
    $orderShowRoute = $isAdminPortal ? 'admin.orders.show' : 'staff.orders.show';
    $logoutRoute = $isAdminPortal ? 'admin.logout' : 'staff.logout';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Digital Designer Queue - KKK OS</title>
    <link rel="stylesheet" href="{{ asset('css/staff.css') }}?v={{ filemtime(public_path('css/staff.css')) }}">
    @if ($isAdminPortal)
        <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/dashboard-compact.css') }}?v={{ filemtime(public_path('css/dashboard-compact.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/operations-theme.css') }}?v={{ filemtime(public_path('css/operations-theme.css')) }}">
    @include('staff.partials.theme-init')
    <style>
        .digital-designer-queue { display:grid; gap:14px; }
        .digital-designer-order { display:grid; grid-template-columns:minmax(0,1fr) auto; align-items:center; gap:18px; padding:18px 20px; border:1px solid var(--staff-border); border-radius:14px; background:var(--staff-surface,#fff); box-shadow:0 4px 14px rgba(23,56,43,.06); }
        .digital-designer-order h2 { margin:0 0 7px; font-size:17px; }
        .digital-designer-order p { margin:4px 0; color:var(--staff-muted); font-size:13px; }
        .digital-designer-order-actions { display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
        .digital-designer-queue-heading { display:flex; align-items:center; justify-content:space-between; gap:14px; }
        .digital-designer-export { display:flex; flex-wrap:wrap; align-items:end; gap:10px; }
        .digital-designer-export label { display:grid; gap:5px; font-size:12px; font-weight:700; }
        .digital-designer-export select { min-height:42px; max-width:100%; padding:8px 12px; border:1px solid var(--staff-border); border-radius:8px; background:var(--staff-surface); color:var(--staff-text); font:inherit; }
        .digital-designer-order-actions .staff-button { white-space:nowrap; }
        .digital-designer-note { margin:0 0 18px; color:var(--staff-muted); }
        @media (max-width:700px) { .digital-designer-order { grid-template-columns:1fr; } .digital-designer-order-actions { justify-content:flex-start; } .digital-designer-queue-heading { align-items:flex-start; flex-direction:column; } }
    </style>
</head>
<body @class(['admin-operations-mode' => $isAdminPortal])>
    @if ($isAdminPortal)
        <div class="admin-shell admin-operations-shell" data-admin-shell>
            @include('admin.partials.sidebar')
            @include('admin.partials.nav-backdrop')
            <div class="admin-workspace">
                @include('admin.partials.topbar', [
                    'adminHeading' => 'Motion Video & Alive Card Premium',
                    'adminKicker' => 'Work Queue',
                    'adminLogoutRoute' => 'admin.logout',
                ])
                <main class="staff-main admin-main admin-operations-main">
    @else
    <div class="staff-app-shell" data-staff-shell>
        @include('staff.partials.sidebar')
        <div class="staff-workspace">
            @include('staff.partials.topbar', [
                    'staffKicker' => 'Digital Designer',
                    'staffHeading' => 'Motion Video & Alive Card Premium',
                    'staffLogoutRoute' => $logoutRoute,
                ])

            <main class="staff-main">
    @endif
                <section class="staff-section">
                    @if (session('status'))
                        <div class="staff-alert staff-alert-success">{{ session('status') }}</div>
                    @endif
                    @if ($errors->has('orders'))
                        <div class="staff-alert staff-alert-error">{{ $errors->first('orders') }}</div>
                    @endif
                    @if ($errors->has('digital_designer'))
                        <div class="staff-alert staff-alert-error">{{ $errors->first('digital_designer') }}</div>
                    @endif
                    @if (! $isAdminPortal && session('digital_csv_confirmation'))
                        @php
                            $csvConfirmation = session('digital_csv_confirmation');
                        @endphp
                        <div class="staff-alert staff-alert-error" role="alert">
                            <p>{{ $csvConfirmation['count'] }} {{ $csvConfirmation['count'] === 1 ? 'order contains a task' : 'orders contain tasks' }} you have not claimed. You can claim the tasks first or continue downloading.</p>
                            <a class="staff-button staff-button-primary" href="{{ route($pageCsvRoute, array_filter(['page' => $csvConfirmation['page'], 'sort' => $csvConfirmation['sort'] ?? null, 'side' => $csvConfirmation['side'] ?? null, 'batch' => $csvConfirmation['batch'] ?? null, 'format' => $csvConfirmation['format'] ?? null, 'confirmed' => 1])) }}">Continue CSV Download</a>
                            <a class="staff-button" href="{{ route('staff.digital-designer.orders.index', array_filter(['page' => $csvConfirmation['page'], 'sort' => $csvConfirmation['sort'] ?? null, 'side' => $csvConfirmation['side'] ?? null])) }}">Cancel</a>
                        </div>
                    @endif
                    <div class="staff-section-title digital-designer-queue-heading">
                        <h2>Paid booking queue</h2>
                        @if ($status === null && $search === '' && $orders->isNotEmpty())
                            <form class="digital-designer-export" method="GET" action="{{ route($pageCsvRoute) }}">
                                <input type="hidden" name="page" value="{{ $orders->currentPage() }}">
                                @if (request('sort') === 'newest')
                                    <input type="hidden" name="sort" value="newest">
                                @endif
                                @if ($side !== null)
                                    <input type="hidden" name="side" value="{{ $side }}">
                                @endif
                                <label>
                                    <span>CSV export</span>
                                    <select name="export">
                                        <option value="alive-card-page">20 customers · Alive Card V1</option>
                                        <option value="motion-video-page">20 customers · Motion Video V4</option>
                                        @if (! $isAdminPortal && $side !== null)
                                            <option value="alive-card-side">30 orders · {{ ucfirst($side) }} · Alive Card V1</option>
                                            <option value="motion-video-side">30 orders · {{ ucfirst($side) }} · Motion Video V4</option>
                                        @endif
                                    </select>
                                </label>
                                <button class="staff-button staff-button-primary" type="submit">Download</button>
                            </form>
                        @endif
                    </div>
                    <p class="digital-designer-note">Orders appear here after the booking deposit is paid. Choose Alive Card V1 or Motion Video V4 for the matching CSV template. Fields not filled yet remain blank.</p>

                    <form class="staff-order-filter staff-order-filter--sortable" method="GET" action="{{ route($indexRoute) }}">
                        <label><span>Search orders or customers</span><input type="search" name="search" value="{{ $search }}" placeholder="Customer reference, order ID, name or phone"></label>
                        <label><span>Order status</span><select name="status">
                            @foreach (['' => 'All statuses', 'not_started' => 'Not Start', 'in_process' => 'In Process', 'completed' => 'Completed'] as $value => $label)
                                <option value="{{ $value }}" @selected(($status ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select></label>
                        @if (! $isAdminPortal)
                            <label><span>Order side</span><select name="side">
                                @foreach (['' => 'All sides', 'bride' => 'Bride', 'groom' => 'Groom'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($side ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select></label>
                        @endif
                        <label><span>Sort orders</span><select name="sort"><option value="">Priority first</option><option value="newest" @selected(request('sort') === 'newest')>Newest first</option></select></label>
                        <div class="staff-filter-actions"><button class="staff-button staff-button-primary" type="submit">Filter Orders</button></div>
                    </form>

                    @if (! $isAdminPortal && $status !== 'completed')
                        <form id="digital-bulk-complete-form" class="staff-bulk-complete" method="POST" action="{{ route('staff.digital-designer.orders.bulk-complete') }}" data-bulk-complete data-bulk-refresh="digital-designer-order-list,digital-designer-pagination" data-bulk-label="digital design">
                            @csrf
                            <span data-bulk-count>0 orders selected</span>
                            <label class="staff-bulk-select staff-bulk-select-all">
                                <input type="checkbox" data-bulk-select-all aria-label="Select all orders on this page" @disabled($orders->isEmpty())>
                                <span>Select all</span>
                            </label>
                            <button class="staff-button staff-button-primary" type="submit">Mark as done</button>
                            <button class="staff-button staff-button-primary" type="submit" data-bulk-action="claim" formaction="{{ route('staff.digital-designer.orders.bulk-claim') }}">Claim Task</button>
                            <span class="staff-bulk-message" data-bulk-message role="status" aria-live="polite"></span>
                        </form>
                    @endif

                    <div id="digital-designer-order-list" class="digital-designer-queue">
                        @forelse ($orders as $order)
                            <article class="digital-designer-order">
                                <div>
                                    <h2>{{ $order->displayCustomerReference() ?: $order->order_id }}</h2>
                                    @if ($order->has_priority_processing)
                                        <span class="staff-status staff-status--waiting">Priority processing</span>
                                    @endif
                                    <p>{{ $order->customer_name ?: 'Customer name unavailable' }}</p>
                                    <p>{{ $order->package_count }} {{ $order->package_count === 1 ? 'package' : 'packages' }} · Deposit {{ $order->booking_payment_status === 'PAID' ? 'Paid' : 'Pending' }}</p>
                                    <p>{{ $order->digital_design_completed_at ? 'Completed' : (($order->has_auto_digital_assignment && ! $order->has_digital_claim) ? 'Open queue · ready to claim' : ($order->digitalDesignerAssignedUser ? 'Claimed by '.$order->digitalDesignerAssignedUser->name : 'Open queue · ready to claim')) }}</p>
                                    <p>Order date: {{ $order->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y, g:i A') ?: '-' }}</p>
                                </div>
                                <div class="digital-designer-order-actions">
                                    @if (! $isAdminPortal && $status !== 'completed' && ($order->digital_designer_assigned_user_id === auth()->id() || $order->digital_designer_assigned_user_id === null || ! $order->digitalDesignerAssignedUser?->is_active))
                                        <label class="staff-bulk-select">
                                            <input type="checkbox" name="order_ids[]" value="{{ $order->id }}" form="digital-bulk-complete-form" data-bulk-choice data-bulk-can-complete="{{ $order->digital_designer_assigned_user_id === auth()->id() ? 'true' : 'false' }}" data-bulk-can-claim="{{ $order->digital_designer_assigned_user_id !== auth()->id() || ($order->has_auto_digital_assignment && ! $order->has_digital_claim) ? 'true' : 'false' }}" data-order-reference="{{ $order->displayCustomerReference() ?: $order->order_id }}">
                                            <span>Select</span>
                                        </label>
                                    @endif
                                    <a href="{{ route($orderShowRoute, $order->order_id) }}" class="staff-button">View Order</a>
                                    <a href="{{ route($orderCsvRoute, $order) }}" class="staff-button staff-button-primary">Download Digital Designer CSV</a>
                                    <a href="{{ route($orderCsvRoute, ['order' => $order, 'format' => 'motion-video']) }}" class="staff-button">Motion Video V4 CSV</a>
                                </div>
                            </article>
                        @empty
                            <div class="staff-empty-state">No paid bookings are waiting in the Digital Designer queue.</div>
                        @endforelse
                    </div>

                    <div id="digital-designer-pagination">
                        @if ($orders->hasPages())
                            <nav class="staff-pagination" aria-label="Digital Designer order pages">
                                <p class="staff-pagination-summary">Showing {{ $orders->firstItem() }}–{{ $orders->lastItem() }} of {{ $orders->total() }} orders</p>
                                <div class="staff-pagination-links">
                                    @if ($orders->onFirstPage())
                                        <span class="staff-pagination-link is-disabled" aria-disabled="true">Previous</span>
                                    @else
                                        <a href="{{ $orders->previousPageUrl() }}" class="staff-pagination-link" rel="prev">Previous</a>
                                    @endif

                                    @foreach ($orders->getUrlRange(1, $orders->lastPage()) as $page => $url)
                                        @if ($page === $orders->currentPage())
                                            <span class="staff-pagination-link is-current" aria-current="page">{{ $page }}</span>
                                        @else
                                            <a href="{{ $url }}" class="staff-pagination-link">{{ $page }}</a>
                                        @endif
                                    @endforeach

                                    @if ($orders->hasMorePages())
                                        <a href="{{ $orders->nextPageUrl() }}" class="staff-pagination-link" rel="next">Next</a>
                                    @else
                                        <span class="staff-pagination-link is-disabled" aria-disabled="true">Next</span>
                                    @endif
                                </div>
                            </nav>
                        @endif
                    </div>
                </section>
            </main>
        </div>
    </div>
    <script src="{{ asset('js/admin-navigation.js') }}?v={{ filemtime(public_path('js/admin-navigation.js')) }}" defer></script>
    @include('staff.partials.logout-confirmation')
    @if (! $isAdminPortal)
        <script src="{{ asset('js/staff-bulk-complete.js') }}?v={{ filemtime(public_path('js/staff-bulk-complete.js')) }}" defer></script>
    @endif
</body>
</html>
