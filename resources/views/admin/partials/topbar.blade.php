@php
    $adminKicker = $adminKicker ?? 'KingKadKahwin';
    $adminLogoutRoute = $adminLogoutRoute ?? 'admin.logout';
@endphp

<header class="admin-topbar">
    <div class="admin-topbar-heading">
        <button class="admin-menu-toggle" type="button" aria-label="Open navigation" aria-controls="admin-sidebar" aria-expanded="false" data-admin-nav-toggle>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16" /></svg>
        </button>
        <div class="admin-topbar-copy">
            <p>{{ $adminKicker }}</p>
            @isset($adminHeading)
                <h1 title="{{ $adminHeading }}">{{ $adminHeading }}</h1>
            @else
                <h1 title="@yield('heading', 'Admin Dashboard')">@yield('heading', 'Admin Dashboard')</h1>
            @endisset
        </div>
    </div>

    <div class="admin-topbar-actions">
        @include('staff.partials.theme-toggle')
        <form class="js-logout-form admin-logout-profile" method="POST" action="{{ route($adminLogoutRoute) }}">
            @csrf
            <button type="submit" aria-label="{{ __('ui.logout') }}">
                <span class="admin-topbar-avatar" aria-hidden="true"></span>
                <span>{{ __('ui.logout') }}</span>
            </button>
        </form>
    </div>
</header>
