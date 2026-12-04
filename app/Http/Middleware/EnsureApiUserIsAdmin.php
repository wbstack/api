<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiUserIsAdmin {
    public function handle(Request $request, Closure $next): Response {
        if ($request->user()?->is_admin === 1) {
            return $next($request);
        }

        abort(403, 'Admin permission required');
    }
}
