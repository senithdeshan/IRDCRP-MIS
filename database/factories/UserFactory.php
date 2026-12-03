<?php

namespace Database\Factories;

use App\Http\Controllers\StaffController;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Feature tests use a full-access account unless a test overrides permissions.
            'permissions' => self::allModulePermissions(),
        ];
    }

    private static function allModulePermissions(): array
    {
        $permissions = array_keys(StaffController::PERMISSIONS);
        foreach (StaffController::PERMISSION_MODULES as $module => $details) {
            foreach (array_keys($details['actions']) as $action) {
                $permissions[] = $details['legacy'][$action] ?? $module.'.'.$action;
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
