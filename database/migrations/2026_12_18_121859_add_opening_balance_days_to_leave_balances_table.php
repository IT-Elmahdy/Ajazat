<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('leave_balances', function (Blueprint $table) {
            $table->decimal('opening_balance_days', 5, 2)->default(0)->after('year');
        });

        Schema::table('leave_balances', function (Blueprint $table) {
            $table->unique(['user_id', 'leave_type_id', 'year'], 'leave_balances_user_type_year_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leave_balances', function (Blueprint $table) {
            $table->dropUnique('leave_balances_user_type_year_unique');
        });

        Schema::table('leave_balances', function (Blueprint $table) {
            $table->dropColumn('opening_balance_days');
        });
    }
};
