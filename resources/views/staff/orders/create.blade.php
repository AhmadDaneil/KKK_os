<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Order - KKK OS</title>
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
                'staffKicker' => 'Customer Service',
                'staffHeading' => 'Create New Order',
                'staffLogoutRoute' => 'staff.logout',
            ])
            <main class="staff-main">
                <div class="staff-page-header">
                    <div>
                        <a class="staff-back-link" href="{{ route('staff.orders.index') }}">&larr; All Orders</a>
                        <h1>Create New Order</h1>
                        <p>Enter the customer's booking details to generate an Order ID. Payment remains pending until it is approved separately.</p>
                    </div>
                </div>

                <form class="staff-card staff-manual-order-form" method="POST" action="{{ route('staff.orders.store') }}" data-manual-order-form>
                    @csrf
                    <div class="staff-manual-order-grid">
                        <div class="staff-field">
                            <label for="package-count">Number of packages <span aria-hidden="true">*</span></label>
                            <select id="package-count" name="package_count" required data-package-count>
                                <option value="1" @selected((string) old('package_count', '1') === '1')>One package</option>
                                <option value="2" @selected((string) old('package_count') === '2')>Two packages</option>
                            </select>
                            @error('package_count')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                        </div>

                        <div class="staff-field">
                            <label for="package-type">Card package <span aria-hidden="true">*</span></label>
                            <select id="package-type" name="package_type" required>
                                <option value="">Choose a package</option>
                                <option value="PUTERI_MANIS" @selected(old('package_type') === 'PUTERI_MANIS')>Puteri Manis</option>
                                <option value="JELATA" @selected(old('package_type') === 'JELATA')>Jelata</option>
                            </select>
                            @error('package_type')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                        </div>

                        <div class="staff-field" data-single-package-side @if ((string) old('package_count', '1') === '2') hidden @endif>
                            <label for="package-side">Package side <span aria-hidden="true">*</span></label>
                            <select id="package-side" name="side" @if ((string) old('package_count', '1') === '2') disabled @else required @endif>
                                <option value="">Choose a side</option>
                                <option value="LELAKI" @selected(old('side') === 'LELAKI')>Groom's side</option>
                                <option value="PEREMPUAN" @selected(old('side') === 'PEREMPUAN')>Bride's side</option>
                            </select>
                            @error('side')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                        </div>

                        <div class="staff-field">
                            <label for="customer-name">Customer name <span aria-hidden="true">*</span></label>
                            <input id="customer-name" name="customer_name" type="text" value="{{ old('customer_name') }}" maxlength="255" autocomplete="name" required>
                            @error('customer_name')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                        </div>

                        <div class="staff-field">
                            <label for="customer-email">Email <span aria-hidden="true">*</span></label>
                            <input id="customer-email" name="customer_email" type="email" value="{{ old('customer_email') }}" maxlength="255" autocomplete="email" required>
                            @error('customer_email')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                        </div>

                        <div class="staff-field">
                            <label for="customer-phone">Phone number <span aria-hidden="true">*</span></label>
                            <input id="customer-phone" name="customer_phone" type="tel" value="{{ old('customer_phone') }}" inputmode="tel" pattern="01[0-9]{8,9}" placeholder="0123456789" autocomplete="tel" required>
                            @error('customer_phone')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                        </div>
                    </div>

                    <div class="staff-manual-order-actions">
                        <button class="staff-button staff-button-primary" type="submit">Create New Order</button>
                        <a class="staff-button" href="{{ route('staff.orders.index') }}">Cancel</a>
                    </div>
                </form>
            </main>
        </div>
    </div>
    <script src="{{ asset('js/admin-navigation.js') }}?v={{ filemtime(public_path('js/admin-navigation.js')) }}" defer></script>
    @include('staff.partials.logout-confirmation')
    <script>
        const packageCount = document.querySelector('[data-package-count]');
        const sideField = document.querySelector('[data-single-package-side]');
        const sideSelect = sideField.querySelector('select');
        function updateSideField() {
            const hasTwoPackages = packageCount.value === '2';
            sideField.hidden = hasTwoPackages;
            sideSelect.disabled = hasTwoPackages;
            sideSelect.required = !hasTwoPackages;
        }
        packageCount.addEventListener('change', updateSideField);
        updateSideField();
    </script>
</body>
</html>
