<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SelectSession
{
    public function handle(Request $request, Closure $next)
    {
        $cookie = $request->is('api/admin', 'api/admin/*') ? 'ballmate_admin_session' : 'ballmate_session';
        config(['session.cookie' => $cookie]);
        app('session')->driver()->setName($cookie);

        return $next($request);
    }
}
