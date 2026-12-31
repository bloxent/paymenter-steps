<?php

namespace Paymenter\Extensions\Others\BloxentSteps;

use App\Models\User;

class StepsPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxsteps.view');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxsteps.update');
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
