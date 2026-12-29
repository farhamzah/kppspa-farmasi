<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;

class StartSession extends \Illuminate\Session\Middleware\StartSession
{
    protected function storeCurrentUrl(Request $request, $session)
    {
        // Header image requests are not page navigation or form return destinations.
        if ($request->routeIs('profile.avatar.show', 'profile.core-avatar.show')) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
