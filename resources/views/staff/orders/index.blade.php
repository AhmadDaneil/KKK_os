@php
    $isAdminPortal = request()->routeIs('admin.orders.*');
    $dashboardRoute = $isAdminPortal ? 'admin.dashboard' : 'staff.dashboard';
    $logoutRoute = $isAdminPortal ? 'admin.logout' : 'staff.logout';
    $ordersIndexRoute = $isAdminPortal ? 'admin.orders.index' : 'staff.orders.index';
    $ordersShowRoute = $isAdminPortal ? 'admin.orders.show' : 'staff.orders.show';
    $workstreamDescriptions = [
        'design' => 'Orders requiring design, internal review or corrections.',
        'printing' => 'Orders awaiting or undergoing production.',
        'packing' => 'Printed orders that still need packing by Operations Management.',
        'fulfilment' => 'Packed orders awaiting delivery or pickup.',
    ];
    $workstreamLabels = [
        'design' => 'Design',
        'printing' => 'Production',
        'packing' => 'Packing',
        'fulfilment' => 'Order Fulfilment',
    ];
    $workstreamLabel = $workstreamLabels[$workstream] ?? null;
    $isDesignerStaff = auth()->user()->hasStaffRole(\App\Models\User::ROLE_DESIGNER);
    $isDesignerQueue = ! $isAdminPortal && auth()->user()->role === \App\Models\User::ROLE_DESIGNER && $workstream === 'design';
    $showDesignerAssignment = $workstream === 'design' && ($isAdminPortal || $isDesignerQueue);
    $isProductionStaff = auth()->user()->hasStaffRole(\App\Models\User::ROLE_PRODUCTION);
    $isCustomerService = auth()->user()->isCustomerService();
    $canBulkComplete = ! $isAdminPortal && in_array(auth()->user()->role, [\App\Models\User::ROLE_DESIGNER, \App\Models\User::ROLE_PRODUCTION], true);
    $canBulkClaim = ! $isAdminPortal && (($isProductionStaff && $workstream === 'printing') || (auth()->user()->role === \App\Models\User::ROLE_OM && $workstream === 'packing'));
    $showWorkDuration = $isAdminPortal || $isDesignerStaff || $isProductionStaff || $isCustomerService;
    $ordersReturnQuery = array_filter(request()->only(['workstream', 'search', 'status', 'attention', 'sort', 'page', 'couple_type']), 'is_scalar');
    $attentionLabels = [
        'pending_payment' => 'Pending Payments',
        'pending_orders' => 'Pending Orders',
        'unassigned_design' => 'Design Queue',
        'unassigned_printing' => 'Production Queue',
        'unassigned_packing' => 'Packing Queue',
        'packing_fulfilment' => 'Packing & Fulfilment Needs Attention',
    ];
    $attentionDescriptions = [
        'pending_payment' => 'Deposits and balance payments awaiting confirmation.',
        'pending_orders' => 'Review confirmed customer orders waiting in the design queue.',
        'packing_fulfilment' => 'Review orders requiring packing, courier handover or pickup preparation.',
    ];
    $attention = request('attention');
    $attentionLabel = $attentionLabels[$attention] ?? null;
    $pageLabel = $attentionLabel ?? ($workstreamLabel ? $workstreamLabel.' Queue' : 'All Orders');
    $statusLabels = [
        'DETAILS_INCOMPLETE' => 'Details Incomplete',
        'BOOKED' => 'Order Received',
        'DEPOSIT_PAID' => 'Deposit Received',
        'DETAILS_CONFIRMED' => 'Details Confirmed',
        'READY_FOR_DESIGN' => 'Ready for Design',
        'DESIGN_IN_PROGRESS' => 'Design in Progress',
        'DESIGN_READY' => 'Internal Design Review',
        'CORRECTION_REQUESTED' => 'Correction Required',
        'DESIGN_APPROVED' => 'Design Complete',
        'BALANCE_PENDING' => 'Awaiting Balance Payment',
        'PAID' => 'Payment Complete',
        'READY_FOR_PRINT' => 'Ready for Production',
        'PRINTING' => 'Production in Progress',
        'PRINTED' => 'Production Complete',
        'READY_FOR_PACKING' => 'Ready for Packing',
        'PACKING' => 'Packing in Progress',
        'PACKED' => 'Packing Complete',
        'READY_FOR_FULFILMENT' => 'Ready for Handover',
        'READY_FOR_PICKUP' => 'Ready for Pickup',
        'READY_TO_SHIP' => 'Ready to Ship',
        'SHIPPED' => 'Shipped',
        'COMPLETED' => 'Order Complete',
        'CANCELLED' => 'CANCELLED',
        'ARCHIVED' => 'Archived',
    ];
    $sortedStatusOptions = $statusOptions
        ->reject(fn ($status) => in_array($status, ['COMPLETED', 'DETAILS_INCOMPLETE', \App\Models\Order::STATUS_FILTER_NOT_COMPLETED], true))
        ->mapWithKeys(fn ($status) => [$status => $statusLabels[$status] ?? str_replace('_', ' ', $status)])
        ->put('READY_FOR_PRINT', 'Ready for Production')
        ->sort(SORT_NATURAL | SORT_FLAG_CASE);
    if ($workstream === null && ! $attentionLabel) {
        $sortedStatusOptions = $sortedStatusOptions->put('DETAILS_INCOMPLETE', 'Details Incomplete')->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }
    if ($isDesignerQueue) {
        $sortedStatusOptions = collect([
            'READY_FOR_DESIGN' => 'Ready to Design',
            'DESIGN_IN_PROGRESS' => 'Design in Progress',
            'DESIGN_APPROVED' => 'Design Complete',
        ]);
    }
    if (! $isAdminPortal && ($isProductionStaff || (auth()->user()->role === \App\Models\User::ROLE_OM && $workstream === 'printing'))) {
        if ($workstream === 'printing') {
            $sortedStatusOptions = collect([
                'READY_FOR_PRINT' => 'Ready for Production',
                'PRINTING' => 'Production in Progress',
                'PRINTED' => 'Production Complete',
            ]);
        } elseif ($workstream === null) {
            $sortedStatusOptions = $sortedStatusOptions
                ->put('PRINTED', 'Production Complete')
                ->put('READY_FOR_PACKING', 'Ready for Packing')
                ->sort(SORT_NATURAL | SORT_FLAG_CASE);
        }
    }
    if (! $isAdminPortal && auth()->user()->role === \App\Models\User::ROLE_OM && $workstream === 'packing') {
        $sortedStatusOptions = $sortedStatusOptions
            ->except(['DESIGN_APPROVED', 'DESIGN_IN_PROGRESS', 'READY_FOR_DESIGN', 'READY_FOR_PICKUP', 'PRINTED', 'READY_FOR_PRINT'])
            ->put('READY_FOR_PACKING', 'Ready to Pack')
            ->put('PACKED', 'Packing Complete')
            ->put('READY_TO_PICKUP', 'Ready to Pickup')
            ->put('READY_TO_SHIP', 'Ready to Ship')
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }
    if (! $isAdminPortal && auth()->user()->role === \App\Models\User::ROLE_OM && $workstream === 'fulfilment') {
        $sortedStatusOptions = $sortedStatusOptions
            ->except(['DESIGN_APPROVED', 'PRINTED', 'DESIGN_IN_PROGRESS', 'READY_FOR_DESIGN', 'READY_FOR_PRINT'])
            ->put('READY_FOR_PICKUP', 'Ready for Pickup')
            ->put('READY_TO_SHIP', 'Ready to Ship')
            ->put('COMPLETED', 'Order Complete')
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }
    $statusTone = static fn (string $status): string => match ($status) {
        'DETAILS_INCOMPLETE', 'CORRECTION_REQUESTED' => 'attention',
        'DESIGN_READY', 'BALANCE_PENDING', 'READY_FOR_PICKUP', 'SHIPPED' => 'waiting',
        'COMPLETED' => 'complete',
        'CANCELLED' => 'cancelled',
        default => 'active',
    };
    $nextActions = [
        'DETAILS_INCOMPLETE' => 'Collect missing customer details',
        'BOOKED', 'DEPOSIT_PAID' => 'Review customer order details',
        'DETAILS_CONFIRMED', 'READY_FOR_DESIGN' => 'Assign a designer or start design work',
        'DESIGN_IN_PROGRESS' => 'Continue design work',
        'DESIGN_READY' => 'Complete internal review of the design',
        'CORRECTION_REQUESTED' => 'Complete design corrections',
        'DESIGN_APPROVED', 'BALANCE_PENDING' => 'Await balance payment',
        'PAID', 'READY_FOR_PRINT' => 'Start production',
        'PRINTING' => 'Update or complete production',
        'PRINTED', 'READY_FOR_PACKING' => 'Start packing',
        'PACKING' => 'Verify items and complete packing',
        'PACKED', 'READY_FOR_FULFILMENT' => 'Arrange handover or pickup',
        'READY_FOR_PICKUP' => 'Notify customer about pickup',
        'SHIPPED' => 'Track delivery',
        'COMPLETED' => 'No further action required',
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $pageLabel }} - KKK OS</title>

    <link rel="stylesheet" href="{{ asset('css/staff.css') }}?v={{ filemtime(public_path('css/staff.css')) }}">
    @if ($isAdminPortal)
        <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/dashboard-compact.css') }}?v={{ filemtime(public_path('css/dashboard-compact.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/operations-theme.css') }}?v={{ filemtime(public_path('css/operations-theme.css')) }}">
    @include('staff.partials.theme-init')
