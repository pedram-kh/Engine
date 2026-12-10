<?php

declare(strict_types=1);

namespace App\Modules\Editing\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * PL-7.3 (plan §7, Q25): "changes were requested on your job", to the editor, once per round. It greets the editor by name and links to
 * the job's revisions; it carries no brand, creator or script name, no note, no comment, no date and no file name.
 */
final class EditingChangesRequestedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $editorName,
        public readonly string $jobUlid,
        // PL-8 Part 2 (plan §9): the round carries the brand's feedback: one fixed line more ("This round includes feedback from the
        // client"). Never the client's comment, note or name.
        public readonly bool $withClient = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('editing.changes_requested.subject'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.editing.changes_requested',
            with: [
                'editorName' => $this->editorName,
                'withClient' => $this->withClient,
                'jobUrl' => rtrim((string) config('app.frontend_main_url', 'http://127.0.0.1:5173'), '/').'/editor/jobs/'.$this->jobUlid.'/revisions',
            ],
        );
    }
}
