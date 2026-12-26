<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Update;

/** Preserve the previous release and validator when a refresh fails. */
final readonly class UpdateResult
{
    private int $attemptedAt;

    /** A null checkedAt means the service could not confirm the result. */
    public function __construct(
        public ?UpdateNotice $notice,
        public ?int $checkedAt = null,
        public ?string $etag = null,
        private bool $manual = false,
        ?int $attemptedAt = null,
    ) {
        $this->attemptedAt = $attemptedAt ?? time();
    }

    /** Automatic checks retry failures sooner. Only a recent manual result can satisfy a click. */
    public function fresh(bool $manual): bool
    {
        if ($manual && !$this->manual) {
            return false;
        }

        $age = time() - $this->attemptedAt;
        $interval = $this->checkedAt === null ? 300 : 8 * 3600;

        return $age >= 0 && $age < ($manual ? 30 : $interval);
    }
}
