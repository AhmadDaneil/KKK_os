@php
    $staffUser = auth()->user();
    $activeWorkstream = request()->query('workstream');
    $isOverview = request()->attributes->get('staff_overview_mode', false);
    $isAdminPortal = request()->routeIs('admin.orders.*') || request()->routeIs('admin.digital-designer.orders.*');
    $ordersIndexRoute = $isAdminPortal ? 'admin.orders.index' : 'staff.orders.index';
    $canMonitorOperations = $staffUser->canMonitorAllDepartments();
    $canViewDesignQueue = ($canMonitorOperations && $staffUser->role !== \App\Models\User::ROLE_OM) || $staffUser->role === \App\Models\User::ROLE_DESIGNER;
    $canViewDigitalDesignerQueue = $staffUser->hasStaffRole(\App\Models\User::ROLE_DIGITAL_DESIGNER);
    $canViewProductionQueue = $canMonitorOperations || $staffUser->hasStaffRole(\App\Models\User::ROLE_PRODUCTION);
    $roleLabel = $staffUser->isAdmin() ? 'Admin' : match ($staffUser->role) {
        \App\Models\User::ROLE_OM => 'Operations Management',
        \App\Models\User::ROLE_CUSTOMER_SERVICE => 'Customer Service',
        \App\Models\User::ROLE_DIGITAL_DESIGNER => 'Digital Designer',
        \App\Models\User::ROLE_PRODUCTION => 'Production',
        default => str_replace('_', ' ', $staffUser->role),
    };
@endphp

