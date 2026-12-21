<?php

namespace Database\Seeders;

use App\Actions\Users\AssignUserRoles;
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
     * Dev/local: users for the roles with a well-known password (some hold several roles, one has none
     * yet), each in a department, plus the demo catalog and customers. Model events stay on so the
     * same guards, normalisation and change log apply as in the app.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->seedDefaultAdministrator();

            return;
        }

        $users = [
            ['name' => 'Admin', 'email' => 'admin@crm.test', 'roles' => [UserRole::Admin, UserRole::Director], 'department' => 'it'],
            ['name' => 'Dilshod Director', 'email' => 'director@crm.test', 'roles' => [UserRole::Director], 'department' => 'management'],
            ['name' => 'Maria Manager', 'email' => 'manager@crm.test', 'roles' => [UserRole::Manager], 'department' => 'management'],
            ['name' => 'Sam Sales', 'email' => 'sales@crm.test', 'roles' => [UserRole::Operator], 'department' => 'sales'],
            ['name' => 'Sara Sales', 'email' => 'sales2@crm.test', 'roles' => [UserRole::Operator, UserRole::Cashier], 'department' => 'sales'],
            ['name' => 'Fiona Finance', 'email' => 'finance@crm.test', 'roles' => [UserRole::Financist], 'department' => 'finance'],
            ['name' => 'Anvar Accountant', 'email' => 'accountant@crm.test', 'roles' => [UserRole::Accountant], 'department' => 'finance'],
            ['name' => 'Otabek Omborchi', 'email' => 'stock@crm.test', 'roles' => [UserRole::WarehouseOperator], 'department' => 'warehouse'],
            ['name' => 'Lola Logistics', 'email' => 'logistics@crm.test', 'roles' => [UserRole::ExportManager], 'department' => 'logistics'],
            ['name' => 'Laziz Logistics Head', 'email' => 'logistics.head@crm.test', 'roles' => [UserRole::ImportManager, UserRole::ExportManager], 'department' => 'logistics'],
            ['name' => 'Pavel Purchase', 'email' => 'purchase@crm.test', 'roles' => [UserRole::ImportManager], 'department' => 'purchase'],
            ['name' => 'Sultan Support', 'email' => 'support@crm.test', 'roles' => [], 'department' => 'support'],
        ];

        foreach ($users as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'is_active' => true,
                    'password' => 'password',
                    'email_verified_at' => now(),
                ],
            );

            app(AssignUserRoles::class)->handle($user, $data['roles']);

            if (! $user->departments()->exists()) {
                $user->departments()->attach(Department::query()->where('code', $data['department'])->value('id'), ['role' => DepartmentRole::Specialist->value, 'is_primary' => true]);
            }
        }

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
