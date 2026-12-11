<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Attachment;
use App\Models\PendingAttachment;
use App\Models\User;
use App\Platform\Enums\AttachmentKind;
use App\Support\Attachments\AttachmentStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Finalizes a pending upload into a persisted attachment.
 * Upload permission is checked when requesting the upload URL.
 * This action verifies ownership and the attachable match, and
 * it also enforces the file limits again under a lock.
 */
class RegisterAttachmentUploadAction
{
    public function __construct(
        private readonly AttachmentStorage $storage,
    ) {
    }

    /**
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function execute(
        Model $attachable,
        User $uploader,
        int $uploadId,
        AttachmentKind $kind,
        ?int $emulatorId = null,
        ?string $emulatorVersion = null,
        ?string $emulatorCore = null,
        bool $shouldLimitUploaderToOneFile = false,
    ): Attachment {
        $pendingAttachment = PendingAttachment::whereMorphedTo('attachable', $attachable)
            ->where('user_id', $uploader->id)
            ->findOrFail($uploadId);

        if ($pendingAttachment->expires_at->isPast()) {
            throw ValidationException::withMessages(['upload' => 'upload_expired']);
        }

        $pendingKey = $this->storage->pendingKey($pendingAttachment->id);
        $uploadedObject = $this->validateUploadedObject($attachable, $pendingAttachment, $pendingKey);

        // Copy to a unique key per attempt so a rollback cannot delete another concurrent registration's object.
        $finalKey = $this->storage->newFinalKey();

        try {
            $this->storage->copyPendingToFinal(
                $pendingKey,
                $finalKey,
                $uploadedObject['etag'],
                $pendingAttachment->file_name,
            );

            $attachment = DB::transaction(function () use ($attachable, $uploader, $pendingAttachment, $kind, $finalKey, $uploadedObject, $emulatorId, $emulatorVersion, $emulatorCore, $shouldLimitUploaderToOneFile) {
                $lockedPendingAttachment = PendingAttachment::whereKey($pendingAttachment->id)->lockForUpdate()->first();
                if ($lockedPendingAttachment === null) {
                    // A concurrent request already finalized this pending upload.
                    throw (new ModelNotFoundException())->setModel(PendingAttachment::class, $pendingAttachment->id);
                }

                $attachable->newQuery()->whereKey($attachable->getKey())->lockForUpdate()->firstOrFail();

                $attachmentCount = Attachment::whereMorphedTo('attachable', $attachable)->count();
                if ($attachmentCount >= (int) config('attachments.max_files_per_attachable')) {
                    throw ValidationException::withMessages(['upload' => 'file_limit_reached']);
                }

                if (
                    $shouldLimitUploaderToOneFile
                    && Attachment::whereMorphedTo('attachable', $attachable)->where('user_id', $uploader->id)->exists()
                ) {
                    throw ValidationException::withMessages(['upload' => 'file_limit_reached']);
                }

                $attachment = Attachment::create([
                    'attachable_type' => $attachable->getMorphClass(),
                    'attachable_id' => $attachable->getKey(),
                    'user_id' => $uploader->id,
                    'kind' => $kind,
                    'storage_key' => $finalKey,
                    'file_name' => $pendingAttachment->file_name,
                    'size_bytes' => $uploadedObject['sizeBytes'],
                    'etag' => $uploadedObject['etag'],
                    'emulator_id' => $emulatorId,
                    'emulator_version' => $emulatorVersion,
                    'emulator_core' => $emulatorCore,
                ]);

                $lockedPendingAttachment->delete();

                return $attachment;
            });
        } catch (Throwable $e) {
            // Don't let some cleanup failure mask the original exception.
            try {
                $this->storage->delete($finalKey);
            } catch (Throwable $cleanupError) {
                report($cleanupError);
            }

            throw $e;
        }

        // Bucket lifecycle rules already clean up orphaned pending objects.
        try {
            $this->storage->delete($pendingKey);
        } catch (Throwable $e) {
            report($e);
        }

        return $attachment;
    }

    /**
     * Presigned PUT URLs cannot enforce file size - we check the uploaded object directly.
     * We also reject a file whose bytes are already attached to the same attachable.
     *
     * @return array{sizeBytes: int, etag: string}
     *
     * @throws ValidationException
     */
    private function validateUploadedObject(Model $attachable, PendingAttachment $pendingAttachment, string $pendingKey): array
    {
        $uploadedObject = $this->storage->head($pendingKey);
        if ($uploadedObject === null) {
            throw ValidationException::withMessages(['upload' => 'upload_missing']);
        }

        $sizeBytes = $uploadedObject['sizeBytes'];
        if ($sizeBytes === 0 || $sizeBytes > (int) config('attachments.max_file_size_bytes')) {
            Log::warning('Rejected attachment upload due to invalid file size.', [
                'uploaderId' => $pendingAttachment->user_id,
                'attachableType' => $attachable->getMorphClass(),
                'attachableId' => $attachable->getKey(),
                'sizeBytes' => $sizeBytes,
            ]);

            $this->rejectUpload($pendingAttachment, $pendingKey, $sizeBytes === 0 ? 'file_empty' : 'file_too_large');
        }

        // Matching ETags mean matching bytes. This catches a re-upload of the same file.
        $isAlreadyAttached = Attachment::whereMorphedTo('attachable', $attachable)
            ->where('etag', $uploadedObject['etag'])
            ->exists();
        if ($isAlreadyAttached) {
            $this->rejectUpload($pendingAttachment, $pendingKey, 'file_already_attached');
        }

        return $uploadedObject;
    }

    /**
     * Deletes the pending upload right away, which frees its slot toward the attachable's file limit.
     *
     * @throws ValidationException
     */
    private function rejectUpload(PendingAttachment $pendingAttachment, string $pendingKey, string $errorCode): never
    {
        $this->storage->delete($pendingKey);
        $pendingAttachment->delete();

        throw ValidationException::withMessages(['upload' => $errorCode]);
    }
}
