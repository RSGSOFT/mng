<?php

namespace Tests\Feature\Organization;

use App\Livewire\Departments\Form;
use App\Livewire\Departments\Index;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function department(string $code): Department
    {
        return Department::query()->where('code', $code)->firstOrFail();
    }

    public function test_standard_departments_are_seeded_with_translated_names(): void
    {
        $this->assertSame(
            ['sales', 'purchase', 'logistics', 'finance', 'management', 'it', 'support', 'warehouse', 'service'],
            Department::query()->orderBy('sort_order')->pluck('code')->all(),
        );

        app()->setLocale('ru');
        $this->assertSame('Импорт и транспорт', $this->department('logistics')->displayName());
    }

    public function test_admin_creates_a_department_with_names_per_language(): void
    {
        Livewire::test(Form::class)
            ->set('code', ' Quality ')
            ->set('names.uz', 'Sifat nazorati')
            ->set('names.ru', 'Контроль качества')
            ->set('sort_order', 80)
            ->call('save')
            ->assertHasNoErrors();

        $department = $this->department('quality');
        $this->assertSame('Sifat nazorati', $department->name['uz']);
        $this->assertNull($department->name['en']);
        $this->assertDatabaseHas('activity_log', ['subject_type' => 'department', 'subject_id' => $department->id, 'event' => 'created', 'causer_id' => $this->admin->id]);
    }

    public function test_department_validation(): void
    {
        $archived = Department::factory()->create(['code' => 'old-dept']);
        $archived->delete();

        Livewire::test(Form::class)
            ->set('code', 'old-dept')
            ->set('names.uz', '')
            ->call('save')
            ->assertHasErrors(['code' => 'unique', 'names.uz' => 'required']);

        Livewire::test(Form::class)
            ->set('code', 'bad code!')
            ->set('names.uz', 'X')
            ->call('save')
            ->assertHasErrors(['code' => 'regex']);
    }

    public function test_a_department_cannot_be_its_own_parent(): void
    {
        $sales = $this->department('sales');

        Livewire::test(Form::class, ['department' => $sales])
            ->set('parent_id', $sales->id)
            ->call('save')
            ->assertHasErrors(['parent_id']);
    }

    public function test_admin_adds_an_employee_and_the_change_is_logged(): void
    {
        $logistics = $this->department('logistics');
        $user = User::factory()->withoutRoles()->create(['name' => 'Lola']);

        Livewire::test(Form::class, ['department' => $logistics])
            ->set('memberUserId', $user->id)
            ->call('addMember')
            ->assertHasNoErrors()
            ->assertSee('Lola');

        $this->assertSame($logistics->id, $user->fresh()->department_id);

        $log = $logistics->activities()->first();
        $this->assertSame('member_added', $log->event);
        $this->assertSame('Lola', $log->properties['new']['user']);
        $this->assertSame($this->admin->id, $log->causer_id);
    }

    public function test_an_employee_is_in_one_department_and_adding_moves_them(): void
    {
        $user = User::factory()->withoutRoles()->inDepartment('logistics')->create();
        $purchase = $this->department('purchase');

        Livewire::test(Form::class, ['department' => $purchase])
            ->set('memberUserId', $user->id)
            ->call('addMember')
            ->assertHasNoErrors();

        $this->assertSame($purchase->id, $user->fresh()->department_id);
        $this->assertSame(0, $this->department('logistics')->members()->count());
        $this->assertSame('member_removed', $this->department('logistics')->activities()->first()->event);
        $this->assertSame('department_changed', $user->activities()->first()->event);
    }

    public function test_portal_users_cannot_be_put_into_a_department(): void
    {
        $portal = User::factory()->portal()->create();

        Livewire::test(Form::class, ['department' => $this->department('sales')])
            ->set('memberUserId', $portal->id)
            ->call('addMember')
            ->assertHasErrors(['memberUserId']);

        $this->assertNull($portal->fresh()->department_id);
    }

    public function test_nobody_is_added_to_an_inactive_department(): void
    {
        $this->department('support')->update(['is_active' => false]);
        $user = User::factory()->operator()->create();

        Livewire::test(Form::class, ['department' => $this->department('support')])
            ->set('memberUserId', $user->id)
            ->call('addMember')
            ->assertForbidden();

        $this->assertNull($user->fresh()->department_id);
    }

    public function test_index_search_and_status_filter(): void
    {
        $this->department('support')->update(['is_active' => false]);

        Livewire::test(Index::class)
            ->set('search', 'logist')
            ->assertSee(__('departments.names.logistics'))
            ->assertDontSee(__('departments.names.finance'))
            ->set('search', '')
            ->set('status', 'inactive')
            ->assertSee(__('departments.names.support'))
            ->assertDontSee(__('departments.names.sales'));
    }
}
