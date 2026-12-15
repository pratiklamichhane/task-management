<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        $attachment->loadMissing('issue');

        return $user->can('view', $attachment->issue);
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return $user->can('view', $attachment->issue)
            && ($attachment->user_id === $user->id || $user->isManager());
    }
}
