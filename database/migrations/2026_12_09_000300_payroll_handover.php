<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Phase 9 — salary handover. Payslips stay with finance (no email to staff): the accountant hands each salary
| over (cash against a signed payslip, or a transfer) and uploads the proof; that closes the line and books its expense.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn('payslip_sent_at');
        });
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->date('delivered_on')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
            $table->dropConstrainedForeignId('delivered_by');
            $table->dropColumn(['delivered_on', 'delivered_at']);
        });
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->timestamp('payslip_sent_at')->nullable();
        });
    }
};
