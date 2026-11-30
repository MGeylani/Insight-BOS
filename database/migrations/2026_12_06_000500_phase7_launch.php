<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The log of database backups: where each one went and whether it worked.
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('status', 16)->default('ok'); // ok (off the server) | local (kept on the server only) | failed
            $table->foreignId('storage_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32)->nullable();
            $table->string('external_id', 1024)->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('local_path')->nullable();
            $table->unsignedInteger('tables')->default(0);
            $table->unsignedBigInteger('rows')->default(0);
            $table->boolean('encrypted')->default(false);
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }
};
