<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;

/**
 * There is no "Remember me" (Admin review, December 2026): it signed people straight back in after
 * the idle limit had ended their session. A remember cookie from before still sits in browsers for
 * years, so it is refused here, whatever token it carries: every sign-in needs the password.
 */
class NoRememberUserProvider extends EloquentUserProvider
{
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        return null;
    }
}
