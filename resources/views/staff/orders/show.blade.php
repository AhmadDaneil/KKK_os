@php
    $isAdminPortal = request()->routeIs('admin.orders.*');
    $logoutRoute = $isAdminPortal ? 'admin.logout' : 'staff.logout';
    $ordersIndexRoute = $isAdminPortal ? 'admin.orders.index' : 'staff.orders.index';
    $operationRoutePrefix = $isAdminPortal ? 'admin.' : 'staff.';
    $hasFullQueueView = auth()->user()->canMonitorAllDepartments() || auth()->user()->isProductionLeader();
    $displayCustomerReference = $order->displayCustomerReference();
    $displayOrderIdentifier = $displayCustomerReference ?: $order->order_id;
    $displayOrderIdentifierLabel = $displayCustomerReference ? 'Customer Reference' : 'Order ID';
    $ordersReturnQuery = array_filter(request()->only(['workstream', 'search', 'status', 'attention', 'sort', 'page', 'couple_type']), 'is_scalar');
    $customerWhatsappNumber = preg_replace('/\D+/', '', (string) $order->customer_phone);
    if (str_starts_with($customerWhatsappNumber, '0')) {
        $customerWhatsappNumber = '6'.$customerWhatsappNumber;
    }
    $customerFeedbackMessage = "Hello {$order->customer_name}, thank you for choosing KingKadKahwin. We would appreciate your feedback and are happy to help with any questions about order {$displayOrderIdentifier}.";
    $hasDesignJobs = $order->relationLoaded('designJobs');
    $assignedDesignJobs = $hasDesignJobs
        ? $order->designJobs->where('assigned_user_id', auth()->id())
        : collect();
    $canStartBothPackageDesigns = (int) $order->package_count === 2
        && $assignedDesignJobs->count() === 2
        && $assignedDesignJobs->pluck('side')->unique()->count() === 2
        && $assignedDesignJobs->every(fn ($job) => in_array($job->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS'], true));
    $batchDesignJobsInProgress = $hasDesignJobs
        ? $order->designJobs->filter(fn ($job) =>
            auth()->user()->hasStaffRole(\App\Models\User::ROLE_DESIGNER)
            && $job->assigned_user_id === auth()->id()
            && $job->status === 'DESIGN_IN_PROGRESS'
        )
        : collect();
    $hasTwoBatchDesignJobs = $batchDesignJobsInProgress->count() === 2;
    $canUsePhotoshop = auth()->user()->hasStaffRole(\App\Models\User::ROLE_DESIGNER)
        && $hasDesignJobs
        && $order->designJobs->contains('assigned_user_id', auth()->id());
    $canUploadProgressUpdate = match (auth()->user()->role) {
        \App\Models\User::ROLE_DESIGNER, \App\Models\User::ROLE_DIGITAL_DESIGNER => $hasDesignJobs
            && $order->designJobs->contains('assigned_user_id', auth()->id()),
        \App\Models\User::ROLE_PRODUCTION => $order->relationLoaded('printJobs')
            && $order->printJobs->contains('assigned_user_id', auth()->id()),
        \App\Models\User::ROLE_OM => ($order->relationLoaded('packingJob') && $order->packingJob)
            || ($order->relationLoaded('fulfilmentJob') && $order->fulfilmentJob),
        default => false,
    };
    $progressRoleLabels = [
        \App\Models\User::ROLE_DESIGNER => 'Designer',
        \App\Models\User::ROLE_DIGITAL_DESIGNER => 'Digital Designer',
        \App\Models\User::ROLE_PRODUCTION => 'Production',
        \App\Models\User::ROLE_OM => 'OM',
    ];
    $statusLabels = [
        'DETAILS_INCOMPLETE' => 'Details incomplete', 'READY_FOR_DESIGN' => 'Ready for design',
        'DESIGN_IN_PROGRESS' => 'Design in progress', 'DESIGN_READY' => 'Internal Design Review',
        'CORRECTION_REQUESTED' => 'Correction required', 'DESIGN_APPROVED' => 'Design Complete',
        'BALANCE_PENDING' => 'Awaiting balance payment', 'READY_FOR_PRINT' => 'Ready for production',
        'PRINTING' => 'Production in progress', 'PRINTED' => 'Production complete',
        'READY_FOR_PACKING' => 'Ready for packing', 'PACKING' => 'Packing in progress',
        'PACKED' => 'Packing complete', 'READY_FOR_PICKUP' => 'Ready for pickup',
        'SHIPPED' => 'Shipped', 'COMPLETED' => 'Order complete',
        'CANCELLED' => 'CANCELLED', 'ARCHIVED' => 'Order archived',
    ];
    $statusTone = static fn (string $status): string => match ($status) {
        'DETAILS_INCOMPLETE', 'CORRECTION_REQUESTED' => 'attention',
        'DESIGN_READY', 'BALANCE_PENDING', 'READY_FOR_PICKUP', 'SHIPPED' => 'waiting',
        'COMPLETED', 'ARCHIVED' => 'complete', 'CANCELLED' => 'cancelled', default => 'active',
    };
    $nextActions = [
        'DETAILS_INCOMPLETE' => 'Collect missing customer details',
        'READY_FOR_DESIGN' => 'Claim or start design work', 'DESIGN_IN_PROGRESS' => 'Continue design work',
        'DESIGN_READY' => 'Complete internal review of the design', 'CORRECTION_REQUESTED' => 'Complete design corrections',
        'DESIGN_APPROVED' => 'Await balance payment', 'BALANCE_PENDING' => 'Await balance payment',
        'READY_FOR_PRINT' => 'Start production', 'PRINTING' => 'Update or complete production',
        'PRINTED' => 'Start packing', 'READY_FOR_PACKING' => 'Start packing',
        'PACKING' => 'Upload proof and complete packing', 'PACKED' => 'Arrange handover or pickup',
        'READY_FOR_PICKUP' => 'Notify customer about pickup', 'SHIPPED' => 'Track delivery',
        'COMPLETED' => 'No further action required',
        'CANCELLED' => 'No operational action; record retained for audit',
        'ARCHIVED' => 'No further action; record retained in archive',
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $displayOrderIdentifier }} - KKK OS Staff</title>

    <link rel="stylesheet" href="{{ asset('css/staff.css') }}?v={{ filemtime(public_path('css/staff.css')) }}">
    @if ($isAdminPortal)
        <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/dashboard-compact.css') }}?v={{ filemtime(public_path('css/dashboard-compact.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/operations-theme.css') }}?v={{ filemtime(public_path('css/operations-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/printing-day-progress.css') }}?v={{ filemtime(public_path('css/printing-day-progress.css')) }}">
    @include('staff.partials.theme-init')
</head>
<body @class(['admin-operations-mode' => auth()->user()->isAdmin()])>
    @if ($isAdminPortal)
        <div class="admin-shell admin-operations-shell" data-admin-shell>
            @include('admin.partials.sidebar')
            @include('admin.partials.nav-backdrop')
            <div class="admin-workspace">
                @include('admin.partials.topbar', [
                    'adminHeading' => $displayOrderIdentifier,
                    'adminKicker' => __('ui.admin_operations').' · '.__('ui.order_detail'),
                    'adminLogoutRoute' => 'admin.logout',
                ])
                <main class="staff-main admin-main admin-operations-main">
    @else
    <div class="staff-app-shell" data-staff-shell>
        @include('staff.partials.sidebar')
        <div class="staff-workspace">
            @include('staff.partials.topbar', [
                    'staffKicker' => (auth()->user()->isAdmin() ? __('ui.admin_operations') : __('ui.staff_operations')).' · '.__('ui.order_detail'),
                    'staffHeading' => $displayOrderIdentifier,
                    'staffLogoutRoute' => $logoutRoute,
                ])

        <main class="staff-main">
    @endif
            @if (session('status'))
    <div class="staff-alert staff-alert-success">
        {{ session('status') }}
    </div>
@endif

@if ($errors->any())
    <div class="staff-alert staff-alert-error">
        <strong>The action could not be completed.</strong>

        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
            <div class="staff-page-header">
                <div>
                    <a href="{{ route($ordersIndexRoute, $ordersReturnQuery) }}" class="staff-button staff-button-small staff-back-link">
                        &larr; Back
                    </a>

                    <div class="staff-detail-heading">
                        <h1 aria-label="{{ $displayOrderIdentifierLabel }}: {{ $displayOrderIdentifier }}">{{ $displayOrderIdentifier }}</h1>

                        <span class="staff-status staff-status--{{ $statusTone($order->status) }}">
                            {{ $statusLabels[$order->status] ?? ($statusLabels[$order->status] ?? str_replace('_', ' ', $order->status)) }}
                        </span>
                        @if ($order->has_priority_processing)
                            <span class="staff-status staff-status--waiting">Priority processing</span>
                        @endif
                    </div>

                    <p>
                        {{ $order->customer_name ?: 'Customer name unavailable' }}
                    </p>
                </div>

                <div class="staff-page-header-actions">
                    <div class="staff-page-count">
                        {{ $order->package_count }}
                        {{ $order->package_count === 1 ? 'package' : 'packages' }}
                    </div>
                    @if ($order->invoice?->issued_at && $order->booking_payment_status === 'PAID' && (auth()->user()->isAdmin() || auth()->user()->isCustomerService() || auth()->user()->hasStaffRole(\App\Models\User::ROLE_PRODUCTION) || (auth()->user()->hasStaffRole(\App\Models\User::ROLE_DESIGNER) && $assignedDesignJobs->isNotEmpty())))
                        <a class="staff-button" href="{{ route(request()->routeIs('admin.orders.*') ? 'admin.invoices.print' : 'staff.invoices.print', $order->invoice) }}" target="_blank" rel="noopener">View Invoice</a>
                        <a class="staff-button staff-button-primary" href="{{ route(request()->routeIs('admin.orders.*') ? 'admin.invoices.download' : 'staff.invoices.download', $order->invoice) }}">
                            Download Invoice
                        </a>
                    @endif
                    @if ($order->status === 'DETAILS_INCOMPLETE' && auth()->user()->isOperationManagement())
                        <form
                            method="POST"
                            action="{{ route($operationRoutePrefix.'orders.destroy', $order) }}"
                            class="js-staff-confirmation-form"
                            data-confirm-title="Padam tempahan {{ $displayOrderIdentifier }}?"
                            data-confirm-message="Semua maklumat tempahan ini akan dipadam secara kekal. Tindakan ini tidak boleh dibuat asal."
                            data-confirm-button="Ya, padam tempahan"
                            data-confirm-tone="danger"
                        >
                            @csrf
                            @method('DELETE')
                            <button class="staff-button staff-button-danger" type="submit">Delete order</button>
                        </form>
                    @endif
                </div>
            </div>

            <section class="staff-order-brief" aria-label="Order actions summary">
                <div><span>Current status</span><strong>{{ $statusLabels[$order->status] ?? ($statusLabels[$order->status] ?? str_replace('_', ' ', $order->status)) }}</strong></div>
                <div><span>Next action</span><strong>{{ $nextActions[$order->status] ?? 'Open each section for review' }}</strong></div>
            </section>

            @if ($hasFullQueueView)
                <nav class="staff-order-sections" aria-label="Order sections">
                    <a href="#customer-data">Customer</a><a href="#design-work">Design</a><a href="#payment">Payments</a><a href="#production">Production</a><a href="#packing">Packing</a><a href="#fulfilment">Order Fulfilment</a>
                </nav>
            @endif

            @if ($hasFullQueueView)
            <section class="staff-section staff-timeline-section">
                <div class="staff-lifecycle-heading">
                    <div><p class="staff-kicker">Order journey</p><h2>Order progress</h2></div>
                    <span>The current stage is highlighted</span>
                </div>

                <ol class="staff-lifecycle-list" aria-label="Order stages">
                    @foreach ($orderProgress['stages'] as $stage)
                        <li class="is-{{ $stage['state'] }}" @if ($stage['state'] === 'current') aria-current="step" @endif>
                            <span class="staff-lifecycle-marker" aria-hidden="true">{{ $stage['state'] === 'complete' ? '✓' : $stage['number'] }}</span>
                            <strong>{{ $stage['label'] }}</strong>
                            <small>{{ $stage['description'] }}</small>
                        </li>
                    @endforeach
                </ol>
                @if (! empty($orderProgress['active_day_counter']))
                    @include('orders.partials.printing-day-progress', ['printingProgress' => $orderProgress['active_day_counter']])
                @endif

                @if ($timelineEvents->isNotEmpty())
                    <details class="staff-activity-history">
                        <summary>View detailed activity log ({{ $timelineEvents->count() }})</summary>
                        <ol class="staff-timeline">
                            @foreach ($timelineEvents as $event)
                                <li class="staff-timeline-item">
                                    <span class="staff-timeline-marker" aria-hidden="true"></span>
                                    <div class="staff-timeline-content">
                                        <div class="staff-timeline-heading">
                                            <strong>{{ $event['event_type'] === 'ADDON_ADDED' ? 'Order add-ons added' : str_replace('_', ' ', $event['to_status'] ?: $event['event_type']) }}</strong>
                                            <time datetime="{{ $event['occurred_at']?->toIso8601String() }}">{{ $event['occurred_at']?->timezone(config('app.display_timezone'))->format('d/m/Y, H:i') ?? '-' }}</time>
                                        </div>
                                        <p>{{ $event['actor']?->name ?? 'System' }} @if ($event['from_status'] && $event['from_status'] !== $event['to_status'])<span>· {{ str_replace('_', ' ', $event['from_status']) }} → {{ str_replace('_', ' ', $event['to_status']) }}</span>@endif</p>
                                        @if ($event['reason'])<small>{{ $event['reason'] }}</small>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </section>

            @endif

            @php
                $topPackingStart = $order->relationLoaded('packingJob')
                    ? $order->packingJob?->events->whereIn('event_type', ['PACKING_STARTED', 'PACKING_CHECKLIST_CONFIRMED'])->sortByDesc('id')->first()
                    : null;
                $topConfirmedPackingChecklist = $topPackingStart?->metadata['package_checklist'] ?? [];
                $packingCompletionDraft = $order->relationLoaded('packingJob')
                    ? ($order->packingJob?->completion_draft ?? [])
                    : [];
                $savedPackingChecklistKeys = array_fill_keys(
                    array_intersect($order->packingJob?->checklist_draft ?? [], array_column($packingChecklist, 'key')),
                    true,
                );
                $canCompletePacking = auth()->user()->role === \App\Models\User::ROLE_OM
                    && $order->packingJob?->assigned_user_id === auth()->id()
                    && $order->packingJob?->status === 'PACKING'
                    && ($topConfirmedPackingChecklist !== [] || $order->packingJob->items->every(fn ($item) => $item->verified_present));
            @endphp
            @if ($hasFullQueueView && $order->relationLoaded('packingJob') && $order->packingJob)
                <section id="packing" class="staff-section">
                    <h2 class="staff-section-title">Packing</h2>

                    <article class="staff-card">
                        <div class="staff-card-heading">
                            <h3>Packing Work</h3>

                            <span class="staff-status">
                                {{ str_replace('_', ' ', $order->packingJob->status) }}
                            </span>
                        </div>

                        <dl class="staff-detail-list">
                            <div>
                                <dt>Assigned</dt>
                                <dd>{{ $order->packingJob->assignedUser?->name ?? $order->packingAssignedUser?->name ?? 'Not assigned yet' }}</dd>
                            </div>

                            <div>
                                <dt>Started</dt>
                                <dd>{{ $order->packingJob->started_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                            </div>

                            <div>
                                <dt>Packed</dt>
                                <dd>{{ $order->packingJob->packed_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                            </div>
                        </dl>
                        @if (auth()->user()->role === \App\Models\User::ROLE_OM && ($order->packingJob->assigned_user_id === null || ! $order->packingJob->assignedUser?->is_active) && ($order->packing_assigned_user_id === null || $order->packing_assigned_user_id === auth()->id() || ! $order->packingAssignedUser?->is_active) && in_array($order->packingJob->status, ['READY_FOR_PACKING', 'PACKING'], true))
                            <form method="POST" action="{{ route('staff.packing-jobs.claim', $order->packingJob) }}" class="staff-form">
                                @csrf
                                <button type="submit" class="staff-button staff-button-primary">Claim Packing Task</button>
                            </form>
                        @endif
                        @php
                            $packingStart = $order->packingJob->events->whereIn('event_type', ['PACKING_STARTED', 'PACKING_CHECKLIST_CONFIRMED'])->sortByDesc('id')->first();
                            $confirmedPackingChecklist = $packingStart?->metadata['package_checklist'] ?? [];
                        @endphp
                        @if ($confirmedPackingChecklist !== [])
                            <div class="staff-proof-status">
                                <strong>Package checklist confirmed before packing</strong>
                                <p>{{ $packingStart->actor?->name ?? 'Staff' }} · {{ $packingStart->occurred_at?->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</p>
                                <ul>
                                    @foreach ($confirmedPackingChecklist as $check)
                                        <li>✓ {{ $check['description'] }}{{ $check['side'] ? ' — '.($check['side'] === 'LELAKI' ? "Groom's side" : "Bride's side") : '' }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($order->packingJob->proofs->isNotEmpty())
                            <div class="staff-proof-status">
                                <strong>Packing photos:</strong>

                                @if (auth()->user()->isOperationManagement())
                                    @foreach ($order->packingJob->proofs as $packingProof)
                                        <a href="{{ route($operationRoutePrefix.'packing-jobs.proof-files.show', ['packingJob' => $order->packingJob, 'packingJobProof' => $packingProof]) }}" class="staff-button staff-button-small" target="_blank" rel="noopener">View {{ $packingProof->original_name }}</a>
                                    @endforeach
                                @endif
                            </div>
                        @elseif ($order->packingJob->proof_storage_path)
                            <div class="staff-proof-status">
                                <strong>Packing proof:</strong> {{ $order->packingJob->proof_original_name ?? 'Uploaded' }}

                                @if (auth()->user()->isOperationManagement())
                                    <a href="{{ route($operationRoutePrefix.'packing-jobs.proof.show', $order->packingJob) }}" class="staff-button staff-button-small" target="_blank" rel="noopener">View</a>
                                @endif
                            </div>
                        @endif

                    </article>
                </section>
            @elseif (auth()->user()->hasStaffRole(\App\Models\User::ROLE_OM) && $order->packing_assigned_user_id === auth()->id())
                <section id="packing" class="staff-section">
                    <h2 class="staff-section-title">Packing</h2>
                    <div class="staff-empty">
                        Packing work will be created automatically after all printing is complete.
                    </div>
                </section>
            @endif

            @if (auth()->user()->role === \App\Models\User::ROLE_OM
                && $order->packingJob
                && $order->packingJob->assigned_user_id === auth()->id()
                && ($order->packingJob->status === 'READY_FOR_PACKING'
                    || ($order->packingJob->status === 'PACKING' && $topConfirmedPackingChecklist === [])))
                <section class="staff-card staff-om-packing-checklist" aria-labelledby="om-packing-checklist-heading">
                    <div class="staff-card-heading">
                        <h2 id="om-packing-checklist-heading">Package checklist before packing</h2>
                        <span class="staff-status">{{ count($packingChecklist) }} items to check</span>
                    </div>
                    <form method="POST" action="{{ route($operationRoutePrefix.'packing-jobs.start', $order->packingJob) }}" class="staff-packing-complete-form js-staff-confirmation-form" data-checklist-autosave-url="{{ route($operationRoutePrefix.'packing-jobs.checklist-draft.store', $order->packingJob) }}" data-confirm-title="Start packing?" data-confirm-message="Confirm that every package item has been checked. Your checklist and packing start time will be recorded." data-confirm-button="Yes, start packing">
                        @csrf
                        <fieldset class="staff-packing-checklist">
                            <legend>{{ $order->package_type === 'PUTERI_MANIS' ? 'Puteri Manis' : ($order->package_type === 'JELATA' ? 'Jelata' : 'Order items') }}</legend>
                            <p>Check the quantity, correct design and condition of every physical item before starting packing.</p>
                            @forelse ($packingChecklist as $check)
                                <label class="staff-progress-visibility">
                                    <input type="checkbox" name="packing_checks[{{ $check['key'] }}]" data-checklist-key="{{ $check['key'] }}" value="1" required @checked(old('packing_checks.'.$check['key'], isset($savedPackingChecklistKeys[$check['key']])))>
                                    <span>{{ $check['description'] }}{{ $check['side'] ? ' — '.($check['side'] === 'LELAKI' ? "Groom's side" : "Bride's side") : '' }}</span>
                                </label>
                            @empty
                                <p>No package items are configured. Complete the package quantities before starting packing.</p>
                            @endforelse
                        </fieldset>
                        <p class="staff-field-help" data-checklist-save-status role="status" aria-live="polite">Your selections save automatically.</p>
                        <button type="submit" class="staff-button staff-button-primary" @disabled(empty($packingChecklist))>{{ $order->packingJob->status === 'PACKING' ? 'Confirm Checklist' : 'Start Packing' }}</button>
                    </form>
                </section>
            @endif

            @if ($hasFullQueueView)
            @if ($order->relationLoaded('progressUpdates') || $canUploadProgressUpdate || $canCompletePacking)
                <section class="staff-section staff-progress-updates" id="progress-updates">
                    <div class="staff-lifecycle-heading">
                        <div><p class="staff-kicker">Per-order record</p><h2>Progress updates</h2></div>
                        <span>Operational proof files remain private; only updates marked customer-visible are shown to customers.</span>
                    </div>

                    @if ($order->relationLoaded('progressUpdates') && $order->progressUpdates->isNotEmpty())
                        <ol class="staff-progress-update-list">
                            @foreach ($order->progressUpdates as $update)
                                <li>
                                    <div class="staff-progress-update-heading">
                                        <strong>{{ $update->uploader?->name ?? 'Staff account deleted' }}</strong>
                                        <span>{{ $progressRoleLabels[$update->uploader_role] ?? $update->uploader_role }}</span>
                                        <time datetime="{{ $update->created_at->toIso8601String() }}">{{ $update->created_at->timezone(config('app.display_timezone'))->format('d/m/Y, H:i') }}</time>
                                    </div>
                                    <p>{{ $update->message ?: 'Progress attachment uploaded.' }}</p>
                                    <div class="staff-progress-update-meta">
                                        <span>Status: {{ ($statusLabels[$update->order_status] ?? str_replace('_', ' ', $update->order_status)) }}</span>
                                        <span class="is-{{ strtolower($update->visibility) }}">{{ $update->visibility === \App\Models\OrderProgressUpdate::VISIBILITY_CUSTOMER ? 'Customer-visible' : 'Internal / private' }}</span>
                                        @if ($update->hasAttachment())
                                            <a href="{{ route($operationRoutePrefix.'progress-updates.attachment', $update) }}" target="_blank" rel="noopener">View attachment</a>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p class="staff-muted-text">No order-specific progress updates yet.</p>
                    @endif

                    @if (($canUploadProgressUpdate && ! $order->isAssignmentLocked()) || $canCompletePacking)
                        @if ($canUploadProgressUpdate && ! $order->isAssignmentLocked())
                            <form id="staff-progress-note-form" method="POST" action="{{ route('staff.orders.progress-updates.store', $order) }}" data-flush-packing-draft hidden>@csrf</form>
                        @endif
                        <div
                            class="staff-progress-update-form"
                            @if (auth()->user()->isOperationManagement()
                                && $order->packingJob
                                && in_array($order->packingJob->status, ['READY_FOR_PACKING', 'PACKING', 'PACKED'], true)
                                && ! $order->isAssignmentLocked())
                                data-packing-draft-autosave
                                data-autosave-url="{{ route($operationRoutePrefix.'packing-jobs.completion-draft.update', $order->packingJob) }}"
                                data-proof-upload-url="{{ route($operationRoutePrefix.'packing-jobs.completion-draft.proofs.store', $order->packingJob) }}"
                                data-draft-csrf-token="{{ csrf_token() }}"
                            @endif
                        >
                            @if ($canUploadProgressUpdate && ! $order->isAssignmentLocked())
                                <label for="progress-message">Progress note</label>
                                <textarea id="progress-message" name="message" form="staff-progress-note-form" data-packing-draft-field="progress_note" maxlength="2000" rows="4" placeholder="Write an update suitable for internal records." required>{{ old('message', $packingCompletionDraft['progress_note'] ?? '') }}</textarea>
                            @endif
                            @if ($canCompletePacking)
                                <form method="POST" enctype="multipart/form-data" action="{{ route($operationRoutePrefix.'packing-jobs.mark-packed', $order->packingJob) }}" class="staff-packing-complete-form js-staff-confirmation-form" data-confirm-title="Upload proof and mark packing complete?" data-confirm-message="{{ $order->fulfilment?->method === 'COURIER' ? 'Check that the packing photo, courier name and tracking number are correct. Packing will be marked complete after dispatch.' : 'Check that the photo shows all items packed. Packing will be marked complete for self pickup.' }}" data-confirm-button="Yes, mark packing complete">
                                    @csrf
                                    <label for="packing-proof">Photo proof of packed items</label>
                                    <div class="staff-multi-file-picker" data-file-kind="packing proof photos" data-packing-draft-proof-picker>
                                        <input id="packing-proof" type="file" name="packing_proofs[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>
                                        <button type="button" class="staff-file-add" aria-controls="packing-proof">+ Add Photos</button>
                                        <ul class="staff-selected-files" aria-live="polite"></ul>
                                    </div>
                                    <p class="staff-field-help">Saved packing photos</p>
                                    <ul class="staff-selected-files" data-packing-draft-proof-list aria-live="polite">
                                        @foreach (($packingCompletionDraft['proofs'] ?? []) as $draftProof)
                                            <li data-packing-draft-proof>
                                                <span>
                                                    <strong>{{ $draftProof['original_name'] }}</strong>
                                                    <small>Saved on server</small>
                                                </span>
                                                <a class="staff-file-add" href="{{ route($operationRoutePrefix.'packing-jobs.completion-draft.proofs.show', ['packingJob' => $order->packingJob, 'proofKey' => $draftProof['id']]) }}" target="_blank" rel="noopener">View</a>
                                                <button type="button" class="staff-file-delete" data-packing-draft-proof-delete="{{ route($operationRoutePrefix.'packing-jobs.completion-draft.proofs.destroy', ['packingJob' => $order->packingJob, 'proofKey' => $draftProof['id']]) }}">Remove</button>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <button type="button" class="staff-file-add" data-retry-packing-proof-upload hidden>Retry saving selected photos</button>
                                    <p class="staff-field-help">Upload up to 10 photos, maximum 10 MB each.</p>
                                    @if ($order->fulfilment?->method === 'COURIER')
                                        <label for="courier-provider">Courier Name</label><input id="courier-provider" name="courier_provider" data-packing-draft-field="courier_provider" value="{{ old('courier_provider', $packingCompletionDraft['courier_provider'] ?? '') }}" placeholder="Example: Pos Laju" required>
                                        <label for="tracking-number">Tracking Number</label><input id="tracking-number" name="tracking_number" data-packing-draft-field="tracking_number" value="{{ old('tracking_number', $packingCompletionDraft['tracking_number'] ?? '') }}" required>
                                    @endif
                                    <button type="submit" class="staff-button staff-button-primary" data-packing-draft-completion-submit>Upload Proof & Complete Packing</button>
                                </form>
                            @endif
                            @if ($canUploadProgressUpdate && ! $order->isAssignmentLocked())
                                @error('progress_update')<p class="staff-upload-notice is-error">{{ $message }}</p>@enderror
                                <button type="submit" form="staff-progress-note-form" class="staff-button staff-button-primary">Save Update</button>
                            @endif
                            @if (auth()->user()->isOperationManagement()
                                && $order->packingJob
                                && in_array($order->packingJob->status, ['READY_FOR_PACKING', 'PACKING', 'PACKED'], true)
                                && ! $order->isAssignmentLocked())
                                <p class="staff-muted-text" data-packing-draft-status role="status" aria-live="polite">Changes save automatically.</p>
                            @endif
                        </div>
                    @endif
                </section>
            @endif
            @endif

            <section class="staff-card staff-post-order-addons" aria-labelledby="post-order-addons-heading">
                <div class="staff-card-heading">
                    <h2 id="post-order-addons-heading">Post-order Add-ons</h2>
                    <span class="staff-status">{{ $order->items->where('item_type', 'ADDON')->count() }} added</span>
                </div>

                @if ($order->pricingSnapshot)
                    <div class="staff-order-brief staff-order-addon-totals" aria-label="Updated order totals">
                        <div><span>Total amount</span><strong>RM {{ number_format((float) $order->pricingSnapshot->total_amount, 2) }}</strong></div>
                        <div><span>Paid</span><strong>RM {{ number_format((float) $order->pricingSnapshot->paid_amount, 2) }}</strong></div>
                        <div><span>Balance due</span><strong>RM {{ number_format((float) $order->pricingSnapshot->outstanding_amount, 2) }}</strong></div>
                    </div>
                @endif

                @if ($order->items->where('item_type', 'ADDON')->isNotEmpty())
                    <div class="staff-detail-group">
                        <h3>Previously added</h3>
                        <div class="staff-contact-list">
                            @foreach ($order->items->where('item_type', 'ADDON') as $addOnItem)
                                <div class="staff-contact-row">
                                    <span class="staff-post-order-addon-saved">
                                        {{ $addOnItem->description }} · {{ $addOnItem->quantity }} × RM {{ number_format((float) $addOnItem->unit_price, 2) }}
                                        @if (filled(data_get($addOnItem->metadata, 'customer_request_notes')))
                                            <small class="staff-post-order-addon-saved-note">Customer request: {{ data_get($addOnItem->metadata, 'customer_request_notes') }}</small>
                                        @endif
                                    </span>
                                    <strong>RM {{ number_format((float) $addOnItem->line_total, 2) }}</strong>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

            @if (auth()->user()->isCustomerService())
                    @if (! $order->pricingSnapshot)
                        <div class="staff-empty">Add-ons are unavailable because this order has no pricing snapshot.</div>
                    @elseif ($order->status === 'DETAILS_INCOMPLETE' || $order->isAssignmentLocked() || in_array($order->status, ['PACKING', 'PACKED', 'READY_FOR_FULFILMENT', 'READY_FOR_PICKUP', 'SHIPPED'], true) || ($order->packingJob && $order->packingJob->status !== 'READY_FOR_PACKING'))
                        <div class="staff-empty">Add-ons can only be added to an active order before packing starts.</div>
                    @else
                        @if ($availableAddOns->isEmpty())
                            <p class="staff-muted-text staff-post-order-addon-catalog-empty">No active catalog add-ons are available. You can still enter the customer's requested add-on manually.</p>
                        @else
                            <div class="staff-detail-group">
                                <h3>Select an add-on</h3>
                                <form method="POST" action="{{ route('staff.orders.post-order-add-ons.store', $order) }}" class="staff-post-order-addon-form">
                                    @csrf
                                    <input type="hidden" name="add_on_mode" value="catalog">
                                    <div class="staff-post-order-addon-fields staff-post-order-addon-catalog-fields">
                                        <label class="staff-post-order-addon-field" for="post-order-addon-catalog-item">
                                            Add-on
                                            <select id="post-order-addon-catalog-item" name="catalog_item_id" data-catalog-addon-select required>
                                                <option value="">Select an add-on</option>
                                                @foreach ($availableAddOns as $catalogItem)
                                                    <option
                                                        value="{{ $catalogItem->id }}"
                                                        data-unit-price-cents="{{ (int) round((float) $catalogItem->unit_price * 100) }}"
                                                        data-minimum-quantity="{{ max(1, (int) data_get($catalogItem->metadata, 'minimum_quantity', 1)) }}"
                                                        @selected((string) old('catalog_item_id') === (string) $catalogItem->id)
                                                    >
                                                        {{ data_get($catalogItem->metadata, 'option_label', $catalogItem->name.' — RM '.number_format((float) $catalogItem->unit_price, 2)) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('catalog_item_id')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                                        </label>
                                        <label class="staff-post-order-addon-field" for="post-order-addon-catalog-quantity">
                                            Quantity
                                            <input id="post-order-addon-catalog-quantity" type="number" name="catalog_quantity" value="{{ old('catalog_quantity', 1) }}" min="1" max="100000" step="1" data-catalog-addon-quantity required>
                                            @error('catalog_quantity')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                                        </label>
                                        <button class="staff-button staff-button-primary staff-post-order-addon-submit" type="submit">+ Tambah Add-on</button>
                                    </div>
                                    <div class="staff-post-order-addon-catalog-prices" aria-live="polite">
                                        <p>Unit price <strong data-catalog-addon-unit-price>RM 0.00</strong></p>
                                        <p class="staff-post-order-addon-subtotal">Subtotal <output data-catalog-addon-subtotal>RM 0.00</output></p>
                                    </div>
                                    <div class="staff-post-order-addon-notes-field">
                                        <label for="post-order-addon-catalog-notes">Customer request notes (optional)</label>
                                        <textarea id="post-order-addon-catalog-notes" class="staff-post-order-addon-notes" name="request_notes" maxlength="500">{{ old('request_notes') }}</textarea>
                                    </div>
                                </form>
                            </div>
                        @endif

                        <details class="staff-post-order-addon-manual-details">
                            <summary>Add a customer request not listed above</summary>
                            <div class="staff-detail-group staff-post-order-addon-manual-group">
                                <h3>Custom / Manual Add-on</h3>
                                <p class="staff-muted-text">Use this for a special add-on requested by the customer.</p>
                                <form method="POST" action="{{ route('staff.orders.post-order-add-ons.store', $order) }}" class="staff-post-order-addon-form" data-staff-post-order-addon-form>
                                    @csrf
                                    <input type="hidden" name="add_on_mode" value="manual">
                                    <div class="staff-post-order-addon-fields staff-post-order-addon-manual-fields">
                                        <label class="staff-post-order-addon-field" for="post-order-addon-name">
                                            Item name or details
                                            <input id="post-order-addon-name" type="text" name="manual_add_on[name]" value="{{ old('manual_add_on.name') }}" maxlength="160" required>
                                            @error('manual_add_on.name')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                                        </label>
                                        <label class="staff-post-order-addon-field" for="post-order-addon-quantity">
                                            Quantity
                                            <input id="post-order-addon-quantity" type="number" name="manual_add_on[quantity]" value="{{ old('manual_add_on.quantity', 1) }}" min="1" max="100000" step="1" data-manual-addon-quantity required>
                                            @error('manual_add_on.quantity')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                                        </label>
                                        <label class="staff-post-order-addon-field" for="post-order-addon-unit-price">
                                            Unit price (RM)
                                            <input id="post-order-addon-unit-price" type="number" name="manual_add_on[unit_price]" value="{{ old('manual_add_on.unit_price') }}" min="0.01" max="99999.99" step="0.01" inputmode="decimal" data-manual-addon-unit-price required>
                                            @error('manual_add_on.unit_price')<small class="staff-upload-notice is-error">{{ $message }}</small>@enderror
                                        </label>
                                        <button class="staff-button staff-button-primary staff-post-order-addon-submit" type="submit">+ Tambah Add-on</button>
                                    </div>
                                    <p class="staff-post-order-addon-subtotal">Subtotal <output data-manual-addon-subtotal aria-live="polite">RM 0.00</output></p>
                                    <div class="staff-post-order-addon-notes-field">
                                        <label for="post-order-addon-manual-notes">Customer request notes (optional)</label>
                                        <textarea id="post-order-addon-manual-notes" class="staff-post-order-addon-notes" name="request_notes" maxlength="500">{{ old('request_notes') }}</textarea>
                                    </div>
                                    @error('add_ons')<p class="staff-upload-notice is-error">{{ $message }}</p>@enderror
                                </form>
                            </div>
                        </details>
                        @error('request_notes')<p class="staff-upload-notice is-error">{{ $message }}</p>@enderror
                    @endif
                @endif
            </section>

            @if (auth()->user()->isOperationManagement() && ! $order->isTerminalOperationalStatus())
                <section class="staff-card staff-order-cancellation" aria-labelledby="order-lifecycle-heading">
                    <h2 id="order-lifecycle-heading">Close Order Without Deleting Records</h2>
                    <p>Use this action only after an operational review. Order and audit records will be retained.</p>

                    <div class="staff-payment-actions">
                        <form method="POST" action="{{ route($operationRoutePrefix.'orders.cancel', $order) }}" class="staff-reject-payment-form js-staff-confirmation-form" data-confirm-title="Cancel order {{ $displayOrderIdentifier }}?" data-confirm-message="The order record will be retained with CANCELLED status and cannot be reactivated." data-confirm-button="Yes, cancel order" data-confirm-tone="danger">
                            @csrf
                            <label for="cancel-reason">Cancellation reason</label>
                            <textarea id="cancel-reason" name="reason" maxlength="1000" required>{{ old('reason') }}</textarea>
                            <button class="staff-button staff-button-danger" type="submit">Cancel Order</button>
                        </form>

                    </div>
                </section>
            @endif


            @if (! auth()->user()->isOperationManagement())
                <p class="staff-work-message staff-order-read-only">These order details are read-only.</p>
            @endif

            @if ($hasFullQueueView || auth()->user()->hasStaffRole(\App\Models\User::ROLE_PRODUCTION) || auth()->user()->hasStaffRole(\App\Models\User::ROLE_DIGITAL_DESIGNER))
            @php
                $confirmedPreview = data_get($order->confirmation?->confirmed_snapshot, 'live_preview');
            @endphp
            <div id="customer-data" class="staff-detail-grid staff-department-group">
                <section class="staff-card">
                    <h2>Order Summary</h2>

                    <dl class="staff-detail-list">
                        <div>
                            <dt>Status</dt>
                            <dd>{{ ($statusLabels[$order->status] ?? str_replace('_', ' ', $order->status)) }}</dd>
                        </div>

                        <div>
                            <dt>Package</dt>
                            <dd>{{ $order->package_count }}</dd>
                        </div>

                        <div>
                            <dt>Total Cards</dt>
                            <dd>{{ $order->card_quantity ?? '-' }}</dd>
                        </div>

                        <div>
                            <dt>Order Payment</dt>
                            <dd>{{ $order->booking_payment_status ?? '-' }}</dd>
                        </div>

                        <div>
                            <dt>Customer Reference</dt>
                            <dd>{{ $displayCustomerReference ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt>Order Date</dt>
                            <dd><time datetime="{{ $order->created_at->toIso8601String() }}">{{ $order->created_at->timezone(config('app.display_timezone'))->format('d/m/Y') }}</time></dd>
                        </div>
                    </dl>
                </section>

                <section class="staff-card">
                    <h2>Customer</h2>

                    <dl class="staff-detail-list">
                        <div>
                            <dt>Name</dt>
                            <dd>{{ $order->customer_name ?: '-' }}</dd>
                        </div>

                        <div>
                            <dt>Email</dt>
                            <dd>{{ $order->customer_email ?: '-' }}</dd>
                        </div>

                        <div>
                            <dt>Phone</dt>
                            <dd>{{ $order->customer_phone ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt>Order Time</dt>
                            <dd><time datetime="{{ $order->created_at->toIso8601String() }}">{{ $order->created_at->timezone(config('app.display_timezone'))->format('H:i') }}</time></dd>
                        </div>
                    </dl>

                    @if (auth()->user()->isCustomerService() && $customerWhatsappNumber !== '')
                        <div class="staff-customer-contact-actions">
                            <a class="staff-button staff-button-primary" target="_blank" rel="noopener" href="https://wa.me/{{ $customerWhatsappNumber }}?text={{ rawurlencode($customerFeedbackMessage) }}">Message</a>
                            <form method="POST" action="{{ route('staff.orders.payment-reminder', $order) }}" class="js-staff-confirmation-form" data-confirm-title="Hantar Payment Reminder?" data-confirm-message="Mesej baki bayaran akan dihantar melalui Wabot ke nombor customer ini." data-confirm-button="Hantar Reminder">
                                @csrf
                                <input type="hidden" name="request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <button class="staff-button" type="submit">Payment Reminder</button>
                            </form>
                        </div>
                        @if (config('services.wabot.payment_reminders.test_mode'))
                            <p>Ujian royalicious: reminder boleh dihantar selepas design diluluskan tanpa menunggu 48 jam.</p>
                        @endif
                        @error('payment_reminder')<p role="alert">{{ $message }}</p>@enderror
                        @error('customer_phone')<p role="alert">{{ $message }}</p>@enderror
                    @endif
                </section>
            </div>

            @if ($hasFullQueueView && is_array($confirmedPreview))
                <section class="staff-card staff-confirmed-preview">
                    <h2>Confirmed Live Preview</h2>
                    <p>Customer reference record from final confirmation. This is not print-ready artwork or a source file.</p>
                    <dl class="staff-detail-list">
                        @foreach (($confirmedPreview['package_sides'] ?? []) as $previewSide)
                            <div>
                                <dt>{{ $previewSide['side'] ?? '-' }}</dt>
                                <dd>{{ data_get($previewSide, 'design.design_code', '-') }} · {{ data_get($previewSide, 'design.theme', '-') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif

            @endif

            <section class="staff-section">
                <h2 class="staff-section-title">Package{{ match ($order->package_type) { 'PUTERI_MANIS' => ' · Puteri Manis', 'JELATA' => ' · Jelata', default => '' } }}</h2>

                <div class="staff-package-grid">
                    @forelse ($order->packageSides as $packageSide)
                        <article class="staff-card staff-package-card">
                            <div class="staff-card-heading">
                                <h3>{{ $packageSide->side === 'LELAKI' ? 'Groom' : 'Bride' }}</h3>

                                @if ($packageSide->design?->design_code)
                                    <span class="staff-status">
                                        {{ $packageSide->design->design_code }}
                                    </span>
                                @endif
                            </div>

                            @if ($packageSide->design)
                                <div class="staff-detail-group">
                                    <h4>Design</h4>

                                    <dl class="staff-detail-list">
                                        <div>
                                            <dt>Card Theme</dt>
                                            <dd>{{ $packageSide->design->theme ?? '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Design Code</dt>
                                            <dd>{{ $packageSide->design->design_code ?? '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Card Title</dt>
                                            <dd>{{ match ($packageSide->design->card_title) { 'Walimatul Urus' => 'Wedding Reception', 'Majlis Perkahwinan' => 'Wedding Ceremony', 'Kenduri Kesyukuran' => 'Thanksgiving Celebration', default => $packageSide->design->card_title ?? '-' } }}</dd>
                                        </div>
                                    </dl>
                                </div>
                            @endif

                            @php
                                $packageCouple = $order->couples->firstWhere('couple_number', 1);
                            @endphp
                            <div class="staff-detail-group">
                                <h4>Couple's Short Names</h4>
                                <dl class="staff-detail-list">
                                    @if ($packageSide->side === 'PEREMPUAN')
                                        <div>
                                            <dt>Bride</dt>
                                            <dd>{{ $packageCouple?->bride_abbreviation ?: $packageCouple?->bride_name ?: '-' }}</dd>
                                        </div>
                                        <div>
                                            <dt>Groom</dt>
                                            <dd>{{ $packageCouple?->groom_abbreviation ?: $packageCouple?->groom_name ?: '-' }}</dd>
                                        </div>
                                    @else
                                        <div>
                                            <dt>Groom</dt>
                                            <dd>{{ $packageCouple?->groom_abbreviation ?: $packageCouple?->groom_name ?: '-' }}</dd>
                                        </div>
                                        <div>
                                            <dt>Bride</dt>
                                            <dd>{{ $packageCouple?->bride_abbreviation ?: $packageCouple?->bride_name ?: '-' }}</dd>
                                        </div>
                                    @endif
                                    @if ($order->has_second_couple)
                                        @php $secondPackageCouple = $order->couples->firstWhere('couple_number', 2); @endphp
                                        <div>
                                            <dt>Second Groom</dt>
                                            <dd>{{ $secondPackageCouple?->groom_abbreviation ?: $secondPackageCouple?->groom_name ?: '-' }}</dd>
                                        </div>
                                        <div>
                                            <dt>Second Bride</dt>
                                            <dd>{{ $secondPackageCouple?->bride_abbreviation ?: $secondPackageCouple?->bride_name ?: '-' }}</dd>
                                        </div>
                                    @endif
                                    @if ($packageCouple?->additional_note)
                                        <div>
                                            <dt>Couple additional note</dt>
                                            <dd>{{ $packageCouple->additional_note }}</dd>
                                        </div>
                                    @endif
                                </dl>
                            </div>

                            @if ($packageSide->parents)
                                <div class="staff-detail-group">
                                    <h4>Parents</h4>

                                    <dl class="staff-detail-list">
                                        <div>
                                            <dt>Father's Name</dt>
                                            <dd>{{ $packageSide->parents->father_name ?? '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Mother's Name</dt>
                                            <dd>{{ $packageSide->parents->mother_name ?? '-' }}</dd>
                                        </div>
                                        @if ($order->has_second_couple)
                                            <div>
                                                <dt>Second Father's Name</dt>
                                                <dd>{{ $packageSide->parents->second_father_name ?: '-' }}</dd>
                                            </div>
                                            <div>
                                                <dt>Second Mother's Name</dt>
                                                <dd>{{ $packageSide->parents->second_mother_name ?: '-' }}</dd>
                                            </div>
                                        @endif
                                        @if ($packageSide->parents->additional_note)
                                            <div>
                                                <dt>Parents additional note</dt>
                                                <dd>{{ $packageSide->parents->additional_note }}</dd>
                                            </div>
                                        @endif
                                    </dl>
                                </div>
                            @endif

                            @if ($packageSide->event)
                                <div class="staff-detail-group">
                                    <h4>Event</h4>

                                    <dl class="staff-detail-list">
                                        <div>
                                            <dt>Day</dt>
                                            <dd>{{ ['Ahad' => 'Sunday', 'Isnin' => 'Monday', 'Selasa' => 'Tuesday', 'Rabu' => 'Wednesday', 'Khamis' => 'Thursday', 'Jumaat' => 'Friday', 'Sabtu' => 'Saturday'][$packageSide->event->day_name ?? ''] ?? '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Date</dt>
                                            <dd>{{ $packageSide->event->event_date?->format('Y-m-d') ?? '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Hijri Date</dt>
                                            <dd>{{ $packageSide->event->hijri_date ?? '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Meal Time</dt>
                                            <dd>{{ $packageSide->event?->meal_time ? \Carbon\CarbonImmutable::parse($packageSide->event->meal_time)->format('g:i A').($packageSide->event->meal_end_time ? ' - '.\Carbon\CarbonImmutable::parse($packageSide->event->meal_end_time)->format('g:i A') : '') : '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Wedding Reception Time</dt>
                                            <dd>{{ $packageSide->event?->bersanding_time ? \Carbon\CarbonImmutable::parse($packageSide->event->bersanding_time)->format('g:i A') : '-' }}</dd>
                                        </div>

                                        <div>
                                            <dt>Event Venue</dt>
                                            <dd>{{ $packageSide->event->venue_name ?? '-' }}</dd>
                                        </div>

                                        <div class="staff-detail-wide">
                                            <dt>Address</dt>
                                            <dd>{{ $packageSide->event->full_address ?? '-' }}</dd>
                                        </div>
                                    </dl>

                                    @if ($packageSide->event->google_maps_url)
                                        <div class="staff-inline-action">
                                            <a
                                                href="{{ $packageSide->event->google_maps_url }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="staff-button staff-button-small"
                                            >
                                                Open Google Maps
                                            </a>
                                        </div>
                                    @endif
                                </div>

                                @if ($packageSide->event->contacts->isNotEmpty())
                                    <div class="staff-detail-group">
                                        <h4>Contact Persons</h4>

                                        <div class="staff-contact-list">
                                            @foreach ($packageSide->event->contacts as $contact)
                                                <div class="staff-contact-row">
                                                    <span>{{ $contact->contact_name ?? '-' }}</span>
                                                    <strong>{{ $contact->contact_phone ?? '-' }}</strong>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            @endif
                        </article>
                    @empty
                        <div class="staff-empty">No package side has been selected yet. The customer can select the side and save the order draft.</div>
                    @endforelse
                </div>
            </section>

            @if ($hasDesignJobs)
                <section id="design-work" class="staff-section">
                    <h2 class="staff-section-title">Design Work</h2>

                    @if ($canUsePhotoshop)
                        <div class="staff-design-tools">
                            <div>
                                <p class="staff-kicker">Photoshop Auto Merge V35</p>
                                <h3>Prepare this customer order in Photoshop</h3>
                                <ol>
                                    <li>Download the customer order CSV file.</li>
                                    <li>Open Photoshop on a Windows workstation and run the approved V35 JavaScript.</li>
                                    <li>Select the ROOT folder, then choose the downloaded CSV file.</li>
                                </ol>
                                <p class="staff-design-tools-note">
                                    KKK OS provides the customer CSV for the Photoshop Auto Merge workflow.
                                </p>
                            </div>

                            <div class="staff-design-tools-actions">
                                <a
                                    href="{{ route('staff.orders.photoshop.csv', $order) }}"
                                    class="staff-button"
                                    data-save-file
                                    data-save-file-type="csv"
                                    data-save-filename="{{ $order->displayCustomerReference() ?: $order->order_id }}_READY_TO_MERGE.csv"
                                >
                                    Download Customer CSV
                                </a>
                            </div>
                        </div>
                    @endif

                    <div class="staff-work-grid">
                        @forelse ($order->designJobs as $job)
                            @php
                                $jobPackageSide = $order->packageSides
                                    ->firstWhere('id', $job->order_package_side_id);
                                $jobTheme = strtoupper((string) $jobPackageSide?->design?->theme);
                                $hasCustomerPhoto = filled($jobPackageSide?->design?->card_image_path);
                            @endphp
                            <article class="staff-card" data-design-job-id="{{ $job->id }}">
                                <div class="staff-card-heading">
                                    <h3>{{ $job->side === 'LELAKI' ? 'Groom' : 'Bride' }}</h3>

                                    <span class="staff-status">
                                        {{ ($statusLabels[$job->status] ?? str_replace('_', ' ', $job->status)) }}
                                    </span>

                                </div>

                                <dl class="staff-detail-list">
                                    <div>
                                        <dt>Assigned</dt>
                                        <dd>{{ $job->assignedUser?->name ?? 'Not assigned yet' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Started</dt>
                                        <dd>{{ $job->started_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Ready</dt>
                                        <dd>{{ $job->design_ready_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Design Versions</dt>
                                        <dd>{{ $job->artworkVersions->count() }}</dd>
                                    </div>
                                </dl>

                                @if (! $isAdminPortal && auth()->user()->role === \App\Models\User::ROLE_DESIGNER && ($job->assigned_user_id === null || ! $job->assignedUser?->is_active) && in_array($job->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'CORRECTION_REQUESTED'], true))
                                    <form method="POST" action="{{ route('staff.design-jobs.claim', $job) }}" class="staff-form">
                                        @csrf
                                        <button class="staff-button staff-button-primary" type="submit">Claim Design Task</button>
                                    </form>
                                @endif
                                @php
                                    $latestProofArtwork = $job->artworkVersions->sortByDesc('version_number')->first();
                                    $latestProofFiles = collect($latestProofArtwork?->preview_files ?: array_filter([
                                        $latestProofArtwork?->preview_storage_path ? ['path' => $latestProofArtwork->preview_storage_path] : null,
                                    ]))->values();
                                    $cardPreviewNumber = 0;
                                    $proofPreviewOptions = $latestProofFiles
                                        ->map(function ($file, $fileIndex) use (&$cardPreviewNumber) {
                                            $path = data_get($file, 'watermarked_path') ?: data_get($file, 'path');
                                            $filename = data_get($file, 'original_name') ?: $path;
                                            $extension = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));

                                            if (! filled($path) || ! in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                                                return null;
                                            }

                                            $artworkType = strtoupper((string) data_get($file, 'artwork_type', 'CARD'));
                                            $label = match ($artworkType) {
                                                'BANNER' => 'Banner',
                                                'BANTING' => 'Bunting',
                                                default => match (++$cardPreviewNumber) {
                                                    1 => 'Kad Depan',
                                                    2 => 'Kad Belakang',
                                                    default => 'Kad '.$cardPreviewNumber,
                                                },
                                            };

                                            return [
                                                'index' => $fileIndex,
                                                'label' => $label,
                                            ];
                                        })
                                        ->filter()
                                        ->values();
                                    $hasDesignProof = $proofPreviewOptions->isNotEmpty();
                                    $proofPreviewSelectId = 'designer-proof-preview-'.$job->id;
                                    $latestCorrectionAction = $job->reviewActions
                                        ->where('action', 'CORRECTION_REQUESTED')
                                        ->sortByDesc('acted_at')
                                        ->first();
                                    $latestCorrectionPayment = $order->payments
                                        ->where('payment_type', 'ARTWORK_CORRECTION')
                                        ->filter(fn ($correctionPayment) => (int) ($correctionPayment->metadata['design_job_id'] ?? 0) === $job->id)
                                        ->sortByDesc('id')
                                        ->first();
                                    $correctionComment = $latestCorrectionAction?->customer_comment
                                        ?: ($latestCorrectionPayment?->metadata['correction_comment'] ?? null);
                                    $correctionSubmittedAt = $latestCorrectionAction?->acted_at
                                        ?: $latestCorrectionPayment?->created_at;
                                    $correctionAssets = $latestCorrectionAction?->affected_assets
                                        ?: ($latestCorrectionPayment?->metadata['affected_assets'] ?? ['CARD']);
                                @endphp

                                @if (auth()->user()->isOperationManagement() && $hasDesignProof)
                                    <div class="staff-proof-status">
                                        <strong>Internal Design Preview · Version {{ $latestProofArtwork->version_number }}</strong>
                                        <label class="staff-proof-status-label" for="{{ $proofPreviewSelectId }}">Select preview</label>
                                        <select id="{{ $proofPreviewSelectId }}" class="staff-proof-preview-select" data-proof-preview-select>
                                            @foreach ($proofPreviewOptions as $previewOption)
                                                <option
                                                    value="{{ $previewOption['index'] }}"
                                                    data-proof-url="{{ route($operationRoutePrefix.'design-jobs.proof.show', ['designJob' => $job, 'file' => $previewOption['index']]) }}"
                                                >{{ $previewOption['label'] }}</option>
                                            @endforeach
                                        </select>
                                        <a
                                            href="{{ route($operationRoutePrefix.'design-jobs.proof.show', ['designJob' => $job, 'file' => $proofPreviewOptions->first()['index']]) }}"
                                            class="staff-button staff-button-small js-proof-preview-link"
                                            target="_blank"
                                            rel="noopener"
                                        >View Preview</a>
                                    </div>
                                @endif

                                @if (filled($correctionComment))
                                    <aside class="staff-correction-note" aria-label="Customer correction instructions">
                                        <div class="staff-correction-note-heading">
                                            <span class="staff-correction-note-icon" aria-hidden="true">✎</span>
                                            <div>
                                                <span>Customer comment</span>
                                                <h4>Artwork Correction Instructions</h4>
                                            </div>
                                            <span class="staff-correction-note-state">
                                                {{ $latestCorrectionPayment?->status === 'PENDING' ? 'Payment pending' : 'For designer action' }}
                                            </span>
                                        </div>
                                        <p><strong>Affected items:</strong> {{ collect($correctionAssets)->map(fn ($asset) => ['CARD' => 'Wedding Card', 'BANNER' => 'Banner', 'BANTING' => 'Bunting'][$asset] ?? $asset)->join(', ') }}</p>
                                        <blockquote>{{ $correctionComment }}</blockquote>
                                        <footer>
                                            <span>Package {{ $job->side === 'LELAKI' ? 'Groom' : 'Bride' }}</span>
                                            @if ($correctionSubmittedAt)
                                                <time datetime="{{ $correctionSubmittedAt->toIso8601String() }}">
                                                    Submitted {{ $correctionSubmittedAt->timezone(config('app.display_timezone'))->format('d/m/Y, h:i A') }}
                                                </time>
                                            @endif
                                        </footer>
                                    </aside>
                                @endif
                                @if (auth()->user()->hasStaffRole(\App\Models\User::ROLE_DESIGNER)
                                    && $job->assigned_user_id === auth()->id())
                                    <div @class([
                                        'staff-design-actions',
                                        'staff-design-actions--with-picture' => $hasCustomerPhoto
                                            && in_array($job->status, ['READY_FOR_DESIGN', 'CORRECTION_REQUESTED'], true),
                                    ])>
                                        @if ($job->status === 'READY_FOR_DESIGN')
                                            <form
                                                method="POST"
                                                action="{{ route($operationRoutePrefix.'design-jobs.start', $job) }}"
                                                class="js-staff-confirmation-form"
                                                data-confirm-title="{{ $canStartBothPackageDesigns ? 'Start design work for both packages?' : 'Start design work '.($job->side === 'LELAKI' ? 'Groom' : 'Bride').'?' }}"
                                                data-confirm-message="{{ $canStartBothPackageDesigns ? 'Both packages will be marked as in design and their start times recorded.' : 'This package will be marked as in design and the start time recorded.' }}"
                                                data-confirm-button="{{ $canStartBothPackageDesigns ? 'Yes, start both designs' : 'Yes, start design' }}"
                                            >
                                                @csrf

                                                <button
                                                    type="submit"
                                                    class="staff-button staff-button-primary"
                                                >
                                                    Start Design
                                                </button>
                                            </form>
                                        @elseif ($job->status === 'CORRECTION_REQUESTED')
                                            <form
                                                method="POST"
                                                action="{{ route($operationRoutePrefix.'design-jobs.resume-correction', $job) }}"
                                            >
                                                @csrf

                                                <button
                                                    type="submit"
                                                    class="staff-button staff-button-primary"
                                                >
                                                    Resume Corrections
                                                </button>
                                            </form>
                                        @elseif ($job->status === 'DESIGN_IN_PROGRESS')
                                            <section class="staff-design-upload">
                                                @foreach ($job->events->where('event_type', 'DESIGN_PRODUCT_FILE_UPLOADED')->sortByDesc('id') as $fileEvent)
                                                    <p>{{ data_get($fileEvent->metadata, 'label') }}: {{ data_get($fileEvent->metadata, 'original_name') }} <a href="{{ route('staff.design-jobs.product-files.download', ['designJob' => $job, 'event' => $fileEvent]) }}">Download</a></p>
                                                @endforeach
                                            </section>
                                            <div class="staff-design-upload">
                                                <div class="staff-design-upload-heading">
                                                    <h4>Design Work</h4>
                                                    <p>When this package's design work is complete, mark it as done to continue the order.</p>
                                                </div>

                                                <form
                                                    method="POST"
                                                    action="{{ route($operationRoutePrefix.'design-jobs.mark-ready', $job) }}"
                                                    class="js-staff-confirmation-form"
                                                    data-confirm-title="Mark {{ $job->side === 'LELAKI' ? 'Groom' : 'Bride' }} design as done?"
                                                    data-confirm-message="This will mark the package design work as done and continue the order workflow."
                                                    data-confirm-button="Yes, mark as done"
                                                >
                                                    @csrf
                                                    <button type="submit" class="staff-button staff-button-primary">
                                                        Mark as Done
                                                    </button>
                                                </form>
                                            </div>
                                        @elseif ($job->status === 'DESIGN_READY')
                                            <p class="staff-work-message">
                                                Design work has been marked as done.
                                            </p>
                                        @endif

                                        @if ($hasCustomerPhoto)
                                            <div class="staff-design-photo-download">
                                                <a
                                                    href="{{ route($operationRoutePrefix.'orders.customer-photo', ['orderId' => $order->order_id, 'side' => $jobPackageSide->side]) }}"
                                                    class="staff-button staff-button-small"
                                                    data-save-file
                                                    data-save-file-type="image"
                                                    data-save-filename="gambar-pengantin-{{ $order->order_id }}-{{ strtolower($jobPackageSide->side) }}.jpg"
                                                >Download Picture</a>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </article>
                        @empty
                            <div class="staff-empty">
                                No design tasks available.
                            </div>
                        @endforelse
                    </div>

                    @if ($hasTwoBatchDesignJobs)
                        <form
                            method="POST"
                            action="{{ route('staff.orders.design-jobs.mark-ready', $order) }}"
                            class="staff-batch-review-form js-staff-confirmation-form"
                            data-confirm-title="Mark both designs as done?"
                            data-confirm-message="Both package design jobs will be marked as done and the order will continue to the next workflow step."
                            data-confirm-button="Yes, mark both as done"
                        >
                            @csrf
                            <button type="submit" class="staff-button staff-button-primary">
                                Mark Both as Done
                            </button>
                        </form>
                    @endif
                </section>
            @endif

            @if ($hasFullQueueView)
            <section id="payment" class="staff-section">
                <h2 class="staff-section-title">Payments</h2>

                <div class="staff-work-grid staff-payment-status-grid">
                    @forelse ($order->payments as $payment)
                        <article class="staff-card">
                            <div class="staff-card-heading">
                                <h3>{{ data_get($payment->metadata, 'manual_payment_selection') === 'FULL_PAYMENT' ? 'Full Payment' : $payment->payment_type }}</h3>

                                <span class="staff-status">
                                    {{ str_replace('_', ' ', $payment->status) }}
                                </span>
                            </div>

                            <dl class="staff-detail-list">
                                <div>
                                    <dt>Total</dt>
                                    <dd>{{ $payment->currency }} {{ $payment->amount }}</dd>
                                </div>

                                <div>
                                    <dt>Method</dt>
                                    <dd>{{ ! empty($payment->metadata['manual_method']) ? (data_get($payment->metadata, 'manual_method') ?? 'Manual') : ($payment->provider === 'BILLPLZ' && data_get($payment->metadata, 'billplz.payment_method') === 'DUITNOW_QR' ? 'BILLPLZ DUITNOW QR' : ($payment->provider ?: '-')) }}</dd>
                                </div>

                                <div>
                                    <dt>Payment Date</dt>
                                    <dd>{{ $payment->paid_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                                </div>
                            </dl>

                            @if ((auth()->user()->isAdmin() || auth()->user()->isCustomerService()) && ($billplzReceiptUrl = $payment->billplzReceiptUrl()))
                                <a class="staff-button staff-receipt-button" target="_blank" rel="noopener noreferrer" href="{{ $billplzReceiptUrl }}">View Billplz E-Receipt</a>
                            @endif
                            @if (! empty($payment->metadata['manual_method']) && (auth()->user()->isAdmin() || auth()->user()->isCustomerService()))
                                <a class="staff-button staff-receipt-button" target="_blank" rel="noopener" href="{{ route($operationRoutePrefix.'payments.manual.receipt', $payment) }}">View Receipt</a>
                            @endif
                            @if (empty($payment->metadata['manual_method']) && in_array($payment->payment_type, ['BOOKING_DEPOSIT', 'BALANCE', 'ARTWORK_CORRECTION'], true) && ! empty($payment->metadata['receipt_path']))
                                <div class="staff-payment-actions">
                                    @if (auth()->user()->isOperationManagement())
                                        <div class="staff-receipt-action-row">
                                            <div><strong>Payment proof</strong><small>Check the receipt details before confirming payment.</small></div>
                                            <a class="staff-button staff-receipt-button" target="_blank" rel="noopener" href="{{ route($operationRoutePrefix.'payments.receipt', $payment) }}" title="Open payment receipt in a new tab"><span aria-hidden="true">▤</span> View Receipt <small aria-hidden="true">↗</small></a>
                                        </div>
                                    @endif
                                    @if ($payment->payment_type === 'ARTWORK_CORRECTION')
                                        <aside class="staff-correction-note staff-correction-note--payment" aria-label="Customer correction comment">
                                            <div class="staff-correction-note-heading">
                                                <span class="staff-correction-note-icon" aria-hidden="true">✎</span>
                                                <div><span>Customer comment</span><h4>Artwork Correction Instructions</h4></div>
                                            </div>
                                            <blockquote>{{ $payment->metadata['correction_comment'] ?? 'No comment provided.' }}</blockquote>
                                            <footer><span>RM10 correction charge</span></footer>
                                        </aside>
                                        @if (auth()->user()->isOperationManagement() && $payment->status === 'PENDING')
                                            <form method="POST" action="{{ route($operationRoutePrefix.'payments.correction.approve', $payment) }}">
                                                @csrf
                                                <button class="staff-button staff-button-primary" type="submit">Confirm RM10 Correction Payment</button>
                                            </form>
                                            <form method="POST" action="{{ route($operationRoutePrefix.'payments.correction.reject', $payment) }}" class="staff-reject-payment-form">
                                                @csrf
                                                <label for="correction-rejection-{{ $payment->id }}">Rejection reason</label>
                                                <textarea id="correction-rejection-{{ $payment->id }}" name="rejection_reason" maxlength="1000" required></textarea>
                                                <button class="staff-button staff-button-danger" type="submit">Reject Correction Receipt</button>
                                            </form>
                                        @endif
                                    @endif
                                    @if ($payment->payment_type === 'BOOKING_DEPOSIT' && auth()->user()->isOperationManagement() && $payment->status === 'PENDING')
                                        <form method="POST" action="{{ route($operationRoutePrefix.'payments.deposit.approve', $payment) }}" class="staff-field js-staff-confirmation-form" data-confirm-title="Confirm deposit payment?" data-confirm-message="Ensure the receipt amount is entered correctly. Once confirmed, the order will proceed to the next step." data-confirm-button="Yes, confirm deposit">
                                            @csrf
                                            <label for="payment-amount-{{ $payment->id }}">Receipt amount (RM)</label>
                                            <input id="payment-amount-{{ $payment->id }}" name="amount" type="number" min="0.01" max="9999999999.99" step="0.01" placeholder="Example: 100.00" required>
                                            <button class="staff-button staff-button-primary" type="submit">Confirm Deposit</button>
                                        </form>
                                        <form method="POST" action="{{ route($operationRoutePrefix.'payments.deposit.reject', $payment) }}" class="staff-reject-payment-form js-staff-confirmation-form" data-confirm-title="Reject deposit payment?" data-confirm-message="The customer must resubmit payment proof if the deposit is rejected. Clearly state the reason." data-confirm-button="Yes, reject deposit" data-confirm-tone="danger">
                                            @csrf
                                            <label for="rejection-reason-{{ $payment->id }}">Rejection reason</label>
                                            <textarea id="rejection-reason-{{ $payment->id }}" name="rejection_reason" rows="2" required>{{ old('rejection_reason') }}</textarea>
                                            <button class="staff-button staff-button-danger" type="submit">Reject Deposit</button>
                                        </form>
                                    @endif
                                    @if ($payment->payment_type === 'BALANCE' && auth()->user()->isOperationManagement() && $payment->status === 'PENDING')
                                        <form method="POST" action="{{ route($operationRoutePrefix.'payments.balance.approve', $payment) }}" class="staff-field js-staff-confirmation-form" data-confirm-title="Confirm full payment?" data-confirm-message="Ensure the receipt amount is entered correctly. Once confirmed, the order will proceed to printing." data-confirm-button="Yes, confirm payment">
                                            @csrf
                                            <label for="payment-amount-{{ $payment->id }}">Receipt amount (RM)</label>
                                            <input id="payment-amount-{{ $payment->id }}" name="amount" type="number" min="0.01" max="9999999999.99" step="0.01" placeholder="Example: 100.00" required>
                                            <button class="staff-button staff-button-primary" type="submit">Confirm Full Payment</button>
                                        </form>
                                        <form method="POST" action="{{ route($operationRoutePrefix.'payments.balance.reject', $payment) }}" class="staff-reject-payment-form js-staff-confirmation-form" data-confirm-title="Reject full payment?" data-confirm-message="The customer must resubmit payment proof. Clearly state the reason." data-confirm-button="Yes, reject payment" data-confirm-tone="danger">
                                            @csrf
                                            <label for="balance-rejection-reason-{{ $payment->id }}">Rejection reason</label>
                                            <textarea id="balance-rejection-reason-{{ $payment->id }}" name="rejection_reason" rows="2" required>{{ old('rejection_reason') }}</textarea>
                                            <button class="staff-button staff-button-danger" type="submit">Reject Payment</button>
                                        </form>
                                    @endif
                                    @if ($payment->status === 'FAILED' && ! empty($payment->metadata['rejection_reason']))
                                        <p class="staff-payment-rejection"><strong>Reason for rejection:</strong> {{ $payment->metadata['rejection_reason'] }}</p>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @empty
                        <div class="staff-empty">
                            No payment transactions.
                        </div>
                    @endforelse
                </div>

                @if (auth()->user()->isAdmin() || auth()->user()->isCustomerService())
                    @php
                        $canApproveDeposit = $order->booking_payment_status !== 'PAID' && in_array($order->status, ['DETAILS_INCOMPLETE', 'DETAILS_CONFIRMED'], true);
                        $canApproveBalance = $order->booking_payment_status === 'PAID' && in_array($order->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS', 'DESIGN_READY', 'CORRECTION_REQUESTED', 'DESIGN_APPROVED', 'BALANCE_PENDING', 'PAID', 'READY_FOR_PRINT', 'PRINTING', 'PRINTED', 'READY_FOR_PACKING', 'PACKING', 'PACKED', 'READY_FOR_FULFILMENT', 'READY_FOR_PICKUP', 'READY_TO_SHIP', 'SHIPPED', 'COMPLETED'], true) && (float) ($order->pricingSnapshot?->outstanding_amount ?? 0) > 0;
                        $manualPaymentSelection = old('payment_type', $canApproveDeposit ? 'BOOKING_DEPOSIT' : 'BALANCE');
                    @endphp
                    @if ($canApproveDeposit || $canApproveBalance)
                        <article class="staff-card staff-manual-payment-card">
                            <div class="staff-card-heading"><h3>Manual Payment Approval</h3></div>
                            <form method="POST" enctype="multipart/form-data" action="{{ route($operationRoutePrefix.'payments.manual.store', $order->id) }}" class="staff-field">
                                @csrf
                                <label>Payment Type
                                    <select name="payment_type" required data-manual-payment-type>
                                        <option value="BOOKING_DEPOSIT" @selected($manualPaymentSelection === 'BOOKING_DEPOSIT') @disabled(! $canApproveDeposit)>Deposit</option>
                                        <option value="FULL_PAYMENT" @selected($manualPaymentSelection === 'FULL_PAYMENT')>Full Payment</option>
                                        <option value="BALANCE" @selected($manualPaymentSelection === 'BALANCE') @disabled(! $canApproveBalance)>Balance Payment</option>
                                    </select>
                                </label>
                                <div data-manual-full-payment-amount @if ($manualPaymentSelection !== 'FULL_PAYMENT') hidden @endif>
                                    <label>Full Payment Amount (RM)
                                        <input type="number" name="full_payment_amount" min="0.01" max="99999999.99" step="0.01" value="{{ old('full_payment_amount', $canApproveBalance ? $order->pricingSnapshot?->outstanding_amount : '') }}" @if ($manualPaymentSelection !== 'FULL_PAYMENT') disabled @else required @endif>
                                    </label>
                                    <small class="staff-field-help">{{ $canApproveDeposit ? 'Enter the amount received. It will be checked against the final order total after the customer completes the form.' : 'Enter the full outstanding amount shown in the order total.' }}</small>
                                </div>
                                <label>Receipt Upload <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf" required></label>
                                <label>Method
                                    <select name="method" required>
                                        <option value="QR Payment">QR Payment</option>
                                        <option value="Online Transaction">Online Transaction</option>
                                    </select>
                                </label>
                                <label>Payment Date ({{ config('app.display_timezone') }}) <input type="datetime-local" name="payment_date" value="{{ old('payment_date') }}" required></label>
                                <button type="submit" class="staff-button staff-button-primary">Approve Manual Payment</button>
                            </form>
                            <script>
                                (() => {
                                    const type = document.querySelector('[data-manual-payment-type]');
                                    const amountField = document.querySelector('[data-manual-full-payment-amount]');
                                    const amount = amountField.querySelector('input');
                                    type.addEventListener('change', () => {
                                        const isFullPayment = type.value === 'FULL_PAYMENT';
                                        amountField.hidden = !isFullPayment;
                                        amount.disabled = !isFullPayment;
                                        amount.required = isFullPayment;
                                    });
                                })();
                            </script>
                        </article>
                    @endif
                @endif
            </section>
            @elseif (auth()->user()->hasStaffRole(\App\Models\User::ROLE_DESIGNER) || auth()->user()->hasStaffRole(\App\Models\User::ROLE_PRODUCTION))
                <section id="payment" class="staff-section">
                    <h2 class="staff-section-title">Payments</h2>
                    <article class="staff-card">
                        <div class="staff-card-heading">
                            <h3>Full payment status</h3>
                            <span class="staff-status">
                                @if ($order->pricingSnapshot === null)
                                    Status unavailable
                                @elseif ($order->booking_payment_status === 'PAID' && (float) $order->pricingSnapshot->outstanding_amount <= 0)
                                    Fully paid
                                @else
                                    Payment outstanding
                                @endif
                            </span>
                        </div>
                    </article>
                    @if (auth()->user()->hasStaffRole(\App\Models\User::ROLE_DESIGNER))
                        <div class="staff-work-grid staff-payment-status-grid">
                            @forelse ($order->payments as $payment)
                                <article class="staff-card">
                                    <div class="staff-card-heading">
                                        <h3>{{ data_get($payment->metadata, 'manual_payment_selection') === 'FULL_PAYMENT' ? 'Full Payment' : $payment->payment_type }}</h3>
                                        <span class="staff-status">{{ str_replace('_', ' ', $payment->status) }}</span>
                                    </div>
                                    <dl class="staff-detail-list">
                                        <div><dt>Total</dt><dd>{{ $payment->currency }} {{ $payment->amount }}</dd></div>
                                        <div><dt>Method</dt><dd>{{ data_get($payment->metadata, 'manual_method') ?: ($payment->provider === 'BILLPLZ' && data_get($payment->metadata, 'billplz.payment_method') === 'DUITNOW_QR' ? 'BILLPLZ DUITNOW QR' : ($payment->provider ?: '-')) }}</dd></div>
                                        <div><dt>Payment Date</dt><dd>{{ $payment->paid_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd></div>
                                    </dl>
                                    @if ($billplzReceiptUrl = $payment->billplzReceiptUrl())
                                        <a class="staff-button staff-receipt-button" target="_blank" rel="noopener noreferrer" href="{{ $billplzReceiptUrl }}">View Billplz E-Receipt</a>
                                    @endif
                                </article>
                            @empty
                                <div class="staff-empty">No payment transactions.</div>
                            @endforelse
                        </div>
                    @endif
                </section>
            @endif

            @if ($order->relationLoaded('printJobs'))
                <section id="production" class="staff-section">
                    <h2 class="staff-section-title">Production</h2>

                    <div class="staff-work-grid">
                        @forelse ($order->printJobs as $job)
                            <article class="staff-card">
                                <div class="staff-card-heading">
                                    <h3>{{ $job->side === 'LELAKI' ? 'Groom' : 'Bride' }}</h3>

                                    <span class="staff-status">
                                        {{ ($statusLabels[$job->status] ?? str_replace('_', ' ', $job->status)) }}
                                    </span>
                                </div>

                                <dl class="staff-detail-list">
                                    <div>
                                        <dt>Quantity</dt>
                                        <dd>{{ $job->quantity ?? $order->card_quantity ?? '-' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Couple Names</dt>
                                        <dd>
                                            @php
                                                $couple = $order->couples->firstWhere('couple_number', 1);
                                            @endphp
                                            {{ collect([
                                                $couple?->groom_abbreviation ?: $couple?->groom_name,
                                                $couple?->bride_abbreviation ?: $couple?->bride_name,
                                            ])->filter()->join(' & ') ?: '-' }}
                                        </dd>
                                    </div>

                                    <div>
                                        <dt>Hanger Label</dt>
                                        <dd>{{ $job->side === 'LELAKI' ? 'Groom' : 'Bride' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Assigned</dt>
                                        <dd>{{ $job->assignedUser?->name ?? $order->printingAssignedUser?->name ?? 'Not assigned yet' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Started</dt>
                                        <dd>{{ $job->started_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Printed</dt>
                                        <dd>{{ $job->printed_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                                    </div>

                                    <div>
                                        <dt>Progress Updated</dt>
                                        <dd>{{ $job->progress_updated_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '-' }}</dd>
                                    </div>
                                </dl>

                                @if (auth()->user()->role === \App\Models\User::ROLE_PRODUCTION && ($job->assigned_user_id === null || ! $job->assignedUser?->is_active) && ($order->printing_assigned_user_id === null || $order->printing_assigned_user_id === auth()->id() || ! $order->printingAssignedUser?->is_active) && in_array($job->status, ['READY_FOR_PRINT', 'PRINTING'], true))
                                    <form method="POST" action="{{ route('staff.print-jobs.claim', $job) }}" class="staff-form">
                                        @csrf
                                        <button type="submit" class="staff-button staff-button-primary">Claim Production Task</button>
                                    </form>
                                @endif

                                @if (filled($job->progress_files))
                                    <div class="staff-detail-group">
                                        <h4>Production Progress Files</h4>

                                        <div class="staff-contact-list">
                                            @foreach ($job->progress_files as $file)
                                                <div class="staff-contact-row">
                                                    <span>{{ $file['original_name'] ?? 'Progress file' }}</span>
                                                    <div class="staff-contact-actions">
                                                        <a href="{{ route($operationRoutePrefix.'print-jobs.progress-files.show', ['printJob' => $job, 'file' => $loop->index]) }}" class="staff-button staff-button-small" target="_blank" rel="noopener">
                                                            View · {{ isset($file['uploaded_at']) ? \Illuminate\Support\Carbon::parse($file['uploaded_at'])->timezone(config('app.display_timezone'))->format('Y-m-d H:i') : '-' }}
                                                        </a>
                                                        <span class="staff-muted-text">Internal staff file</span>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                                @if (auth()->user()->hasStaffRole(\App\Models\User::ROLE_PRODUCTION) && $job->assigned_user_id === auth()->id())
                                    @if ($job->status === 'READY_FOR_PRINT')
                                        <form
                                            method="POST"
                                            action="{{ route($operationRoutePrefix.'print-jobs.start', $job) }}"
                                            class="staff-workflow-form js-staff-confirmation-form"
                                            data-confirm-title="Start printing {{ $job->side === 'LELAKI' ? 'Groom' : 'Bride' }}?"
                                            data-confirm-message="The print quantity is {{ $job->quantity ?? $order->card_quantity ?? '-' }} cards. Confirm the package and quantity are correct."
                                            data-confirm-button="Yes, start printing"
                                        >
                                            @csrf
                                            <button type="submit" class="staff-button staff-button-primary">Start Printing</button>
                                        </form>
                                    @elseif ($job->status === 'WAITING_FOR_PAYMENT')
                                        <p class="staff-work-message">Awaiting full payment confirmation before printing can begin.</p>
                                    @elseif ($job->status === 'PRINTING')
                                        <form method="POST" action="{{ route($operationRoutePrefix.'print-jobs.mark-printed', $job) }}" class="staff-workflow-form js-staff-confirmation-form" data-confirm-title="Mark printing {{ $job->side === 'LELAKI' ? 'Groom' : 'Bride' }} as complete?" data-confirm-message="Make sure all {{ $job->quantity ?? $order->card_quantity ?? '-' }} cards have been printed and checked before continuing." data-confirm-button="Yes, mark complete" data-confirm-tone="danger">@csrf<button type="submit" class="staff-button staff-button-primary">Mark Printing Complete</button></form>
                                    @elseif ($job->status === 'PRINTED')
                                        <p class="staff-work-message">Printing for this package is complete.</p>
                                    @endif
                        @elseif (auth()->user()->hasStaffRole(\App\Models\User::ROLE_PRODUCTION) && $job->assigned_user_id === null)
                                    @if ($job->status === 'WAITING_FOR_PAYMENT')
                                        <p class="staff-work-message">Design is complete. Production work will open after full payment is confirmed.</p>
                                    @else
                                        <p class="staff-work-message">New production work is ready. Claim this task to begin printing.</p>
                                    @endif
                                @endif
                            </article>
                        @empty
                            <div class="staff-empty">
                                No printing tasks available.
                            </div>
                        @endforelse
                    </div>

                    @if ((int) $order->package_count === 2
                        && auth()->user()->hasStaffRole(\App\Models\User::ROLE_PRODUCTION)
                        && $order->printJobs->count() === 2
                        && $order->printJobs->every(fn ($printJob) => $printJob->assigned_user_id === auth()->id() && $printJob->status === 'PRINTING')
                        && ! $order->isAssignmentLocked())
                        <form method="POST" action="{{ route('staff.orders.print-jobs.mark-both-printed', $order) }}" class="staff-batch-review-form js-staff-confirmation-form" data-confirm-title="Mark both packages as complete?" data-confirm-message="Confirm that all cards for both packages have been printed and checked. Both print jobs will be completed and the order will proceed to packing." data-confirm-button="Yes, mark both as complete" data-confirm-tone="danger">
                            @csrf
                            <button type="submit" class="staff-button staff-button-primary">Mark Both as Complete</button>
                        </form>
                    @endif
                </section>
            @endif

            @if ($hasFullQueueView)
            <section id="fulfilment" class="staff-section">
                <h2 class="staff-section-title">Order Fulfilment</h2>

                <article class="staff-card">
                    @if ($order->fulfilment)
                        <dl class="staff-detail-list">
                            <div>
                                <dt>Method</dt>
                                <dd>{{ $order->fulfilment->method }}</dd>
                            </div>

                            <div>
                                <dt>Recipient</dt>
                                <dd>{{ $order->fulfilment->recipient_name ?? '-' }}</dd>
                            </div>

                            <div>
                                <dt>Phone</dt>
                                <dd>{{ $order->fulfilment->recipient_phone ?? '-' }}</dd>
                            </div>

                            <div class="staff-detail-wide">
                                <dt>Delivery Address</dt>
                                <dd>{{ $order->fulfilment->shipping_address ?? '-' }}</dd>
                            </div>
                        </dl>
                    @else
                        <p class="staff-muted-text">
                            No fulfilment details available.
                        </p>
                    @endif

                    @if ($order->fulfilmentJob)
                        <div class="staff-detail-group">
                            <h4>Order Fulfilment Work</h4>

                            <dl class="staff-detail-list">
                                <div>
                                    <dt>Job Status</dt>
                                    <dd>{{ $order->fulfilmentJob->status }}</dd>
                                </div>

                                <div>
                                    <dt>Courier</dt>
                                    <dd>{{ $order->fulfilmentJob->courier_provider ?? '-' }}</dd>
                                </div>

                                <div>
                                    <dt>Tracking Number</dt>
                                    <dd>{{ $order->fulfilmentJob->tracking_number ?? '-' }}</dd>
                                </div>

                                <div>
                                    <dt>Completion Reference</dt>
                                    <dd>{{ $order->fulfilmentJob->completion_reference ?? '-' }}</dd>
                                </div>
                            </dl>
                            @if (
                                auth()->user()->isOperationManagement()
                                && $order->fulfilmentJob->method === 'COURIER'
                                && $order->fulfilmentJob->status === 'COMPLETED'
                                && $order->packingJob?->proof_storage_path
                            )
                                <div class="staff-proof-status">
                                    <strong>Courier Proof:</strong> {{ $order->packingJob->proof_original_name ?? 'Uploaded' }}
                                    <a href="{{ route($operationRoutePrefix.'packing-jobs.proof.show', $order->packingJob) }}" class="staff-button staff-button-small" target="_blank" rel="noopener">View Proof</a>
                                </div>
                            @endif
                            @if (
                                $order->packingJob
                                && $order->packingJob->assigned_user_id === auth()->id()
                                && $order->fulfilmentJob->status === 'READY'
                            )
                                <div class="staff-detail-group">
                                    @if ($order->fulfilmentJob->method === 'PICKUP')
                                        <h4>Pickup Completion</h4>

                                        <form
                                            method="POST"
                                            action="{{ route($operationRoutePrefix.'packing-jobs.collect-pickup', $order->packingJob) }}"
                                            class="staff-workflow-form"
                                        >
                                            @csrf

                                            <label for="completion-reference">
                                                Completion Reference
                                            </label>

                                            <input
                                                id="completion-reference"
                                                type="text"
                                                name="completion_reference"
                                                value="{{ old('completion_reference') }}"
                                                maxlength="255"
                                                placeholder="Contoh: PICKUP-001"
                                            >

                                            <label>
                                                <input
                                                    type="checkbox"
                                                    name="complete"
                                                    value="1"
                                                    required
                                                >
                                                COMPLETE - Cards have been collected by the customer
                                            </label>

                                            <button
                                                type="submit"
                                                class="staff-button staff-button-primary"
                                            >
                                                Mark Order Collected
                                            </button>
                                        </form>

                                    @elseif ($order->fulfilmentJob->method === 'COURIER')
                                        <h4>Courier Handover</h4>

                                        <form
                                            method="POST"
                                            enctype="multipart/form-data"
                                            action="{{ route($operationRoutePrefix.'packing-jobs.complete-courier', $order->packingJob) }}"
                                            class="staff-packing-complete-form js-staff-confirmation-form"
                                            @if (auth()->user()->isOperationManagement() && ! $order->isAssignmentLocked())
                                                data-packing-draft-autosave
                                                data-autosave-url="{{ route($operationRoutePrefix.'packing-jobs.completion-draft.update', $order->packingJob) }}"
                                                data-draft-csrf-token="{{ csrf_token() }}"
                                            @endif
                                            data-confirm-courier
                                            data-confirm-tone="danger"
                                        >
                                            @csrf

                                            <label for="courier-packing-proof">
                                                Photo of parcel with tracking label
                                            </label>

                                            <div class="staff-file-picker">
                                            <input
                                                id="courier-packing-proof"
                                                type="file"
                                                name="packing_proof"
                                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                                required
                                            >
                                                <button type="button" class="staff-file-cancel" hidden aria-controls="courier-packing-proof">Cancel</button>
                                            </div>

                                            <label for="courier-provider">
                                                Courier Name
                                            </label>

                                            <input
                                                id="courier-provider"
                                                type="text"
                                                name="courier_provider"
                                                data-packing-draft-field="courier_provider"
                                                value="{{ old('courier_provider', $packingCompletionDraft['courier_provider'] ?? $order->fulfilmentJob->courier_provider) }}"
                                                placeholder="Example: Pos Laju"
                                                required
                                            >

                                            <label for="tracking-number">
                                                Tracking Number
                                            </label>

                                            <input
                                                id="tracking-number"
                                                type="text"
                                                name="tracking_number"
                                                data-packing-draft-field="tracking_number"
                                                value="{{ old('tracking_number', $packingCompletionDraft['tracking_number'] ?? $order->fulfilmentJob->tracking_number) }}"
                                                required
                                            >

                                            <label class="staff-courier-confirmation">
                                                <input
                                                    type="checkbox"
                                                    name="complete"
                                                    value="1"
                                                    required
                                                >
                                                COMPLETE - Parcel has been handed to the courier
                                            </label>

                                            <button
                                                type="submit"
                                                class="staff-button staff-button-primary"
                                            >
                                                Confirm Courier Handover
                                            </button>
                                            @if (auth()->user()->isOperationManagement() && ! $order->isAssignmentLocked())
                                                <p class="staff-muted-text" data-packing-draft-status role="status" aria-live="polite">Changes save automatically.</p>
                                            @endif
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                </article>
            </section>
            @endif
        </main>
        </div>
    </div>
    <script src="{{ asset('js/staff-post-order-addon.js') }}?v={{ filemtime(public_path('js/staff-post-order-addon.js')) }}" defer></script>
    <script src="{{ asset('js/admin-navigation.js') }}?v={{ filemtime(public_path('js/admin-navigation.js')) }}" defer></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-checklist-autosave-url]').forEach(function (form) {
            const status = form.querySelector('[data-checklist-save-status]');
            const token = form.querySelector('input[name="_token"]')?.value;
            let pending = 0;
            let saveFailed = false;

            form.querySelectorAll('[data-checklist-key]').forEach(function (checkbox) {
                let isSaving = false;

                checkbox.addEventListener('click', function (event) {
                    if (isSaving) {
                        event.preventDefault();
                    }
                });

                checkbox.addEventListener('change', async function () {
                    const checked = checkbox.checked;
                    isSaving = true;
                    pending += 1;
                    saveFailed = false;
                    status.textContent = 'Saving checklist...';

                    try {
                        const response = await fetch(form.dataset.checklistAutosaveUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            keepalive: true,
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': token,
                            },
                            body: JSON.stringify({ key: checkbox.dataset.checklistKey, checked: checked }),
                        });

                        if (!response.ok) {
                            throw new Error('Checklist save failed.');
                        }
                    } catch (error) {
                        saveFailed = true;

                        if (checkbox.checked === checked) {
                            checkbox.checked = !checked;
                        }
                    } finally {
                        isSaving = false;
                        pending -= 1;

                        if (pending === 0) {
                            status.textContent = saveFailed
                                ? 'Could not save the checklist. Please try again.'
                                : 'Checklist saved.';
                        }
                    }
                });
            });
        });

        document.querySelectorAll('[data-proof-preview-select]').forEach(function (select) {
            const link = select.closest('.staff-proof-status')?.querySelector('.js-proof-preview-link');

            if (!link) {
                return;
            }

            select.addEventListener('change', function () {
                const selectedOption = select.selectedOptions[0];

                if (selectedOption?.dataset.proofUrl) {
                    link.href = selectedOption.dataset.proofUrl;
                }
            });
        });

        document.querySelectorAll('.staff-multi-file-picker').forEach(function (picker) {
            const input = picker.querySelector('input[type="file"]');
            const addButton = picker.querySelector('.staff-file-add');
            const list = picker.querySelector('.staff-selected-files');
            let selectedFiles = [];

            function fileKey(file) {
                return [file.name, file.size, file.lastModified].join(':');
            }

            function syncInput() {
                const transfer = new DataTransfer();
                selectedFiles.forEach(function (file) {
                    transfer.items.add(file);
                });
                input.files = transfer.files;
            }

            function renderFiles() {
                list.replaceChildren();

                selectedFiles.forEach(function (file, index) {
                    const item = document.createElement('li');
                    const details = document.createElement('span');
                    const name = document.createElement('strong');
                    const size = document.createElement('small');
                    const remove = document.createElement('button');

                    name.textContent = file.name;
                    size.textContent = (file.size / 1024 / 1024).toFixed(2) + ' MB';
                    details.append(name, size);

                    remove.type = 'button';
                    remove.className = 'staff-file-delete';
                    remove.textContent = 'Remove';
                    remove.setAttribute('aria-label', 'Remove ' + file.name);
                    remove.disabled = picker.dataset.saving === 'true';
                    remove.addEventListener('click', function () {
                        selectedFiles.splice(index, 1);
                        syncInput();
                        renderFiles();
                    });

                    item.append(details, remove);
                    list.append(item);
                });

                picker.classList.toggle('has-files', selectedFiles.length > 0);
            }

            function clearSelectedFiles() {
                selectedFiles = [];
                syncInput();
                renderFiles();
            }

            addButton.addEventListener('click', function () {
                input.click();
            });

            input.addEventListener('change', function () {
                const knownFiles = new Set(selectedFiles.map(fileKey));

                Array.from(input.files).forEach(function (file) {
                    if (!knownFiles.has(fileKey(file))) {
                        selectedFiles.push(file);
                        knownFiles.add(fileKey(file));
                    }
                });

                syncInput();
                renderFiles();

                if (picker.hasAttribute('data-packing-draft-proof-picker')) {
                    picker.dispatchEvent(new CustomEvent('packing-draft-files-selected', {
                        detail: {
                            files: selectedFiles.slice(),
                            clearSelection: clearSelectedFiles,
                        },
                    }));
                }
            });

            renderFiles();
        });

        document.querySelectorAll('.staff-file-picker').forEach(function (picker) {
            const input = picker.querySelector('input[type="file"]');
            const cancelButton = picker.querySelector('.staff-file-cancel');

            function updateCancelButton() {
                cancelButton.hidden = input.files.length === 0;
            }

            input.addEventListener('change', updateCancelButton);
            cancelButton.addEventListener('click', function () {
                input.value = '';
                updateCancelButton();
                input.focus();
            });

            updateCancelButton();
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('a[data-save-file]').forEach(function (link) {
            let isSaving = false;

            link.addEventListener('click', async function (event) {
                event.preventDefault();
                event.stopPropagation();

                if (isSaving) {
                    return;
                }

                if (!window.isSecureContext || typeof window.showSaveFilePicker !== 'function') {
                    window.alert('Save As is not available in this browser. Open this page in Chrome or Edge over HTTPS or localhost.');
                    return;
                }

                isSaving = true;
                link.setAttribute('aria-busy', 'true');

                const fileType = link.dataset.saveFileType;
                const pickerOptions = {
                    suggestedName: link.dataset.saveFilename,
                    id: fileType === 'csv' ? 'staff-customer-csv' : 'staff-customer-photo',
                };

                if (fileType === 'csv') {
                    pickerOptions.types = [{
                        description: 'CSV file',
                        accept: { 'text/csv': ['.csv'] },
                    }];
                } else if (fileType === 'image') {
                    pickerOptions.types = [{
                        description: 'JPEG image',
                        accept: { 'image/jpeg': ['.jpg', '.jpeg'] },
                    }];
                }

                try {
                    // Open the native Save As dialog while the click still has user activation.
                    const saveHandle = await window.showSaveFilePicker(pickerOptions);
                    const response = await fetch(link.href, { credentials: 'same-origin' });

                    if (!response.ok) {
                        throw new Error('The download request failed.');
                    }

                    const contentType = response.headers.get('content-type') || '';

                    if (contentType.toLowerCase().includes('text/html')) {
                        throw new Error('The server returned a page instead of the requested file.');
                    }

                    const writable = await saveHandle.createWritable();

                    try {
                        await writable.write(await response.blob());
                        await writable.close();
                    } catch (error) {
                        await writable.abort();
                        throw error;
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        window.alert('The file could not be saved. Please try again.');
                    }
                } finally {
                    isSaving = false;
                    link.removeAttribute('aria-busy');
                }
            });
        });
    });
</script>
@include('staff.partials.logout-confirmation')
<dialog id="staff-action-confirmation-dialog" class="logout-confirmation-dialog" aria-labelledby="staff-action-confirmation-title">
    <div class="logout-confirmation-icon" aria-hidden="true">?</div>
    <h2 id="staff-action-confirmation-title">Confirm action?</h2>
    <p id="staff-action-confirmation-message"></p>
    <div class="logout-confirmation-actions">
        <button id="cancel-staff-action" type="button">No, go back</button>
        <button id="confirm-staff-action" type="button">Yes, continue</button>
    </div>
</dialog>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const forms = document.querySelectorAll('.js-staff-confirmation-form');
        const dialog = document.getElementById('staff-action-confirmation-dialog');
        const title = document.getElementById('staff-action-confirmation-title');
        const message = document.getElementById('staff-action-confirmation-message');
        const confirmButton = document.getElementById('confirm-staff-action');
        const cancelButton = document.getElementById('cancel-staff-action');
        let pendingForm = null;

        if (!forms.length || !dialog || !title || !message || !confirmButton || !cancelButton) {
            return;
        }

        forms.forEach(function (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                pendingForm = form;

                if (form.dataset.confirmCourier !== undefined) {
                    const courierName = form.querySelector('[name="courier_provider"]').value.trim();
                    const trackingNumber = form.querySelector('[name="tracking_number"]').value.trim();

                    title.textContent = 'Confirm handover to ' + courierName + '?';
                    message.textContent = 'Tracking number ' + trackingNumber + ' will be shown to the customer and the parcel marked as handed over. Check that the proof and tracking details are correct.';
                    confirmButton.textContent = 'Yes, confirm handover';
                } else {
                    title.textContent = form.dataset.confirmTitle;
                    message.textContent = form.dataset.confirmMessage;
                    confirmButton.textContent = form.dataset.confirmButton;
                }

                confirmButton.classList.toggle('is-danger', form.dataset.confirmTone === 'danger');
                confirmButton.classList.toggle('is-primary', form.dataset.confirmTone !== 'danger');
                dialog.showModal();
            });
        });

        cancelButton.addEventListener('click', function () {
            pendingForm = null;
            dialog.close();
        });

        function showUploadNotice(form, message, isError) {
            const notice = form.querySelector('.staff-upload-notice');

            if (!notice) {
                return;
            }

            notice.hidden = false;
            notice.textContent = message;
            notice.classList.toggle('is-error', isError);
        }

        async function submitArtworkUpload(form) {
            const submitButton = form.querySelector('[type="submit"]');
            const originalButtonText = submitButton.textContent;

            submitButton.disabled = true;
            submitButton.textContent = 'Uploading...';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const payload = await response.json().catch(function () { return null; });

                if (!response.ok) {
                    const errors = payload?.errors ? Object.values(payload.errors).flat().join(' ') : null;
                    let fallbackMessage = 'Upload failed (HTTP ' + response.status + '). Please try again.';

                    if (response.status === 413) {
                        fallbackMessage = 'The combined upload is larger than the server allows. Reduce the file sizes or ask an administrator to increase the server upload limit.';
                    } else if (response.status === 419 || (response.redirected && /login/i.test(response.url))) {
                        fallbackMessage = 'Your session has expired. Refresh the page, sign in again, and retry the upload.';
                    }

                    throw new Error(errors || payload?.message || fallbackMessage);
                }

                const selector = form.id
                    ? 'input[type="file"][form="' + form.id + '"]'
                    : '';
                const inputs = [
                    ...form.querySelectorAll('input[type="file"]'),
                    ...(selector ? document.querySelectorAll(selector) : []),
                ];

                inputs.forEach(function (input) {
                    input.value = '';
                    input.dispatchEvent(new Event('change'));
                });

                const artworkJobs = payload.jobs || (payload.job_ids || (payload.job_id ? [payload.job_id] : []))
                    .map(function (jobId) {
                        return { id: jobId, version_number: payload.version_number };
                    });

                artworkJobs.forEach(function (artworkJob) {
                    const jobCard = document.querySelector('[data-design-job-id="' + artworkJob.id + '"]');

                    if (!jobCard) {
                        return;
                    }

                    const reviewPanel = jobCard.querySelector('[data-artwork-ready-panel]');
                    const uploadHint = jobCard.querySelector('[data-artwork-upload-hint]');
                    const version = reviewPanel?.querySelector('[data-artwork-version]');
                    const reviewForm = reviewPanel?.querySelector('.js-staff-confirmation-form');

                    if (version && artworkJob.version_number) {
                        version.textContent = artworkJob.version_number;
                    }

                    if (reviewForm && artworkJob.version_number) {
                        reviewForm.dataset.confirmMessage = 'Version ' + artworkJob.version_number
                            + ' will be marked complete for internal tracking. Admin and Operations Management can view the uploaded previews; they will not be sent to the customer.';
                    }

                    if (reviewPanel) {
                        reviewPanel.hidden = false;
                    }
                    if (uploadHint) {
                        uploadHint.hidden = true;
                    }
                });

                showUploadNotice(form, payload.message || 'Design uploaded successfully.', false);
            } catch (error) {
                showUploadNotice(form, error.message || 'Could not upload the design.', true);
            } finally {
                submitButton.disabled = false;
                submitButton.textContent = originalButtonText;
            }
        }

        confirmButton.addEventListener('click', function () {
            if (!pendingForm) {
                return;
            }

            confirmButton.disabled = true;
            confirmButton.textContent = 'Processing...';

            if (pendingForm.classList.contains('js-async-artwork-upload')) {
                const form = pendingForm;
                pendingForm = null;
                dialog.close();
                confirmButton.disabled = false;
                confirmButton.textContent = 'Yes, continue';
                submitArtworkUpload(form);
                return;
            }

            pendingForm.submit();
        });
    });
</script>
<script src="{{ asset('js/packing-completion-autosave.js') }}?v={{ filemtime(public_path('js/packing-completion-autosave.js')) }}"></script>
</body>
</html>
