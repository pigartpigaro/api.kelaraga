<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('business_branches')->nullOnDelete();
            $table->string('name');
            $table->string('category', 40)->default('beverage'); // food | beverage | merchandise | other
            $table->string('sku', 60)->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->integer('stock')->default(0);
            $table->boolean('track_stock')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'is_active']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('business_branches')->cascadeOnDelete();
            $table->string('category', 50)->default('operational'); // operational | utilities | salary | maintenance | supplies | other
            $table->string('title');
            $table->decimal('amount', 15, 2);
            $table->date('expense_date')->index();
            $table->string('payment_method', 30)->default('cash');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'branch_id', 'expense_date']);
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('package_id')->constrained('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('products');
    }
};
