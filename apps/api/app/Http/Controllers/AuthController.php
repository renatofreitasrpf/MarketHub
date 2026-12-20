<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)],
            'device_name' => ['sometimes', 'string', 'max:100'],
            'roles' => ['prohibited'],
            'permissions' => ['prohibited'],
            'store_id' => ['prohibited'],
        ]);

        return DB::transaction(function () use ($validated): JsonResponse {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            return $this->tokenResponse(
                $user,
                $validated['device_name'] ?? 'web',
                Response::HTTP_CREATED,
            );
        });
    }

    public function login(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', $validated['email'])->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->tokenResponse($user, $validated['device_name'] ?? 'web');
    }

    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return response()->json(
                ['message' => 'Logout requires a personal access token.'],
                Response::HTTP_BAD_REQUEST,
            );
        }

        $token->delete();

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load(['roles.permissions', 'permissions']));
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        $request->merge([
            'email' => Str::lower(trim(is_string($email) ? $email : '')),
        ]);
    }

    private function tokenResponse(
        User $user,
        string $deviceName,
        int $status = Response::HTTP_OK,
    ): JsonResponse {
        $expiresAt = now()->addMinutes((int) config('sanctum.expiration', 43200));
        $token = $user->createToken($deviceName, ['*'], $expiresAt);
        $user->load(['roles.permissions', 'permissions']);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toISOString(),
            'user' => new UserResource($user),
        ], $status);
    }
}
