<?php

declare(strict_types=1);

namespace App\Platform\Controllers;

use App\Http\Controller;
use App\Models\Attachment;
use App\Models\User;
use App\Support\Attachments\AttachmentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AttachmentController extends Controller
{
    /**
     * Redirect to a short-lived signed URL so file downloads bypass the app server.
     * Also log the download in the activity log.
     */
    public function download(Request $request, Attachment $attachment, AttachmentStorage $storage): RedirectResponse
    {
        $this->authorize('download', $attachment);

        /** @var User $user */
        $user = $request->user();

        // We intentionally skip virus scanning.
        // This log can be used to tell us who downloaded a file if a bad upload is ever found.
        activity()
            ->causedBy($user)
            ->performedOn($attachment)
            ->event('downloaded')
            ->log('downloaded');

        return redirect()->away($storage->signDownloadUrl($attachment->storage_key, $attachment->file_name));
    }
}
