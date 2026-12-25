<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Mail;

use InvalidArgumentException;
use Orbitrary\Analemma\Configuration\Settings;
use Orbitrary\Analemma\Web\PublicUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class ConfirmationMail
{
    public function __construct(
        private Settings $settings,
        private PublicUrls $urls,
        private MailTemplate $template,
        #[Autowire(lazy: MailerInterface::class)]
        private MailerInterface $mailer,
    ) {
    }

    public function enabled(): bool
    {
        return $this->settings->get('MAILER_DSN') !== '';
    }

    public function send(string $purpose, string $address, string $token, string $language): void
    {
        $url = $this->urls->confirmation($token, $language);
        $mail = $this->template->render($purpose, $address, $url, $language);
        $sender = $this->settings->get('MAILER_FROM') ?: 'noreply@' . parse_url($url, PHP_URL_HOST);

        try {
            $message = (new Email())->from($sender)->to($address)->subject($mail['subject'])
                ->html($mail['html'])->text($mail['text']);
            $this->mailer->send($message);
        } catch (\Exception) {
            // Do not put SMTP credentials, recipients or confirmation links into exception logs.
            throw new InvalidArgumentException('error.mail_failed');
        }
    }
}
