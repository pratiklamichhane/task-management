<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    public function update(User $user, Comment $comment): bool
    {
        $comment->loadMissing('issue');

        return $user->can('view', $comment->issue)
            && ($comment->user_id === $user->id || $user->isManager());
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $this->update($user, $comment);
    }
}
