<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountMessage extends Mailable
{
    public function __construct(
        public string $heading,
        public string $messageText,
        public ?string $link = null,
        public ?string $buttonLabel = null,
        public ?array $receipt = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        if ($this->link !== null && $this->buttonLabel !== null) {
            return new Content(markdown: $this->receipt ? 'emails.application-receipt' : 'emails.account-action');
        }

        return new Content(text: 'emails.account-message');
    }
}
