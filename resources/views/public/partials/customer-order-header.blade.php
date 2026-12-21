<header class="customer-order-header">
    <a class="customer-order-brand" href="{{ route('home', ['brand' => 'kingkadkahwin']) }}">
        <img src="{{ asset($previewBrandLogo ?? 'images/landing/kingkadkahwin-logo.png') }}" alt="" width="62" height="62" decoding="async">
        <span><strong>{{ $previewBrandName ?? 'KingKadKahwin' }}</strong><small>Beautiful cards, meaningful memories</small></span>
    </a>
    <nav aria-label="Customer navigation">
        <a href="{{ route('public.orders.progress', ['order_id' => $order->displayCustomerReference() ?: $order->order_id]) }}">Track Progress</a>
        @if ($isAdminPreview ?? false)
            <button type="button" disabled>← Back to home</button>
        @else
            <a href="{{ route('home', ['brand' => 'kingkadkahwin']) }}">← Back to home</a>
        @endif
    </nav>
</header>
