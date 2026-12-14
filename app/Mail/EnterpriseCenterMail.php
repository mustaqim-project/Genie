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
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class EnterpriseCenterMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @var array<int, array{cid:string, bytes:string, mime:string, filename:string}> */
    protected array $inlineSignatureEmbeds = [];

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
        $this->htmlBody = $this->extractInlineDataImages($this->htmlBody);
    }

    protected function extractInlineDataImages(string $html): string
    {
        if ($html === '' || !str_contains($html, 'data:image/')) {
            return $html;
        }

        $counter = 0;
        return (string) preg_replace_callback(
            '/src=(["\'])data:image\/(png|jpeg|jpg|gif|webp);base64,([A-Za-z0-9+\/=\s]+)\1/i',
            function (array $matches) use (&$counter): string {
                $extRaw = strtolower($matches[2]);
                $mime = $extRaw === 'jpg' ? 'image/jpeg' : 'image/' . $extRaw;
                $b64 = preg_replace('/\s+/', '', $matches[3]) ?: '';
                $bytes = base64_decode($b64, true);
                if ($bytes === false || $bytes === '') {
                    return $matches[0];
                }
                $counter++;
                $ext = $extRaw === 'jpeg' ? 'jpg' : $extRaw;
                $cid = 'sigimg-' . $counter . '-' . Str::random(8) . '@genie.local';
                $this->inlineSignatureEmbeds[] = [
                    'cid' => $cid,
                    'bytes' => $bytes,
                    'mime' => $mime,
                    'filename' => "signature-{$counter}.{$ext}",
                ];
                return 'src="cid:' . $cid . '"';
            },
            $html
        );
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
                    foreach ($this->inlineSignatureEmbeds as $embed) {
                        $part = (new DataPart($embed['bytes'], $embed['filename'], $embed['mime']))
                            ->asInline()
                            ->setContentId($embed['cid']);
                        $message->addPart($part);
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
