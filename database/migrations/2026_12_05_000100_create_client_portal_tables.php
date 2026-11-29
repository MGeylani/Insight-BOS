<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client portal (phase 6, step 4): portal accounts (guest users tied to a client contact), deliverables
 * with their versions (attachments) and the client's decisions, a temporary review link per deliverable,
 * the agreed revision rounds on contracts, and files marked as visible to the client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('is_guest')->constrained('clients')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->after('client_id')->constrained('contacts')->nullOnDelete();
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->unsignedSmallInteger('revision_rounds')->nullable()->after('terms');
        });

        Schema::table('attachments', function (Blueprint $table) {
            $table->boolean('client_visible')->default(false)->after('version');
        });

        Schema::create('deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->unsignedBigInteger('contract_schedule_id')->nullable(); // the payment the approval releases
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('draft'); // draft | sent | changes | approved | cancelled
            $table->unsignedSmallInteger('revisions_allowed')->nullable();
            $table->unsignedSmallInteger('revision_count')->default(0);
            $table->unsignedBigInteger('sent_attachment_id')->nullable(); // the version the client reviews
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_by_name', 120)->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable(); // draft invoice made on approval
            $table->string('link_hash', 64)->nullable()->unique(); // sha256 of the review link token
            $table->timestamp('link_expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['client_id', 'status']);
        });

        Schema::create('deliverable_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deliverable_id')->constrained('deliverables')->cascadeOnDelete();
            $table->unsignedBigInteger('attachment_id')->nullable();
            $table->string('decision', 20); // approved | changes
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 120)->nullable();
            $table->string('via', 10)->default('portal'); // portal | link
            $table->timestamps();
        });

        Schema::table('proof_comments', function (Blueprint $table) {
            $table->foreignId('task_id')->nullable()->change();
            $table->foreignId('deliverable_id')->nullable()->after('task_id')->constrained('deliverables')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('proof_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deliverable_id');
        });
        Schema::dropIfExists('deliverable_reviews');
        Schema::dropIfExists('deliverables');
        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn('client_visible'));
        Schema::table('contracts', fn (Blueprint $table) => $table->dropColumn('revision_rounds'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
            $table->dropConstrainedForeignId('client_id');
        });
    }
};
