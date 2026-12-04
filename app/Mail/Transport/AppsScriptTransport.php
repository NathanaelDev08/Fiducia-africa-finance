<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

class AppsScriptTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $url,
        private readonly string $token,
        private readonly int $timeout = 15,
    ) {
        parent::__construct();

        if ($url === '' || $token === '') {
            throw new InvalidArgumentException('Google Apps Script mail delivery is not configured.');
        }
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        if ($email->getAttachments() !== []) {
            throw new TransportException('Google Apps Script mail delivery does not support attachments.');
        }

        $html = $email->getHtmlBody();
        $text = $email->getTextBody() ?? trim(strip_tags((string) $html));
        $from = $email->getFrom()[0] ?? null;
        $replyTo = $email->getReplyTo()[0] ?? null;

        $response = Http::acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->post($this->url, [
                'apiToken' => $this->token,
                'to' => $this->formatAddresses($email->getTo()),
                'cc' => $this->formatAddresses($email->getCc()),
                'bcc' => $this->formatAddresses($email->getBcc()),
                'subject' => $email->getSubject() ?? '',
                'text' => $text,
                'html' => $html,
                'fromName' => $from?->getName(),
                'replyTo' => $replyTo?->getAddress(),
            ]);

        $response->throw();

        if (($response->json('ok') ?? false) !== true) {
            throw new TransportException('Google Apps Script did not confirm email delivery.');
        }
    }

    public function __toString(): string
    {
        return 'apps-script';
    }

    private function formatAddresses(array $addresses): string
    {
        return implode(',', array_map(
            static fn ($address): string => $address->getAddress(),
            $addresses,
        ));
    }
}
