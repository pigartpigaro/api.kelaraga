<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Businesses\Models\Business;
use App\Modules\CheckIns\Models\CheckIn;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sports\Models\Sport;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SportCategoryReportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    public function test_sport_category_reports_filter_correctly_and_keep_unassigned_checkins_separate(): void
    {
        $ownerA = User::where('email', 'owner.a@kelaraga.test')->firstOrFail();
        $bizA = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();
        $branch = $bizA->branches()->where('code', 'ASS-PUSAT')->firstOrFail();
        $customer = Customer::firstOrFail();

        $sportGym = Sport::where('business_id', $bizA->id)->where('slug', 'gym')->firstOrFail();
        $sportBadminton = Sport::where('business_id', $bizA->id)->where('slug', 'badminton')->firstOrFail();

        // Add an unassigned check-in (no booking/service usage)
        CheckIn::create([
            'business_id' => $bizA->id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'qr_code_type' => 'branch_qr',
            'check_in_method' => 'customer_scan',
            'checked_in_at' => now(),
            'status' => 'active',
        ]);

        // All Sports
        $all = $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->getJson('/api/reports?sport_id=all');

        $all->assertOk()
            ->assertJsonPath('data.summary.total_bookings', 1)
            ->assertJsonPath('data.summary.unassigned_sport_visits', 1)
            ->assertJsonPath('data.summary.net_revenue', 120000);

        // Filter Badminton only
        $badminton = $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->getJson("/api/reports?sport_id={$sportBadminton->id}");

        $badminton->assertOk()
            ->assertJsonPath('data.summary.total_bookings', 1)
            ->assertJsonPath('data.summary.net_revenue', 120000)
            ->assertJsonPath('data.summary.unassigned_sport_visits', 0);

        // Filter Gym only (should have 0 bookings and 0 revenue, and NOT inherit the unassigned check-in)
        $gym = $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->getJson("/api/reports?sport_id={$sportGym->id}");

        $gym->assertOk()
            ->assertJsonPath('data.summary.total_bookings', 0)
            ->assertJsonPath('data.summary.net_revenue', 0)
            ->assertJsonPath('data.summary.total_visits', 0);
    }
}
