<?php

declare(strict_types=1);

namespace Nomba\Tests;

use Nomba\FileTokenStore;
use Nomba\Psr16TokenStore;
use Nomba\SymfonyTokenLock;
use Psr\SimpleCache\CacheInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class TokenStoresTest extends \PHPUnit\Framework\TestCase
{
    private const TOKEN = ['businessId' => 'biz', 'access_token' => 'at1', 'refresh_token' => 'rt1', 'expiresAt' => '2030-01-01T00:00:00Z'];

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/nomba-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("$this->dir/*") ?: []);
        rmdir($this->dir);
    }

    /** The exception $fn throws; fails the test if it returns. */
    private static function thrown(callable $fn): \Throwable
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            return $e;
        }
        self::fail('Expected an exception');
    }

    public function testFileStoreRoundTripsAndClears(): void
    {
        $store = new FileTokenStore("$this->dir/token.json");
        $this->assertNull($store->get());
        $store->set(self::TOKEN);
        $this->assertSame(self::TOKEN, (new FileTokenStore("$this->dir/token.json"))->get());
        $store->clear();
        $this->assertNull($store->get());
        $store->clear(); // clearing twice is fine
    }

    public function testFileStoreWritesAPrivateFileAndLeavesNoTempFiles(): void
    {
        (new FileTokenStore("$this->dir/token.json"))->set(self::TOKEN);
        $this->assertSame(0600, fileperms("$this->dir/token.json") & 0777);
        $this->assertSame(["$this->dir/token.json"], glob("$this->dir/*"));
    }

    public function testFileStoreReadsGarbageAsNoToken(): void
    {
        file_put_contents("$this->dir/token.json", 'not json');
        $this->assertNull((new FileTokenStore("$this->dir/token.json"))->get());
    }

    public function testFileStoreRefusesASymlink(): void
    {
        file_put_contents("$this->dir/elsewhere.json", json_encode(self::TOKEN));
        symlink("$this->dir/elsewhere.json", "$this->dir/token.json");
        $this->expectExceptionMessage('symlinked');
        (new FileTokenStore("$this->dir/token.json"))->get();
    }

    public function testFileStoreSetThrowsAndCleansUpWhenTheRenameFails(): void
    {
        // rename() onto an existing directory fails, hitting the write/rename failure branch. tempnam()
        // itself falls back to the system temp dir rather than failing, so that branch (an unwritable
        // system-wide temp dir) isn't exercised here.
        mkdir("$this->dir/token.json");
        try {
            $e = self::thrown(fn () => @(new FileTokenStore("$this->dir/token.json"))->set(self::TOKEN));
            $this->assertStringContainsString('Cannot write the token file', $e->getMessage());
            $this->assertSame([], glob("$this->dir/token.json/*"), 'the failed temp file must not be left behind');
        } finally {
            rmdir("$this->dir/token.json");
        }
    }

    public function testFileStoreClearThrowsWhenTheFileCannotBeDeleted(): void
    {
        mkdir("$this->dir/token.json"); // unlink() on a directory fails
        try {
            $e = self::thrown(fn () => @(new FileTokenStore("$this->dir/token.json"))->clear());
            $this->assertStringContainsString('Cannot delete the token file', $e->getMessage());
        } finally {
            rmdir("$this->dir/token.json");
        }
    }

    public function testFileLockThrowsWhenTheDirectoryDoesNotExist(): void
    {
        $e = self::thrown(fn () => @(new FileTokenStore("$this->dir/missing/token.json"))->synchronized(fn () => null));
        $this->assertInstanceOf(\RuntimeException::class, $e);
        $this->assertStringContainsString('Cannot lock', $e->getMessage());
    }

    public function testFileLockExcludesOthersWhileHeldAndReturnsTheResult(): void
    {
        $store = new FileTokenStore("$this->dir/token.json");
        $result = $store->synchronized(function () {
            // A second handle stands in for another process: flock locks are per open file.
            $other = fopen("$this->dir/token.json.lock", 'c');
            $this->assertFalse(flock($other, LOCK_EX | LOCK_NB));
            fclose($other);
            return 'done';
        });
        $this->assertSame('done', $result);
        $other = fopen("$this->dir/token.json.lock", 'c');
        $this->assertTrue(flock($other, LOCK_EX | LOCK_NB));
        fclose($other);
    }

    public function testFileLockIsReleasedWhenTheCallbackThrows(): void
    {
        $store = new FileTokenStore("$this->dir/token.json");
        try {
            $store->synchronized(fn () => throw new \RuntimeException('boom'));
        } catch (\RuntimeException) {
        }
        $other = fopen("$this->dir/token.json.lock", 'c');
        $this->assertTrue(flock($other, LOCK_EX | LOCK_NB));
        fclose($other);
    }

    public function testPsr16StoreRoundTripsAndClears(): void
    {
        $cache = new Psr16Cache(new ArrayAdapter());
        $store = new Psr16TokenStore($cache, 'client-a');
        $this->assertNull($store->get());
        $store->set(self::TOKEN);
        $this->assertSame(self::TOKEN, $store->get());
        $this->assertNull((new Psr16TokenStore($cache, 'client-b'))->get());
        $store->clear();
        $this->assertNull($store->get());
    }

    public function testPsr16StoreSetThrowsWhenTheCacheRejectsIt(): void
    {
        $cache = new class implements CacheInterface {
            public function get(string $key, mixed $default = null): mixed
            {
                return $default;
            }

            public function set(string $key, mixed $value, \DateInterval|int|null $ttl = null): bool
            {
                return false; // simulates a cache that is full or unreachable
            }

            public function delete(string $key): bool
            {
                return true;
            }

            public function clear(): bool
            {
                return true;
            }

            public function getMultiple(iterable $keys, mixed $default = null): iterable
            {
                return [];
            }

            public function setMultiple(iterable $values, \DateInterval|int|null $ttl = null): bool
            {
                return true;
            }

            public function deleteMultiple(iterable $keys): bool
            {
                return true;
            }

            public function has(string $key): bool
            {
                return false;
            }
        };
        $e = self::thrown(fn () => (new Psr16TokenStore($cache, 'client-a'))->set(self::TOKEN));
        $this->assertInstanceOf(\RuntimeException::class, $e);
        $this->assertStringContainsString('client-a', $e->getMessage());
    }

    public function testSymfonyLockExcludesOthersWhileHeldAndReleasesAfter(): void
    {
        $factory = new LockFactory(new InMemoryStore());
        $lock = new SymfonyTokenLock($factory);
        $result = $lock->synchronized(function () use ($factory) {
            $this->assertFalse($factory->createLock('nomba.token')->acquire(false));
            return 'done';
        });
        $this->assertSame('done', $result);
        $this->assertTrue($factory->createLock('nomba.token')->acquire(false));
    }
}
