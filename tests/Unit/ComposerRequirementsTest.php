<?php

namespace Tests\Unit;

use Composer\Semver\Semver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Test that `composer.json` declares the runtime packages that the package needs but that
 * `illuminate/database` and `illuminate/support` only suggest.
 *
 * `UuidUtil` uses `symfony/uid`, and the models' `HasUuids` keys use `ramsey/uuid` through
 * `Str`. The test suite alone cannot see a missing requirement, because `orchestra/testbench`
 * installs `laravel/framework`, which requires both packages, while a consumer without
 * `laravel/framework` gets "class not found". This test reads the manifest, not the
 * installed vendor tree, so a dev dependency cannot hide a missing runtime requirement.
 *
 * It also checks that the PHP constraint admits only releases with the security fixes that
 * PHP published on 2026-12-17, and that Composer resolves the lock file for such a release.
 */
class ComposerRequirementsTest extends TestCase
{

    /**
     * Read a JSON file from the package root.
     *
     * @param string $file The file name, relative to the package root.
     *
     * @return array<string, mixed> The decoded document.
     */
    private static function readJson(string $file): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../../' . $file), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Read the `require` block of the package's `composer.json`.
     *
     * @return array<string, string> The package name to version constraint map.
     */
    private static function runtimeRequirements(): array
    {
        return self::readJson('composer.json')['require'] ?? [];
    }

    /**
     * The runtime packages to check, with the versions their constraint must admit and reject.
     *
     * The admitted versions include the lowest that Laravel 13 requires and
     * versions near the top of each allowed major, so neither a raised floor nor a pin to one
     * minor version passes: either would force a Laravel application to change the package.
     *
     * @return array<string, array{string, list<string>, list<string>}> Package name, versions
     *     the constraint must admit, and versions it must reject, keyed by package name.
     */
    public static function runtimePackages(): array
    {
        return [
            'symfony/uid' => ['symfony/uid', ['7.4.0', '7.99.0', '8.0.0', '8.99.0'], ['7.3.99', '9.0.0']],
            'illuminate/database' => ['illuminate/database', ['13.0.0', '13.99.0'], ['12.99.0', '14.0.0']],
            'illuminate/support' => ['illuminate/support', ['13.0.0', '13.99.0'], ['12.99.0', '14.0.0']],
            'ramsey/uuid' => ['ramsey/uuid', ['4.7.0', '4.9.4', '4.99.0'], ['4.6.99', '5.0.0']],
        ];
    }

    /** Test that the source still uses each namespace this test guards. */
    #[Test]
    public function guardedNamespacesAreStillUsed(): void
    {
        $uuidUtil = file_get_contents(__DIR__ . '/../../src/Utils/UuidUtil.php');
        $this->assertMatchesRegularExpression('/Symfony\\\\Component\\\\Uid\\\\/', $uuidUtil);

        $tag = file_get_contents(__DIR__ . '/../../src/Models/Tag.php');
        $this->assertMatchesRegularExpression('/\buse HasUuids;/', $tag);
    }

    /**
     * Test that a package is a runtime requirement whose constraint admits the supported versions.
     *
     * @param string       $package  The Composer package name.
     * @param list<string> $admitted Versions the constraint must accept.
     * @param list<string> $rejected Versions the constraint must refuse.
     */
    #[Test]
    #[DataProvider('runtimePackages')]
    public function packageIsRequiredAtRuntime(string $package, array $admitted, array $rejected): void
    {
        $requirements = self::runtimeRequirements();
        $this->assertArrayHasKey($package, $requirements, "$package must be in composer.json require.");

        $constraint = $requirements[$package];
        foreach ($admitted as $version) {
            $this->assertTrue(Semver::satisfies($version, $constraint), "$package $constraint must admit $version.");
        }
        foreach ($rejected as $version) {
            $this->assertFalse(Semver::satisfies($version, $constraint), "$package $constraint must reject $version.");
        }
    }

    /**
     * PHP releases at the edges of each minor line's security floor.
     *
     * @return array<string, array{string, bool}> The PHP version and whether the package must
     *     accept it, keyed by a description.
     */
    public static function phpReleases(): array
    {
        return [
            'last 7.4 release' => ['7.4.33', false],
            'first 8.2 release' => ['8.2.0', false],
            '8.2 security release of the same date' => ['8.2.37', false],
            'later 8.2 release' => ['8.2.99', false],
            'first 8.3 release' => ['8.3.0', false],
            '8.3 below the floor' => ['8.3.37', false],
            '8.3 floor' => ['8.3.38', true],
            '8.3 above the floor' => ['8.3.99', true],
            'first 8.4 release' => ['8.4.0', false],
            '8.4 below the floor' => ['8.4.28', false],
            '8.4 floor' => ['8.4.29', true],
            '8.4 above the floor' => ['8.4.99', true],
            'first 8.5 release' => ['8.5.0', false],
            '8.5 below the floor' => ['8.5.13', false],
            '8.5 floor' => ['8.5.14', true],
            '8.5 above the floor' => ['8.5.99', true],
            '8.6 below the floor' => ['8.6.0', false],
            '8.6 floor' => ['8.6.1', true],
            'next minor line' => ['8.7.0', true],
            'next major line' => ['9.0.0', false],
        ];
    }

    /**
     * Test that the PHP constraint has a separate security floor for each minor line.
     *
     * A caret range such as `^8.3.38` also admits 8.4.0, so one range that is too wide removes
     * the floor of every later minor line.
     *
     * @param string $version  The PHP version to check.
     * @param bool   $accepted Whether the constraint must accept the version.
     */
    #[Test]
    #[DataProvider('phpReleases')]
    public function phpConstraintAdmitsOnlyPatchedReleases(string $version, bool $accepted): void
    {
        $constraint = self::runtimeRequirements()['php'];

        $this->assertSame($accepted, Semver::satisfies($version, $constraint), "PHP $version against $constraint.");
    }

    /** Test that the newest version in the changelog is the version of the package, with a date. */
    #[Test]
    public function changelogStartsWithTheVersionOfThePackage(): void
    {
        $changelog = file_get_contents(__DIR__ . '/../../CHANGELOG.md');

        $this->assertSame(1, preg_match('/^## \[([^]]+)](?: - (\d{4}-\d\d-\d\d))?$/m', $changelog, $match));
        if ($match[1] !== 'Unreleased') {
            $this->assertSame(self::readJson('composer.json')['version'], $match[1]);
            $this->assertArrayHasKey(2, $match, 'A version in the changelog must have a date.');
        }
    }

    /** Test that the lock file is resolved for a PHP release that the package accepts. */
    #[Test]
    public function platformPhpIsAPatchedRelease(): void
    {
        $platform = self::readJson('composer.json')['config']['platform']['php'] ?? null;
        $this->assertNotNull($platform, 'composer.json must set config.platform.php.');

        $constraint = self::runtimeRequirements()['php'];
        $this->assertTrue(Semver::satisfies($platform, $constraint), "Platform PHP $platform must satisfy $constraint.");

        $lock = self::readJson('composer.lock');
        $this->assertSame($constraint, $lock['platform']['php'], 'composer.lock must record the PHP constraint.');
        $this->assertSame($platform, $lock['platform-overrides']['php'] ?? null, 'composer.lock must record the platform PHP.');
    }
}
