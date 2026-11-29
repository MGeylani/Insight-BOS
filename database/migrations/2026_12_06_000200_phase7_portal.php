<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            // A file uploaded with a task comment (the file itself belongs to the task).
            $table->foreignId('comment_id')->nullable()->index();
            // A second record of the same stored file (a task file sent to the client as a deliverable version).
            $table->foreignId('source_id')->nullable()->index();
        });
        Schema::table('announcements', function (Blueprint $table) {
            // null = draft (or scheduled when publish_at is set). People are notified when it is actually published.
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('publish_at')->nullable();
        });
        DB::table('announcements')->whereNull('published_at')->update(['published_at' => DB::raw('created_at')]);
        // Approval no longer drafts invoices: the account manager issues them.
        DB::table('settings')->where('key', 'portal.invoice_on_approval')->delete();
        try {
            \Illuminate\Support\Facades\Cache::forget('setting.portal.invoice_on_approval');
        } catch (\Throwable) {
            // cache not reachable while migrating: it expires with the next config:cache / cache:clear
        }
    }

    public function down(): void
    {
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn(['published_at', 'publish_at']));
        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn(['comment_id', 'source_id']));
    }
};
