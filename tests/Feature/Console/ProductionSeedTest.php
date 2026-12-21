<?php

namespace Tests\Feature\Console;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * `php artisan db:seed` in production creates only the default administrator from ADMIN_* (config crm.admin).
 */
class ProductionSeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn (): string => 'production');
    }

    private function configure(?string $email = 'owner@example.com', ?string $password = 'Strong-pass-1'): void
    {
        config(['crm.admin' => ['name' => 'Owner', 'email' => $email, 'password' => $password]]);
    }

    public function test_production_seed_creates_only_the_default_administrator(): void
    {
        $this->configure();

        $this->artisan('db:seed', ['--force' => true])->assertExitCode(0);

        $this->assertSame(1, User::query()->count(), 'No demo users in production.');
        $admin = User::query()->sole();
        $this->assertSame([1, 'Owner', 'owner@example.com', [UserRole::Admin], true], [$admin->id, $admin->name, $admin->email, $admin->roles(), $admin->is_active]);
        $this->assertTrue(Hash::check('Strong-pass-1', $admin->password));
        $this->assertDatabaseMissing('users', ['email' => 'admin@crm.test']);
    }

    public function test_seeding_again_never_resets_the_administrator_password(): void
    {
        $this->configure();
        $this->artisan('db:seed', ['--force' => true])->assertExitCode(0);
        User::query()->sole()->forceFill(['password' => 'changed-after-login'])->save();

        $this->configure('Owner@Example.com', 'Another-pass-2');
        $this->artisan('db:seed', ['--force' => true])->expectsOutputToContain('already exists')->assertExitCode(0);

        $this->assertSame(1, User::query()->count());
        $this->assertTrue(Hash::check('changed-after-login', User::query()->sole()->password));
    }

    public function test_missing_or_weak_settings_create_nobody_and_say_what_to_set(): void
    {
        $this->configure(null, 'Strong-pass-1');
        $this->artisan('db:seed', ['--force' => true])->expectsOutputToContain('ADMIN_EMAIL')->assertExitCode(0);

        $this->configure('owner@example.com', 'short');
        $this->artisan('db:seed', ['--force' => true])->expectsOutputToContain('ADMIN_PASSWORD')->assertExitCode(0);

        $this->assertSame(0, User::query()->count());
    }
}
