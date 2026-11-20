<?php

namespace Database\Seeders;

use App\Actions\Departments\BackfillDepartmentMemberships;
use App\Actions\Users\EnsureAdminUser;
use App\Enums\DepartmentRole;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Production: only the default administrator from ADMIN_NAME / ADMIN_EMAIL / ADMIN_PASSWORD.
     * Dev/local: one user per role with a well-known password, department memberships
     * and staff examples, plus the demo catalog and customers. Model events stay on so the
     * same guards, normalisation and change log apply as in the app.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->seedDefaultAdministrator();

            return;
        }

        $users = [
            ['name' => 'Admin', 'email' => 'admin@crm.test', 'role' => UserRole::Admin],
            ['name' => 'Maria Manager', 'email' => 'manager@crm.test', 'role' => UserRole::Manager],
            ['name' => 'Sam Sales', 'email' => 'sales@crm.test', 'role' => UserRole::Sales],
            ['name' => 'Sara Sales', 'email' => 'sales2@crm.test', 'role' => UserRole::Sales],
            ['name' => 'Fiona Finance', 'email' => 'finance@crm.test', 'role' => UserRole::Finance],
            ['name' => 'Anvar Accountant', 'email' => 'accountant@crm.test', 'role' => UserRole::Accountant],
            ['name' => 'Otabek Omborchi', 'email' => 'stock@crm.test', 'role' => UserRole::StockManager],
            ['name' => 'Lola Logistics', 'email' => 'logistics@crm.test', 'role' => UserRole::Staff, 'department' => ['logistics', DepartmentRole::Specialist]],
            ['name' => 'Laziz Logistics Head', 'email' => 'logistics.head@crm.test', 'role' => UserRole::Staff, 'department' => ['logistics', DepartmentRole::Head]],
            ['name' => 'Pavel Purchase', 'email' => 'purchase@crm.test', 'role' => UserRole::Staff, 'department' => ['purchase', DepartmentRole::Head]],
            ['name' => 'Sultan Support', 'email' => 'support@crm.test', 'role' => UserRole::Staff, 'department' => ['support', DepartmentRole::Viewer]],
        ];

        foreach ($users as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'role' => $data['role'],
                    'is_active' => true,
                    'password' => 'password',
                    'email_verified_at' => now(),
                ],
            );

            if (isset($data['department']) && ! $user->departments()->exists()) {
                [$code, $role] = $data['department'];
                $user->departments()->attach(Department::query()->where('code', $code)->value('id'), ['role' => $role->value, 'is_primary' => true]);
            }
        }

        (new BackfillDepartmentMemberships)->handle();

        $this->call([
            CatalogDemoSeeder::class,
            CustomerDemoSeeder::class,
            CompanyDemoSeeder::class,
            AgreementTemplateSeeder::class,
            AgreementBlockSeeder::class,
            OfferDemoSeeder::class,
            LeadDemoSeeder::class,
            IntegrationTokenDemoSeeder::class,
            ProcurementDemoSeeder::class,
            ShowroomDemoSeeder::class,
        ]);
    }

    /**
     * The first administrator of a production install, from ADMIN_* (config/crm.php). Created only
     * when no user has that e-mail: a later seed never resets a password (`php artisan crm:admin` does).
     */
    private function seedDefaultAdministrator(): void
    {
        $email = mb_strtolower(trim((string) config('crm.admin.email')));

        if ($email !== '' && User::query()->where('email', $email)->exists()) {
            $this->command?->info("The administrator <{$email}> already exists; nothing changed. Use php artisan crm:admin to reset the password.");

            return;
        }

        try {
            $result = app(EnsureAdminUser::class)->handle(config('crm.admin.name'), config('crm.admin.email'), config('crm.admin.password'));
        } catch (InvalidArgumentException $exception) {
            $this->command?->error($exception->getMessage().' Set ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD in .env and run php artisan db:seed --force again.');

            return;
        }

        $user = $result['user'];
        $this->command?->info(sprintf('Administrator created: #%d %s <%s>.', $user->id, $user->name, $user->email));
        $this->command?->warn('Remove ADMIN_PASSWORD from .env now, and change the password after the first login.');
    }
}
