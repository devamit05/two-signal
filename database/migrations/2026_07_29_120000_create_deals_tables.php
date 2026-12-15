<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_retailers', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->unsignedSmallInteger('api_id')->unique();
            $table->boolean('active')->default(true);
            $table->timestamp('last_fetched_at')->nullable();
            $table->timestamps();
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('api_id')->index();
            $table->string('retailer')->index();
            $table->string('product_name');
            $table->text('description')->nullable();
            $table->string('set_number')->nullable()->index();
            $table->string('aw_product_id')->index();
            $table->string('merchant_product_id')->nullable();
            $table->string('merchant_name')->nullable();
            $table->string('merchant_category')->nullable();
            $table->string('image_url', 1000)->nullable();
            $table->string('url', 2000)->nullable();
            $table->string('currency', 8)->nullable();
            $table->decimal('search_price', 10, 2)->nullable()->index();
            $table->decimal('original_price', 10, 2)->nullable();
            $table->unsignedSmallInteger('discount')->default(0)->index();
            $table->boolean('in_stock')->default(false)->index();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();

            $table->unique(['api_id', 'aw_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deals');
        Schema::dropIfExists('deal_retailers');
    }
};
