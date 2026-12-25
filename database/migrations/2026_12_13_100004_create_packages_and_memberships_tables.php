<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('package_type', 30)->default('duration'); // duration | session | quota | combo
            $table->decimal('price', 15, 2)->default(0);
            $table->unsignedInteger('validity_days')->nullable();
            $table->unsignedInteger('total_sessions')->nullable();
            $table->unsignedInteger('usage_limit_per_day')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'is_active']);
        });

        Schema::create('package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('packages')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->unsignedInteger('session_quota')->nullable();
            $table->timestamps();

            $table->unique(['package_id', 'service_id']);
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('package_id')->constrained('packages')->restrictOnDelete();
            $table->string('status', 30)->default('active')->index(); // active | expired | exhausted | cancelled
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('remaining_sessions')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'customer_id', 'status']);
        });

        Schema::create('membership_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->unsignedBigInteger('service_usage_id')->nullable();
            $table->unsignedInteger('sessions_used')->default(1);
            $table->timestamp('used_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'membership_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_usages');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('package_items');
        Schema::dropIfExists('packages');
    }
};
