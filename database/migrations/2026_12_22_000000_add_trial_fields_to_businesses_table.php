<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->timestamp('trial_ends_at')->nullable()->after('is_active');
            $table->string('subscription_status', 20)->default('trial')->after('trial_ends_at')->index();
            // subscription_status: trial, active, expired
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['trial_ends_at', 'subscription_status']);
        });
    }
};