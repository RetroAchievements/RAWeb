<?php

declare(strict_types=1);

return [
    // 150 MiB. New 3DS save states from Azahar can exceed 100 MiB. Their theoretical worst case is over 200 MiB.
    'max_file_size_bytes' => (int) env('ATTACHMENTS_MAX_FILE_SIZE_BYTES', 157_286_400),

    // Limit per attachable record (today always a single ticket), not per uploading user.
    'max_files_per_attachable' => (int) env('ATTACHMENTS_MAX_FILES_PER_ATTACHABLE', 5),

    'upload_url_lifetime_minutes' => (int) env('ATTACHMENTS_UPLOAD_URL_LIFETIME_MINUTES', 15),

    'download_url_lifetime_minutes' => (int) env('ATTACHMENTS_DOWNLOAD_URL_LIFETIME_MINUTES', 5),

    // After this duration, pending uploads that are not accepted by the server/bucket get discarded.
    'pending_lifetime_hours' => (int) env('ATTACHMENTS_PENDING_LIFETIME_HOURS', 24),
];
