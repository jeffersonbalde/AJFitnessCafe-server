<?php

namespace App\Mail;

use App\Models\Order;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderPaidReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        $envelope = new Envelope(
            subject: 'Receipt — '.$this->order->order_number,
        );

        $bcc = config('storefront.mail_receipt_bcc');
        if (is_string($bcc) && trim($bcc) !== '') {
            $emails = array_filter(array_map('trim', explode(',', $bcc)));
            if ($emails !== []) {
                $envelope->bcc($emails);
            }
        }

        return $envelope;
    }

    public function content(): Content
    {
        $this->order->loadMissing('items');

        return new Content(
            view: 'mail.order-paid-receipt',
            with: [
                'order' => $this->order,
                'storeName' => config('app.name', 'Store'),
            ],
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        $this->order->loadMissing('items');

        $pdf = Pdf::loadView('mail.order-paid-receipt-pdf', [
            'order' => $this->order,
            'storeName' => config('app.name', 'Store'),
        ])->setPaper('a4', 'portrait');

        $filename = 'receipt-'.$this->order->order_number.'.pdf';

        return [
            Attachment::fromData(
                fn (): string => $pdf->output(),
                $filename,
            )->withMime('application/pdf'),
        ];
    }
}
