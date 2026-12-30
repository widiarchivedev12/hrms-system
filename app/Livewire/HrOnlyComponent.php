<?php

namespace App\Livewire;

use App\Enums\UserRole;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Base for HR and owner pages. Every request to the component, including
 * action calls, is refused for other roles, backing up the route's `role` middleware.
 */
abstract class HrOnlyComponent extends Component
{
    public function boot(): void
    {
        abort_unless(Auth::user()?->hasRole(UserRole::Hr, UserRole::Owner), 403);
    }
}
