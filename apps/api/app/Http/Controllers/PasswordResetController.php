<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Symfony\Component\HttpFoundation\Response;

class PasswordResetController extends Controller
{
    public function sendResetLink(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        if (! $this->recoveryIsAvailable()) {
            return response()->json([
                'message' => 'A recuperação por e-mail está temporariamente indisponível.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        Password::sendResetLink($validated);

        return response()->json([
            'message' => 'Se houver uma conta com este endereço, enviaremos um link para redefinir a senha.',
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);

        $status = Password::reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Não foi possível redefinir a senha. Solicite um novo link e tente novamente.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'message' => 'Senha redefinida com sucesso. Faça login novamente.',
        ]);
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        $request->merge([
            'email' => Str::lower(trim(is_string($email) ? $email : '')),
        ]);
    }

    private function recoveryIsAvailable(): bool
    {
        if (in_array(config('app.env'), ['local', 'testing'], true)) {
            return true;
        }

        $mailer = config('mail.default');
        $unsafeMailer = in_array($mailer, ['log', 'array'], true)
            || ($mailer === 'failover'
                && in_array('log', config('mail.mailers.failover.mailers', []), true));

        $frontendUrl = config('app.frontend_url');
        $parts = is_string($frontendUrl) ? parse_url($frontendUrl) : false;
        $validFrontendUrl = is_array($parts)
            && isset($parts['scheme'], $parts['host'])
            && in_array($parts['scheme'], ['http', 'https'], true)
            && $parts['scheme'] === 'https';

        return ! $unsafeMailer
            && $validFrontendUrl;
    }
}
