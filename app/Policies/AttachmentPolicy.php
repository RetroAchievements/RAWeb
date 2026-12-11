<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AttachmentPolicy
{
    use HandlesAuthorization;

    /**
     * Uploaders can always download their own attachments. Other users are
     * authorized through the attachable model's policy, failing closed for
     * unhandled attachable types.
     */
    public function download(User $user, Attachment $attachment): bool
    {
        if ($attachment->user_id === $user->id) {
            return true;
        }

        $attachable = $attachment->attachable;

        if ($attachable instanceof Ticket) {
            return $user->can('downloadAttachments', $attachable);
        }

        return false;
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        if ($user->hasAnyRole([Role::ADMINISTRATOR, Role::MODERATOR])) {
            return true;
        }

        if ($attachment->user_id !== $user->id) {
            return false;
        }

        $attachable = $attachment->attachable;

        if ($attachable instanceof Ticket) {
            return $attachable->state->isOpen();
        }

        return false;
    }
}
