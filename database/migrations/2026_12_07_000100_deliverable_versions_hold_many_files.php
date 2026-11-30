<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A deliverable is the task's work, not one file: a version is a set of files (a carousel, say) that share
        // a version number. The client reviews the version that was sent, with all its files.
        Schema::table('deliverables', fn (Blueprint $table) => $table->unsignedInteger('sent_version')->nullable()->after('sent_attachment_id'));
        foreach (DB::table('deliverables')->whereNotNull('sent_attachment_id')->get(['id', 'sent_attachment_id']) as $d) {
            DB::table('deliverables')->where('id', $d->id)->update(['sent_version' => DB::table('attachments')->where('id', $d->sent_attachment_id)->value('version') ?? 1]);
        }
    }

    public function down(): void
    {
        Schema::table('deliverables', fn (Blueprint $table) => $table->dropColumn('sent_version'));
    }
};
