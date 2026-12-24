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
            if ($validated['is_default']) {
                $user->customerAddresses()->where('is_active', true)->update(['is_default' => false]);
            }

            $isFirstAddress = ! $user->customerAddresses()->where('is_active', true)->exists();

            return $user->customerAddresses()->create([
                ...$validated,
                'is_default' => $validated['is_default'] || $isFirstAddress,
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

        $validated = $this->validateAddress($request);

        DB::transaction(function () use ($user, $address, $validated): void {
            if ($validated['is_default']) {
                $user->customerAddresses()
                    ->whereKeyNot($address->id)
                    ->where('is_active', true)
                    ->update(['is_default' => false]);
            }

            $address->update($validated);
        });

        return CustomerAddressResource::make($address->refresh())->response();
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
            $wasDefault = $address->is_default;
            $address->update(['is_active' => false, 'is_default' => false]);

            if ($wasDefault) {
                $replacement = $user->customerAddresses()
                    ->where('is_active', true)
                    ->first();
                $replacement?->update(['is_default' => true]);
            }
        });

        return response()->noContent();
    }

    private function validateAddress(Request $request): array
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['required', 'string', 'max:120'],
            'postal_code' => ['required', 'string', 'max:20'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['prohibited'],
            'user_id' => ['prohibited'],
        ]);

        $validated['is_default'] = $validated['is_default'] ?? false;
        $validated['address_line2'] = $validated['address_line2'] ?? null;
        $validated['label'] = $validated['label'] ?? null;

        return $validated;
    }
}
