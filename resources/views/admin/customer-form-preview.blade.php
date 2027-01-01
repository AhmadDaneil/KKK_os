@extends('admin.layouts.app')

@section('title', 'Customer Form Preview')
@section('heading', 'Customer Form Preview')

@section('content')
    @php
        $previewOptions = ['brand' => $brand, 'package' => $package, 'packages' => $packages, 'side' => $side];
        $documentRoute = $preview === 'summary' ? 'admin.customer-form-preview.summary' : 'admin.customer-form-preview.document';
    @endphp

    <section class="admin-welcome">
        <div>
            <p class="admin-eyebrow">Admin tools</p>
            <h2>Customer Form Preview</h2>
            <p>Inspect the customer form and order summary with sample data. No order is created, no payment is taken and changes are not saved.</p>
        </div>
    </section>

    <nav aria-label="Customer preview pages" style="display:flex;flex-wrap:wrap;gap:.75rem;margin:1rem 0">
        <a class="admin-button {{ $preview === 'form' ? 'admin-button-gold' : '' }}"
           @if ($preview === 'form') aria-current="page" @endif
           href="{{ route('admin.customer-form-preview', $previewOptions + ['view' => 'form', 'payment' => $payment]) }}">Order Form</a>
        <a class="admin-button {{ $preview === 'summary' ? 'admin-button-gold' : '' }}"
           @if ($preview === 'summary') aria-current="page" @endif
           href="{{ route('admin.customer-form-preview', $previewOptions + ['view' => 'summary', 'payment' => $payment]) }}">Order Summary</a>
    </nav>

    <form method="GET" action="{{ route('admin.customer-form-preview') }}" rel="noopener noreferrer" class="admin-filter-form" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end;margin:1rem 0">
        <input type="hidden" name="view" value="{{ $preview }}">
        <div>
            <label for="preview-brand">Brand</label>
            <select id="preview-brand" name="brand">
                <option value="kingkadkahwin" @selected($brand === 'kingkadkahwin')>KingKadKahwin</option>
                <option value="royalicious" @selected($brand === 'royalicious')>Royalicious</option>
                <option value="destinasi-raja-sehari" @selected($brand === 'destinasi-raja-sehari')>Destinasi Raja Sehari</option>
                <option value="cetaking" @selected($brand === 'cetaking')>Cetaking</option>
            </select>
        </div>
        <div>
            <label for="preview-package">Card package</label>
            <select id="preview-package" name="package">
                <option value="JELATA" @selected($package === 'JELATA')>Jelata</option>
                <option value="PUTERI_MANIS" @selected($package === 'PUTERI_MANIS')>Puteri Manis</option>
            </select>
        </div>
        <div>
            <label for="preview-packages">Number of packages</label>
            <select id="preview-packages" name="packages">
                <option value="1" @selected($packages === 1)>One package</option>
                <option value="2" @selected($packages === 2)>Two packages</option>
            </select>
        </div>
        <div>
            <label for="preview-side">First event side</label>
            <select id="preview-side" name="side">
                <option value="LELAKI" @selected($side === 'LELAKI')>Groom's side</option>
                <option value="PEREMPUAN" @selected($side === 'PEREMPUAN')>Bride's side</option>
            </select>
        </div>
        @if ($preview === 'summary')
            <div>
                <label for="preview-payment">Deposit status</label>
                <select id="preview-payment" name="payment">
                    <option value="paid" @selected($payment === 'paid')>Paid</option>
                    <option value="pending" @selected($payment === 'pending')>Pending</option>
                </select>
            </div>
        @endif
        <button class="admin-button admin-button-gold" type="submit">Update preview</button>
        <button class="admin-button" type="submit" formaction="{{ route($documentRoute) }}" formtarget="_blank">Full View (new tab)</button>
    </form>

    <iframe
        title="{{ $preview === 'summary' ? 'Order summary preview' : 'Customer order form preview' }}"
        src="{{ route($documentRoute, $previewOptions + ['payment' => $payment]) }}"
        sandbox="allow-scripts allow-same-origin"
        style="display:block;width:100%;height:75vh;min-height:480px;border:1px solid #d6c6a0;border-radius:12px;background:#fff"
    ></iframe>
@endsection
