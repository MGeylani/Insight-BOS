<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Phase 9 — payroll. One monthly run in USD for everyone on a monthly salary (contractors stay on vendor bills):
| draft → review → approved → paid. Lines snapshot the salary; items are what adds up to the net pay.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->date('period')->unique(); // first day of the month
            $table->date('pay_date')->nullable(); // planned: the 1st of the next month
            $table->string('status', 12)->default('draft'); // draft | review | approved | paid
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('return_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('job_title', 120)->nullable();
            // Salary as in the employee file at calculation time, and its rate to USD.
            $table->decimal('base_salary', 14, 2)->default(0);
            $table->decimal('allowances', 14, 2)->default(0);
            $table->string('pay_currency', 3)->default('USD');
            $table->decimal('fx_rate', 14, 6)->default(1);
            $table->unsignedTinyInteger('work_days')->default(0); // the person's working days in the month
            $table->unsignedTinyInteger('employed_days')->default(0); // of which between hire and last day
            $table->decimal('day_rate', 14, 4)->default(0); // USD
            $table->unsignedSmallInteger('day_minutes')->default(480);
            $table->string('payment_method', 12)->default('transfer'); // cash | transfer — chosen per run
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete(); // paid from
            $table->string('payout', 255)->nullable(); // bank account / e-wallet at the time
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'user_id']);
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->date('period'); // first day of the month
            $table->string('kind', 12); // bonus | deduction
            $table->decimal('amount', 14, 2); // USD
            $table->string('reason', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['period', 'user_id']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_line_id')->constrained()->cascadeOnDelete();
            // earnings: base | allowances | bonus | commission; deductions: absence | unpaid_leave | lateness | advance | deduction
            $table->string('kind', 16);
            $table->string('direction', 10); // earning | deduction
            $table->string('label', 255);
            $table->decimal('amount', 14, 2)->default(0); // USD, positive
            $table->decimal('quantity', 12, 2)->nullable(); // days / minutes / collected USD
            $table->decimal('rate', 14, 4)->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('advance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('adjustment_id')->nullable()->constrained('payroll_adjustments')->nullOnDelete();
            $table->boolean('edited')->default(false); // changed by hand: a recalculation keeps it
            $table->decimal('suggested', 14, 2)->nullable(); // what the system proposed before the edit
            $table->string('note', 255)->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('advance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->decimal('amount', 14, 2); // USD
            $table->string('reason', 500)->nullable();
            $table->string('repay_mode', 12)->default('once'); // once | instalments
            $table->unsignedTinyInteger('instalments')->nullable();
            $table->string('status', 12)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('advance_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('advances', function (Blueprint $table) {
            // Salary advances: recovered from payroll at once or in equal monthly instalments, from repay_from.
            $table->string('repay_mode', 12)->default('once')->after('kind');
            $table->unsignedTinyInteger('instalments')->nullable()->after('repay_mode');
            $table->date('repay_from')->nullable()->after('instalments');
        });

        Schema::table('advance_returns', function (Blueprint $table) {
            $table->foreignId('payroll_item_id')->nullable()->after('advance_id')->constrained()->nullOnDelete();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('payroll_run_id')->nullable()->after('cost_center_id')->constrained()->nullOnDelete();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('commission_rate', 5, 2)->nullable()->after('allowances'); // % of collected sales
            $table->string('pay_method', 12)->nullable()->after('commission_rate'); // cash | transfer: the default
            $table->string('bank_name', 120)->nullable()->after('pay_method');
            $table->string('bank_account', 120)->nullable()->after('bank_name'); // IBAN / account number
            $table->string('ewallet', 160)->nullable()->after('bank_account');
        });
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['commission_rate', 'pay_method', 'bank_name', 'bank_account', 'ewallet']));
        Schema::table('expenses', fn (Blueprint $t) => $t->dropConstrainedForeignId('payroll_run_id'));
        Schema::table('advance_returns', fn (Blueprint $t) => $t->dropConstrainedForeignId('payroll_item_id'));
        Schema::table('advances', fn (Blueprint $t) => $t->dropColumn(['repay_mode', 'instalments', 'repay_from']));
        foreach (['advance_requests', 'payroll_items', 'payroll_adjustments', 'payroll_lines', 'payroll_runs'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
