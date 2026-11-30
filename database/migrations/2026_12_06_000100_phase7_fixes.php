<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The hourly cost is salary data: it lives on the HR record, not on the login account.
        Schema::table('employees', fn (Blueprint $table) => $table->decimal('hourly_cost', 10, 2)->nullable()->after('allowances'));
        foreach (DB::table('users')->whereNotNull('hourly_cost')->get(['id', 'hourly_cost']) as $u) {
            if (! DB::table('employees')->where('user_id', $u->id)->exists()) {
                DB::table('employees')->insert(['user_id' => $u->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('employees')->where('user_id', $u->id)->update(['hourly_cost' => $u->hourly_cost]);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('hourly_cost'));
        // The folded/open sidebar follows the person across browsers.
        Schema::table('users', fn (Blueprint $table) => $table->boolean('sidebar_collapsed')->default(false));
        // Moving a task's due date moves the tasks waiting on it; a list can switch that off.
        Schema::table('task_lists', fn (Blueprint $table) => $table->boolean('auto_shift')->default(true));
    }

    public function down(): void
    {
        Schema::table('task_lists', fn (Blueprint $table) => $table->dropColumn('auto_shift'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('sidebar_collapsed'));
        Schema::table('users', fn (Blueprint $table) => $table->decimal('hourly_cost', 10, 2)->nullable());
        foreach (DB::table('employees')->whereNotNull('hourly_cost')->get(['user_id', 'hourly_cost']) as $e) {
            DB::table('users')->where('id', $e->user_id)->update(['hourly_cost' => $e->hourly_cost]);
        }
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('hourly_cost'));
    }
};
