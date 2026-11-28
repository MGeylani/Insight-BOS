<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Presence: refreshed (at most once a minute) on every request.
        Schema::table('users', fn (Blueprint $t) => $t->timestamp('last_seen_at')->nullable()->after('last_login_at'));

        // Check-in / check-out sessions with the server's clock. Several per day are allowed (breaks).
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('check_in_at');
            $table->dateTime('check_out_at')->nullable();
            $table->string('in_ip', 45)->nullable();
            $table->string('out_ip', 45)->nullable();
            $table->boolean('auto_closed')->default(false); // closed by the nightly job: HR may correct it
            $table->string('note', 255)->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'check_in_at']);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('kind', 16)->default('vacation'); // vacation | sick | other (feeds time_off.type)
            $table->string('color', 9)->default('#0082F6');
            $table->decimal('days_per_year', 5, 1)->nullable(); // null = no yearly limit
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Per-person yearly allowance that replaces the type's default (carry-over, seniority…).
        Schema::create('leave_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('days', 5, 1);
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'leave_type_id', 'year']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('half_day')->default(false);
            $table->decimal('days', 5, 1); // working days at request time (the balance uses this)
            $table->string('reason', 1000)->nullable();
            $table->string('status', 16)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'starts_on']);
            $table->index(['status', 'starts_on']);
        });

        // Approved leave becomes a time_off row so workload capacity follows it.
        Schema::table('time_off', fn (Blueprint $t) => $t->foreignId('leave_request_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete());

        // Daily work log: what was done, what blocks, and the manager's rating.
        Schema::create('work_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->text('summary');
            $table->text('blockers')->nullable();
            $table->unsignedTinyInteger('rating')->nullable(); // 1–5
            $table->string('rating_note', 1000)->nullable();
            $table->foreignId('rated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rated_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_logs');
        Schema::table('time_off', function (Blueprint $t) {
            $t->dropConstrainedForeignId('leave_request_id');
        });
        foreach (['leave_requests', 'leave_allowances', 'leave_types', 'attendance_sessions'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('last_seen_at'));
    }
};
