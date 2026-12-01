<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Phase 9 — digital signatures. Every financial document printed or emailed (invoice, receipt and refund voucher,
| client statement, payslip, payout voucher) carries a verification code, a QR code and a fingerprint. The row
| keeps what was printed (payload), its digest and an HMAC over both, so a forged or altered paper copy is caught
| by comparing it with the verification page.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_signatures', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('kind', 30);
            $table->string('signable_type', 40);
            $table->unsignedBigInteger('signable_id');
            $table->string('scope', 64)->default('');
            $table->unsignedInteger('version')->default(1);
            $table->string('number', 60)->nullable();
            $table->string('party_type', 20)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->json('payload');
            $table->char('digest', 64);
            $table->char('hmac', 64);
            $table->char('key_id', 8);
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at');
            $table->unsignedInteger('verify_count')->default(0);
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
            $table->index(['signable_type', 'signable_id', 'kind', 'scope']);
            $table->index(['party_type', 'party_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_signatures');
    }
};
