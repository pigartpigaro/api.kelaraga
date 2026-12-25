<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->string('icon', 60)->default('sports');
            $table->string('color', 30)->default('#E6A800');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'slug']);
            $table->index(['business_id', 'is_active']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('sport_id')->constrained('sports')->restrictOnDelete();
            $table->string('name');
            $table->string('code', 50)->nullable();
            $table->string('service_type', 40)->default('regular'); // regular | court_rental | class | personal_training | facility_rental
            $table->text('description')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('requires_resource')->default(false);
            $table->boolean('requires_booking')->default(false);
            $table->json('config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'sport_id', 'is_active']);
        });

        Schema::create('resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('business_branches')->cascadeOnDelete();
            $table->string('name');
            $table->string('resource_type', 40)->default('court'); // court | studio | gym_area | pool | room | other
            $table->unsignedInteger('capacity')->default(1);
            $table->string('status', 30)->default('available'); // available | maintenance | inactive
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'branch_id', 'status']);
        });

        Schema::create('service_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('resource_id')->constrained('resources')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['service_id', 'resource_id']);
        });

        Schema::create('service_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('business_branches')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('resource_id')->nullable()->constrained('resources')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 = Sunday .. 6 = Saturday
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'branch_id', 'service_id', 'day_of_week'], 'schedules_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_schedules');
        Schema::dropIfExists('service_resources');
        Schema::dropIfExists('resources');
        Schema::dropIfExists('services');
        Schema::dropIfExists('sports');
    }
};
