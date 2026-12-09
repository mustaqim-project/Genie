<?php

namespace App\Mail;

use App\Models\Shipment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VendorDoRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public Shipment $shipment;
    public ?string $customNotes;
    public string $emailSubject;
    public ?string $customBody = null;
    public ?string $customHeader = null;
    public ?string $customFooter = null;
    /** @var array<int, mixed> */
    protected array $extraAttachments = [];

    /**
     * Create a new message instance.
     */
    public function __construct(
        Shipment $shipment,
        ?string $customNotes = null,
        ?string $customSubject = null,
        ?string $customBody = null,
        ?string $customHeader = null,
        ?string $customFooter = null,
        array $extraAttachments = []
    ) {
        $this->shipment = $shipment;
        $this->customNotes = $customNotes;
        $clientName = $shipment->client?->name ?? 'Klien';
        $defaultSubject = "URGENT: Permintaan Invoice THC & DO Release - BL No: {$shipment->nomor_bl_awb} - {$clientName}";
        $trimmedSubject = $customSubject !== null ? trim($customSubject) : '';
        $this->emailSubject = $trimmedSubject !== '' ? $trimmedSubject : $defaultSubject;
        $trimmedBody = $customBody !== null ? trim($customBody) : '';
        $this->customBody = $trimmedBody !== '' ? $trimmedBody : null;
        $trimmedHeader = $customHeader !== null ? trim($customHeader) : '';
        $this->customHeader = $trimmedHeader !== '' ? $trimmedHeader : null;
        $trimmedFooter = $customFooter !== null ? trim($customFooter) : '';
        $this->customFooter = $trimmedFooter !== '' ? $trimmedFooter : null;
        $this->extraAttachments = $extraAttachments;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $from = null;
        $replyTo = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('email_accounts')) {
                $doAccount = \App\Models\EmailAccount::where('code', 'do')->first();
                if ($doAccount && !empty($doAccount->email_address)) {
                    $from = new \Illuminate\Mail\Mailables\Address($doAccount->email_address, $doAccount->display_name ?: 'GENIE Delivery Order');
                    $replyTo = [new \Illuminate\Mail\Mailables\Address($doAccount->reply_to ?: $doAccount->email_address)];
                }
            }
        } catch (\Throwable) {
        }

        return new Envelope(
            from: $from,
            replyTo: $replyTo,
            subject: $this->emailSubject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.vendor_do_request',
        );
    }

    public function attachments(): array
    {
        $out = [];
        foreach ($this->extraAttachments as $item) {
            if ($item instanceof \Illuminate\Http\UploadedFile && $item->isValid()) {
                $out[] = \Illuminate\Mail\Mailables\Attachment::fromPath($item->getRealPath())
                    ->as($item->getClientOriginalName())
                    ->withMime($item->getMimeType() ?: 'application/octet-stream');
            }
        }
        return $out;
    }
}
