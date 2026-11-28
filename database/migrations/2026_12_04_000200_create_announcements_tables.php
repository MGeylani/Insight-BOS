<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Announcements and circulars. The audience (everyone, departments, teams or named people) is resolved
| when read, so people who join a department later see its standing announcements. announcement_reads
| records who opened it and who confirmed reading it (for circulars that require acknowledgement).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->json('body')->nullable();
            $table->text('body_text')->nullable();
            $table->string('kind', 20)->default('news'); // news | circular | policy | event
            $table->string('audience', 20)->default('all'); // all | departments | teams | users
            $table->json('audience_ids')->nullable();
            $table->boolean('pinned')->default(false);
            $table->boolean('requires_ack')->default(false);
            $table->date('ack_due')->nullable();
            $table->timestamp('pinned_until')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->unique(['announcement_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};
