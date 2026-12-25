<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Businesses\Models\Business;
use App\Modules\CheckIns\Models\BranchQrCode;
use App\Modules\CheckIns\Models\CustomerQrCode;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrCheckInTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    public function test_customer_can_scan_branch_qr_and_duplicate_is_prevented(): void
    {
        $budi = User::where('email', 'budi@kelaraga.test')->firstOrFail();
        $bizB = Business::where('slug', 'padel-senam-harmoni')->firstOrFail();
        $branchB = $bizB->branches()->firstOrFail();
        $branchQr = BranchQrCode::where('branch_id', $branchB->id)->where('is_active', true)->firstOrFail();

        $first = $this->actingAs($budi, 'sanctum')
            ->postJson('/api/customer/check-in/scan-branch', [
                'qr_token' => $branchQr->token,
            ]);

        $first->assertCreated()
            ->assertJsonPath('data.check_in_method', 'customer_scan')
            ->assertJsonPath('data.status', 'active');

        // Duplicate while active must fail
        $this->actingAs($budi, 'sanctum')
            ->postJson('/api/customer/check-in/scan-branch', [
                'qr_token' => $branchQr->token,
            ])
            ->assertStatus(422);
    }

    public function test_staff_can_scan_customer_qr_and_revoked_qr_fails(): void
    {
        $staffA = User::where('email', 'staff.a@kelaraga.test')->firstOrFail();
        $bizA = Business::where('slug', 'arena-sehat-sentosa')->firstOrFail();
        $budi = User::where('email', 'budi@kelaraga.test')->firstOrFail();
        $oldQr = CustomerQrCode::where('customer_id', $budi->customer->id)->where('is_active', true)->firstOrFail();

        // Regenerate QR -> old QR becomes inactive
        $regen = $this->actingAs($budi, 'sanctum')->postJson('/api/customer/qr/regenerate');
        $regen->assertOk();
        $newToken = $regen->json('data.token');

        // Old QR fails
        $this->actingAs($staffA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->postJson('/api/check-ins/scan-customer', ['qr_token' => $oldQr->token])
            ->assertStatus(422);

        // New QR succeeds
        $this->actingAs($staffA, 'sanctum')
            ->withHeader('X-Business-Id', (string) $bizA->id)
            ->postJson('/api/check-ins/scan-customer', ['qr_token' => $newToken])
            ->assertCreated()
            ->assertJsonPath('data.check_in_method', 'staff_scan');
    }
}
