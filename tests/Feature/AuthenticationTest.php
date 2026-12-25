<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Businesses\Models\Business;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    public function test_business_owner_can_register_venue_and_is_isolated_to_own_business(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'business_name' => 'GOR Jaya Abadi',
            'business_address' => 'Jl. Ahmad Yani No. 12, Surabaya',
            'business_phone' => '081299998888',
            'name' => 'Rudi Hartono',
            'username' => 'rudi_gor',
            'email' => 'rudi@gorjaya.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.username', 'rudi_gor')
            ->assertJsonPath('data.user.staff_businesses.0.business_name', 'GOR Jaya Abadi')
            ->assertJsonPath('data.user.staff_businesses.0.role', 'business_owner');

        $token = $response->json('data.token');
        $ownBusinessId = $response->json('data.user.staff_businesses.0.business_id');
        $otherBusiness = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();

        // Owner dapat mengakses usahanya sendiri
        $this->withToken($token)
            ->withHeader('X-Business-Id', (string) $ownBusinessId)
            ->getJson('/api/dashboard')
            ->assertOk();

        // Owner tidak dapat mengakses usaha lain
        $this->withToken($token)
            ->withHeader('X-Business-Id', (string) $otherBusiness->id)
            ->getJson('/api/dashboard')
            ->assertForbidden();
    }

    public function test_super_admin_can_access_all_businesses(): void
    {
        $superAdmin = User::where('is_super_admin', true)->firstOrFail();
        $bizA = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();
        $bizB = Business::where('slug', 'padel-senam-harmoni')->firstOrFail();

        $this->actingAs($superAdmin, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->getJson('/api/dashboard')
            ->assertOk();

        $this->actingAs($superAdmin, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizB->id)
            ->getJson('/api/dashboard')
            ->assertOk();
    }

    public function test_user_can_login_with_username_and_fetch_profile_then_logout(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'username' => 'owner_a',
            'password' => 'password',
        ]);

        $login->assertOk()->assertJsonPath('success', true);
        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.username', 'owner_a');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();
    }
}
