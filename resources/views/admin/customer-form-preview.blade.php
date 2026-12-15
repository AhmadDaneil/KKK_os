@extends('admin.layouts.app')

@section('title', 'Customer Form Preview')
@section('heading', 'Customer Form Preview')

@section('content')
    <section class="admin-welcome">
        <div>
            <p class="admin-eyebrow">Admin tools</p>
            <h2>Customer Form Preview</h2>
            <p>Inspect the customer order form with sample data. No order is created, no payment is taken and changes are not saved.</p>
        </div>
    </section>

    <form method="GET" action="{{ route('admin.customer-form-preview') }}" class="admin-filter-form" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end;margin:1rem 0">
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
        <button class="admin-button admin-button-gold" type="submit">Update preview</button>
    </form>

    <iframe
        title="Customer order form preview"
        src="{{ route('admin.customer-form-preview.document', ['packages' => $packages, 'side' => $side, 'package' => $package]) }}"
        sandbox="allow-scripts allow-same-origin"
        style="display:block;width:100%;height:75vh;min-height:480px;border:1px solid #d6c6a0;border-radius:12px;background:#fff"
    ></iframe>
@endsection
