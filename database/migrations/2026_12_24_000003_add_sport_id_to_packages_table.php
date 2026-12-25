<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('packages', 'sport_id')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->foreignId('sport_id')
                    ->nullable()
                    ->after('branch_id')
                    ->constrained('sports')
                    ->nullOnDelete();
            });

            DB::statement('
                UPDATE packages p
                SET sport_id = (
                    SELECT s.sport_id
                    FROM package_items pi
                    JOIN services s ON s.id = pi.service_id
                    WHERE pi.package_id = p.id
                    LIMIT 1
                )
                WHERE p.sport_id IS NULL
            ');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('packages', 'sport_id')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->dropConstrainedForeignId('sport_id');
            });
        }
    }
};
