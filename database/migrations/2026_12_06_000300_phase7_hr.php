<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A contractor (employment_type = freelancer) is paid through a vendor in finance.
        Schema::table('employees', fn (Blueprint $table) => $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete());

        // Where a half day sits: start (no lateness that day), end (no early leave), time (a set time; cancels neither).
        Schema::table('leave_requests', fn (Blueprint $table) => $table->string('half_part', 8)->nullable()->after('half_day'));
        DB::table('leave_requests')->where('half_day', true)->update(['half_part' => 'start']);

        // A person's own working days, dated like the company schedule.
        Schema::create('user_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->json('work_days');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'effective_from']);
        });
        foreach (DB::table('users')->whereNotNull('work_days')->get(['id', 'work_days']) as $u) {
            $days = json_decode((string) $u->work_days, true);
            if (is_array($days) && $days) {
                DB::table('user_schedules')->insert(['user_id' => $u->id, 'effective_from' => '2000-01-01', 'work_days' => json_encode(array_values($days)), 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // Reusable review forms: items with weights, copied into each review when a cycle opens.
        Schema::create('review_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->json('items'); // [{title, target, weight}]
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Each renewal of a subscription: the period it bought, what it cost, and the expense it was booked as.
        Schema::create('subscription_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->date('period_start'); // the renewal date before this renewal
            $table->date('period_end');   // the renewal date after it
            $table->decimal('cost', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_renewals');
        Schema::dropIfExists('review_templates');
        Schema::dropIfExists('user_schedules');
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn('half_part'));
        Schema::table('employees', fn (Blueprint $table) => $table->dropConstrainedForeignId('vendor_id'));
    }
};
