<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements CanResetPasswordContract
{
    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function customerAddresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function cashRegisterShifts(): HasMany
    {
        return $this->hasMany(CashRegisterShift::class, 'cashier_id');
    }

    public function posSales(): HasMany
    {
        return $this->hasMany(PosSale::class, 'cashier_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)
            ->withPivot('store_id')
            ->withTimestamps();
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)
            ->withPivot('store_id')
            ->withTimestamps();
    }

    public function hasPermissionTo(string $permission, ?Store $store = null): bool
    {
        $directPermission = $this->permissions()
            ->where('permissions.name', $permission);

        $this->constrainToStore($directPermission, 'permission_user', $store);

        if ($directPermission->exists()) {
            return true;
        }

        $rolePermission = $this->roles()
            ->whereHas('permissions', fn (Builder $query) => $query->where('permissions.name', $permission));

        $this->constrainToStore($rolePermission, 'role_user', $store);

        return $rolePermission->exists();
    }

    public function hasRole(string $role, ?Store $store = null): bool
    {
        $assignment = $this->roles()->where('roles.slug', $role);
        $this->constrainToStore($assignment, 'role_user', $store);

        return $assignment->exists();
    }

    /**
     * @return Collection<int, array{name: string, store_id: int|null}>
     */
    public function effectivePermissionGrants(): Collection
    {
        $this->loadMissing(['permissions', 'roles.permissions']);

        $direct = $this->permissions->map(fn (Permission $permission): array => [
            'name' => $permission->name,
            'store_id' => $permission->pivot->store_id,
        ]);

        $fromRoles = $this->roles->flatMap(fn (Role $role) => $role->permissions->map(
            fn (Permission $permission): array => [
                'name' => $permission->name,
                'store_id' => $role->pivot->store_id,
            ],
        ));

        return collect($direct->all())
            ->merge($fromRoles->all())
            ->unique(fn (array $grant): string => $grant['name'].'|'.($grant['store_id'] ?? 'global'))
            ->sortBy(fn (array $grant): string => sprintf('%012d|%s', $grant['store_id'] ?? 0, $grant['name']))
            ->values();
    }

    private function constrainToStore(BelongsToMany $assignments, string $pivotTable, ?Store $store): void
    {
        if ($store === null) {
            $assignments->whereNull("{$pivotTable}.store_id");

            return;
        }

        $assignments->where(function (Builder $query) use ($pivotTable, $store): void {
            $query->whereNull("{$pivotTable}.store_id")
                ->orWhere("{$pivotTable}.store_id", $store->id);
        });
    }
}
