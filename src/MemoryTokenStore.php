<?php

declare(strict_types=1);

namespace Nomba;

/** One token, this process only. Suits long-running workers; under PHP-FPM every request would re-issue. */
final class MemoryTokenStore implements TokenStore
{
    private ?array $token = null;

    public function get(): ?array
    {
        return $this->token;
    }

    public function set(array $token): void
    {
        $this->token = $token;
    }

    public function clear(): void
    {
        $this->token = null;
    }
}
