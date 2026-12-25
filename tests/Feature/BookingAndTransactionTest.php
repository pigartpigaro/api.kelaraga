<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Businesses\Models\Business;
use App\Modules\Customers\Models\Customer;
use App\Modules\Memberships\Models\Membership;
use App\Modules\Resources\Models\Resource;
use App\Modules\Services\Models\Service;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingAndTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    public function test_double_booking_on_same_resource_and_time_is_prevented(): void
    {
        $staffA = User::where('email', 'staff.a@kelaraga.test')->firstOrFail();
        $bizA = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();
        $branch = $bizA->branches()->where('code', 'ASS-PUSAT')->firstOrFail();
        $service = Service::where('business_id', $bizA->id)->where('code', 'BDM-CRT')->firstOrFail();
        $resource = Resource::where('business_id', $bizA->id)->where('name', 'Court Badminton A')->firstOrFail();
        $customer = Customer::firstOrFail();

        $start = today()->addDay()->setTime(10, 0)->toDateTimeString();
        $end = today()->addDay()->setTime(11, 0)->toDateTimeString();

        $this->actingAs($staffA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->postJson('/api/bookings', [
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'items' => [
                    ['service_id' => $service->id, 'resource_id' => $resource->id, 'start_time' => $start, 'end_time' => $end],
                ],
            ])
            ->assertCreated();

        // Overlapping booking must fail with 422
        $this->actingAs($staffA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->postJson('/api/bookings', [
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'items' => [
                    ['service_id' => $service->id, 'resource_id' => $resource->id, 'start_time' => $start, 'end_time' => $end],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_membership_session_usage_and_multi_payment_transaction_work(): void
    {
        $ownerA = User::where('email', 'owner.a@kelaraga.test')->firstOrFail();
        $bizA = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();
        $branch = $bizA->branches()->where('code', 'ASS-PUSAT')->firstOrFail();
        $service = Service::where('business_id', $bizA->id)->where('code', 'BDM-CRT')->firstOrFail();
        $membership = Membership::where('business_id', $bizA->id)->firstOrFail();
        $initialSessions = $membership->remaining_sessions;

        $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->postJson("/api/memberships/{$membership->id}/use", [
                'service_id' => $service->id,
                'sessions_used' => 1,
            ])
            ->assertCreated();

        $this->assertEquals($initialSessions - 1, $membership->fresh()->remaining_sessions);

        // Multi-payment transaction (cash + qris)
        $trxRes = $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->postJson('/api/transactions', [
                'branch_id' => $branch->id,
                'customer_id' => $membership->customer_id,
                'items' => [
                    ['item_type' => 'service', 'service_id' => $service->id, 'quantity' => 1],
                ],
                'payments' => [
                    ['payment_method' => 'cash', 'amount' => 50000],
                    ['payment_method' => 'qris', 'amount' => 70000],
                ],
            ]);

        $trxRes->assertCreated()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.paid_amount', '120000.00');
    }
}
