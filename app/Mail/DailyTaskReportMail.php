<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DailyTaskReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<int, array{employee_name: string, tasks: array<int, array{title: string, description: string|null, completed: bool, completed_at: string|null}>}> $employees */
    public function __construct(
        public string $reportDate,
        public array $employees,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Rapport quotidien des tâches — {$this->reportDate}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.daily-task-report',
        );
    }
}
