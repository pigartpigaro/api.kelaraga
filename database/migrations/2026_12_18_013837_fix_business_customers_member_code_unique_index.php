<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // MySQL 8.0.13+ allows multiple NULLs in unique index automatically
        // No need for partial index with WHERE clause (PostgreSQL syntax)
        Schema::table('business_customers', function (Blueprint $table) {
            $table->unique('member_code', 'business_customers_member_code_unique_not_null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('business_customers', function (Blueprint $table) {
            $table->dropUnique('business_customers_member_code_unique_not_null');
        });
    }
};
