<?php

declare(strict_types=1);

namespace Nomba\Tests;

use function Nomba\Release\bumpFor;
use function Nomba\Release\nextVersion;
use function Nomba\Release\parseHeader;

require_once dirname(__DIR__) . '/scripts/release-version.php';

final class ReleaseVersionTest extends \PHPUnit\Framework\TestCase
{
    public function testParsesConventionalCommitHeaders(): void
    {
        $this->assertSame(['type' => 'feat', 'breaking' => false], parseHeader('feat: add transfers'));
        $this->assertSame(['type' => 'fix', 'breaking' => false], parseHeader('fix(auth): refresh expired token'));
        $this->assertSame(['type' => 'feat', 'breaking' => true], parseHeader('feat!: drop PHP 8.1'));
        $this->assertSame(['type' => 'ci', 'breaking' => true], parseHeader('ci(release)!: rename tags'));
    }

    public function testRejectsNonConventionalHeaders(): void
    {
        foreach (['Add transfers', 'feature: add transfers', 'feat:add transfers', 'feat: ', 'feat(): x', 'Merge branch main'] as $header) {
            $this->assertNull(parseHeader($header), $header);
        }
    }

    public function testBumps(): void
    {
        $this->assertSame('major', bumpFor('fix!: change a return type'));
        $this->assertSame('minor', bumpFor('feat: add terminals'));
        $this->assertSame('patch', bumpFor('fix: retry on 409'));
        $this->assertSame('patch', bumpFor('perf: reuse curl handle'));
        $this->assertSame('patch', bumpFor('revert: feat: add terminals'));
        $this->assertNull(bumpFor('docs: fix typo'));
        $this->assertNull(bumpFor('chore(deps): bump phpstan'));
        $this->assertNull(bumpFor('not a conventional commit'));
    }

    public function testFirstReleaseIsTheInitialVersion(): void
    {
        $this->assertSame('1.0.0', nextVersion(null, []));
    }

    public function testTakesTheHighestBumpSinceTheLastTag(): void
    {
        $this->assertSame('1.2.4', nextVersion('1.2.3', ['fix: a', 'docs: b']));
        $this->assertSame('1.3.0', nextVersion('1.2.3', ['fix: a', 'feat: b']));
        $this->assertSame('2.0.0', nextVersion('1.2.3', ['feat: a', 'fix!: b']));
    }

    public function testNothingToReleaseWithoutAVersionBump(): void
    {
        $this->assertNull(nextVersion('1.2.3', ['docs: a', 'ci: b', 'chore: c']));
        $this->assertNull(nextVersion('1.2.3', ['']));
    }

    public function testBreakingChangesBumpMinorBefore1_0(): void
    {
        $this->assertSame('0.3.0', nextVersion('0.2.5', ['feat!: rename option']));
        $this->assertSame('0.2.6', nextVersion('0.2.5', ['fix: a']));
    }
}
