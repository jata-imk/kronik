<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CommunicationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $messageSubject,
        public string $messageBody,
        public string $sender,
        public string $messageFormat = 'text',
        public ?string $senderName = null,
        public ?string $replyToAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->sender, filled($this->senderName) ? $this->senderName : null),
            replyTo: filled($this->replyToAddress) ? [new Address($this->replyToAddress)] : [],
            subject: $this->messageSubject,
        );
    }

    public function content(): Content
    {
        if ($this->messageFormat === 'html') {
            return new Content(
                htmlString: app(\App\Services\TemplateHtmlView::class)->render($this->messageBody),
            );
        }

        return new Content(
            text: 'emails.communication',
            with: ['messageBody' => $this->messageBody],
        );
    }
}
