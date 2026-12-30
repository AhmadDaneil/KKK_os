@php
    $customerBrand = $order->customerBrand();
    $customerBrandName = config("kingkadkahwin.booking.whatsapp_channels.{$customerBrand}.name");
    $customerBrandLogo = config("kingkadkahwin.booking.brand_assets.{$customerBrand}.logo");
    $customerHomeRoute = $customerBrand === 'kingkadkahwin' ? 'home' : "brand-pages.{$customerBrand}.home";
    $customerProgressRoute = $customerBrand === 'kingkadkahwin' ? 'public.orders.progress' : "brand-pages.{$customerBrand}.progress";
@endphp
<header class="customer-order-header">
    <a class="customer-order-brand" href="{{ route($customerHomeRoute) }}">
        <img src="{{ asset($previewBrandLogo ?? $customerBrandLogo) }}" alt="" width="62" height="62" decoding="async">
        <span><strong>{{ $previewBrandName ?? $customerBrandName }}</strong><small>Kad indah, kenangan bermakna</small></span>
    </a>
    <nav aria-label="Customer navigation">
        <a href="{{ route($customerProgressRoute, ['order_id' => $order->displayCustomerReference() ?: $order->order_id]) }}">Track Progress</a>
        @if ($isAdminPreview ?? false)
            <button type="button" disabled>← Back to home</button>
        @else
            <a href="{{ route($customerHomeRoute) }}">← Back to home</a>
        @endif
    </nav>
</header>