<aside class="staff-sidebar" id="staff-sidebar">
    <div class="staff-sidebar-header">
        <a href="{{ $staffUser->isAdmin() ? route('admin.dashboard') : route('staff.dashboard') }}" class="staff-sidebar-brand">
            <img class="staff-brand-logo" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="44" height="44" decoding="async">
            <span><strong>KKK OS</strong><small>{{ $staffUser->isAdmin() ? __('ui.operations') : __('ui.staff_operations') }}</small></span>
        </a>
        <button class="staff-sidebar-close" type="button" aria-label="Close navigation" data-staff-nav-close>×</button>
    </div>

    <nav class="staff-nav" aria-label="Staff navigation">
        @if ($isAdminPortal)
            <section class="staff-nav-section">
                <h2>{{ __('ui.management') }}</h2>
                <a href="{{ route('admin.dashboard') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('admin.dashboard')])><span class="staff-nav-icon" aria-hidden="true">SA</span>{{ __('ui.sales_analysis') }}</a>
                <a href="{{ route('admin.invoices.index') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('admin.invoices.*')])><span class="staff-nav-icon" aria-hidden="true">IN</span>Sales Invoice</a>
                <a href="{{ route('admin.staff.index') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('admin.staff.*')])><span class="staff-nav-icon" aria-hidden="true">ST</span>{{ __('ui.staff_access') }}</a>
            </section>

            <section class="staff-nav-section">
                <h2>{{ __('ui.operations') }}</h2>
                <a href="{{ route('admin.orders.index') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('admin.orders.*') && ! $activeWorkstream && ! request()->query('attention')])><span class="staff-nav-icon" aria-hidden="true">OR</span>{{ __('ui.all_orders') }}</a>
                <a href="{{ route('admin.orders.index', ['workstream' => 'design']) }}" @class(['staff-nav-link', 'is-active' => $activeWorkstream === 'design'])><span class="staff-nav-icon" aria-hidden="true">RB</span>{{ __('ui.design_queue') }}</a>
                <a href="{{ route('admin.orders.index', ['workstream' => 'printing']) }}" @class(['staff-nav-link', 'is-active' => $activeWorkstream === 'printing'])><span class="staff-nav-icon" aria-hidden="true">CT</span>{{ __('ui.production_queue') }}</a>
                <a href="{{ route('admin.orders.index', ['workstream' => 'packing']) }}" @class(['staff-nav-link', 'is-active' => $activeWorkstream === 'packing'])><span class="staff-nav-icon" aria-hidden="true">PK</span>{{ __('ui.packing_queue') }}</a>
            </section>
            <section class="staff-nav-section">
                <h2>Work Queue</h2>
                <a href="{{ route('admin.digital-designer.orders.index') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('admin.digital-designer.orders.*')])><span class="staff-nav-icon" aria-hidden="true">DA</span>Motion Video &amp; Alive Card Premium</a>
            </section>
        @else
            <section class="staff-nav-section">
                <h2>{{ $canViewDigitalDesignerQueue ? 'Digital Designer' : __('ui.operation_management') }}</h2>
                <a href="{{ route('staff.dashboard') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('staff.dashboard')])><span class="staff-nav-icon" aria-hidden="true">OV</span>{{ __('ui.overview') }}</a>
                @unless ($canViewDigitalDesignerQueue)
                    <a href="{{ route($ordersIndexRoute) }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('staff.orders.index') && ! $activeWorkstream && ! request()->query('attention')])><span class="staff-nav-icon" aria-hidden="true">OR</span>{{ __('ui.all_orders') }}</a>
                    @if ($staffUser->isCustomerService())
                        <a href="{{ route('staff.orders.create') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('staff.orders.create')])><span class="staff-nav-icon" aria-hidden="true">+</span>Create New Order</a>
                    @endif
                @endunless
            </section>

        @if ($canViewDigitalDesignerQueue)
            <section class="staff-nav-section">
                <h2>Work Queue</h2>
                <a href="{{ route('staff.digital-designer.orders.index') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('staff.digital-designer.orders.*')])><span class="staff-nav-icon" aria-hidden="true">DA</span>Motion Video &amp; Alive Card Premium</a>
            </section>
        @endif

        @if ($canViewDesignQueue)
            <section class="staff-nav-section">
                <h2>Design</h2>
                <a href="{{ route($ordersIndexRoute, ['workstream' => 'design']) }}" @class(['staff-nav-link', 'is-active' => $activeWorkstream === 'design'])><span class="staff-nav-icon" aria-hidden="true">RB</span>{{ __('ui.design_queue') }}</a>
                @if ($staffUser->role === \App\Models\User::ROLE_DESIGNER)
                    <a href="{{ route('staff.designers.index') }}" @class(['staff-nav-link', 'is-active' => request()->routeIs('staff.designers.*')])><span class="staff-nav-icon" aria-hidden="true">DN</span>Designer</a>
                @endif
            </section>
        @endif

        @if ($canViewProductionQueue || $canMonitorOperations)
            <section class="staff-nav-section">
                <h2>Production</h2>
                @if ($canViewProductionQueue)
                <a href="{{ route($ordersIndexRoute, ['workstream' => 'printing']) }}" @class(['staff-nav-link', 'is-active' => $activeWorkstream === 'printing'])><span class="staff-nav-icon" aria-hidden="true">CT</span>{{ __('ui.production_queue') }}</a>
                @endif

                @if ($canMonitorOperations)
                <a href="{{ route($ordersIndexRoute, ['workstream' => 'packing']) }}" @class(['staff-nav-link', 'is-active' => $activeWorkstream === 'packing'])><span class="staff-nav-icon" aria-hidden="true">PK</span>{{ __('ui.packing_queue') }}</a>
                @endif

                @if ($canMonitorOperations)
                <a href="{{ route($ordersIndexRoute, ['workstream' => 'fulfilment']) }}" @class(['staff-nav-link', 'is-active' => $activeWorkstream === 'fulfilment'])><span class="staff-nav-icon" aria-hidden="true">PT</span>Order Fulfilment</a>
                @endif
            </section>
        @endif
        @endif
    </nav>

    @unless ($isOverview)
        <div class="staff-sidebar-user">
            <span class="staff-user-avatar">{{ strtoupper(substr($staffUser->name, 0, 1)) }}</span>
            <span><strong>{{ $staffUser->name }}</strong><small>{{ $roleLabel }}</small></span>
        </div>
    @endunless
</aside>
<button class="staff-nav-backdrop" type="button" aria-label="Close navigation" aria-hidden="true" tabindex="-1" data-staff-nav-backdrop></button>
