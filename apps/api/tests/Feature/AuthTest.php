<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    public function test_customer_can_update_profile_and_manage_addresses(): void
    {
        $customer = User::factory()->create([
            'name' => 'Cliente Original',
            'email' => 'profile@example.com',
        ]);
        $token = $customer->createToken('browser')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/auth/profile', ['name' => 'Cliente Atualizado'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Cliente Atualizado');

        $first = $this->withToken($token)
            ->postJson('/api/v1/auth/addresses', [
                'label' => 'Casa',
                'recipient_name' => 'Cliente Atualizado',
                'address_line1' => 'Rua das Flores, 123',
                'address_line2' => 'Apto 10',
                'city' => 'São Paulo',
                'state' => 'SP',
                'postal_code' => '01000-000',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_default', true);

        $second = $this->withToken($token)
            ->postJson('/api/v1/auth/addresses', [
                'label' => 'Trabalho',
                'recipient_name' => 'Cliente Atualizado',
                'address_line1' => 'Av. Paulista, 1000',
                'city' => 'São Paulo',
                'state' => 'SP',
                'postal_code' => '01310-100',
                'is_default' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $first->json('data.id'),
            'is_default' => false,
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/auth/addresses')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->json('data.id'));

        $this->withToken($token)
            ->deleteJson('/api/v1/auth/addresses/'.$second->json('data.id'))
            ->assertNoContent();

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $first->json('data.id'),
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/auth/addresses')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_customer_cannot_manage_another_users_address(): void
    {
        $owner = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $address = $owner->customerAddresses()->create([
            'recipient_name' => 'Dono Original',
            'address_line1' => 'Rua Privada, 10',
            'city' => 'Recife',
            'state' => 'PE',
            'postal_code' => '50000-000',
            'is_default' => true,
        ]);
        $token = $otherCustomer->createToken('browser')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/auth/addresses/'.$address->id, [
                'recipient_name' => 'Tentativa indevida',
                'address_line1' => 'Rua Incorreta',
                'city' => 'Recife',
                'state' => 'PE',
                'postal_code' => '50000-001',
            ])
            ->assertNotFound();

        $this->withToken($token)
            ->deleteJson('/api/v1/auth/addresses/'.$address->id)
            ->assertNotFound();

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $address->id,
            'recipient_name' => 'Dono Original',
            'is_active' => true,
        ]);
    }

    public function test_unauthenticated_api_requests_without_accept_header_return_json(): void
    {
        $this->get('/api/v1/auth/addresses')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->get('/api/user')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_customer_can_partially_update_an_address_without_clearing_its_default(): void
    {
        $customer = User::factory()->create();
        $token = $customer->createToken('browser')->plainTextToken;
        $defaultAddress = $customer->customerAddresses()->create([
            'recipient_name' => 'Cliente',
            'address_line1' => 'Rua das Flores, 123',
            'city' => 'São Paulo',
            'state' => 'SP',
            'postal_code' => '01000-000',
            'is_default' => true,
        ]);
        $otherAddress = $customer->customerAddresses()->create([
            'recipient_name' => 'Cliente',
            'address_line1' => 'Av. Paulista, 1000',
            'city' => 'São Paulo',
            'state' => 'SP',
            'postal_code' => '01310-100',
            'is_default' => false,
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/auth/addresses/'.$defaultAddress->id, ['label' => 'Casa'])
            ->assertOk()
            ->assertJsonPath('data.label', 'Casa')
            ->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $defaultAddress->id,
            'label' => 'Casa',
            'is_default' => true,
        ]);
        $this->assertDatabaseHas('customer_addresses', [
            'id' => $otherAddress->id,
            'is_default' => false,
        ]);
    }

    public function test_customer_cannot_leave_active_addresses_without_a_default(): void
    {
        $customer = User::factory()->create();
        $token = $customer->createToken('browser')->plainTextToken;
        $defaultAddress = $customer->customerAddresses()->create([
            'recipient_name' => 'Cliente',
            'address_line1' => 'Rua das Flores, 123',
            'city' => 'São Paulo',
            'state' => 'SP',
            'postal_code' => '01000-000',
            'is_default' => true,
        ]);
        $otherAddress = $customer->customerAddresses()->create([
            'recipient_name' => 'Cliente',
            'address_line1' => 'Av. Paulista, 1000',
            'city' => 'São Paulo',
            'state' => 'SP',
            'postal_code' => '01310-100',
            'is_default' => false,
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/auth/addresses/'.$defaultAddress->id, ['is_default' => false])
            ->assertOk()
            ->assertJsonPath('data.is_default', false);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $otherAddress->id,
            'is_default' => true,
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/auth/addresses/'.$otherAddress->id, ['is_default' => 0])
            ->assertOk()
            ->assertJsonPath('data.is_default', false);

        $this->assertSame(
            1,
            $customer->customerAddresses()->where('is_active', true)->where('is_default', true)->count(),
        );
    }

    public function test_customer_address_patch_requires_at_least_one_field(): void
    {
        $customer = User::factory()->create();
        $token = $customer->createToken('browser')->plainTextToken;
        $address = $customer->customerAddresses()->create([
            'recipient_name' => 'Cliente',
            'address_line1' => 'Rua das Flores, 123',
            'city' => 'São Paulo',
            'state' => 'SP',
            'postal_code' => '01000-000',
            'is_default' => true,
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/auth/addresses/'.$address->id, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('address');
    }

    public function test_database_rejects_two_active_default_addresses_for_one_customer(): void
    {
        $customer = User::factory()->create();
        $attributes = [
            'recipient_name' => 'Cliente',
            'address_line1' => 'Rua das Flores, 123',
            'city' => 'São Paulo',
            'state' => 'SP',
            'postal_code' => '01000-000',
            'is_default' => true,
        ];

        $customer->customerAddresses()->create($attributes);

        $this->expectException(QueryException::class);
        $customer->customerAddresses()->create([
            ...$attributes,
            'address_line1' => 'Av. Paulista, 1000',
        ]);
    }

    public function test_customer_can_register_and_authenticate_without_receiving_staff_access(): void
    {
        $this->travelTo(now()->startOfSecond());
        $expectedExpiry = now()->addDays(30)->toISOString();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ada Customer',
            'email' => 'ADA@example.com',
            'password' => 'StrongCustomerPassword2026',
            'password_confirmation' => 'StrongCustomerPassword2026',
            'device_name' => 'storefront',
        ]);

        $response->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.email', 'ada@example.com')
            ->assertJsonPath('user.roles', [])
            ->assertJsonPath('user.permissions', []);

        $this->assertSame($expectedExpiry, $response->json('expires_at'));
        $this->assertArrayNotHasKey('password', $response->json('user'));
        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);

        $token = $response->json('access_token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'ada@example.com');
    }

    public function test_public_registration_rejects_role_and_permission_assignment(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Admin Impersonator',
            'email' => 'customer@example.com',
            'password' => 'StrongCustomerPassword2026',
            'password_confirmation' => 'StrongCustomerPassword2026',
            'roles' => ['administrator'],
            'permissions' => ['staff.administer'],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_normalizes_email_and_returns_a_generic_error_for_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'ada@example.com',
            'password' => 'StrongCustomerPassword2026',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ADA@EXAMPLE.COM',
            'password' => 'StrongCustomerPassword2026',
            'device_name' => 'browser',
        ])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.email', 'ada@example.com');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'missing@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized()
            ->assertExactJson(['message' => 'The provided credentials are incorrect.']);
    }

    public function test_login_is_rate_limited_by_email_and_ip(): void
    {
        foreach (range(1, 5) as $attempt) {
            $email = $attempt % 2 === 0
                ? ' ATTEMPTS@EXAMPLE.COM '
                : 'attempts@example.com';

            $this->postJson('/api/v1/auth/login', [
                'email' => $email,
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'attempts@example.com',
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    public function test_password_reset_request_uses_a_generic_response_and_sends_a_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ada@example.com']);

        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => ' ADA@EXAMPLE.COM ',
        ]);

        $response->assertOk()->assertExactJson([
            'message' => 'Se houver uma conta com este endereço, enviaremos um link para redefinir a senha.',
        ]);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'missing@example.com',
        ])->assertOk()->assertExactJson($response->json());
    }

    public function test_password_reset_requests_are_rate_limited_by_email_and_ip(): void
    {
        Notification::fake();

        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/v1/auth/forgot-password', [
                'email' => 'missing@example.com',
            ])->assertOk();
        }

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'missing@example.com',
        ])->assertTooManyRequests();
    }

    public function test_password_reset_email_links_target_the_frontend_application(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://renatofreitasrpf.github.io/MarketHub/']);
        $user = User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $message = $notification->toMail($user);
            $query = [];
            parse_str((string) parse_url($message->actionUrl, PHP_URL_QUERY), $query);

            return parse_url($message->actionUrl, PHP_URL_PATH) === '/MarketHub/'
                && ($query['email'] ?? null) === $user->email
                && is_string($query['token'] ?? null)
                && $query['token'] !== '';
        });
    }

    public function test_password_reset_updates_the_password_and_revokes_existing_tokens(): void
    {
        $user = User::factory()->create(['password' => 'OldStrongPassword2026']);
        $firstToken = $user->createToken('browser')->plainTextToken;
        $user->createToken('second-device');
        $resetToken = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => 'NewStrongPassword2026',
            'password_confirmation' => 'NewStrongPassword2026',
        ])->assertOk()->assertExactJson([
            'message' => 'Senha redefinida com sucesso. Faça login novamente.',
        ]);

        $this->assertTrue(Hash::check('NewStrongPassword2026', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->withToken($firstToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_invalid_password_reset_tokens_return_a_generic_error(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'ada@example.com',
            'token' => 'invalid-token',
            'password' => 'NewStrongPassword2026',
            'password_confirmation' => 'NewStrongPassword2026',
        ])->assertUnprocessable()->assertExactJson([
            'message' => 'Não foi possível redefinir a senha. Solicite um novo link e tente novamente.',
        ]);
    }

    public function test_production_does_not_log_password_reset_links(): void
    {
        Notification::fake();
        config([
            'app.env' => 'production',
            'app.frontend_url' => 'https://renatofreitasrpf.github.io/MarketHub/',
            'mail.default' => 'log',
        ]);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'ada@example.com',
        ])->assertServiceUnavailable()->assertExactJson([
            'message' => 'A recuperação por e-mail está temporariamente indisponível.',
        ]);

        config([
            'mail.default' => 'smtp',
            'app.frontend_url' => 'http://renatofreitasrpf.github.io/MarketHub/',
        ]);
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'another@example.com',
        ])->assertServiceUnavailable()->assertExactJson([
            'message' => 'A recuperação por e-mail está temporariamente indisponível.',
        ]);

        config([
            'mail.default' => 'failover',
            'mail.mailers.failover.mailers' => ['smtp', 'log'],
            'app.frontend_url' => 'https://renatofreitasrpf.github.io/MarketHub/',
        ]);
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'failover@example.com',
        ])->assertServiceUnavailable()->assertExactJson([
            'message' => 'A recuperação por e-mail está temporariamente indisponível.',
        ]);

        Notification::assertNothingSent();
    }

    public function test_registration_is_rate_limited_by_ip(): void
    {
        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/v1/auth/register', [
                'name' => 'Customer '.$attempt,
                'email' => 'customer'.$attempt.'@example.com',
                'password' => 'StrongCustomerPassword2026',
                'password_confirmation' => 'StrongCustomerPassword2026',
            ])->assertCreated();
        }

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Customer Four',
            'email' => 'customer4@example.com',
            'password' => 'StrongCustomerPassword2026',
            'password_confirmation' => 'StrongCustomerPassword2026',
        ])->assertTooManyRequests();
    }

    public function test_logout_revokes_only_the_current_personal_access_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('browser')->plainTextToken;
        $user->createToken('second-device');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_permissions_are_inherited_from_roles_and_scoped_to_store(): void
    {
        $this->seed(AccessControlSeeder::class);

        $firstStore = Store::create(['name' => 'Central', 'slug' => 'central']);
        $secondStore = Store::create(['name' => 'North', 'slug' => 'north']);
        $user = User::factory()->create();
        $stockkeeper = Role::query()->where('slug', 'stockkeeper')->firstOrFail();

        $user->roles()->attach($stockkeeper->id, ['store_id' => $firstStore->id]);
        $directPermission = Permission::query()->where('name', 'reports.view')->firstOrFail();
        $user->permissions()->attach($directPermission->id, ['store_id' => $secondStore->id]);

        $this->assertTrue($user->hasPermissionTo('inventory.manage', $firstStore));
        $this->assertFalse($user->hasPermissionTo('inventory.manage', $secondStore));
        $this->assertTrue($user->hasPermissionTo('reports.view', $secondStore));
        $this->assertFalse($user->hasPermissionTo('reports.view', $firstStore));
        $this->assertFalse(Gate::forUser($user)->allows('inventory.manage'));
    }

    public function test_access_control_seeder_is_idempotent(): void
    {
        $this->seed(AccessControlSeeder::class);
        $this->seed(AccessControlSeeder::class);

        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('permissions', 10);
    }

    public function test_store_manager_can_assign_lesser_roles_but_not_administrator(): void
    {
        $this->seed(AccessControlSeeder::class);

        $store = Store::create(['name' => 'Central', 'slug' => 'central']);
        $otherStore = Store::create(['name' => 'North', 'slug' => 'north']);
        $manager = User::factory()->create();
        $managerRole = Role::query()->where('slug', 'manager')->firstOrFail();
        $manager->roles()->attach($managerRole->id, ['store_id' => $store->id]);
        $employee = User::factory()->create();

        $this->withToken($manager->createToken('manager')->plainTextToken)
            ->putJson("/api/v1/stores/{$store->slug}/employees/{$employee->id}/roles", [
                'roles' => ['stockkeeper'],
            ])
            ->assertOk()
            ->assertJsonPath('data.roles.0.slug', 'stockkeeper')
            ->assertJsonFragment([
                'name' => 'inventory.manage',
                'store_id' => $store->id,
            ]);

        $this->assertTrue($employee->fresh()->hasRole('stockkeeper', $store));
        $this->assertFalse($employee->fresh()->hasRole('stockkeeper', $otherStore));

        $this->withToken($manager->createToken('manager-second')->plainTextToken)
            ->putJson("/api/v1/stores/{$store->slug}/employees/{$employee->id}/roles", [
                'roles' => ['administrator'],
            ])
            ->assertForbidden();

        $this->withToken($manager->createToken('manager-third')->plainTextToken)
            ->putJson("/api/v1/stores/{$otherStore->slug}/employees/{$employee->id}/roles", [
                'roles' => ['attendant'],
            ])
            ->assertForbidden();

        $this->assertTrue($employee->fresh()->hasRole('stockkeeper', $store));
        $this->assertFalse($employee->fresh()->hasRole('administrator', $store));
    }

    public function test_bootstrap_command_creates_an_admin_without_committing_credentials(): void
    {
        $this->seed(AccessControlSeeder::class);

        $this->artisan('markethub:admin:create')
            ->expectsQuestion('Full name', 'Ada Administrator')
            ->expectsQuestion('Email address', 'ADMIN@example.com')
            ->expectsQuestion('Password (minimum 12 characters)', 'StrongAdminPassword2026')
            ->expectsQuestion('Confirm password', 'StrongAdminPassword2026')
            ->assertSuccessful();

        $administrator = User::query()->where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('StrongAdminPassword2026', $administrator->password));
        $this->assertTrue($administrator->hasRole('administrator'));
        $this->assertTrue($administrator->hasPermissionTo('staff.administer'));
        $this->assertTrue(Gate::forUser($administrator)->allows('staff.administer'));
    }

    public function test_bootstrap_command_creates_an_admin_from_environment_without_prompts(): void
    {
        $this->seed(AccessControlSeeder::class);

        $credentials = [
            'MARKETHUB_BOOTSTRAP_ADMIN_NAME' => 'Ada Administrator',
            'MARKETHUB_BOOTSTRAP_ADMIN_EMAIL' => 'ADMIN@example.com',
            'MARKETHUB_BOOTSTRAP_ADMIN_PASSWORD' => 'StrongAdminPassword2026',
        ];

        foreach ($credentials as $key => $value) {
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        try {
            $this->artisan('markethub:admin:create', ['--bootstrap' => true])
                ->assertSuccessful();
            $this->artisan('markethub:admin:create', ['--bootstrap' => true])
                ->assertSuccessful();
        } finally {
            foreach (array_keys($credentials) as $key) {
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }

        $administrator = User::query()->where('email', 'admin@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('StrongAdminPassword2026', $administrator->password));
        $this->assertTrue($administrator->hasRole('administrator'));
        $this->assertDatabaseCount('users', 1);
    }
}
