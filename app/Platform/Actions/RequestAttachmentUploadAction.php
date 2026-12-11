<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Attachment;
use App\Models\PendingAttachment;
use App\Models\User;
use App\Support\Attachments\AttachmentStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Creates a pending attachment and returns a presigned upload URL.
 * Authorization is handled by the caller before invoking this action.
 */
class RequestAttachmentUploadAction
{
    public function __construct(
        private readonly AttachmentStorage $storage,
    ) {
    }

    /**
     * @return array{uploadId: int, uploadUrl: string}
     *
     * @throws ValidationException
     */
    public function execute(Model $attachable, User $uploader, string $fileName, int $sizeBytes): array
    {
        $attachmentCount = Attachment::whereMorphedTo('attachable', $attachable)->count();

        // Count active pending uploads across all users toward the limit,
        // ignoring ones whose signed URL has already expired.
        $activePendingCount = PendingAttachment::whereMorphedTo('attachable', $attachable)
            ->where('created_at', '>', now()->subMinutes((int) config('attachments.upload_url_lifetime_minutes')))
            ->count();

        if ($attachmentCount + $activePendingCount >= (int) config('attachments.max_files_per_attachable')) {
            throw ValidationException::withMessages(['upload' => 'file_limit_reached']);
        }

        $pendingAttachment = PendingAttachment::create([
            'user_id' => $uploader->id,
            'attachable_type' => $attachable->getMorphClass(),
            'attachable_id' => $attachable->getKey(),
            'file_name' => $fileName,
            'size_bytes' => $sizeBytes,
            'expires_at' => now()->addHours((int) config('attachments.pending_lifetime_hours')),
        ]);

        return [
            'uploadId' => $pendingAttachment->id,
            'uploadUrl' => $this->storage->signUploadUrl($this->storage->pendingKey($pendingAttachment->id)),
        ];
    }
}
