<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DivisionEmailMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $viewName;
    public array $viewDataPayload;
    public string $emailSubject;
    public string $fromAddress;
    public string $fromName;
    public ?string $replyToAddress;
    protected ?string $attachmentContent;
    protected ?string $attachmentFilename;

    public function __construct(
        string $viewName,
        array $viewDataPayload,
        string $emailSubject,
        string $fromAddress,
        string $fromName,
        ?string $replyToAddress = null,
        ?string $attachmentContent = null,
        ?string $attachmentFilename = null
    ) {
        $this->viewName = $viewName;
        $this->viewDataPayload = $viewDataPayload;
        $this->emailSubject = $emailSubject;
        $this->fromAddress = $fromAddress;
        $this->fromName = $fromName;
        $this->replyToAddress = $replyToAddress;
        $this->attachmentContent = $attachmentContent;
        $this->attachmentFilename = $attachmentFilename;
    }

    public function envelope(): Envelope
    {
        $replyTo = $this->replyToAddress ?: $this->fromAddress;

        return new Envelope(
            from: new Address($this->fromAddress, $this->fromName),
            replyTo: [new Address($replyTo)],
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: $this->viewName,
            with: $this->viewDataPayload,
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if ($this->attachmentContent === null || $this->attachmentFilename === null) {
            return [];
        }

        return [
            Attachment::fromData(fn () => $this->attachmentContent, $this->attachmentFilename)
                ->withMime('application/pdf'),
        ];
    }
}
