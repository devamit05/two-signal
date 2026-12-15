<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->connections() as $connection) {
            if (Schema::connection($connection)->hasTable('credit_transactions')) {
                continue;
            }

            Schema::connection($connection)->create('credit_transactions', function (Blueprint $table) {
                $table->id();
                $table->string('firebase_uid')->index();
                $table->char('statement_month', 7)->index();
                $table->date('occurred_on');
                $table->integer('points_delta');
                $table->integer('balance');
                $table->string('description')->nullable();
                $table->timestamps();

                $table->unique(['firebase_uid', 'statement_month', 'occurred_on'], 'credit_tx_user_month_day_unique');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->connections() as $connection) {
            Schema::connection($connection)->dropIfExists('credit_transactions');
        }
    }

    /**
     * @return list<string>
     */
    private function connections(): array
    {
        $names = [(string) config('database.default')];
        if (config('supabase.enabled')) {
            $names[] = (string) config('supabase.connection', 'supabase');
        }

        return array_values(array_unique(array_filter($names)));
    }
};
