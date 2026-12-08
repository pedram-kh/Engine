<?php

declare(strict_types=1);

namespace App\Modules\Editing\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-7.1 (plan §7, Q25): the ONE mail of PL-7.1: "a job was assigned to you", to the editor. It greets the editor by name and links to the
 * job; it carries no brand, creator or script name, no note, no date and no file name.
 */
final class EditingJobAssignedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $editorName,
        public readonly string $jobUlid,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('editing.job_assigned.subject'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.editing.job_assigned',
            with: [
                'editorName' => $this->editorName,
                'jobUrl' => rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/editor/jobs/'.$this->jobUlid,
            ],
        );
    }
}
