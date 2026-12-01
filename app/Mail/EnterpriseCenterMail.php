<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;

class EnterpriseCenterMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $emailSubject,
        public string $htmlBody,
        public string $textBody,
        public string $fromAddress,
        public string $fromName,
        public ?string $replyToAddress = null,
        public array $ccAddresses = [],
        public array $bccAddresses = [],
        public ?string $customMessageId = null,
        public ?string $inReplyTo = null,
        public ?string $referencesHeader = null,
        protected array $attachmentSpecs = []
    ) {
    }

    public function envelope(): Envelope
    {
        $replyTo = $this->replyToAddress ?: $this->fromAddress;

        return new Envelope(
            from: new Address($this->fromAddress, $this->fromName),
            replyTo: [new Address($replyTo)],
            cc: array_map(fn ($addr) => new Address($addr), array_values(array_filter($this->ccAddresses))),
            bcc: array_map(fn ($addr) => new Address($addr), array_values(array_filter($this->bccAddresses))),
            subject: $this->emailSubject,
            using: [
                function (Email $message): void {
                    $headers = $message->getHeaders();
                    if (!empty($this->customMessageId)) {
                        $cleanId = trim($this->customMessageId, '<> ');
                        if ($headers->has('Message-ID')) {
                            $headers->remove('Message-ID');
                        }
                        $headers->addIdHeader('Message-ID', $cleanId);
                    }
                    if (!empty($this->inReplyTo)) {
                        $headers->addIdHeader('In-Reply-To', trim($this->inReplyTo, '<> '));
                    }
                    if (!empty($this->referencesHeader)) {
                        $ids = array_values(array_filter(array_map(
                            fn ($t) => trim($t, '<> '),
                            preg_split('/\s+/', trim($this->referencesHeader)) ?: []
                        )));
                        if (!empty($ids)) {
                            $headers->addIdHeader('References', $ids);
                        }
                    }
                },
            ]
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->htmlBody,
            text: null,
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $out = [];
        foreach ($this->attachmentSpecs as $spec) {
            if (!empty($spec['raw_content']) && !empty($spec['filename'])) {
                $att = Attachment::fromData(fn () => $spec['raw_content'], $spec['filename']);
                if (!empty($spec['mime_type'])) {
                    $att->withMime($spec['mime_type']);
                }
                $out[] = $att;
            } elseif (!empty($spec['storage_disk']) && !empty($spec['storage_path']) && !empty($spec['filename'])) {
                $disk = $spec['storage_disk'];
                $path = $spec['storage_path'];
                if (Storage::disk($disk)->exists($path)) {
                    $att = Attachment::fromStorageDisk($disk, $path)->as($spec['filename']);
                    if (!empty($spec['mime_type'])) {
                        $att->withMime($spec['mime_type']);
                    }
                    $out[] = $att;
                }
            }
        }

        return $out;
    }
}
