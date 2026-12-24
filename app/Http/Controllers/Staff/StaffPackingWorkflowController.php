<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\PackingJob;
use App\Models\PackingJobItem;
use App\Models\PackingJobProof;
use App\Models\User;
use App\Services\Fulfilment\CompleteCourierFulfilmentService;
use App\Services\Fulfilment\InitializeFulfilmentJobForOrderService;
use App\Services\Fulfilment\MarkPickupCollectedService;
use App\Services\Packing\BuildPackingChecklistService;
use App\Services\Packing\MarkPackingJobPackedService;
use App\Services\Packing\StartPackingService;
use App\Services\Packing\VerifyPackingItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StaffPackingWorkflowController extends Controller
{
    public function saveChecklistDraft(
        Request $request,
        PackingJob $packingJob,
        BuildPackingChecklistService $checklistBuilder,
    ): JsonResponse {
        $validated = $request->validate([
            'key' => ['required', 'string', 'size:64'],
            'checked' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $packingJob, $checklistBuilder, $validated): void {
            $job = PackingJob::query()->whereKey($packingJob->id)->lockForUpdate()->firstOrFail();
            $this->authorizePackingOperation($request, $job);

            $confirmation = $job->events()
                ->whereIn('event_type', ['PACKING_STARTED', 'PACKING_CHECKLIST_CONFIRMED'])
                ->latest('id')
                ->first();

            abort_unless(
                $job->status === 'READY_FOR_PACKING'
                    || ($job->status === 'PACKING' && empty($confirmation?->metadata['package_checklist'])),
                409,
                'This checklist can no longer be edited.',
            );

            $validKeys = array_column($checklistBuilder->build($job->order), 'key');
            abort_unless(in_array($validated['key'], $validKeys, true), 422, 'The package items have changed. Reload this order.');

            $savedKeys = array_values(array_intersect($job->checklist_draft ?? [], $validKeys));

            if ($validated['checked']) {
                if (! in_array($validated['key'], $savedKeys, true)) {
                    $savedKeys[] = $validated['key'];
                }
            } else {
                $savedKeys = array_values(array_diff($savedKeys, [$validated['key']]));
            }

            $job->update(['checklist_draft' => $savedKeys]);
        });

        return response()->json(['saved' => true]);
    }

    public function updateCompletionDraft(Request $request, PackingJob $packingJob): JsonResponse
    {
        $this->authorizePackingOperation($request, $packingJob);

        $validated = $request->validate([
            'progress_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'customer_visible' => ['sometimes', 'boolean'],
            'courier_provider' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $packingJob, $validated): void {
            $job = PackingJob::query()->whereKey($packingJob->id)->lockForUpdate()->firstOrFail();
            $this->authorizePackingOperation($request, $job);

            abort_unless(
                in_array($job->status, ['READY_FOR_PACKING', 'PACKING', 'PACKED'], true),
                409,
                'This packing draft can no longer be edited.'
            );

            $job->update([
                'completion_draft' => array_replace($job->completion_draft ?? [], $validated),
            ]);
        });

        return response()->json(['saved' => true]);
    }

    public function storeCompletionDraftProofs(Request $request, PackingJob $packingJob): JsonResponse
    {
        $this->authorizePackingOperation($request, $packingJob);
        abort_unless(
            in_array($packingJob->status, ['READY_FOR_PACKING', 'PACKING'], true),
            409,
            'Packing photos can no longer be added.'
        );

        $validated = $request->validate([
            'packing_proofs' => ['required', 'array', 'min:1', 'max:10'],
            'packing_proofs.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'packing_proofs.max' => 'You may save up to 10 packing photos.',
            'packing_proofs.*.image' => 'Packing proof files must be images.',
            'packing_proofs.*.max' => 'Each packing photo must not exceed 10 MB.',
        ]);

        $storedProofs = [];

        try {
            foreach ($validated['packing_proofs'] as $proof) {
                $proofPath = $proof->store("packing-drafts/{$packingJob->id}", 'local');

                if (! is_string($proofPath) || $proofPath === '') {
                    throw new RuntimeException('A packing photo could not be stored.');
                }

                $storedProofs[] = [
                    'id' => (string) Str::uuid(),
                    'uploaded_by_user_id' => $request->user()->id,
                    'storage_path' => $proofPath,
                    'original_name' => basename($proof->getClientOriginalName()),
                    'mime_type' => $proof->getMimeType() ?: 'application/octet-stream',
                ];
            }

            DB::transaction(function () use ($request, $packingJob, $storedProofs): void {
                $job = PackingJob::query()->whereKey($packingJob->id)->lockForUpdate()->firstOrFail();
                $this->authorizePackingOperation($request, $job);

                abort_unless(
                    in_array($job->status, ['READY_FOR_PACKING', 'PACKING'], true),
                    409,
                    'Packing photos can no longer be added.'
                );

                $draft = $job->completion_draft ?? [];
                $existingProofs = array_values($draft['proofs'] ?? []);

                if (count($existingProofs) + count($storedProofs) > 10) {
                    throw ValidationException::withMessages([
                        'packing_proofs' => 'You may save up to 10 packing photos.',
                    ]);
                }

                $draft['proofs'] = [...$existingProofs, ...$storedProofs];
                $job->update(['completion_draft' => $draft]);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_column($storedProofs, 'storage_path'));

            throw $exception;
        }

        return response()->json([
            'saved' => true,
            'proofs' => array_map(
                fn (array $proof): array => $this->completionDraftProofResponse($request, $packingJob, $proof),
                $storedProofs,
            ),
        ]);
    }

    public function showCompletionDraftProof(
        Request $request,
        PackingJob $packingJob,
        string $proofKey,
    ): StreamedResponse {
        $this->authorizePackingOperation($request, $packingJob);

        $proof = collect($packingJob->completion_draft['proofs'] ?? [])
            ->firstWhere('id', $proofKey);

        abort_unless(is_array($proof), 404);

        $path = $proof['storage_path'] ?? null;
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response(
            $path,
            basename($proof['original_name'] ?? 'packing-proof'),
            [
                'Content-Type' => $proof['mime_type'] ?? 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function destroyCompletionDraftProof(
        Request $request,
        PackingJob $packingJob,
        string $proofKey,
    ): JsonResponse {
        $proofPath = DB::transaction(function () use ($request, $packingJob, $proofKey): string {
            $job = PackingJob::query()->whereKey($packingJob->id)->lockForUpdate()->firstOrFail();
            $this->authorizePackingOperation($request, $job);

            abort_unless(
                in_array($job->status, ['READY_FOR_PACKING', 'PACKING'], true),
                409,
                'Packing photos can no longer be removed.'
            );

            $draft = $job->completion_draft ?? [];
            $proofs = array_values($draft['proofs'] ?? []);
            $proof = collect($proofs)->firstWhere('id', $proofKey);

            abort_unless(is_array($proof) && is_string($proof['storage_path'] ?? null), 404);

            $draft['proofs'] = array_values(array_filter(
                $proofs,
                fn (array $candidate): bool => ($candidate['id'] ?? null) !== $proofKey,
            ));
            $job->update(['completion_draft' => $draft]);

            return $proof['storage_path'];
        });

        Storage::disk('local')->delete($proofPath);

        return response()->json(['deleted' => true]);
    }

    public function showProof(
        Request $request,
        PackingJob $packingJob
    ): StreamedResponse {
        $user = $request->user();

        abort_unless(
            $user->isOperationManagement()
                || ($user->hasStaffRole(User::ROLE_OM)
                    && $packingJob->assigned_user_id === $user->id),
            404
        );

        $path = $packingJob->proof_storage_path;

        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response(
            $path,
            $packingJob->proof_original_name ?? 'packing-proof',
            ['Content-Type' => $packingJob->proof_mime_type ?? 'application/octet-stream']
        );
    }

    public function showProofFile(
        Request $request,
        PackingJob $packingJob,
        PackingJobProof $packingJobProof,
    ): StreamedResponse {
        $user = $request->user();

        abort_unless(
            $user->isOperationManagement()
                || ($user->hasStaffRole(User::ROLE_OM)
                    && $packingJob->assigned_user_id === $user->id),
            404,
        );

        abort_unless($packingJobProof->packing_job_id === $packingJob->id, 404);

        $path = $packingJobProof->storage_path;

        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response(
            $path,
            $packingJobProof->original_name,
            [
                'Content-Type' => $packingJobProof->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function start(
        Request $request,
        PackingJob $packingJob,
        StartPackingService $service,
        BuildPackingChecklistService $checklistBuilder,
    ): RedirectResponse {
        $this->authorizePackingOperation($request, $packingJob);
        $checklist = [];
        $confirmation = $packingJob->events()->whereIn('event_type', ['PACKING_STARTED', 'PACKING_CHECKLIST_CONFIRMED'])->latest('id')->first();
        if ($packingJob->status === 'READY_FOR_PACKING'
            || ($packingJob->status === 'PACKING' && empty($confirmation?->metadata['package_checklist']))) {
            $checklist = $checklistBuilder->build($packingJob->order);
            if ($checklist === []) {
                return back()->withErrors(['packing_job' => 'No package items are configured. Complete the package quantities before starting packing.']);
            }
            $rules = ['packing_checks' => ['required', 'array']];
            foreach ($checklist as $check) {
                $rules['packing_checks.'.$check['key']] = ['required', 'accepted'];
            }
            $request->validate($rules, [
                'packing_checks.required' => 'Check every package item before starting packing.',
                'packing_checks.*.required' => 'Check every package item before starting packing.',
                'packing_checks.*.accepted' => 'Check every package item before starting packing.',
            ]);
        }

        try {
            $service->start(
                $packingJob,
                $request->user(),
                $checklist,
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'packing_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            'Packing started successfully.'
        );
    }

    public function verifyItem(
        Request $request,
        PackingJob $packingJob,
        PackingJobItem $packingItem,
        VerifyPackingItemService $service
    ): RedirectResponse {
        $this->authorizePackingOperation($request, $packingJob);

        abort_unless(
            $packingItem->packing_job_id === $packingJob->id,
            404
        );

        try {
            $service->verify(
                $packingItem,
                $request->user()
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'packing_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            'Packing item confirmed.'
        );
    }

    public function markPacked(
        Request $request,
        PackingJob $packingJob,
        MarkPackingJobPackedService $service,
        InitializeFulfilmentJobForOrderService $initializeFulfilment,
    ): RedirectResponse {
        $this->authorizePackingOperation($request, $packingJob);
        $packingJob->load('order.fulfilment');

        $isCourier = $packingJob->order->fulfilment?->method === 'COURIER';

        $validated = $request->validate([
            'courier_provider' => [$isCourier ? 'nullable' : 'exclude', 'required_with:tracking_number', 'string', 'max:255'],
            'tracking_number' => [$isCourier ? 'nullable' : 'exclude', 'required_with:courier_provider', 'string', 'max:255'],
            'packing_proofs' => [
                'nullable',
                'array',
                'max:10',
            ],
            'packing_proofs.*' => [
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
            'packing_proof' => [
                $isCourier ? 'nullable' : 'exclude',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
        ], [
            'packing_proofs.max' => 'You may save up to 10 packing photos.',
            'packing_proofs.*.image' => 'Packing proof files must be images.',
            'packing_proofs.*.max' => 'Each packing photo must not exceed 10 MB.',
            'packing_proof.image' => 'Packing proof must be an image file.',
            'packing_proof.max' => 'Packing proof must not exceed 10 MB.',
        ]);

        $proofUploads = array_values($validated['packing_proofs'] ?? []);

        if (isset($validated['packing_proof'])) {
            $proofUploads[] = $validated['packing_proof'];
        }

        $draftProofs = array_values($packingJob->completion_draft['proofs'] ?? []);
        foreach ($draftProofs as $draftProof) {
            if (! is_string($draftProof['storage_path'] ?? null)
                || ! Storage::disk('local')->exists($draftProof['storage_path'])) {
                throw ValidationException::withMessages([
                    'packing_proofs' => 'A saved packing photo is no longer available. Upload it again.',
                ]);
            }
        }

        $proofCount = count($draftProofs) + count($proofUploads);
        if ($proofCount === 0) {
            throw ValidationException::withMessages([
                'packing_proofs' => 'Upload at least one photo of the packed items.',
            ]);
        }

        if ($proofCount > 10) {
            throw ValidationException::withMessages([
                'packing_proofs' => 'You may save up to 10 packing photos.',
            ]);
        }

        $storedProofs = [];

        try {
            foreach ($proofUploads as $proof) {
                $proofPath = $proof->store(
                    "packing-proofs/{$packingJob->id}",
                    'local',
                );

                if (! is_string($proofPath) || $proofPath === '') {
                    throw new RuntimeException('A packing photo could not be stored.');
                }

                $storedProofs[] = [
                    'file' => $proof,
                    'path' => $proofPath,
                ];
            }

            DB::transaction(function () use (
                $packingJob,
                $service,
                $initializeFulfilment,
                $request,
                $draftProofs,
                $storedProofs,
                $validated,
                $isCourier
            ) {
                $proofRecords = [];

                foreach ($draftProofs as $draftProof) {
                    $packingJob->proofs()->create([
                        'uploaded_by_user_id' => $draftProof['uploaded_by_user_id'] ?? $request->user()->id,
                        'storage_path' => $draftProof['storage_path'],
                        'original_name' => $draftProof['original_name'],
                        'mime_type' => $draftProof['mime_type'],
                    ]);

                    $proofRecords[] = [
                        'path' => $draftProof['storage_path'],
                        'original_name' => $draftProof['original_name'],
                        'mime_type' => $draftProof['mime_type'],
                    ];
                }

                foreach ($storedProofs as $storedProof) {
                    $proof = $storedProof['file'];
                    $proofMetadata = [
                        'path' => $storedProof['path'],
                        'original_name' => basename($proof->getClientOriginalName()),
                        'mime_type' => $proof->getMimeType() ?: 'application/octet-stream',
                    ];

                    $packingJob->proofs()->create([
                        'uploaded_by_user_id' => $request->user()->id,
                        'storage_path' => $proofMetadata['path'],
                        'original_name' => $proofMetadata['original_name'],
                        'mime_type' => $proofMetadata['mime_type'],
                    ]);

                    $proofRecords[] = $proofMetadata;
                }

                if ($proofRecords !== []) {
                    $primaryProof = $proofRecords[0];

                    $packingJob->update([
                        'proof_storage_path' => $primaryProof['path'],
                        'proof_original_name' => $primaryProof['original_name'],
                        'proof_mime_type' => $primaryProof['mime_type'],
                        'completion_draft' => array_replace(
                            $packingJob->completion_draft ?? [],
                            ['proofs' => []],
                        ),
                    ]);
                }

                $packedJob = $service->markPacked(
                    $packingJob,
                    $request->user()
                );

                $fulfilmentJob = $initializeFulfilment->initialize(
                    $packedJob->order()->firstOrFail()
                );

                if ($isCourier && filled($validated['courier_provider'] ?? null)) {
                    $fulfilmentJob->update([
                        'courier_provider' => $validated['courier_provider'],
                        'tracking_number' => $validated['tracking_number'],
                    ]);
                }
            });
        } catch (RuntimeException $exception) {
            Storage::disk('local')->delete(array_column($storedProofs, 'path'));

            return back()->withErrors([
                'packing_job' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_column($storedProofs, 'path'));

            throw $exception;
        }

        return back()->with(
            'status',
            'Packing completed successfully.'
        );
    }

    public function completeCourier(
        Request $request,
        PackingJob $packingJob,
        CompleteCourierFulfilmentService $service,
    ): RedirectResponse {
        $this->authorizeAssignedPackingStaff($request, $packingJob);

        $packingJob->load(['order.fulfilment', 'order.fulfilmentJob']);

        $validated = $request->validate([
            'packing_proof' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
            'courier_provider' => [
                'required',
                'string',
                'max:255',
            ],
            'tracking_number' => [
                'required',
                'string',
                'max:255',
            ],
            'complete' => [
                'required',
                'accepted',
            ],
        ], [
            'packing_proof.required' => 'A photo of the parcel with its tracking label is required.',
            'packing_proof.image' => 'Courier proof must be an image file.',
            'packing_proof.max' => 'Courier proof must not exceed 10 MB.',
            'courier_provider.required' => 'Please enter the courier name.',
            'tracking_number.required' => 'Please enter the tracking number.',
            'complete.required' => 'Please mark COMPLETE before closing the order.',
            'complete.accepted' => 'Please mark COMPLETE before closing the order.',
        ]);

        $fulfilmentJob = $packingJob->order->fulfilmentJob;

        if (! $fulfilmentJob) {
            return back()->withErrors([
                'packing_job' => 'A fulfilment job is not yet available for this order.',
            ]);
        }

        if ($fulfilmentJob->method !== 'COURIER') {
            return back()->withErrors([
                'packing_job' => 'Courier completion is only allowed for COURIER orders.',
            ]);
        }

        if ($fulfilmentJob->status === 'COMPLETED') {
            return back()->with(
                'status',
                'Courier fulfilment already completed.'
            );
        }

        $proof = $validated['packing_proof'];

        $proofPath = $proof->store(
            "packing-proofs/{$packingJob->id}",
            'local'
        );

        try {
            DB::transaction(function () use (
                $packingJob,
                $fulfilmentJob,
                $service,
                $request,
                $validated,
                $proof,
                $proofPath
            ) {
                $packingJob->update([
                    'proof_storage_path' => $proofPath,
                    'proof_original_name' => basename(
                        $proof->getClientOriginalName()
                    ),
                    'proof_mime_type' => $proof->getMimeType(),
                ]);

                $service->complete(
                    $fulfilmentJob,
                    $validated['courier_provider'],
                    $validated['tracking_number'],
                    $request->user()
                );

                $draft = $packingJob->completion_draft ?? [];
                if (($draft['courier_provider'] ?? null) === $validated['courier_provider']
                    && ($draft['tracking_number'] ?? null) === $validated['tracking_number']) {
                    unset($draft['courier_provider'], $draft['tracking_number']);
                    $packingJob->update(['completion_draft' => $draft]);
                }
            });
        } catch (RuntimeException $exception) {
            Storage::disk('local')->delete($proofPath);

            return back()->withErrors([
                'packing_job' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($proofPath);
            throw $exception;
        }

        return back()->with(
            'status',
            'Handover to the courier completed successfully.'
        );
    }

    public function collectPickup(
        Request $request,
        PackingJob $packingJob,
        MarkPickupCollectedService $service,
    ): RedirectResponse {
        $this->authorizeAssignedPackingStaff($request, $packingJob);

        $packingJob->load(['order.fulfilment', 'order.fulfilmentJob']);

        $validated = $request->validate([
            'completion_reference' => [
                'nullable',
                'string',
                'max:255',
            ],
            'complete' => [
                'required',
                'accepted',
            ],
        ], [
            'complete.required' => 'Please mark COMPLETE before closing the order.',
            'complete.accepted' => 'Please mark COMPLETE before closing the order.',
        ]);

        $fulfilmentJob = $packingJob->order->fulfilmentJob;

        if (! $fulfilmentJob) {
            return back()->withErrors([
                'packing_job' => 'A fulfilment job is not yet available for this order.',
            ]);
        }

        if ($fulfilmentJob->method !== 'PICKUP') {
            return back()->withErrors([
                'packing_job' => 'Pickup completion is only allowed for PICKUP orders.',
            ]);
        }

        try {
            $service->collect(
                $fulfilmentJob,
                $validated['completion_reference'] ?? null,
                $request->user()
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'packing_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            'Customer pickup completed successfully.'
        );
    }

    /**
     * @param  array{id: string, original_name: string}  $proof
     * @return array{id: string, name: string, show_url: string, delete_url: string}
     */
    private function completionDraftProofResponse(
        Request $request,
        PackingJob $packingJob,
        array $proof,
    ): array {
        $routePrefix = $request->routeIs('admin.*') ? 'admin.' : 'staff.';
        $routeParameters = [
            'packingJob' => $packingJob,
            'proofKey' => $proof['id'],
        ];

        return [
            'id' => $proof['id'],
            'name' => $proof['original_name'],
            'show_url' => route($routePrefix.'packing-jobs.completion-draft.proofs.show', $routeParameters),
            'delete_url' => route($routePrefix.'packing-jobs.completion-draft.proofs.destroy', $routeParameters),
        ];
    }

    private function authorizePackingOperation(
        Request $request,
        PackingJob $packingJob
    ): void {
        abort_unless(
            $request->user()->role === User::ROLE_OM
                || $packingJob->assigned_user_id === $request->user()->id
                || ($packingJob->assigned_user_id === null && $request->user()->isOperationManagement()),
            404
        );
    }

    private function authorizeAssignedPackingStaff(
        Request $request,
        PackingJob $packingJob
    ): void {
        abort_unless(
            $packingJob->assigned_user_id === $request->user()->id
                || ($packingJob->assigned_user_id === null && $request->user()->isOperationManagement()),
            404
        );
    }
}
