<?php

declare(strict_types=1);

namespace App\Platform\Data;

use App\Data\UserData;
use App\Models\Attachment;
use App\Models\User;
use App\Platform\Enums\AttachmentKind;
use Carbon\Carbon;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('Attachment')]
class AttachmentData extends Data
{
    public function __construct(
        public int $id,
        public AttachmentKind $kind,
        public string $fileName,
        public int $sizeBytes,
        public ?UserData $uploader,
        public Carbon $createdAt,
        public ?EmulatorData $emulator,
        public ?string $emulatorVersion,
        public ?string $emulatorCore,
        public bool $canDelete,
    ) {
    }

    public static function fromAttachment(Attachment $attachment, User $currentUser): self
    {
        return new self(
            id: $attachment->id,
            kind: $attachment->kind,
            fileName: $attachment->file_name,
            sizeBytes: $attachment->size_bytes,
            uploader: $attachment->user ? UserData::fromUser($attachment->user)->include('isGone') : null,
            createdAt: $attachment->created_at,
            emulator: $attachment->emulator ? EmulatorData::fromEmulator($attachment->emulator) : null,
            emulatorVersion: $attachment->emulator_version,
            emulatorCore: $attachment->emulator_core,
            canDelete: $currentUser->can('delete', $attachment),
        );
    }
}
