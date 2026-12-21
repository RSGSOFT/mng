<?php

namespace Tests\Feature\Organization;

use App\Enums\DepartmentRole;
use App\Enums\UserRole;
use App\Livewire\Departments\Form;
use App\Models\Department;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 03 section 4.10, row "Departments & memberships CRUD":
 * admin yes, manager view, department heads/specialists view own, others no.
 */
class DepartmentAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{Closure(): User, bool}>
     */
    public static function listAccess(): array
    {
        return [
            'admin' => [fn () => User::factory()->admin()->create(), true],
            'manager' => [fn () => User::factory()->manager()->create(), true],
            'head of a department without a role' => [fn () => User::factory()->withoutRoles()->inDepartment('logistics', DepartmentRole::Head)->create(), false],
            'sales without department' => [fn () => User::factory()->operator()->create(), false],
            'finance without department' => [fn () => User::factory()->financist()->create(), false],
            'department viewer' => [fn () => User::factory()->withoutRoles()->inDepartment('support', DepartmentRole::Viewer)->create(), false],
            'staff without department' => [fn () => User::factory()->withoutRoles()->create(), false],
        ];
    }

    /**
     * @param  Closure(): User  $makeUser
     */
    #[DataProvider('listAccess')]
    public function test_department_list_access(Closure $makeUser, bool $allowed): void
    {
        $response = $this->actingAs($makeUser())->get(route('departments.index'));

        $allowed ? $response->assertOk() : $response->assertForbidden();
    }

    public function test_manager_views_all_departments_read_only(): void
    {
        $manager = User::factory()->manager()->create();
        $sales = Department::query()->where('code', 'sales')->firstOrFail();
        $member = User::factory()->operator()->create();

        $this->actingAs($manager);

        $this->get(route('departments.show', $sales))->assertOk();
        $this->get(route('departments.create'))->assertForbidden();

        Livewire::test(Form::class, ['department' => $sales])
            ->set('sort_order', 999)
            ->call('save')
            ->assertForbidden();

        Livewire::test(Form::class, ['department' => $sales])
            ->set('memberUserId', $member->id)
            ->call('addMember')
            ->assertForbidden();

        $this->assertNotSame(999, $sales->fresh()->sort_order);
        $this->assertFalse($sales->members()->whereKey($member->id)->exists());
    }

    public function test_navigation_shows_departments_only_to_allowed_users(): void
    {
        $this->actingAs(User::factory()->manager()->create())
            ->get(route('dashboard'))
            ->assertSee(route('departments.index'), false);

        $this->actingAs(User::factory()->role(UserRole::Operator)->create())
            ->get(route('dashboard'))
            ->assertDontSee(route('departments.index'), false);
    }
}
