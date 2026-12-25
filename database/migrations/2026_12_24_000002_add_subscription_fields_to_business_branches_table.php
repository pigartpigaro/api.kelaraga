<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('business_branches', 'trial_ends_at')) {
            Schema::table('business_branches', function (Blueprint $table) {
                $table->timestamp('trial_ends_at')->nullable()->after('is_active');
                $table->string('subscription_status', 20)->default('trial')->after('trial_ends_at')->index();
            });

            DB::statement("
                UPDATE business_branches br
                JOIN businesses b ON b.id = br.business_id
                SET br.trial_ends_at = b.trial_ends_at,
                    br.subscription_status = b.subscription_status
            ");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('business_branches', 'trial_ends_at')) {
            Schema::table('business_branches', function (Blueprint $table) {
                $table->dropColumn(['trial_ends_at', 'subscription_status']);
            });
        }
    }
};
