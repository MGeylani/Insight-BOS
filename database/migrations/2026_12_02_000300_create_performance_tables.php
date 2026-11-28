<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A review round for the whole team (quarterly, yearly…). Opening it creates one review per person.
        Schema::create('review_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_date')->nullable();
            $table->string('status', 16)->default('open'); // open | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One person's review: goals (KPIs) scored by the person and the reviewer, plus written feedback.
        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_cycle_id')->nullable()->constrained()->cascadeOnDelete(); // null = one-off (probation…)
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 16)->default('draft'); // draft | shared | acknowledged
            $table->text('self_assessment')->nullable();
            $table->timestamp('self_submitted_at')->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->text('summary')->nullable();
            $table->unsignedTinyInteger('overall_rating')->nullable(); // 1–5, the reviewer's overall verdict
            $table->timestamp('shared_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->string('employee_comment', 2000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['review_cycle_id', 'user_id']);
        });

        Schema::create('review_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained()->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('target', 255)->nullable(); // the measurable target, e.g. "20 posts a month"
            $table->unsignedTinyInteger('weight')->default(1);
            $table->unsignedTinyInteger('self_score')->nullable(); // 1–5
            $table->unsignedTinyInteger('manager_score')->nullable(); // 1–5
            $table->string('comment', 1000)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['review_goals', 'performance_reviews', 'review_cycles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
