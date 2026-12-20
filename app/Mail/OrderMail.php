<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order, public string $headline)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[{$this->order->code}] {$this->headline} - " . config('laundry.name'),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.order');
    }
}
