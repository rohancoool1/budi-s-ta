<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Tests\TestCase;

class ProductionDeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_provisioning_creates_admin_without_resetting_existing_password(): void
    {
        config(['deployment.admin_email' => 'admin@example.test', 'deployment.admin_password' => 'StrongPassword123!', 'deployment.admin_name' => 'Admin Production']);
        $this->artisan('homcuts:admin')->assertSuccessful();
        $user = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue((bool) $user->is_admin);
        $this->assertTrue(Hash::check('StrongPassword123!', $user->password));
        $hash = $user->password;
        config(['deployment.admin_password' => 'DifferentPassword123!']);
        $this->artisan('homcuts:admin')->assertSuccessful();
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertSame(1, User::where('email', 'admin@example.test')->count());
    }
    public function test_provisioning_does_not_promote_existing_non_admin(): void
    {
        $user = User::factory()->create(['email' => 'cashier@example.test', 'is_admin' => false]);
        config(['deployment.admin_email' => $user->email, 'deployment.admin_password' => 'StrongPassword123!']);
        $this->artisan('homcuts:admin')->assertFailed();
        $this->assertFalse((bool) $user->fresh()->is_admin);
    }
    public function test_provisioning_rejects_short_password_for_new_account(): void
    {
        config(['deployment.admin_email' => 'admin@example.test', 'deployment.admin_password' => 'short']);
        $this->artisan('homcuts:admin')->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'admin@example.test']);
    }
    public function test_internal_proxy_preserves_https_and_client_ip(): void
    {
        config(['deployment.trust_proxies' => true]);
        Route::get('/__proxy_test', fn (Request $request) => response()->json([
            'secure' => $request->isSecure(), 'ip' => $request->ip(), 'url' => url('/pelanggan/login'),
        ]));
        $this->withServerVariables(['REMOTE_ADDR' => '172.20.0.3'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.8', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'homcuts.example.org', 'X-Forwarded-Port' => '443'])
            ->get('/__proxy_test')->assertOk()->assertJson([
                'secure' => true, 'ip' => '203.0.113.8', 'url' => 'https://homcuts.example.org/pelanggan/login',
            ]);
    }
    public function test_forwarded_headers_are_not_trusted_when_proxy_support_is_disabled(): void
    {
        config(['deployment.trust_proxies' => false]);
        Route::get('/__proxy_test', fn (Request $request) => response()->json(['secure' => $request->isSecure(), 'ip' => $request->ip()]));
        $this->withServerVariables(['REMOTE_ADDR' => '172.20.0.3'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.8', 'X-Forwarded-Proto' => 'https'])
            ->get('/__proxy_test')->assertOk()->assertJson(['secure' => false, 'ip' => '172.20.0.3']);
    }
}
