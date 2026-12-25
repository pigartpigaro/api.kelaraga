<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('check_ins', 'membership_id')) {
            Schema::table('check_ins', function (Blueprint $table) {
                $table->foreignId('membership_id')
                    ->nullable()
                    ->after('customer_id')
                    ->constrained('memberships')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('check_ins', 'membership_id')) {
            Schema::table('check_ins', function (Blueprint $table) {
                $table->dropConstrainedForeignId('membership_id');
            });
        }
    }
};
