<?php

declare(strict_types=1);

namespace App\Platform\Data;

use App\Support\Attachments\AttachmentFileName;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('AttachmentRules')]
class AttachmentRulesData extends Data
{
    public function __construct(
        public int $maxFileSizeBytes,
        public int $maxFiles,
        public int $uploadUrlLifetimeMinutes,
        /** @var string[] $fileNamePatterns */
        public array $fileNamePatterns,
        /** @var string[] $batterySaveFileNamePatterns */
        public array $batterySaveFileNamePatterns,
        /** @var string[] $archiveFileNamePatterns */
        public array $archiveFileNamePatterns,
    ) {
    }

    /**
     * Pass $maxFiles to override the attachable's default limit for a specific uploader.
     */
    public static function fromConfig(?int $maxFiles = null): self
    {
        return new self(
            maxFileSizeBytes: (int) config('attachments.max_file_size_bytes'),
            maxFiles: $maxFiles ?? (int) config('attachments.max_files_per_attachable'),
            uploadUrlLifetimeMinutes: (int) config('attachments.upload_url_lifetime_minutes'),
            fileNamePatterns: AttachmentFileName::patterns(),
            batterySaveFileNamePatterns: AttachmentFileName::batterySavePatterns(),
            archiveFileNamePatterns: AttachmentFileName::archivePatterns(),
        );
    }
}
