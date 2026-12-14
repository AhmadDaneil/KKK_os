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
<div class="admin-shell" data-admin-shell>
    @include('admin.partials.sidebar')
    @include('admin.partials.nav-backdrop')

    <div class="admin-workspace">
        @include('admin.partials.topbar', [
            'adminKicker' => 'KingKadKahwin',
            'adminLogoutRoute' => 'admin.logout',
        ])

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
<script src="{{ asset('js/admin-navigation.js') }}?v={{ filemtime(public_path('js/admin-navigation.js')) }}" defer></script>
<script src="{{ asset('js/live-search.js') }}?v={{ filemtime(public_path('js/live-search.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
