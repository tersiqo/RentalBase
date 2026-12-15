<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

class ResendHttpTransport extends AbstractTransport
{
    public function __construct(protected string $apiKey)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException('RESEND_API_KEY is not configured.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $fromAddresses = $email->getFrom();
        $from = $fromAddresses[0] ?? null;
        $fromHeader = $from
            ? ($from->getName() ? "{$from->getName()} <{$from->getAddress()}>" : $from->getAddress())
            : config('mail.from.address');

        $payload = array_filter([
            'from' => $fromHeader,
            'to' => array_map(fn ($addr) => $addr->getAddress(), $email->getTo()),
            'cc' => array_map(fn ($addr) => $addr->getAddress(), $email->getCc()),
            'bcc' => array_map(fn ($addr) => $addr->getAddress(), $email->getBcc()),
            'subject' => $email->getSubject(),
            'html' => $email->getHtmlBody(),
            'text' => $email->getTextBody(),
        ], fn ($value) => $value !== null && $value !== []);

        $response = Http::withToken($this->apiKey)
            ->timeout(15)
            ->post('https://api.resend.com/emails', $payload);

        if ($response->failed()) {
            throw new RuntimeException('Resend API error (' . $response->status() . '): ' . $response->body());
        }
    }

    public function __toString(): string
    {
        return 'resend';
    }
}
