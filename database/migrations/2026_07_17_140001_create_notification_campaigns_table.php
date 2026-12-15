<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_campaigns')) {
            return;
        }

        Schema::create('notification_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('onesignal_id')->nullable()->index();
            $table->string('channel'); // push | email
            $table->string('name')->nullable();
            $table->string('subject')->nullable();
            $table->string('heading')->nullable();
            $table->text('body')->nullable();
            $table->string('audience')->default('all');
            $table->string('segment')->nullable();
            $table->string('status')->default('draft'); // draft | queued | sent | scheduled | failed | cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients')->nullable();
            $table->json('payload')->nullable();
            $table->json('response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_campaigns');
    }
};
