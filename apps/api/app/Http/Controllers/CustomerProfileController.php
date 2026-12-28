<?php

namespace App\Http\Controllers;

use App\Http\Resources\CustomerAddressResource;
use App\Http\Resources\UserResource;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CustomerProfileController extends Controller
{
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load(['roles.permissions', 'permissions']));
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['prohibited'],
            'password' => ['prohibited'],
            'roles' => ['prohibited'],
            'permissions' => ['prohibited'],
            'store_id' => ['prohibited'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);
        $user->update(['name' => trim($validated['name'])]);

        return response()->json([
            'data' => new UserResource($user->load(['roles.permissions', 'permissions'])),
        ]);
    }

    public function addresses(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        $addresses = $user->customerAddresses()
            ->where('is_active', true)
            ->latest('id')
            ->get();

        return CustomerAddressResource::collection($addresses);
    }

    public function storeAddress(Request $request): JsonResponse
    {
        $validated = $this->validateAddress($request);
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        $address = DB::transaction(function () use ($user, $validated): CustomerAddress {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $hasDefaultAddress = $lockedUser->customerAddresses()
                ->where('is_active', true)
                ->where('is_default', true)
                ->exists();
            $makeDefault = $validated['is_default'] || ! $hasDefaultAddress;

            if ($makeDefault) {
                $lockedUser->customerAddresses()->where('is_active', true)->update(['is_default' => false]);
            }

            return $lockedUser->customerAddresses()->create([
                ...$validated,
                'is_default' => $makeDefault,
            ]);
        });

        return CustomerAddressResource::make($address)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function updateAddress(Request $request, CustomerAddress $address): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);
        abort_unless(
            $address->user_id === $user->id && $address->is_active,
            Response::HTTP_NOT_FOUND,
        );

        $validated = $this->validateAddress($request, partial: true);

        $address = DB::transaction(function () use ($user, $address, $validated): CustomerAddress {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedAddress = $lockedUser->customerAddresses()
                ->whereKey($address->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();
            $hasDefaultAddress = $lockedUser->customerAddresses()
                ->where('is_active', true)
                ->where('is_default', true)
                ->exists();
            $wasDefault = $lockedAddress->is_default;
            $requestedDefault = $validated['is_default'] ?? null;

            if ($requestedDefault === true) {
                $lockedUser->customerAddresses()
                    ->whereKeyNot($lockedAddress->id)
                    ->where('is_active', true)
                    ->update(['is_default' => false]);
                $validated['is_default'] = true;
            } elseif ($requestedDefault === false && ! $wasDefault && ! $hasDefaultAddress) {
                $validated['is_default'] = true;
            } elseif ($requestedDefault === null && ! $hasDefaultAddress) {
                $validated['is_default'] = true;
            }

            $lockedAddress->update($validated);

            if ($requestedDefault === false && $wasDefault) {
                $replacement = $lockedUser->customerAddresses()
                    ->whereKeyNot($lockedAddress->id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->first();

                if ($replacement !== null) {
                    $replacement->update(['is_default' => true]);
                } else {
                    $lockedAddress->update(['is_default' => true]);
                }
            }

            return $lockedAddress->refresh();
        });

        return CustomerAddressResource::make($address)->response();
    }

    public function destroyAddress(Request $request, CustomerAddress $address): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);
        abort_unless(
            $address->user_id === $user->id && $address->is_active,
            Response::HTTP_NOT_FOUND,
        );

        DB::transaction(function () use ($address, $user): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedAddress = $lockedUser->customerAddresses()
                ->whereKey($address->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();
            $wasDefault = $lockedAddress->is_default;
            $lockedAddress->update(['is_active' => false, 'is_default' => false]);

            $hasDefaultAddress = $lockedUser->customerAddresses()
                ->where('is_active', true)
                ->where('is_default', true)
                ->exists();

            if ($wasDefault || ! $hasDefaultAddress) {
                $replacement = $lockedUser->customerAddresses()
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->first();
                $replacement?->update(['is_default' => true]);
            }
        });

        return response()->noContent();
    }

    private function validateAddress(Request $request, bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];
        $validated = $request->validate([
            'label' => ['sometimes', 'nullable', 'string', 'max:50'],
            'recipient_name' => [...$required, 'string', 'max:120'],
            'address_line1' => [...$required, 'string', 'max:255'],
            'address_line2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => [...$required, 'string', 'max:120'],
            'state' => [...$required, 'string', 'max:120'],
            'postal_code' => [...$required, 'string', 'max:20'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['prohibited'],
            'user_id' => ['prohibited'],
        ]);

        if ($partial && $validated === []) {
            throw ValidationException::withMessages([
                'address' => 'Provide at least one address field to update.',
            ]);
        }

        if (array_key_exists('is_default', $validated)) {
            $validated['is_default'] = (bool) $validated['is_default'];
        }

        if (! $partial) {
            $validated['is_default'] = $validated['is_default'] ?? false;
            $validated['address_line2'] = $validated['address_line2'] ?? null;
            $validated['label'] = $validated['label'] ?? null;
        }

        return $validated;
    }
}
