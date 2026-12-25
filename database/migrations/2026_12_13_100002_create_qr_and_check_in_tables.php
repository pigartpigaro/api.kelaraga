<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_qr_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('token', 80)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('issued_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'is_active']);
        });

        Schema::create('branch_qr_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('business_branches')->cascadeOnDelete();
            $table->string('token', 80)->unique();
            $table->string('label', 100)->default('Main Entrance QR');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('rotated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'branch_id', 'is_active']);
        });

        Schema::create('check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('business_branches')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->unsignedBigInteger('qr_code_id')->nullable();
            $table->string('qr_code_type', 30); // customer_qr | branch_qr
            $table->string('check_in_method', 30); // customer_scan | staff_scan
            $table->timestamp('checked_in_at')->index();
            $table->timestamp('checked_out_at')->nullable();
            $table->string('status', 30)->default('active')->index(); // active | checked_out | cancelled
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'branch_id', 'customer_id', 'status'], 'check_ins_lookup_idx');
            $table->index(['business_id', 'checked_in_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('check_ins');
        Schema::dropIfExists('branch_qr_codes');
        Schema::dropIfExists('customer_qr_codes');
    }
};
