<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Businesses\Models\Business;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    public function test_staff_of_business_a_cannot_access_business_b_data(): void
    {
        $ownerA = User::where('email', 'owner.a@kelaraga.test')->firstOrFail();
        $bizB = Business::where('slug', 'padel-senam-harmoni')->firstOrFail();

        $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizB->id)
            ->getJson('/api/dashboard')
            ->assertForbidden();
    }

    public function test_branch_assigned_staff_cannot_access_other_branch(): void
    {
        $staffA = User::where('email', 'staff.a@kelaraga.test')->firstOrFail();
        $bizA = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();
        $branchTimur = $bizA->branches()->where('code', 'ASS-TIMUR')->firstOrFail();

        $this->actingAs($staffA, 'sanctum')
            ->withHeaders([
                'X-Business-Id' => (string) $bizA->id,
                'X-Branch-Id' => (string) $branchTimur->id,
            ])
            ->getJson('/api/check-ins')
            ->assertForbidden();
    }

    public function test_single_customer_account_works_across_multiple_businesses(): void
    {
        $budi = User::where('email', 'budi@kelaraga.test')->firstOrFail();

        $res = $this->actingAs($budi, 'sanctum')->getJson('/api/auth/me');
        $res->assertOk();

        $bizIds = collect($res->json('data.customer_businesses'))->pluck('business_id');
        $this->assertCount(2, $bizIds);
    }

    public function test_customer_cannot_view_or_book_unjoined_business(): void
    {
        $newCustomerUser = User::factory()->create(['username' => 'cust_a_only']);
        $bizA = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();
        $bizB = Business::where('slug', 'padel-senam-harmoni')->firstOrFail();

        $customer = \App\Modules\Customers\Models\Customer::create([
            'user_id' => $newCustomerUser->id,
            'full_name' => 'Pelanggan A Saja',
        ]);
        \App\Modules\Customers\Models\BusinessCustomer::create([
            'business_id' => $bizA->id,
            'customer_id' => $customer->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        // Hanya muncul Business A
        $list = $this->actingAs($newCustomerUser, 'sanctum')->getJson('/api/customer/businesses');
        $list->assertOk();
        $this->assertEquals([$bizA->id], collect($list->json('data'))->pluck('id')->all());

        // Ditolak akses katalog Business B
        $this->actingAs($newCustomerUser, 'sanctum')
            ->getJson("/api/customer/businesses/{$bizB->id}/catalog")
            ->assertForbidden();
    }
}
