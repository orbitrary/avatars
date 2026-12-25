<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class MailTemplate
{
    public const DEFAULT_HTML = <<<'HTML'
    <!doctype html>
    <html lang="{{language}}">
    <head>
        <meta charset="utf-8">
        <title>{{subject}}</title>
    </head>
    <body style="margin:0;background:#fffefa;color:#101d33;font:16px/1.6 sans-serif">
        <main style="max-width:560px;margin:32px auto;padding:24px">
            <p style="font-weight:bold">Orbitrary · Analemma</p>
            <h1 style="line-height:1.2">{{subject}}</h1>
            <p>{{message}}</p>
            <p><strong>{{email}}</strong></p>
            <p><a style="display:inline-block;background:#ff5041;color:#0a1426;padding:12px 20px;
                border-radius:8px;font-weight:bold" href="{{url}}">{{action}}</a></p>
            <p>{{expiry}}</p>
            <p style="overflow-wrap:anywhere"><a href="{{url}}">{{url}}</a></p>
            <p>{{ignore}}</p>
        </main>
    </body>
    </html>
    HTML;

    public function __construct(
        private TranslatorInterface $translator,
        #[Autowire('%kernel.project_dir%')]
        private string $root,
    ) {
    }

    /** @return array{subject:string, html:string, text:string} */
    public function render(string $purpose, string $address, string $url, string $locale): array
    {
        $locale = $locale ?: $this->translator->getLocale();
        $translate = fn (string $key): string => $this->translator->trans('mail.' . $key, [], 'messages', $locale);
        $values = [
            '{{language}}' => str_replace('_', '-', $locale),
            '{{subject}}' => $translate('subject'),
            '{{message}}' => $translate($purpose),
            '{{email}}' => $address,
            '{{url}}' => $url,
            '{{action}}' => $translate('action'),
            '{{expiry}}' => $translate('expiry'),
            '{{ignore}}' => $translate('ignore'),
        ];
        $html = strtr($this->template($locale), array_map(
            static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $values,
        ));

        return [
            'subject' => $values['{{subject}}'],
            'html' => $html,
            'text' => implode("\n\n", [
                $values['{{message}}'], $address, $url, $values['{{expiry}}'], $values['{{ignore}}'],
            ]),
        ];
    }

    private function template(string $locale): string
    {
        $suffixes = preg_match('/\A[a-z]{2,3}(?:_[A-Z]{2})?\z/', $locale) ? [".$locale", ''] : [''];
        foreach ($suffixes as $suffix) {
            $file = $this->root . '/mail-template' . $suffix . '.html';
            if (is_file($file) && is_readable($file) && ($html = file_get_contents($file))) {
                return $html;
            }
        }

        return self::DEFAULT_HTML;
    }
}
