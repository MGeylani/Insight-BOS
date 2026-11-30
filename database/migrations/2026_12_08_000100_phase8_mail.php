<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 (mail): the outbox the scheduler empties every minute (no queue worker on the hosting),
 * and each person's notification preferences (in-app / email / daily digest per group).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_mails', function (Blueprint $t) {
            $t->id();
            $t->string('to_email', 190);
            $t->string('to_name', 190)->nullable();
            $t->json('cc')->nullable();
            $t->string('reply_to', 190)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 60);
            $t->string('subject', 255);
            $t->longText('html');
            $t->json('attachments')->nullable(); // [{name, path (local disk), mime}]
            $t->string('subject_type', 40)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('status', 12)->default('pending'); // pending | sent | failed
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('available_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'available_at']);
            $t->index(['subject_type', 'subject_id']);
            $t->index(['kind', 'created_at']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->json('notify_prefs')->nullable();
            $t->timestamp('digest_sent_at')->nullable();
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->date('client_reminded_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('client_reminded_on'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['notify_prefs', 'digest_sent_at']));
        Schema::dropIfExists('outbox_mails');
    }
};
