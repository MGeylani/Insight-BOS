<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mail controls: a client that does not use email gets no automatic emails (set by the team, or by the client
 * from the link in a reminder); the outbox keeps that link for the List-Unsubscribe header.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $t) {
            $t->boolean('mail_opt_out')->default(false);
            $t->timestamp('mail_opt_out_at')->nullable();
            $t->string('mail_opt_out_source', 10)->nullable(); // team | link
        });
        Schema::table('outbox_mails', function (Blueprint $t) {
            $t->string('unsubscribe_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outbox_mails', fn (Blueprint $t) => $t->dropColumn('unsubscribe_url'));
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn(['mail_opt_out', 'mail_opt_out_at', 'mail_opt_out_source']));
    }
};
