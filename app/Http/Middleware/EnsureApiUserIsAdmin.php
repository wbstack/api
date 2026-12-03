<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiUserIsAdmin {
    public function handle(Request $request, Closure $next): Response {
        $user = $request->user();
        if (!is_null($user) && $user->is_admin === 1) {
            return $next($request);
        }

        abort(401, 'Admin Access required.');
    }
}
