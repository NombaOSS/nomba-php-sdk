<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 Nomba
 *
 * This source file is subject to the MIT license that is bundled with this
 * source code in the LICENSE file.
 *
 * @package Nomba\SDK
 * @author Nomba <support@nomba.com>
 * @license MIT
 * @version 1.0.0 x-release-please-version
 * @link https://developer.nomba.com
 * @since 1.0.0
 * @category Nomba
 * @copyright 2026 Nomba
 */

namespace Nomba;

/**
 * The default store: a JSON file shared by every process on one server, locked with flock. The OS releases
 * the lock when its holder exits, so a crashed process cannot block the others.
 * For several servers, use a shared store and lock instead (see Psr16TokenStore and SymfonyTokenLock).
 *
 * The file holds live access tokens, so it is written with mode 0600, and a symlink or a file owned by
 * another user is refused. Prefer a private directory over the shared system temp dir where you can.
 */
final class FileTokenStore implements TokenStore, TokenLock
{
    public function __construct(private readonly string $path)
    {
    }

    /** @throws \RuntimeException the file is a symlink, or owned by a different user than this process. */
    public function get(): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }
        $this->assertOwned();
        $token = json_decode((string) file_get_contents($this->path), true);
        return is_array($token) ? $token : null;
    }

    /** @throws \RuntimeException the token file could not be written. */
    public function set(array $token): void
    {
        // Write then rename, so readers never see a half-written file. tempnam creates it with mode 0600.
        $tmp = tempnam(dirname($this->path), 'nomba');
        // ponytail: untested — tempnam() falls back to the system temp dir rather than returning false, so
        // this only fires if even that is unwritable or full. No realistic way to force it in a test.
        if ($tmp === false) {
            throw new \RuntimeException('Cannot create a temp file next to ' . $this->path);
        }
        if (file_put_contents($tmp, json_encode($token, JSON_THROW_ON_ERROR)) === false || !rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot write the token file ' . $this->path);
        }
    }

    /** @throws \RuntimeException the token file exists but could not be deleted. */
    public function clear(): void
    {
        if (file_exists($this->path) && !unlink($this->path)) {
            throw new \RuntimeException('Cannot delete the token file ' . $this->path);
        }
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     * @throws \RuntimeException the lock file could not be opened or locked.
     */
    public function synchronized(callable $fn): mixed
    {
        $handle = fopen($this->path . '.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock ' . $this->path . '.lock');
        }
        try {
            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function assertOwned(): void
    {
        if (is_link($this->path)) {
            throw new \RuntimeException('Refusing a symlinked token file: ' . $this->path);
        }
        // ponytail: untested — needs a file owned by a different user, which requires another real user
        // account or root in the test environment.
        if (function_exists('posix_geteuid') && fileowner($this->path) !== posix_geteuid()) {
            throw new \RuntimeException('Refusing a token file owned by another user: ' . $this->path);
        }
    }
}
