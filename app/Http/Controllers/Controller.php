<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    /**
     * Get the currently authenticated user.
     */
    protected function getAuthUser(): User
    {
        $user = Auth::user();
        assert($user instanceof User);
        
        return $user;
    }
}
