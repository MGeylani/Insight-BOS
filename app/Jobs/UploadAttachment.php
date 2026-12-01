<?php

namespace App\Jobs;

use App\Models\Attachment;
use App\Services\Storage\Attachments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one large file to the cloud storage outside the request (phase 11): the person gets the page back at once
 * and sees «قيد الرفع» until it is there. Safe to run twice: Attachments::attempt() returns early once uploaded.
 * Whatever still fails after the tries is picked up by `storage:retry` like any failed upload.
 */
class UploadAttachment implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds before the second and third try */
    public array $backoff = [60, 300];

    public function __construct(public int $attachmentId) {}

    public function handle(): void
    {
        $a = Attachment::find($this->attachmentId);
        if (! $a || $a->isUploaded()) {
            return;
        }
        if (! Attachments::attempt($a) && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }
}
