<?php

namespace Tests\Feature\Organization;

use App\Enums\UserRole;
use App\Livewire\Users\Form;
use App\Livewire\Users\Index;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The employee page of the admin: roles and the one department of an employee.
 */
class UserDepartmentAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function departmentId(string $code): int
    {
        return Department::query()->where('code', $code)->value('id');
    }

    public function test_admin_creates_staff_user_in_a_department(): void
    {
        Livewire::test(Form::class)
            ->set('name', 'Lola Logistics')
            ->set('email', 'lola@crm.test')
            ->set('roles', ['export_manager'])
            ->set('position', 'Logistics specialist')
            ->set('departmentId', $this->departmentId('logistics'))
            ->set('password', 'secure-password-1')
            ->set('password_confirmation', 'secure-password-1')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'lola@crm.test')->firstOrFail();
        $this->assertSame([UserRole::ExportManager], $user->roles());
        $this->assertSame('Logistics specialist', $user->position);
        $this->assertSame('logistics', $user->department?->code);
    }

    public function test_an_employee_must_have_a_department(): void
    {
        $user = User::factory()->operator()->create();

        Livewire::test(Form::class, ['user' => $user])
            ->call('save')
            ->assertHasErrors(['departmentId' => 'required']);
    }

    public function test_changing_the_department_moves_the_employee(): void
    {
        $user = User::factory()->operator()->inDepartment('sales')->create();

        Livewire::test(Form::class, ['user' => $user])
            ->assertSet('departmentId', $this->departmentId('sales'))
            ->set('departmentId', $this->departmentId('support'))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('support', $user->fresh()->department->code);
        $this->assertSame([UserRole::Operator], $user->fresh()->roles(), 'The department does not touch the roles.');
    }

    public function test_an_inactive_department_can_be_kept_but_not_chosen(): void
    {
        Department::query()->where('code', 'support')->update(['is_active' => false]);
        $member = User::factory()->operator()->inDepartment('support')->create();
        $other = User::factory()->operator()->inDepartment('sales')->create();

        Livewire::test(Form::class, ['user' => $member])->call('save')->assertHasNoErrors();
        Livewire::test(Form::class, ['user' => $other])
            ->set('departmentId', $this->departmentId('support'))
            ->call('save')
            ->assertHasErrors(['departmentId']);
    }

    public function test_portal_user_edit_has_no_role_or_password(): void
    {
        $portal = User::factory()->portal()->create(['name' => 'Buyer']);

        Livewire::test(Form::class, ['user' => $portal])
            ->assertSet('type', 'portal')
            ->set('name', 'Buyer Renamed')
            ->call('save')
            ->assertHasNoErrors();

        $portal->refresh();
        $this->assertSame('Buyer Renamed', $portal->name);
        $this->assertSame([], $portal->roles());
        $this->assertNull($portal->password);
    }

    public function test_users_list_filters_by_type_and_department(): void
    {
        User::factory()->withoutRoles()->inDepartment('logistics')->create(['name' => 'Lola Logistics']);
        User::factory()->financist()->create(['name' => 'Fiona Finance']);
        User::factory()->portal()->create(['name' => 'Bob Buyer']);

        Livewire::test(Index::class)
            ->set('type', 'portal')
            ->assertSee('Bob Buyer')
            ->assertDontSee('Fiona Finance')
            ->set('type', '')
            ->set('department', (string) $this->departmentId('logistics'))
            ->assertSee('Lola Logistics')
            ->assertDontSee('Fiona Finance')
            ->assertDontSee('Bob Buyer');
    }

    public function test_deactivation_is_stamped_and_logged(): void
    {
        $user = User::factory()->operator()->create();

        Livewire::test(Index::class)->call('toggleActive', $user->id);

        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertNotNull($user->deactivated_at);
        $this->assertSame($this->admin->id, $user->deactivated_by);
        $this->assertSame('deactivated', $user->activities()->first()->event);
    }

    public function test_role_change_is_logged(): void
    {
        $user = User::factory()->operator()->inDepartment('sales')->create();

        Livewire::test(Form::class, ['user' => $user])->set('roles', ['manager', 'accountant'])->call('save');

        $log = $user->activities()->first();
        $this->assertSame('role_changed', $log->event);
        $this->assertSame(['roles' => ['operator']], $log->properties['old']);
        $this->assertEqualsCanonicalizing(['manager', 'accountant'], $log->properties['new']['roles']);
        $this->assertSame(UserRole::Operator->label(), $log->changes()[0]['old'], 'Shown as role names.');
        $this->assertSame($this->admin->id, $log->causer_id);
    }
}
