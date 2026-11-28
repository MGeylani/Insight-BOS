<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedSmallInteger('useful_life_months')->nullable(); // straight-line depreciation; null = not depreciated
            $table->decimal('salvage_percent', 5, 2)->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 20)->unique(); // AST-0001, printed on the QR label
            $table->string('name', 160);
            $table->foreignId('asset_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('brand', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial', 120)->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->decimal('fx_rate', 18, 6)->default(1); // units of currency per 1 USD on the purchase date
            $table->unsignedSmallInteger('useful_life_months')->nullable(); // overrides the category
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('available'); // available | assigned | maintenance | disposed
            $table->string('condition', 16)->default('good'); // new | good | fair | damaged
            $table->string('location', 120)->nullable();
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('warranty_provider', 120)->nullable();
            $table->date('warranty_expires_at')->nullable();
            $table->date('disposed_at')->nullable();
            $table->string('disposal_method', 16)->nullable(); // sold | scrapped | donated | lost
            $table->decimal('disposal_value', 14, 2)->nullable();
            $table->string('disposal_note', 1000)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'asset_category_id']);
        });

        // Custody history: who held what, when, and in which condition it left and came back.
        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('assigned_at');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('condition_out', 16);
            $table->string('note_out', 1000)->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('condition_in', 16)->nullable();
            $table->string('note_in', 1000)->nullable();
            $table->timestamps();
            $table->index(['asset_id', 'returned_at']);
            $table->index(['user_id', 'returned_at']);
        });

        if (! DB::table('number_sequences')->where('type', 'asset')->exists()) {
            DB::table('number_sequences')->insert([
                'type' => 'asset', 'label' => 'رموز الأصول', 'prefix' => 'AST', 'padding' => 4, 'yearly_reset' => false,
                'last_number' => 0, 'current_year' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['asset_assignments', 'assets', 'asset_categories'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('number_sequences')->where('type', 'asset')->where('last_number', 0)->delete();
    }
};
