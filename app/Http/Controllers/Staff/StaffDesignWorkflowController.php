<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\DesignJob;
use App\Models\DesignJobEvent;
use App\Services\Design\ApproveArtworkService;
use App\Services\Design\CreateArtworkVersionService;
use App\Services\Design\MarkDesignReadyService;
use App\Services\Design\ResumeDesignAfterCorrectionService;
use App\Services\Design\StartDesignJobService;
use App\Services\Design\SyncOrderDesignStatusService;
use App\Services\Design\WatermarkArtworkPreviewService;
use App\Services\Printing\InitializePrintJobsForOrderService;
use App\Services\Printing\SyncOrderPrintStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StaffDesignWorkflowController extends Controller
{
    public function start(
        Request $request,
        DesignJob $designJob,
        StartDesignJobService $service,
        SyncOrderDesignStatusService $sync
    ): RedirectResponse {
        $this->authorizeAssignedDesigner($request, $designJob);
        $startedBothPackages = false;

        try {
            DB::transaction(function () use ($request, $designJob, $service, $sync, &$startedBothPackages): void {
                $order = $designJob->order()->lockForUpdate()->firstOrFail();
                $orderDesignJobs = DesignJob::query()
                    ->where('order_id', $order->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                $clickedDesignJob = $orderDesignJobs->firstWhere('id', $designJob->id);

                abort_unless($clickedDesignJob !== null, 404);

                $startedBothPackages = (int) $order->package_count === 2
                    && $orderDesignJobs->count() === 2
                    && $orderDesignJobs->every(fn (DesignJob $job): bool => $job->assigned_user_id === $request->user()->id
                        && in_array($job->status, ['READY_FOR_DESIGN', 'DESIGN_IN_PROGRESS'], true)
                    );
                $jobsToStart = $startedBothPackages
                    ? $orderDesignJobs
                    : collect([$clickedDesignJob]);

                foreach ($jobsToStart as $job) {
                    $service->start($job, $request->user());
                }

                $sync->sync($order);
            });
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'design_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            $startedBothPackages
                ? 'Design work started successfully for both packages.'
                : 'Design work started successfully.'
        );
    }

    public function resumeCorrection(
        Request $request,
        DesignJob $designJob,
        ResumeDesignAfterCorrectionService $service,
        SyncOrderDesignStatusService $sync
    ): RedirectResponse {
        $this->authorizeAssignedDesigner($request, $designJob);

        try {
            $service->resume(
                $designJob,
                $request->user()
            );
            $sync->sync($designJob->order);
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'design_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            'Correction work resumed successfully.'
        );
    }

    public function markReady(
        Request $request,
        DesignJob $designJob,
        MarkDesignReadyService $service,
        SyncOrderDesignStatusService $sync,
        ApproveArtworkService $approve,
        InitializePrintJobsForOrderService $initializePrintJobs,
        SyncOrderPrintStatusService $syncPrintStatus
    ): RedirectResponse {
        $this->authorizeAssignedDesigner($request, $designJob);

        try {
            $service->markReady(
                $designJob,
                $request->user()
            );
            $approve->approve($designJob->fresh(), $request->user());
            $order = $sync->sync($designJob->order);

            if (in_array($order->status, ['DESIGN_APPROVED', 'PAID'], true)) {
                $initializePrintJobs->initialize($order);

                if ($order->status === 'PAID') {
                    $syncPrintStatus->sync($order);
                }
            }
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'design_job' => $exception->getMessage(),
            ]);
        }

        return back()->with(
            'status',
            'Design marked as done.'
        );
    }

    public function uploadArtwork(
        Request $request,
        DesignJob $designJob,
        CreateArtworkVersionService $service,
        WatermarkArtworkPreviewService $watermark
    ): RedirectResponse|JsonResponse {
        $this->authorizeAssignedDesigner($request, $designJob);

        $this->normalizeArtworkFiles($request);

        $validated = $request->validate([
            'source_artwork' => ['required', 'array', 'min:1', 'max:20'],
            'source_artwork.*' => ['required', 'file', 'mimes:psd,pdf', 'max:307200'],
            'customer_preview' => ['required', 'array', 'min:1', 'max:20'],
            'customer_preview.*' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:20480'],
            'banner_preview' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:20480'],
            'banting_preview' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:20480'],
            'internal_note' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ], [
            'source_artwork.*.uploaded' => 'The source file could not be uploaded. Ensure it is within the server file-size limit.',
            'source_artwork.*.max' => 'Each PSD or PDF source file must be 300 MB or smaller.',
            'customer_preview.*.uploaded' => 'The internal preview could not be uploaded. Ensure it is within the server file-size limit.',
            'banner_preview.uploaded' => 'The banner preview could not be uploaded. Ensure it is within the server file-size limit.',
            'banting_preview.uploaded' => 'The bunting preview could not be uploaded. Ensure it is within the server file-size limit.',
        ]);

        /*
         * Reject invalid lifecycle state before writing anything
         * to private storage.
         */
        $designJob->refresh();

        if ($designJob->status !== 'DESIGN_IN_PROGRESS') {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => "Artwork can only be added while design job {$designJob->id} is DESIGN_IN_PROGRESS.",
                ], 422);
            }

            return back()->withErrors([
                'design_job' => "Artwork can only be added while design job {$designJob->id} is DESIGN_IN_PROGRESS.",
            ]);
        }

        $diskName = 'local';
        $disk = Storage::disk($diskName);

        /*
         * A UUID directory prevents overwrite/race conditions.
         * Version number remains controlled exclusively by
         * CreateArtworkVersionService.
         */
        $directory = implode('/', [
            'artworks',
            (string) $designJob->order_id,
            $this->safeSide($designJob->side),
            (string) Str::uuid(),
        ]);

        $storedPaths = [];

        try {
            $sourceFiles = $this->storeFileCollection(
                $validated['source_artwork'],
                $directory,
                'source',
                $storedPaths
            );
            $previewFiles = $this->storeFileCollection(
                $validated['customer_preview'],
                $directory,
                'preview',
                $storedPaths,
                $watermark
            );
            if (! empty($validated['banner_preview'])) {
                $previewFiles = [...$previewFiles, ...$this->storeFileCollection([$validated['banner_preview']], $directory, 'banner-preview', $storedPaths, $watermark, 'BANNER', 2.0)];
            }
            if (! empty($validated['banting_preview'])) {
                $previewFiles = [...$previewFiles, ...$this->storeFileCollection([$validated['banting_preview']], $directory, 'banting-preview', $storedPaths, $watermark, 'BANTING', .5)];
            }
            $primarySource = $sourceFiles[0];
            $primaryPreview = $previewFiles[0];

            $artwork = $service->create(
                $designJob,
                [
                    'storage_disk' => $diskName,
                    'storage_path' => $primarySource['path'],
                    'original_filename' => $primarySource['original_name'],
                    'mime_type' => $primarySource['mime_type'],
                    'file_size_bytes' => $primarySource['size'],
                    'checksum_sha256' => $primarySource['checksum_sha256'],
                    'source_files' => $sourceFiles,
                    'preview_storage_path' => $primaryPreview['path'],
                    'preview_files' => $previewFiles,
                    'internal_note' => $validated['internal_note'] ?? null,
                ],
                $request->user()
            );
        } catch (Throwable $exception) {
            /*
             * Filesystem is outside the database transaction.
             * Remove anything written by this request if DB/service
             * creation fails.
             */
            $disk->delete($storedPaths);

            if ($exception instanceof RuntimeException) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => $exception->getMessage()], 422);
                }

                return back()->withErrors([
                    'design_job' => $exception->getMessage(),
                ]);
            }

            report($exception);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Artwork could not be uploaded. Please try again.',
                ], 422);
            }

            return back()->withErrors([
                'design_job' => 'Artwork could not be uploaded. Please try again.',
            ]);
        }

        $message = count($validated['source_artwork']) === 1 && count($validated['customer_preview']) === 1
            ? "Artwork version {$artwork->version_number} uploaded successfully."
            : "Artwork version {$artwork->version_number} uploaded successfully with "
                .count($validated['source_artwork']).' source file(s) and '
                .count($validated['customer_preview']).' preview file(s).';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'job_id' => $designJob->id,
                'version_number' => $artwork->version_number,
            ]);
        }

        return back()->with('status', $message);
    }

    public function uploadProductFiles(Request $request, DesignJob $designJob): RedirectResponse
    {
        $this->authorizeAssignedDesigner($request, $designJob);
        abort_unless($designJob->status === 'DESIGN_IN_PROGRESS' && ! $designJob->order->isAssignmentLocked(), 409);
        $labels = ['arrow_kanan' => 'Arrow Kanan', 'arrow_kiri' => 'Arrow Kiri', 'banting' => 'Banting', 'banner' => 'Banner', 'kad_depan' => 'Kad Depan', 'kad_belakang' => 'Kad Belakang', 'wooden_hanger' => 'Wooden Hanger'];
        $rules = ['files' => ['required', 'array', 'min:1']];
        foreach ($labels as $key => $label) {
            $rules['files.'.$key] = $key === 'wooden_hanger'
                ? ['sometimes', 'file', 'mimes:psd', 'extensions:psd', 'max:307200']
                : ['sometimes', 'file', 'mimes:jpg,jpeg', 'extensions:jpg,jpeg', 'max:20480'];
        }
        $validated = $request->validate($rules);
        $files = array_intersect_key($validated['files'], $labels);
        if ($files === []) {
            throw ValidationException::withMessages(['files' => 'Select at least one design file.']);
        }
        $paths = [];
        try {
            DB::transaction(function () use ($designJob, $request, $files, $labels, &$paths): void {
                $job = DesignJob::query()->whereKey($designJob->id)->lockForUpdate()->firstOrFail();
                $this->authorizeAssignedDesigner($request, $job);
                abort_unless($job->status === 'DESIGN_IN_PROGRESS' && ! $job->order->isAssignmentLocked(), 409);
                foreach ($files as $key => $file) {
                    $path = $file->store('design-product-files/'.$job->id, 'local');
                    if (! is_string($path) || $path === '') {
                        throw new RuntimeException('Unable to store the design file.');
                    }
                    $paths[] = $path;
                    $job->events()->create(['event_type' => 'DESIGN_PRODUCT_FILE_UPLOADED', 'actor_user_id' => $request->user()->id, 'occurred_at' => now(), 'metadata' => ['type' => $key, 'label' => $labels[$key], 'path' => $path, 'original_name' => basename($file->getClientOriginalName())]]);
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return back()->with('status', 'Design files uploaded successfully.');
    }

    public function downloadProductFile(Request $request, DesignJob $designJob, DesignJobEvent $event): StreamedResponse
    {
        $this->authorizeAssignedDesigner($request, $designJob);
        abort_unless($event->design_job_id === $designJob->id && $event->event_type === 'DESIGN_PRODUCT_FILE_UPLOADED', 404);
        $path = data_get($event->metadata, 'path');
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, basename((string) data_get($event->metadata, 'original_name', 'design-file')), ['X-Content-Type-Options' => 'nosniff']);
    }

    private function normalizeArtworkFiles(Request $request): void
    {
        foreach (['source_artwork', 'customer_preview'] as $field) {
            $file = $request->files->get($field);

            if ($file instanceof UploadedFile) {
                $request->files->set($field, [$file]);
            }
        }
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<int, string>  $storedPaths
     * @return array<int, array<string, int|string>>
     */
    private function storeFileCollection(
        array $files,
        string $directory,
        string $prefix,
        array &$storedPaths,
        ?WatermarkArtworkPreviewService $watermark = null,
        string $artworkType = 'CARD',
        float $targetRatio = 2 / 3
    ): array {
        $disk = Storage::disk('local');
        $storedFiles = [];

        foreach (array_values($files) as $index => $file) {
            $filename = $prefix.($index === 0 ? '' : '-'.($index + 1))
                .'.'.strtolower($file->extension());
            $path = $disk->putFileAs(
                $directory,
                $file,
                $filename
            );

            if ($path === false) {
                throw new RuntimeException("Unable to store {$prefix} artwork file.");
            }

            $checksum = hash_file('sha256', $file->getRealPath());

            if ($checksum === false) {
                throw new RuntimeException("Unable to calculate {$prefix} artwork checksum.");
            }

            $storedPaths[] = $path;
            $watermarkedPath = null;

            if ($watermark !== null) {
                $watermarkedPath = $watermark->create(
                    $path,
                    $directory.'/'.$prefix.'-watermarked-'.($index + 1).'.jpg',
                    $targetRatio
                );

                if ($watermarkedPath !== null) {
                    $storedPaths[] = $watermarkedPath;
                }
            }

            $storedFiles[] = [
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
                'checksum_sha256' => $checksum,
                'watermarked_path' => $watermarkedPath,
                'watermark_version' => $watermarkedPath === null ? null : WatermarkArtworkPreviewService::VERSION,
                'artwork_type' => $artworkType,
            ];
        }

        return $storedFiles;
    }

    private function authorizeAssignedDesigner(
        Request $request,
        DesignJob $designJob
    ): void {
        abort_unless(
            $designJob->assigned_user_id === $request->user()->id,
            404
        );
    }

    private function safeSide(?string $side): string
    {
        $side = strtoupper(trim((string) $side));

        return in_array(
            $side,
            ['LELAKI', 'PEREMPUAN'],
            true
        )
            ? $side
            : 'UNKNOWN';
    }
}
