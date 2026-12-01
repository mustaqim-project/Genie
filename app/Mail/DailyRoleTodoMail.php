<?php

namespace App\Mail;

use App\Models\Todo;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DailyRoleTodoMail extends Mailable
{
    use Queueable, SerializesModels;

    public User $recipient;
    public string $roleDisplay;
    public array $tasks;
    public Carbon $briefingDate;
    public Todo $todo;
    public string $emailSubject;

    /**
     * Create a new message instance.
     */
    public function __construct(
        User $recipient,
        string $roleDisplay,
        array $tasks,
        Carbon $briefingDate,
        Todo $todo
    ) {
        $this->recipient = $recipient;
        $this->roleDisplay = $roleDisplay;
        $this->tasks = $tasks;
        $this->briefingDate = $briefingDate;
        $this->todo = $todo;

        $count = count($tasks);
        $this->emailSubject = "[GENIE 07:00 WIB] To-Do List {$roleDisplay} ({$count} Tugas) — " . $briefingDate->format('d M Y');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.daily_role_todo',
        );
    }
}
