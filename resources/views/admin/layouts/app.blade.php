<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin Dashboard') — KKK OS</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard-compact.css') }}?v={{ filemtime(public_path('css/dashboard-compact.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/operations-theme.css') }}?v={{ filemtime(public_path('css/operations-theme.css')) }}">
    @include('staff.partials.theme-init')
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="{{ route('admin.dashboard') }}">
            <img class="admin-brand-logo" src="{{ asset('images/landing/kingkadkahwin-logo.png') }}" alt="" width="44" height="44" decoding="async">
            <span><strong>KKK OS</strong><small>{{ __('ui.administration') }}</small></span>
        </a>

        <nav class="admin-nav" aria-label="Admin navigation">
            <p>{{ __('ui.management') }}</p>
            <a href="{{ route('admin.dashboard') }}" @class(['is-active' => request()->routeIs('admin.dashboard')])><span>SA</span>{{ __('ui.sales_analysis') }}</a>
            <a href="{{ route('admin.invoices.index') }}" @class(['is-active' => request()->routeIs('admin.invoices.*')])><span>IN</span>Sales Invoice</a>
            <a href="{{ route('admin.staff.index') }}" @class(['is-active' => request()->routeIs('admin.staff.*')])><span>ST</span>{{ __('ui.staff_access') }}</a>
            <p>{{ __('ui.operations') }}</p>
            <a href="{{ route('admin.orders.index') }}"><span>OR</span>{{ __('ui.all_orders') }}</a>
            <a href="{{ route('admin.orders.index', ['attention' => 'pending_payment']) }}"><span>RM</span>{{ __('ui.payment_review') }}</a>
            <a href="{{ route('admin.orders.index', ['workstream' => 'design']) }}"><span>DE</span>{{ __('ui.design_queue') }}</a>
            <a href="{{ route('admin.orders.index', ['workstream' => 'printing']) }}"><span>PR</span>{{ __('ui.production_queue') }}</a>
            <a href="{{ route('admin.orders.index', ['workstream' => 'packing']) }}"><span>PA</span>{{ __('ui.packing_queue') }}</a>
            <a href="{{ route('admin.orders.index', ['workstream' => 'motion-card']) }}"><span>MC</span>Motion Card</a>
            <a href="{{ route('admin.orders.index', ['workstream' => 'alive-card']) }}"><span>AC</span>Alive Card</a>
        </nav>

        <div class="admin-profile">
            <span>{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
            <div><strong>{{ auth()->user()->name }}</strong><small>Admin</small></div>
        </div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-topbar">
            <div><p>KingKadKahwin</p><h1>@yield('heading', 'Admin Dashboard')</h1></div>
            <div class="admin-topbar-actions">
                @include('staff.partials.theme-toggle')
                <form class="js-logout-form admin-logout-profile" method="POST" action="{{ route('admin.logout') }}">@csrf<button type="submit"><span class="admin-topbar-avatar" aria-hidden="true"></span><span>{{ __('ui.logout') }}</span></button></form>
            </div>
        </header>

        <main class="admin-main">
            @if (session('admin_success'))
                <div class="admin-alert admin-alert-success">{{ session('admin_success') }}</div>
            @endif
            @if ($errors->any())
                <div class="admin-alert admin-alert-error"><strong>The action could not be saved.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
@include('staff.partials.logout-confirmation')
<script src="{{ asset('js/live-search.js') }}?v={{ filemtime(public_path('js/live-search.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
