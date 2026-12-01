<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The digital signature of one printed version of a financial document. Never edited or deleted: a document that
 * changes gets a new version (a new code), and older codes keep verifying as «نسخة أقدم».
 * Built only by App\Services\Signatures\DocumentSigner.
 */
class DocumentSignature extends Model
{
    protected $fillable = [
        'code', 'kind', 'signable_type', 'signable_id', 'scope', 'version', 'number', 'party_type', 'party_id',
        'payload', 'digest', 'hmac', 'key_id', 'signed_by', 'signed_at',
    ];

    protected function casts(): array
    {
        return ['payload' => 'array', 'signed_at' => 'datetime', 'last_verified_at' => 'datetime'];
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by')->withTrashed();
    }

    /** The code as printed: ABCD-EFGH-JKMN. */
    public function formattedCode(): string
    {
        return implode('-', str_split($this->code, 4));
    }

    /** The fingerprint printed under the QR code: the first 16 hex digits of the HMAC, in groups of four. */
    public function fingerprint(): string
    {
        return implode(' ', str_split(strtoupper(substr($this->hmac, 0, 16)), 4));
    }

    public function url(): string
    {
        return rtrim((string) config('app.url'), '/').'/verify/'.$this->code;
    }
}
