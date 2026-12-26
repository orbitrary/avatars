<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

use Orbitrary\Analemma\Database;

/** The issuer and subject identify a returning user. Email matching requires proof of ownership. */
final readonly class IdentityLinker
{
    public function __construct(
        private Accounts $accounts,
        private Confirmations $confirmations,
        private Database $db,
    ) {
    }

    /**
     * Returns null while waiting for a one-time email challenge.
     *
     * @phpstan-impure
     */
    public function signIn(ProviderLogin $login, string $locale): ?User
    {
        $pending = null;
        $result = $this->db->write(function () use ($login, $locale, &$pending): ?User {
            $linked = $this->accounts->provider($login->key);
            $owner = $this->accounts->email($login->email);
            if ($owner && ($owner->providerId !== null || $linked) && $linked?->id !== $owner->id) {
                throw new OidcException('This address belongs to a different account.');
            }

            $user = $linked ?? $owner;
            if ($user?->admin && !$login->verified) {
                throw new OidcException('Administrators need a verified provider email.');
            }
            $unverifiedAllowed = !$login->verified && !$this->confirmations->enabled();
            if ($linked && $linked->email === $login->email && ($linked->verified || $unverifiedAllowed)) {
                return $linked;
            }
            if (!$login->verified && $this->confirmations->enabled()) {
                $pending = $user;

                return null;
            }
            if (!$user) {
                return $this->accounts->create($login->email, $locale, null, $login->verified, $login->key);
            }
            if (!$login->verified) {
                throw new OidcException('Cannot match an unverified email address.');
            }

            return $this->accounts->link($user, $login->key, $login->email);
        });

        if (!$result) {
            $this->confirmations->send(
                'link',
                $login->email,
                $pending?->language ?: $locale,
                $pending,
                identity: $login->key,
            );
        }

        return $result;
    }
}
