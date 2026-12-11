<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MemberClaimVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $memberName,
        #[\SensitiveParameter] public string $token,
        #[\SensitiveParameter] public string $code,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Confirm your membership'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.member-claim-verification',
            with: [
                'name' => $this->memberName,
                'code' => $this->code,
                'url' => route('membership.claim.verify', ['token' => $this->token]),
            ],
        );
    }
}
