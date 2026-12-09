<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function manageMember(User $actor, User $target): bool
    {
        return $actor->isAdmin()
            && $actor->id !== $target->id
            && $target->role === 'member';
    }
}
