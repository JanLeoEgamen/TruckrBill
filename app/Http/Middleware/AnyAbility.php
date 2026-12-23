<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

// `any-ability:a,b,c`: the person may do at least one of them. Laravel's own `can:` middleware reads a second name as a model,
// and spatie's `permission:` only knows real permissions, so a page that mixes permissions with the approvals of the
// approval matrix (App\Support\Approvals) uses this one. A guest is sent to sign in by the `auth` group before it.
class AnyAbility
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        abort_unless($request->user() && Gate::forUser($request->user())->any($abilities), 403);

        return $next($request);
    }
}
