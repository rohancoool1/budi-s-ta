<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ConfiguredAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_is_created_from_laravel_configuration(): void
    {
        config([
            'admin.name' => 'Admin Laptop',
            'admin.email' => 'laptop-admin@example.test',
            'admin.password' => 'LaptopTestingPassword123!',
        ]);

        $this->seed(AdminUserSeeder::class);

        $user = User::where('email', 'laptop-admin@example.test')->firstOrFail();
        $this->assertTrue((bool) $user->is_admin);
        $this->assertSame('Admin Laptop', $user->name);
        $this->assertTrue(Hash::check('LaptopTestingPassword123!', $user->password));
    }

    public function test_seeding_an_existing_admin_keeps_the_password(): void
    {
        $admin = User::factory()->create(['email' => 'laptop-admin@example.test', 'is_admin' => true]);
        $originalPassword = $admin->password;
        config(['admin.email' => $admin->email, 'admin.password' => 'DifferentPassword123!']);

        $this->seed(AdminUserSeeder::class);

        $this->assertSame($originalPassword, $admin->fresh()->password);
        $this->assertSame(1, User::where('email', $admin->email)->count());
    }
}
