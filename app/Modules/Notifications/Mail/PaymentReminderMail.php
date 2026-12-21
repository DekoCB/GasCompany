<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PaymentReminderMail extends Mailable
{
    /**
     * @param  list<array{sale: string, number: int, due_date: string, pending: string, overdue: bool}>  $installments
     */
    public function __construct(
        public readonly string $customerName,
        public readonly string $companyName,
        public readonly array $installments,
        public readonly string $total,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Recordatorio de pago · {$this->companyName}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-reminder');
    }
}
