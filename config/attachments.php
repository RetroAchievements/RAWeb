<?php

declare(strict_types=1);

return [
    // 150 MiB. Some PS2 save states exceed 100 MB.
    'max_file_size_bytes' => (int) env('ATTACHMENTS_MAX_FILE_SIZE_BYTES', 157_286_400),

    'max_files_per_owner' => (int) env('ATTACHMENTS_MAX_FILES_PER_OWNER', 5),

    'upload_url_lifetime_minutes' => (int) env('ATTACHMENTS_UPLOAD_URL_LIFETIME_MINUTES', 15),

    'download_url_lifetime_minutes' => (int) env('ATTACHMENTS_DOWNLOAD_URL_LIFETIME_MINUTES', 5),

    // After this duration, pending uploads that are not accepted by the server/bucket get discarded.
    'pending_lifetime_hours' => (int) env('ATTACHMENTS_PENDING_LIFETIME_HOURS', 24),
];
