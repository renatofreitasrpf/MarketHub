<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeRoleController extends Controller
{
    public function update(Request $request, Store $store, User $employee): UserResource
    {
        abort_unless($store->is_active, 404);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $validated = $request->validate([
            'roles' => ['present', 'array', 'max:4'],
            'roles.*' => ['required', 'string', 'distinct', Rule::exists('roles', 'slug')],
        ]);

        $roles = Role::query()
            ->with('permissions')
            ->whereIn('slug', $validated['roles'])
            ->get();

        foreach ($roles as $role) {
            if (
                $role->slug === 'administrator'
                && ! $actor->hasPermissionTo('staff.administer', $store)
            ) {
                abort(403);
            }

            foreach ($role->permissions as $permission) {
                if (! $actor->hasPermissionTo($permission->name, $store)) {
                    abort(403);
                }
            }
        }

        DB::transaction(function () use ($employee, $roles, $store): void {
            $timestamp = now();

            DB::table('role_user')
                ->where('user_id', $employee->id)
                ->where('store_id', $store->id)
                ->delete();

            if ($roles->isNotEmpty()) {
                DB::table('role_user')->insert(
                    $roles->map(fn (Role $role): array => [
                        'role_id' => $role->id,
                        'user_id' => $employee->id,
                        'store_id' => $store->id,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ])->all(),
                );
            }
        });

        return new UserResource($employee->load(['roles.permissions', 'permissions']));
    }
}
