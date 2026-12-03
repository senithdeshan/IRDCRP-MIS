<?php

namespace Tests\Feature;

use App\Http\Controllers\StaffController;
use App\Http\Middleware\EnsureModulePermission;
use App\Models\TankRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModulePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_without_module_access_is_returned_with_a_not_approved_alert(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['dashboard.view']]);

        $this->actingAs($staff)->get(route('dashboard'))->assertOk()->assertDontSee(route('tank-registration.index'), false);

        $this->actingAs($staff)
            ->from(route('dashboard'))
            ->get(route('tank-registration.index'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('permission_denied', fn (array $alert) => $alert['title'] === 'Not approved');

        $this->get(route('dashboard'))->assertOk()->assertSee('Not approved')->assertSee('contact your Super Admin');
    }

    public function test_view_access_does_not_grant_add_access(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['tank_registration.view']]);

        $this->actingAs($staff)
            ->from(route('tank-registration.index'))
            ->get(route('tank-registration.create'))
            ->assertRedirect(route('tank-registration.index'))
            ->assertSessionHas('permission_denied', fn (array $alert) => str_contains($alert['message'], 'Add'));
    }

    public function test_edit_delete_and_excel_upload_are_checked_separately(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['tank_registration.view']]);
        $tank = TankRegistration::create(['tank_id' => 'PERM-001', 'tank_name' => 'Permission Test Tank']);
        $index = route('tank-registration.index');

        $this->actingAs($staff)->from($index)
            ->get(route('tank-registration.edit', $tank))
            ->assertRedirect($index)->assertSessionHas('permission_denied', fn (array $alert) => str_contains($alert['message'], 'Edit'));

        $this->from($index)->delete(route('tank-registration.destroy', $tank))
            ->assertRedirect($index)->assertSessionHas('permission_denied', fn (array $alert) => str_contains($alert['message'], 'Delete'));

        $this->from($index)->post(route('tank-registration.import'))
            ->assertRedirect($index)->assertSessionHas('permission_denied', fn (array $alert) => str_contains($alert['message'], 'Upload Excel'));

        $this->assertDatabaseHas('tank_registrations', ['id' => $tank->id, 'tank_name' => 'Permission Test Tank']);
    }

    public function test_super_admin_keeps_access_without_individual_module_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'permissions' => []]);

        $this->actingAs($admin)
            ->get(route('tank-registration.index'))
            ->assertOk();
    }

    public function test_super_admin_can_save_the_staff_module_and_action_selections(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);

        $this->actingAs($admin)
            ->patch(route('staff.permissions.update', $staff), ['permissions' => ['dashboard.view', 'tank_registration.view', 'tank_registration.delete']])
            ->assertRedirect(route('user-management.index'));

        $this->assertSame(['dashboard.view', 'tank_registration.view', 'tank_registration.delete'], $staff->fresh()->permissions);
        $staff->refresh();
        $this->actingAs($staff)->get(route('tank-registration.index'))->assertOk();
        $this->from(route('tank-registration.index'))->get(route('tank-registration.create'))
            ->assertRedirect(route('tank-registration.index'))->assertSessionHas('permission_denied');
    }

    public function test_every_protected_route_maps_to_a_permission_module(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (! in_array('module.permission', $route->gatherMiddleware(), true)) {
                continue;
            }

            if (str_starts_with((string) $route->getName(), 'profile.')) {
                continue;
            }

            $module = EnsureModulePermission::moduleForRoute((string) $route->getName());
            $this->assertNotNull(
                $module,
                "Protected route [{$route->uri()}] is missing a permission module mapping.",
            );
            $this->assertArrayHasKey($module, StaffController::PERMISSION_MODULES, "Protected route [{$route->uri()}] maps to an unknown permission module.");
        }
    }
}
