<?php

declare(strict_types=1);

namespace Nomba\Tests;

use Nomba\FileTokenStore;
use Nomba\Psr16TokenStore;
use Nomba\SymfonyTokenLock;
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
