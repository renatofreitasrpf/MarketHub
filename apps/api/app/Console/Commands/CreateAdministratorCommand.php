<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateAdministratorCommand extends Command
{
    protected $signature = 'markethub:admin:create {--bootstrap : Read credentials from environment variables}';

    protected $description = 'Create an administrator account without storing credentials in the repository.';

    public function handle(): int
    {
        $administrator = Role::query()->where('slug', 'administrator')->first();

        if ($administrator === null) {
            $this->error('Administrator role is missing. Run php artisan db:seed first.');

            return self::FAILURE;
        }

        $credentials = $this->option('bootstrap')
            ? $this->bootstrapCredentials()
            : [
                'name' => trim((string) $this->ask('Full name')),
                'email' => Str::lower(trim((string) $this->ask('Email address'))),
                'password' => (string) $this->secret('Password (minimum 12 characters)'),
                'password_confirmation' => (string) $this->secret('Confirm password'),
            ];

        if ($this->option('bootstrap')) {
            $existingAdministrator = User::query()
                ->where('email', $credentials['email'])
                ->first();

            if ($existingAdministrator?->hasRole('administrator')) {
                $this->info('Administrator bootstrap already completed.');

                return self::SUCCESS;
            }
        }

        $validator = Validator::make($credentials, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(12)],
            'password_confirmation' => ['required', 'same:password'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($credentials, $administrator): User {
            $user = User::create([
                'name' => $credentials['name'],
                'email' => $credentials['email'],
                'password' => $credentials['password'],
            ]);

            $user->roles()->attach($administrator->id, ['store_id' => null]);

            return $user;
        });

        $this->info("Administrator account created for {$user->email}.");

        return self::SUCCESS;
    }

    /**
     * @return array{name: string, email: string, password: string, password_confirmation: string}
     */
    private function bootstrapCredentials(): array
    {
        $password = (string) env('MARKETHUB_BOOTSTRAP_ADMIN_PASSWORD', '');

        return [
            'name' => trim((string) env('MARKETHUB_BOOTSTRAP_ADMIN_NAME', '')),
            'email' => Str::lower(trim((string) env('MARKETHUB_BOOTSTRAP_ADMIN_EMAIL', ''))),
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }
}
