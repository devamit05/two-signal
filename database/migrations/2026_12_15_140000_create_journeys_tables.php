<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('journeys')) {
            Schema::create('journeys', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->string('name');
                $table->string('state', 16)->default('active');
                $table->json('trigger');
                $table->json('steps');
                $table->unsignedInteger('reentry_seconds')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('journey_enrollments')) {
            Schema::create('journey_enrollments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('journey_id')->constrained('journeys')->cascadeOnDelete();
                $table->foreignId('app_user_id')->constrained('app_users')->cascadeOnDelete();
                $table->string('state', 16)->default('active');
                $table->unsignedInteger('current_step')->default(0);
                $table->timestamp('next_run_at')->nullable()->index();
                $table->timestamp('entered_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->string('exit_reason', 64)->nullable();
                $table->timestamps();
                $table->index(['state', 'next_run_at']);
            });
        }

        if (! Schema::hasTable('journey_step_runs')) {
            Schema::create('journey_step_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('journey_enrollment_id')->constrained('journey_enrollments')->cascadeOnDelete();
                $table->unsignedInteger('step_index');
                $table->string('status', 16);
                $table->timestamps();
                $table->unique(['journey_enrollment_id', 'step_index'], 'journey_step_runs_enrollment_step_unique');
            });
        }

        $exists = DB::table('journeys')->where('key', 'billing_error')->exists();
        if ($exists) {
            return;
        }

        $now = now();
        DB::table('journeys')->insert([
            'key' => 'billing_error',
            'name' => 'Billing error',
            'state' => 'active',
            'trigger' => json_encode([
                'type' => 'subscription_event',
                'event' => 'BILLING_ISSUE',
            ]),
            'steps' => json_encode([
                [
                    'type' => 'send_email',
                    'subject' => 'Please update your payment method',
                    'body' => "Hi {{ name }},\n\nWe could not renew your Brick Search subscription. Update your payment method to keep your access.",
                ],
                ['type' => 'end'],
            ]),
            'reentry_seconds' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('journey_step_runs');
        Schema::dropIfExists('journey_enrollments');
        Schema::dropIfExists('journeys');
    }
};
