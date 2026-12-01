<?php

namespace App\Mail;

use App\Models\Shipment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DemurrageAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public Shipment $shipment;
    public int $daysLeft;
    public string $urgency;
    public string $emailSubject;

    /**
     * Create a new message instance.
     */
    public function __construct(Shipment $shipment, int $daysLeft, string $urgency)
    {
        $this->shipment = $shipment;
        $this->daysLeft = $daysLeft;
        $this->urgency = $urgency;
        $statusLabel = $daysLeft < 0
            ? 'KEDALUWARSA ' . abs($daysLeft) . ' HARI'
            : "H-{$daysLeft}";
        $this->emailSubject = "[{$urgency}] Peringatan Free Time Demurrage ({$statusLabel}) — {$shipment->project_no} / {$shipment->nomor_kontainer}";
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emailSubject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.demurrage_alert',
        );
    }
}