</head>
<body @class(['admin-operations-mode' => auth()->user()->isAdmin()])>
    @if ($isAdminPortal)
        <div class="admin-shell admin-operations-shell" data-admin-shell>
            @include('admin.partials.sidebar')
            @include('admin.partials.nav-backdrop')
            <div class="admin-workspace">
                @include('admin.partials.topbar', [
                    'adminHeading' => $pageLabel,
                    'adminKicker' => 'Admin Operations',
                    'adminLogoutRoute' => 'admin.logout',
                ])
                <main class="staff-main admin-main admin-operations-main">
    @else
    <div class="staff-app-shell" data-staff-shell>
        @include('staff.partials.sidebar')
        <div class="staff-workspace">
            @include('staff.partials.topbar', [
                    'staffKicker' => auth()->user()->isAdmin() ? 'Admin Operations' : ($workstreamLabel ?? 'Operations Management'),
                    'staffHeading' => 'Orders',
                    'staffLogoutRoute' => $logoutRoute,
                ])

        <main class="staff-main">
    @endif
            @if (session('status'))
                <div class="staff-alert staff-alert-success">{{ session('status') }}</div>
            @endif

            @if ($errors->has('order_delete'))
                <div class="staff-alert staff-alert-error">{{ $errors->first('order_delete') }}</div>
            @endif

            @if ($errors->has('photoshop'))
                <div class="staff-alert staff-alert-error">{{ $errors->first('photoshop') }}</div>
            @endif

            @if ($errors->has('orders'))
                <div class="staff-alert staff-alert-error">{{ $errors->first('orders') }}</div>
            @endif

            @if ($isDesignerQueue && session('design_csv_confirmation'))
                @php
                    $csvConfirmation = session('design_csv_confirmation');
                @endphp
                <div class="staff-alert staff-alert-error" role="alert">
                    <p>{{ $csvConfirmation['count'] }} {{ $csvConfirmation['count'] === 1 ? 'order contains a task' : 'orders contain tasks' }} you have not claimed. You can claim the tasks first or continue downloading.</p>
                    <form method="POST" action="{{ route('staff.orders.photoshop.batch-csv') }}">
                        @csrf
                        @foreach ($csvConfirmation['context'] as $parameter => $value)
                            <input type="hidden" name="{{ $parameter }}" value="{{ $value }}">
                        @endforeach
                        <input type="hidden" name="confirmed" value="1">
                        <button class="staff-button staff-button-primary" type="submit">Continue CSV Download</button>
                        <a class="staff-button" href="{{ route('staff.orders.index', $csvConfirmation['context']) }}">Cancel</a>
                    </form>
                </div>
            @endif

            <div class="staff-page-header">
                <div>
                    <a
                        href="{{ route($dashboardRoute) }}"
                        class="staff-back-link"
                    >
                        &larr; Dashboard
                    </a>

                    <h1>{{ $pageLabel }}</h1>

                    <p>
                        @if (auth()->user()->canMonitorAllDepartments())
                            {{ $attentionDescriptions[$attention] ?? $workstreamDescriptions[$workstream] ?? 'Monitor all orders and operational work in KKK OS.' }}
                        @elseif (auth()->user()->isProductionLeader())
                            {{ $workstream === 'printing' ? 'View paid production work in your department queue.' : 'View all orders in read-only mode and access their available invoices.' }}
                        @else
                            View active work in your department queue.
                        @endif
                    </p>
                </div>

                <div class="staff-page-header-actions">
                    @if ($isCustomerService)
                        <a class="staff-button staff-button-primary" href="{{ route('staff.orders.create') }}">+ Create New Order</a>
                    @endif
                    <div id="staff-order-count" class="staff-page-count" data-live-search-count>
                        {{ $orders->total() }} orders
                    </div>

                    @if ($isDesignerQueue)
                        <form
                            method="POST"
                            action="{{ route('staff.orders.photoshop.batch-csv') }}"
                            data-current-page-context
                        >
                            @csrf
                            @foreach (['workstream', 'search', 'status', 'attention', 'page'] as $parameter)
                                <input type="hidden" name="{{ $parameter }}" value="{{ request($parameter) }}">
                            @endforeach
                            <button class="staff-button staff-button-primary" type="submit">
                                Download CSV For 30 Customer
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @php
                $coupleType = request('couple_type');
                $hasActiveFilters = request()->filled('search') || request()->filled('status') || request()->filled('attention') || in_array($coupleType, ['second', 'single'], true);
                $isNewestSort = request('sort') === 'newest';
            @endphp
            <form class="staff-order-filter staff-order-filter--sortable" method="GET" action="{{ route($ordersIndexRoute) }}" data-live-search data-live-search-list="staff-order-list" data-live-search-pagination="staff-order-pagination" data-live-search-count="staff-order-count" data-live-search-notice="staff-order-filter-notice">
                @if ($workstream)<input type="hidden" name="workstream" value="{{ $workstream }}">@endif
                @if (request('attention'))<input type="hidden" name="attention" value="{{ request('attention') }}">@endif
                <label><span>Search orders or customers</span><input type="search" name="search" value="{{ request('search') }}" placeholder="Customer reference, order ID, name or phone"></label>
                <label><span>Order status</span><select name="status"><option value="">All statuses</option>@foreach ($sortedStatusOptions as $status => $label)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $label }}</option>@endforeach</select></label>
                <label><span>Bridal couples</span><select name="couple_type"><option value="">All orders</option><option value="second" @selected($coupleType === 'second')>Two bridal couples</option><option value="single" @selected($coupleType === 'single')>One bridal couple</option></select></label>
                <label><span>Sort orders</span><select name="sort"><option value="priority" @selected(! $isNewestSort)>Priority first</option><option value="newest" @selected($isNewestSort)>Newest first</option></select></label>
                <div class="staff-filter-actions"><button class="staff-button staff-button-primary" type="submit">Filter Orders</button>@if ($hasActiveFilters || $isNewestSort)<a class="staff-button" href="{{ route($ordersIndexRoute, array_filter(['workstream' => $workstream])) }}">Clear</a>@endif</div>
            </form>

            <div id="staff-order-filter-notice">
                <div class="staff-filter-notice">
                    @if ($hasActiveFilters)
                        <span>Active filters:</span>
                        @if (request()->filled('search'))<strong>“{{ request('search') }}”</strong>@endif
                        @if (request('status'))<strong>{{ $statusLabels[request('status')] ?? str_replace('_', ' ', request('status')) }}</strong>@endif
                        @if ($attention)<strong>{{ $attentionLabel ?? str_replace('_', ' ', $attention) }}</strong>@endif
                        @if (in_array($coupleType, ['second', 'single'], true))<strong>{{ $coupleType === 'second' ? 'Two bridal couples' : 'One bridal couple' }}</strong>@endif
                    @endif
                    <span>Active sort:</span><strong>{{ $isNewestSort ? 'Newest first' : 'Priority first' }}</strong>
                    @if ($hasActiveFilters || $isNewestSort)
                        <a href="{{ route($ordersIndexRoute, array_filter(['workstream' => $workstream])) }}">{{ $hasActiveFilters && $isNewestSort ? 'Clear all' : ($isNewestSort ? 'Clear sort' : 'Clear filters') }}</a>
                    @endif
                </div>
            </div>

            @if ($canBulkComplete || $canBulkClaim)
                <form id="staff-bulk-complete-form" class="staff-bulk-complete" method="POST" action="{{ route('staff.orders.bulk-complete') }}" data-bulk-complete data-bulk-refresh="staff-order-list,staff-order-pagination,staff-order-count" data-bulk-label="{{ auth()->user()->role === \App\Models\User::ROLE_DESIGNER ? 'design' : 'production' }}" data-bulk-start-label="{{ auth()->user()->role === \App\Models\User::ROLE_DESIGNER ? 'design' : 'printing' }}">
                    @csrf
                    <label class="staff-bulk-select staff-bulk-select-all">
                        <input type="checkbox" data-bulk-select-all aria-label="Select all available orders on this page">
                        <span>Select all available</span>
                    </label>
                    <span data-bulk-count>0 orders selected</span>
                    <span class="staff-bulk-help">Select assigned orders with work ready to start or finish.</span>
                    @if ($canBulkClaim)
                        <button class="staff-button staff-button-primary" type="submit" formaction="{{ route('staff.orders.bulk-claim') }}" data-bulk-action="claim" disabled>{{ $isProductionStaff ? 'Claim Production Task' : 'Claim Packing Task' }}</button>
                    @endif
                    @if ($canBulkComplete)
                    <button class="staff-button staff-button-primary" type="submit" formaction="{{ route('staff.orders.bulk-start') }}" data-bulk-action="start" disabled>{{ auth()->user()->role === \App\Models\User::ROLE_DESIGNER ? 'Start Design' : 'Start Printing' }}</button>
                    <button class="staff-button staff-button-primary" type="submit" data-bulk-action="complete" disabled>Mark as done</button>
                    @endif
                    <span class="staff-bulk-message" data-bulk-message role="status" aria-live="polite"></span>
                </form>
            @endif

            <div id="staff-order-list" class="staff-order-list">
                @forelse ($orders as $order)
                    @php
                        $adminDesignDuration = $isAdminPortal && (
                            $workstream === 'design'
                                || ($workstream === null && in_array($order->status, ['DETAILS_CONFIRMED', 'READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED'], true))
                        );
                        $adminProductionDuration = $isAdminPortal && (
                            $workstream === 'printing'
                                || ($workstream === null && in_array($order->status, ['PAID', 'READY_FOR_PRINT', 'PRINTING'], true))
                        );
                        $durationJobs = $showWorkDuration
                            ? (($isDesignerStaff || $adminDesignDuration)
                                ? $order->designJobs
                                : (($isProductionStaff || $adminProductionDuration) ? $order->printJobs : collect()))
                            : collect();
                        $durationStartedAt = $durationJobs
                            ->map(fn ($job) => $job->started_at)
                            ->filter()
                            ->sortBy(fn ($date) => $date->getTimestamp())
                            ->first();
                        if ($durationStartedAt === null) {
                            $durationStartedAt = $durationJobs
                                ->map(fn ($job) => ($isProductionStaff || $adminProductionDuration) ? $job->created_at : $job->assigned_at)
                                ->filter()
                                ->sortBy(fn ($date) => $date->getTimestamp())
                                ->first();
                        }
                        $durationDays = $isCustomerService
                            ? intdiv(max(0, now()->startOfDay()->getTimestamp() - $order->created_at->copy()->startOfDay()->getTimestamp()), 86400)
                            : ($durationStartedAt
                                ? intdiv(max(0, now()->getTimestamp() - $durationStartedAt->getTimestamp()), 86400)
                                : null);
                        $bulkCanClaim = false;
                        $bulkEligible = false;
                        $bulkCanStart = false;
                        $bulkCanComplete = false;
                        if ($canBulkComplete && ! $order->isAssignmentLocked()) {
                            $bulkJobs = auth()->user()->role === \App\Models\User::ROLE_DESIGNER ? $order->designJobs : $order->printJobs;
                            $isDesigner = auth()->user()->role === \App\Models\User::ROLE_DESIGNER;
                            $startStatuses = $isDesigner
                                ? ['READY_FOR_DESIGN', 'CORRECTION_REQUESTED', 'DESIGN_IN_PROGRESS', 'DESIGN_APPROVED']
                                : ['READY_FOR_PRINT', 'PRINTING', 'PRINTED'];
                            $startableStatuses = $isDesigner ? ['READY_FOR_DESIGN', 'CORRECTION_REQUESTED'] : ['READY_FOR_PRINT'];
                            $activeStatus = $isDesigner ? 'DESIGN_IN_PROGRESS' : 'PRINTING';
                            $doneStatus = $isDesigner ? 'DESIGN_APPROVED' : 'PRINTED';
                            $hasAssignedPackages = $bulkJobs->count() === (int) $order->package_count
                                && $bulkJobs->every(fn ($job) => $job->assigned_user_id === auth()->id());
                            $bulkCanStart = $hasAssignedPackages
                                && $bulkJobs->contains(fn ($job) => in_array($job->status, $startableStatuses, true))
                                && $bulkJobs->every(fn ($job) => in_array($job->status, $startStatuses, true));
                            $bulkCanComplete = $hasAssignedPackages
                                && $bulkJobs->contains(fn ($job) => $job->status === $activeStatus)
                                && $bulkJobs->every(fn ($job) => in_array($job->status, [$activeStatus, $doneStatus], true));
                            $bulkEligible = $bulkCanStart || $bulkCanComplete;
                        }
                        if ($canBulkClaim && ! $order->isAssignmentLocked()) {
                            if (auth()->user()->role === \App\Models\User::ROLE_OM) {
                                $bulkCanClaim = $order->packingJob && in_array($order->packingJob->status, ['READY_FOR_PACKING', 'PACKING'], true) && $order->packingJob->assigned_user_id === null && $order->packing_assigned_user_id === null;
                            } else {
                                $claimJobs = $order->printJobs;
                                $claimStatuses = ['READY_FOR_PRINT', 'PRINTING'];
                                $bulkCanClaim = $claimJobs->count() === (int) $order->package_count && $claimJobs->every(fn ($job) => $job->assigned_user_id === null && in_array($job->status, $claimStatuses, true));
                            }
                        }
                    @endphp
                    <article class="staff-order-card">
                        <div @class(['staff-order-primary', 'staff-order-primary--with-assignment' => $showDesignerAssignment])>
                            <div class="staff-order-heading">
                                <strong class="staff-order-id">
                                    {{ $order->displayCustomerReference() ?: $order->order_id }}
                                </strong>

                                <span class="staff-status staff-status--{{ $statusTone($order->status) }}">
                                    {{ $statusLabels[$order->status] ?? str_replace('_', ' ', $order->status) }}
                                </span>
                                @if ($order->has_priority_processing)
                                    <span class="staff-status staff-status--waiting">Priority processing</span>
                                @endif
                                @if ($order->has_second_couple)
                                    <span class="staff-status staff-status--second-couple">Two bridal couples</span>
                                @endif
                            </div>

                            <div class="staff-order-customer">
                                {{ $order->customer_name ?: 'Customer name unavailable' }}
                            </div>

                            <div class="staff-order-meta">
                                <span>
                                    {{ $order->package_count }}
                                    {{ $order->package_count === 1 ? 'package' : 'packages' }}
                                </span>

                                @if ($order->card_quantity)
                                    <span>
                                        {{ $order->card_quantity }} cards
                                    </span>
                                @endif

                                @if ($showWorkDuration && $durationDays !== null)
                                    <span class="staff-order-duration">
                                        Duration: {{ $durationDays }} {{ $durationDays === 1 ? 'day' : 'days' }}
                                    </span>
                                @endif
                            </div>

                            @if ($isAdminPortal && $workstream === 'design')
                                <div class="staff-order-assignment">
                                    <span class="staff-order-assignment-label">Assigned to</span>
                                    <strong>{{ $order->designerName?->name ?? 'Not assigned' }}</strong>
                                </div>
                            @elseif ($isDesignerQueue)
                                <div class="staff-order-assignment">
                                    @if ($order->designerName)
                                        <span class="staff-order-assignment-label">Assigned to</span>
                                        <strong>{{ $order->designerName->name }}</strong>
                                    @endif
                                    @if ($order->isAssignmentLocked() || $order->designJobs->isEmpty())
                                        @unless ($order->designerName)
                                        <span class="staff-order-assignment-label">Assign Task</span>
                                        <span>Unavailable</span>
                                        @endunless
                                    @else
                                        @if ($designerNames->isNotEmpty() && $order->designJobs->contains(fn ($job) => in_array($job->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED'], true)))
                                            <form method="POST" action="{{ route('staff.orders.assign-designer', $order) }}" class="staff-order-assignment-form">
                                                @csrf
                                                <label for="assign-designer-{{ $order->id }}">{{ $order->designerName ? 'Change Designer' : 'Assign Task' }}</label>
                                                <select id="assign-designer-{{ $order->id }}" name="designer_name_id" required>
                                                    <option value="">Choose Designer</option>
                                                    @foreach ($designerNames as $designerName)
                                                        <option value="{{ $designerName->id }}" @selected($order->designer_name_id === $designerName->id)>{{ $designerName->name }}</option>
                                                    @endforeach
                                                </select>
                                                <button class="staff-button staff-button-primary staff-button-small" type="submit">Assign Task</button>
                                            </form>
                                        @elseif ($designerNames->isEmpty() && ! $order->designerName)
                                            <a href="{{ route('staff.designers.index') }}">Add a Designer to assign tasks</a>
                                        @endif
                                    @endif
                                </div>
                            @endif

                        </div>

                        <div class="staff-order-next-action">
                            <span>Next action</span>
                            <strong>{{ $nextActions[$order->status] ?? 'Open order for review' }}</strong>
                        </div>

                        <div class="staff-order-actions">
                            <a
                                href="{{ route($ordersShowRoute, array_merge(['orderId' => $order->order_id], $ordersReturnQuery)) }}"
                                class="staff-order-open"
                            >
                                Open &rarr;
                            </a>
                            @if ($canBulkComplete || $canBulkClaim)
                                @if ($bulkEligible || $bulkCanClaim)
                                    <label class="staff-bulk-select">
                                        <input type="checkbox" name="order_ids[]" value="{{ $order->id }}" form="staff-bulk-complete-form" data-bulk-choice data-bulk-can-claim="{{ $bulkCanClaim ? 'true' : 'false' }}" data-bulk-can-start="{{ $bulkCanStart ? 'true' : 'false' }}" data-bulk-can-complete="{{ $bulkCanComplete ? 'true' : 'false' }}" data-order-reference="{{ $order->displayCustomerReference() ?: $order->order_id }}" aria-label="Select order {{ $order->displayCustomerReference() ?: $order->order_id }}">
                                    </label>
                                @else
                                    <label class="staff-bulk-select is-unavailable" title="Bulk completion only applies to work currently in progress">
                                        <input type="checkbox" disabled data-bulk-unavailable aria-label="This order is not available for bulk completion">
                                        <span>Not in progress</span>
                                    </label>
                                @endif
                            @endif
                            @if (auth()->user()->isProductionLeader() && $order->invoice?->issued_at && $order->booking_payment_status === 'PAID')
                                <a href="{{ route('staff.invoices.print', $order->invoice) }}" class="staff-button staff-button-small" target="_blank" rel="noopener">View Invoice</a>
                                <a href="{{ route('staff.invoices.download', $order->invoice) }}" class="staff-button staff-button-small">Download Invoice</a>
                            @endif

                            @if (
                                $order->status === 'DETAILS_INCOMPLETE'
                                    && ($isAdminPortal
                                    ? auth('admin')->user()?->isAdmin()
                                    : auth('staff')->user()?->isOperationManagement())
                            )
                                <form
                                    method="POST"
                                    action="{{ route($isAdminPortal ? 'admin.orders.destroy' : 'staff.orders.destroy', $order->order_id) }}"
                                    onsubmit="return confirm('Delete order {{ $order->displayCustomerReference() ?: $order->order_id }}? All order details, payments and workflow records will be permanently deleted.');"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="staff-order-delete">Delete</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="staff-empty">
                        @if ($workstream)
                            No active orders in the {{ $workstreamLabel }} queue.
                        @elseif (auth()->user()->canMonitorAllDepartments() || auth()->user()->isProductionLeader())
                            No orders available.
                        @else
                            No active work is available in your department queue.
                        @endif
                    </div>
                @endforelse
            </div>

            <div id="staff-order-pagination">
                @if ($orders->hasPages())
                    <nav class="staff-pagination" aria-label="Order pagination">
                    <div class="staff-pagination-summary">
                        Showing {{ $orders->firstItem() }}
                        to {{ $orders->lastItem() }}
                        of {{ $orders->total() }} results
                    </div>

                    <div class="staff-pagination-links">
                        @if ($orders->onFirstPage())
                            <span class="staff-pagination-link is-disabled">
                                Previous
                            </span>
                        @else
                            <a
                                href="{{ $orders->previousPageUrl() }}"
                                class="staff-pagination-link"
                            >
                                Previous
                            </a>
                        @endif

                        @foreach ($orders->getUrlRange(1, $orders->lastPage()) as $page => $url)
                            @if ($page === $orders->currentPage())
                                <span
                                    class="staff-pagination-link is-current"
                                    aria-current="page"
                                >
                                    {{ $page }}
                                </span>
                            @else
                                <a
                                    href="{{ $url }}"
                                    class="staff-pagination-link"
                                >
                                    {{ $page }}
                                </a>
                            @endif
                        @endforeach

                        @if ($orders->hasMorePages())
                            <a
                                href="{{ $orders->nextPageUrl() }}"
                                class="staff-pagination-link"
                            >
                                Next
                            </a>
                        @else
                            <span class="staff-pagination-link is-disabled">
                                Next
                            </span>
                        @endif
                    </div>
                    </nav>
                @endif
            </div>
        </main>
        </div>
    </div>
    <script src="{{ asset('js/admin-navigation.js') }}?v={{ filemtime(public_path('js/admin-navigation.js')) }}" defer></script>
    @include('staff.partials.logout-confirmation')
    <script src="{{ asset('js/live-search.js') }}?v={{ filemtime(public_path('js/live-search.js')) }}" defer></script>
    @if ($canBulkComplete || $canBulkClaim)
        <script src="{{ asset('js/staff-bulk-complete.js') }}?v={{ filemtime(public_path('js/staff-bulk-complete.js')) }}" defer></script>
    @endif
</body>
</html>
