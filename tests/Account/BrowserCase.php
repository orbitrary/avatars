<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class BrowserCase extends WebTestCase
{
    protected const EMAIL = 'quasar@example.test';
    protected const PASSWORD = 'synthetic-password-one';
    protected KernelBrowser $client;

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    protected static function service(string $type): object
    {
        $service = self::getContainer()->get($type);
        self::assertInstanceOf($type, $service);

        return $service;
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    protected function login(string $email = self::EMAIL, string $password = self::PASSWORD): void
    {
        $page = $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        $this->client->submit($page->filter('main form')->form(), ['email' => $email, 'password' => $password]);
    }

    protected function register(string $language = 'en', string $email = self::EMAIL): void
    {
        $page = $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        $this->client->submit($page->filter('main form')->form(), [
            'email' => $email,
            'language' => $language,
            'password' => self::PASSWORD,
            'repeat' => self::PASSWORD,
        ]);
    }

    protected function setupAdmin(): void
    {
        $this->login(password: (string) $_SERVER['APP_SECRET']);
        self::assertResponseRedirects('/admin/setup', 303);
        $page = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $this->client->submit($page->filter('main form')->form(), [
            'password' => self::PASSWORD,
            'repeat' => self::PASSWORD,
        ]);
        self::assertResponseRedirects('/admin', 303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    protected function logout(): void
    {
        $page = $this->client->request('GET', '/account');
        $this->client->submit($page->filter('form[action="/logout"]')->form());
        self::assertResponseRedirects('/', 303);
    }

    protected function image(string $url, string $type = 'image/svg+xml'): string
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', $type);
        self::assertResponseNotHasHeader('Set-Cookie');

        return (string) $this->client->getResponse()->getContent();
    }
}
