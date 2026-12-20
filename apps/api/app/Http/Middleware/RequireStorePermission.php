<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireStorePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $store = $request->route('store');

        abort_unless($store instanceof Store && $store->is_active, 404);

        $user = $request->user();

        abort_unless($user instanceof User && $user->hasPermissionTo($permission, $store), 403);

        return $next($request);
    }
}
