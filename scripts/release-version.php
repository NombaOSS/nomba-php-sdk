<?php

declare(strict_types=1);

// Next SemVer version from the Conventional Commit subjects since the last vX.Y.Z tag.
// Usage: php scripts/release-version.php next | check-title <title>

namespace Nomba\Release;

const FIRST_VERSION = '1.0.0';
const TYPES = ['feat', 'fix', 'perf', 'refactor', 'docs', 'style', 'test', 'build', 'ci', 'chore', 'revert'];
const RANK = ['patch' => 1, 'minor' => 2, 'major' => 3];

/** @return array{type: string, breaking: bool}|null */
function parseHeader(string $header): ?array
{
    if (!preg_match('/^(\w+)(?:\([^()]+\))?(!)?: \S/', $header, $m) || !in_array($m[1], TYPES, true)) {
        return null;
    }
    return ['type' => $m[1], 'breaking' => ($m[2] ?? '') === '!'];
}

function bumpFor(string $subject): ?string
{
    $parsed = parseHeader($subject);
    return match (true) {
        $parsed === null => null,
        $parsed['breaking'] => 'major',
        $parsed['type'] === 'feat' => 'minor',
        in_array($parsed['type'], ['fix', 'perf', 'revert'], true) => 'patch',
        default => null,
    };
}

/** @param list<string> $subjects */
function nextVersion(?string $lastVersion, array $subjects): ?string
{
    if ($lastVersion === null) {
        return FIRST_VERSION;
    }
    $bump = null;
    foreach ($subjects as $subject) {
        $b = bumpFor($subject);
        if ($b !== null && ($bump === null || RANK[$b] > RANK[$bump])) {
            $bump = $b;
        }
    }
    if ($bump === null) {
        return null;
    }
    [$major, $minor, $patch] = array_map('intval', explode('.', $lastVersion));
    if ($bump === 'major' && $major === 0) {
        $bump = 'minor';
    }
    return match ($bump) {
        'major' => ($major + 1) . '.0.0',
        'minor' => "$major." . ($minor + 1) . '.0',
        default => "$major.$minor." . ($patch + 1),
    };
}

function git(string ...$args): string
{
    exec('git ' . implode(' ', array_map('escapeshellarg', $args)), $out, $code);
    if ($code !== 0) {
        throw new \RuntimeException('git ' . implode(' ', $args) . " exited with $code");
    }
    return trim(implode("\n", $out));
}

function lastTag(): ?string
{
    if (git('rev-parse', '--is-shallow-repository') === 'true') {
        throw new \RuntimeException('Shallow clone: tags and history are incomplete.');
    }
    foreach (explode("\n", git('tag', '--list', '--merged', 'HEAD', '--sort=-v:refname', 'v*')) as $tag) {
        if (preg_match('/^v\d+\.\d+\.\d+$/', $tag)) {
            return $tag;
        }
    }
    return null;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['argv'][0] ?? '') === __FILE__) {
    $command = $_SERVER['argv'][1] ?? '';
    if ($command === 'check-title') {
        $title = $_SERVER['argv'][2] ?? '';
        if (parseHeader($title) === null) {
            fwrite(STDERR, "PR title is not a Conventional Commit: \"$title\"\n"
                . "Use \"<type>: <summary>\", e.g. \"feat: add transfers\", \"fix(auth): refresh expired token\", \"feat!: drop PHP 8.1\".\n"
                . 'Types: ' . implode(', ', TYPES) . "\n");
            exit(1);
        }
    } elseif ($command === 'next') {
        $tag = lastTag();
        $subjects = $tag === null ? [] : explode("\n", git('log', '--format=%s', "$tag..HEAD"));
        echo (nextVersion($tag === null ? null : substr($tag, 1), $subjects) ?? '') . "\n";
    } else {
        fwrite(STDERR, "Usage: php scripts/release-version.php next | check-title <title>\n");
        exit(1);
    }
}
