<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reserving equipment for a shoot or a project. Overlapping bookings of one asset are refused.
        Schema::create('asset_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 255)->nullable();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // who will use it
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['asset_id', 'starts_at', 'ends_at']);
        });

        Schema::create('asset_maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16)->default('preventive'); // preventive | repair | inspection
            $table->string('title', 160);
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->date('scheduled_on');
            $table->date('done_on')->nullable();
            $table->decimal('cost', 14, 2)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->string('status', 16)->default('scheduled'); // scheduled | done | cancelled
            $table->unsignedSmallInteger('interval_months')->nullable(); // recurring: the next one is scheduled on completion
            $table->text('notes')->nullable();
            $table->date('reminded_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_on']);
        });

        // Software licences, hosting, domains: what renews when, and what it costs.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('category', 16)->default('software'); // software | hosting | domain | other
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('cost', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->string('cycle', 16)->default('yearly'); // monthly | yearly
            $table->date('renews_on');
            $table->boolean('auto_renew')->default(true);
            $table->unsignedSmallInteger('seats')->nullable();
            $table->string('account', 160)->nullable(); // the login / account it is registered to
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('active'); // active | cancelled
            $table->text('notes')->nullable();
            $table->date('reminded_for')->nullable(); // the renewal date already reminded about
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'renews_on']);
        });

        Schema::table('assets', fn (Blueprint $t) => $t->date('warranty_reminded_for')->nullable()->after('warranty_expires_at'));
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $t) => $t->dropColumn('warranty_reminded_for'));
        foreach (['subscriptions', 'asset_maintenances', 'asset_bookings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
