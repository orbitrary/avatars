<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use InvalidArgumentException;
use Orbitrary\Analemma\Database;
use Orbitrary\Analemma\Mail\ConfirmationMail;

final readonly class Confirmations
{
    public function __construct(
        private Database $db,
        private Accounts $accounts,
        private Attempts $attempts,
        private ConfirmationMail $mail,
    ) {
    }

    public function enabled(): bool
    {
        return $this->mail->enabled();
    }

    /** Nothing is applied to an account until a valid challenge is redeemed. */
    public function send(
        string $purpose,
        string $email,
        string $language,
        ?User $user = null,
        ?string $password = null,
        ?string $identity = null,
    ): void {
        $this->attempts->limit('mail/' . $email, 5);
        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        $this->db->run('DELETE FROM confirmations WHERE expires <= ?', [time()]);
        $this->db->run(
            'INSERT INTO confirmations
             (digest, email, purpose, account_id, revision, password, provider_id, language, expires)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$digest, $email, $purpose, $user?->id, $user?->revision, $password, $identity, $language, time() + 3600],
        );

        try {
            $this->mail->send($purpose, $email, $token, $language);
        } catch (InvalidArgumentException $exception) {
            $this->db->run('DELETE FROM confirmations WHERE digest = ?', [$digest]);
            throw $exception;
        }

        // A successful resend replaces earlier links for the same operation.
        $this->db->run(
            'DELETE FROM confirmations WHERE purpose = ? AND account_id IS ? AND email = ? AND digest <> ?',
            [$purpose, $user?->id, $email, $digest],
        );
    }

    /** @return array<string,mixed> */
    public function pending(string $token): array
    {
        $pending = $this->db->run(
            'SELECT * FROM confirmations WHERE digest = ? AND expires > ?',
            [hash('sha256', $token), time()],
        )->fetch();
        if (!is_array($pending)) {
            throw new InvalidArgumentException('error.expired');
        }

        return $pending;
    }

    public function confirm(string $token, #[\SensitiveParameter] string $password): void
    {
        $this->db->write(function () use ($token, $password): void {
            $item = $this->pending($token);
            $user = $item['account_id'] === null ? null : $this->accounts->find($item['account_id']);
            if ($user?->revision !== $item['revision']) {
                throw new InvalidArgumentException('error.expired');
            }
            $address = $item['email'];
            if ($item['purpose'] === 'register') {
                if (strlen($password) > 72 || !password_verify($password, $item['password'])) {
                    throw new InvalidArgumentException('error.credentials');
                }
                if ($user) {
                    $this->accounts->password($user, $item['password']);
                } else {
                    $this->accounts->create($address, $item['language'], $item['password'], true);
                }
            } elseif ($item['purpose'] === 'change' && $user) {
                $this->accounts->changeEmail($user, $address, true);
            } elseif ($item['purpose'] === 'link' && !$user?->admin) {
                if ($user) {
                    $this->accounts->link($user, $item['provider_id'], $address);
                } else {
                    $this->accounts->create($address, $item['language'], null, true, $item['provider_id']);
                }
            } else {
                throw new InvalidArgumentException('error.expired');
            }

            $this->db->run('DELETE FROM confirmations WHERE digest = ?', [$item['digest']]);
        });
    }
}
