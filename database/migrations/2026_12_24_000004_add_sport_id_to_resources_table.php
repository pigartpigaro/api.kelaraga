<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('resources', 'sport_id')) {
            Schema::table('resources', function (Blueprint $table) {
                $table->foreignId('sport_id')
                    ->nullable()
                    ->after('branch_id')
                    ->constrained('sports')
                    ->nullOnDelete();
            });

            DB::statement('
                UPDATE resources r
                SET sport_id = (
                    SELECT s.sport_id
                    FROM service_resources sr
                    JOIN services s ON s.id = sr.service_id
                    WHERE sr.resource_id = r.id
                    LIMIT 1
                )
                WHERE r.sport_id IS NULL
            ');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('resources', 'sport_id')) {
            Schema::table('resources', function (Blueprint $table) {
                $table->dropConstrainedForeignId('sport_id');
            });
        }
    }
};
