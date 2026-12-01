<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Phase 11 — indexes found by measuring a year of data (`bos:volume`, `bos:measure`), each for a query that ran
| on every page or scanned a whole table. See docs/DEPLOY.md ← «الأداء».
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            // The running timer in the header of every page (user_id + ended_at is null): it walked the whole table.
            $table->index(['user_id', 'ended_at']);
            // Period totals in finance and reports (all people): started_at alone.
            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'ended_at']);
            $table->dropIndex(['started_at']);
        });
    }
};
