<?php

declare(strict_types=1);

namespace Nomba\Tests;

/** Guards the release-please setup, so a new source file cannot silently keep a stale @version. */
final class ReleaseConfigTest extends \PHPUnit\Framework\TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__);
    }

    /** @return list<string> source files, relative to the package root */
    private static function sources(): array
    {
        $files = array_merge(
            glob(self::root() . '/src/*.php'),
            glob(self::root() . '/src/Resources/*.php'),
            glob(self::root() . '/src/Resources/V1/*.php'),
            glob(self::root() . '/src/Resources/V2/*.php'),
        );
        sort($files);
        return array_map(fn ($f) => substr($f, strlen(self::root()) + 1), $files);
    }

    public function testEverySourceFileIsBumpedByReleasePlease(): void
    {
        $config = json_decode(file_get_contents(self::root() . '/release-please-config.json'), true);
        $paths = array_column($config['packages']['.']['extra-files'], 'path');
        sort($paths);
        $this->assertSame(self::sources(), $paths);
    }

    public function testEveryHeaderCarriesTheCurrentVersionWithTheMarker(): void
    {
        $config = json_decode(file_get_contents(self::root() . '/release-please-config.json'), true);
        $manifest = json_decode(file_get_contents(self::root() . '/.release-please-manifest.json'), true);
        // Before the first release the manifest is empty and release-please starts at initial-version.
        $version = $manifest['.'] ?? $config['packages']['.']['initial-version'];
        foreach (self::sources() as $file) {
            $this->assertStringContainsString(
                " * @version $version x-release-please-version\n",
                file_get_contents(self::root() . "/$file"),
                $file,
            );
        }
    }
}
