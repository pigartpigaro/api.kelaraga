<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sports', 'services', 'packages'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('branch_id')
                        ->nullable()
                        ->after('business_id')
                        ->constrained('business_branches')
                        ->nullOnDelete();
                });

                DB::statement("
                    UPDATE {$tableName} t
                    SET branch_id = (
                        SELECT MIN(b.id)
                        FROM business_branches b
                        WHERE b.business_id = t.business_id
                    )
                    WHERE t.branch_id IS NULL
                ");
            }
        }
    }

    public function down(): void
    {
        foreach (['packages', 'services', 'sports'] as $tableName) {
            if (Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('branch_id');
                });
            }
        }
    }
};
