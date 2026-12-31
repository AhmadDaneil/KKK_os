<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Designer - KKK OS</title>
    <link rel="stylesheet" href="{{ asset('css/staff.css') }}?v={{ filemtime(public_path('css/staff.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard-compact.css') }}?v={{ filemtime(public_path('css/dashboard-compact.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/operations-theme.css') }}?v={{ filemtime(public_path('css/operations-theme.css')) }}">
    @include('staff.partials.theme-init')
</head>
<body>
    <div class="staff-app-shell" data-staff-shell>
        @include('staff.partials.sidebar')
        <div class="staff-workspace">
            @include('staff.partials.topbar', [
                'staffKicker' => 'Design',
                'staffHeading' => 'Designer',
                'staffLogoutRoute' => 'staff.logout',
            ])
            <main class="staff-main">
                @if (session('status'))<div class="staff-alert staff-alert-success" role="status">{{ session('status') }}</div>@endif
                @if ($errors->any())<div class="staff-alert staff-alert-error" role="alert">{{ $errors->first() }}</div>@endif
                <div class="staff-page-header">
                    <div>
                        <h1>Designer</h1>
                        <p>Manage the names available when assigning orders in the Design Queue.</p>
                    </div>
                </div>

                <section class="staff-card staff-designer-directory" aria-labelledby="designer-add-heading">
                    <h2 id="designer-add-heading">Add Designer</h2>
                    <form method="POST" action="{{ route('staff.designers.store') }}" class="staff-designer-add-form">
                        @csrf
                        <label class="staff-field" for="designer-name"><span>Designer name</span><input id="designer-name" name="name" type="text" maxlength="100" value="{{ old('name') }}" required></label>
                        <button class="staff-button staff-button-primary" type="submit">Add Designer</button>
                    </form>
                </section>

                <section class="staff-card staff-designer-directory" aria-labelledby="designer-list-heading">
                    <h2 id="designer-list-heading">Designer List</h2>
                    @forelse ($designers as $designer)
                        <div class="staff-designer-list-row">
                            <strong>{{ $designer->name }}</strong>
                            <form method="POST" action="{{ route('staff.designers.destroy', $designer) }}" onsubmit="return confirm('Remove this designer from future assignments? Existing orders will keep the name.');">
                                @csrf
                                @method('DELETE')
                                <button class="staff-button" type="submit" aria-label="Delete {{ $designer->name }}">Delete</button>
                            </form>
                        </div>
                    @empty
                        <p>No designers added yet.</p>
                    @endforelse
                </section>
            </main>
        </div>
    </div>
    <script src="{{ asset('js/admin-navigation.js') }}?v={{ filemtime(public_path('js/admin-navigation.js')) }}" defer></script>
    @include('staff.partials.logout-confirmation')
</body>
</html>
