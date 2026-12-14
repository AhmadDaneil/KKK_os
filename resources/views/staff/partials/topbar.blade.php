@php
    $staffKicker = $staffKicker ?? __('ui.staff_operations');
    $staffHeading = $staffHeading ?? __('ui.staff_dashboard');
    $staffLogoutRoute = $staffLogoutRoute ?? 'staff.logout';
@endphp

<header class="staff-topbar">
    <div class="staff-topbar-heading">
        <button class="staff-menu-toggle" type="button" aria-label="Open navigation" aria-controls="staff-sidebar" aria-expanded="false" data-staff-nav-toggle>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16" /></svg>
        </button>
        <div class="staff-topbar-copy">
            <p class="staff-kicker">{{ $staffKicker }}</p>
            <h1 title="{{ $staffHeading }}">{{ $staffHeading }}</h1>
        </div>
    </div>

    <div class="staff-topbar-actions">
        @include('staff.partials.theme-toggle')
        <form class="js-logout-form staff-logout-profile" method="POST" action="{{ route($staffLogoutRoute) }}">
            @csrf
            <button type="submit" aria-label="{{ __('ui.logout') }}">
                <span class="staff-topbar-logout-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M10 17l5-5-5-5M15 12H3" />
                        <path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" />
                    </svg>
                </span>
                <span>{{ __('ui.logout') }}</span>
            </button>
        </form>
    </div>
</header>