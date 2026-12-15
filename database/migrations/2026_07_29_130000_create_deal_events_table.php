<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->nullable()->constrained('deals')->nullOnDelete();
            $table->string('event'); // discount_started | discount_increased | discount_decreased | discount_ended | price_changed
            $table->unsignedSmallInteger('api_id')->index();
            $table->string('retailer')->index();
            $table->string('set_number')->nullable()->index();
            $table->string('product_name');
            $table->string('url', 2000)->nullable();
            $table->string('currency', 8)->nullable();
            $table->decimal('previous_price', 10, 2)->nullable();
            $table->decimal('search_price', 10, 2)->nullable();
            $table->decimal('original_price', 10, 2)->nullable();
            $table->unsignedSmallInteger('previous_discount')->nullable();
            $table->unsignedSmallInteger('discount')->default(0)->index();
            $table->boolean('in_stock')->default(false);
            $table->timestamp('detected_at')->index();
            $table->timestamps();

            $table->index(['retailer', 'detected_at']);
            $table->index(['event', 'detected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_events');
    }
};
