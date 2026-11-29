<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A discount on the whole invoice (on top of line discounts), shared between the lines by their value.
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('discount_type', 8)->nullable(); // percent | amount
            $table->decimal('discount_value', 14, 2)->default(0);
        });
        // The line's share of the invoice discount, in the invoice currency (kept so revenue by service stays exact).
        Schema::table('invoice_items', fn (Blueprint $table) => $table->decimal('doc_discount', 14, 2)->default(0));

        // Who carries an approved expense: the company (no client and no project), a client / project, or several by percent.
        // An expense without rows is carried 100% by its own project / client, as before.
        Schema::create('expense_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('percent', 5, 2);
            $table->timestamps();
            $table->index(['project_id']);
            $table->index(['client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_allocations');
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropColumn('doc_discount'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['discount_type', 'discount_value']));
    }
};
