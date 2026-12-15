@php
    $activeWorkstream = request()->query('workstream');
    $isAdminOrderPage = request()->routeIs('admin.orders.*');
@endphp

<aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
    <div class="admin-sidebar-heading">
        <a class="admin-brand" href="{{ route('admin.dashboard') }}">
            <img class="admin-brand-logo" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="44" height="44" decoding="async">
            <span><strong>KKK OS</strong><small>{{ __('ui.administration') }}</small></span>
        </a>
        <button class="admin-sidebar-close" type="button" aria-label="Close navigation" data-admin-nav-close>
            <span aria-hidden="true">&times;</span>
        </button>
    </div>

    <nav class="admin-nav" aria-label="Admin navigation">
        <p>{{ __('ui.management') }}</p>
        <a href="{{ route('admin.dashboard') }}" @class(['is-active' => request()->routeIs('admin.dashboard')])><span>SA</span>{{ __('ui.sales_analysis') }}</a>
        <a href="{{ route('admin.invoices.index') }}" @class(['is-active' => request()->routeIs('admin.invoices.*')])><span>IN</span>Sales Invoice</a>
        <a href="{{ route('admin.staff.index') }}" @class(['is-active' => request()->routeIs('admin.staff.*')])><span>ST</span>{{ __('ui.staff_access') }}</a>

        <a href="{{ route('admin.customer-form-preview') }}" @class(['is-active' => request()->routeIs('admin.customer-form-preview*')])><span>FP</span>Customer Form Preview</a>

        <p>{{ __('ui.operations') }}</p>
        <a href="{{ route('admin.orders.index') }}" @class(['is-active' => $isAdminOrderPage && ! $activeWorkstream && ! request()->query('attention')])><span>OR</span>{{ __('ui.all_orders') }}</a>
        <a href="{{ route('admin.orders.index', ['workstream' => 'design']) }}" @class(['is-active' => $activeWorkstream === 'design'])><span>DE</span>{{ __('ui.design_queue') }}</a>
        <a href="{{ route('admin.orders.index', ['workstream' => 'printing']) }}" @class(['is-active' => $activeWorkstream === 'printing'])><span>PR</span>{{ __('ui.production_queue') }}</a>
        <a href="{{ route('admin.orders.index', ['workstream' => 'packing']) }}" @class(['is-active' => $activeWorkstream === 'packing'])><span>PA</span>{{ __('ui.packing_queue') }}</a>

        <p>Work Queue</p>
        <a href="{{ route('admin.digital-designer.orders.index') }}" @class(['is-active' => request()->routeIs('admin.digital-designer.orders.*')])><span>DA</span>Motion Video &amp; Alive Card Premium</a>
    </nav>

    <div class="admin-profile">
        <span>{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
        <div><strong>{{ auth()->user()->name }}</strong><small>Admin</small></div>
    </div>
</aside>
