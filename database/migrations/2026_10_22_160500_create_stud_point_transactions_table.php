<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->connections() as $connection) {
            $schema = Schema::connection($connection);

            if (! $schema->hasTable('stud_point_transactions')) {
                $schema->create('stud_point_transactions', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('remote_id')->unique();
                    $table->string('etransaction_id')->nullable()->index();
                    $table->string('firebase_uid')->index();
                    $table->char('statement_month', 7)->index();
                    $table->timestamp('transaction_date')->nullable();
                    $table->integer('points');
                    $table->string('transaction_type')->nullable();
                    $table->string('product_name')->nullable();
                    $table->string('currency', 8)->nullable();
                    $table->timestamps();
                });
            }

            if ($schema->hasTable('audience_members') && ! $schema->hasColumn('audience_members', 'month_credit_changes')) {
                $schema->table('audience_members', function (Blueprint $table) {
                    $table->text('month_credit_changes')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->connections() as $connection) {
            $schema = Schema::connection($connection);
            if ($schema->hasTable('audience_members') && $schema->hasColumn('audience_members', 'month_credit_changes')) {
                $schema->table('audience_members', function (Blueprint $table) {
                    $table->dropColumn('month_credit_changes');
                });
            }
            $schema->dropIfExists('stud_point_transactions');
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
