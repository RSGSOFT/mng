<?php

namespace Tests\Feature\Organization;

use App\Actions\Users\AssignUserRoles;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A new person without a role: the whole menu is visible but closed, there is no dashboard and only
 * the instructions page works, until the administrator gives a role.
 */
class DefaultRoleTest extends TestCase
{
    use RefreshDatabase;

    private User $newcomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->newcomer = User::factory()->withoutRoles()->create();
    }

    public function test_every_other_staff_page_leads_to_the_instructions(): void
    {
        $this->actingAs($this->newcomer);
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $isStaffPage = in_array('GET', $route->methods(), true)
                && in_array('App\Http\Middleware\EnsureInternalUser', $route->gatherMiddleware(), true)
                && $route->parameterNames() === []
                && ! in_array($route->getName(), ['guide'], true);

            if ($isStaffPage) {
                $this->get($route->uri())->assertRedirect(route('guide'));
                $checked++;
            }
        }

        $this->assertGreaterThan(50, $checked);
    }

    public function test_the_whole_menu_is_shown_but_only_the_instructions_open(): void
    {
        $response = $this->actingAs($this->newcomer)->get(route('guide'))
            ->assertOk()
            ->assertSee(__('users.awaits_role'))
            ->assertSee('href="'.route('guide').'"', false)
            ->assertDontSee('data-global-search', false)
            ->assertDontSee('data-notification-bell', false);

        $check = function (array $entries) use (&$check, $response): void {
            foreach ($entries as $entry) {
                $response->assertSee(__($entry['label']));

                if (isset($entry['route']) && $entry['route'] !== 'guide') {
                    $response->assertDontSee('href="'.route($entry['route']).'"', false);
                }

                $check($entry['items'] ?? $entry['children'] ?? []);
            }
        };
        $check(config('navigation.sections'));
    }

    /** Through the real Livewire endpoint, so that the persistent middleware runs too. */
    public function test_the_tabs_of_the_instructions_work(): void
    {
        $this->actingAs($this->newcomer);
        $html = $this->get(route('guide'))->getContent();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"[^>]*wire:name="help\.guide"/', $html, $found) ?: preg_match('/wire:snapshot="([^"]*help\.guide[^"]*)"/', $html, $found));

        $this->withoutMiddleware([PreventRequestForgery::class])
            ->withHeaders(['X-Livewire' => '1'])
            ->postJson(app('livewire')->getUpdateUri(), ['components' => [[
                'snapshot' => html_entity_decode($found[1], ENT_QUOTES),
                'updates' => ['section' => 'accountant'],
                'calls' => [],
            ]]])
            ->assertOk()
            ->assertSee('accountant');
    }

    public function test_a_new_person_can_sign_out(): void
    {
        $this->actingAs($this->newcomer)->post(route('logout'));

        $this->assertGuest();
    }

    public function test_a_role_from_the_administrator_opens_the_program(): void
    {
        app(AssignUserRoles::class)->handle($this->newcomer, [UserRole::Operator]);

        $this->actingAs($this->newcomer)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('orders.index').'"', false)
            ->assertDontSee(__('users.needs_role'));
        $this->get(route('guide'))->assertOk()->assertDontSee(__('users.awaits_role'));
    }
}
