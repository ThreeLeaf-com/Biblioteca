---
type: Testing Strategy
title: Testing Strategy
description: The PHPUnit suites, how Laravel compatibility is checked, the runtime-dependency guard, how the coverage badge is produced, how to verify tests by mutation, and how foreign keys are enforced in feature tests.
resource: phpunit.xml
tags: [testing, phpunit, compatibility, coverage, mutation, transactions]
timestamp: 2026-12-23T00:00:00Z
---

# Testing Strategy

## Suites

[`phpunit.xml`](../../../phpunit.xml) declares two suites:

| Suite     | Directory       | Covers                                                              |
| --------- | --------------- | ------------------------------------------------------------------- |
| `Unit`    | `tests/Unit`    | Traits, utilities, and the generated OpenAPI document — no database |
| `Feature` | `tests/Feature` | Models, repositories, services, controllers, requests, resources    |

Coverage is measured over `./src` only. Reports are written to
`target/coverage` as Clover XML and HTML; `target/` is git-ignored.

Run the suite with the project's configured test command:

```bash
./vendor/bin/phpunit
```

When PHP has no coverage driver (no Xdebug or PCOV), this command runs no
tests. It prints "No code coverage driver available" and "No tests executed!"
and exits with status 1. The cause is that `phpunit.xml` asks for coverage
reports. In that case, run `./vendor/bin/phpunit --no-coverage`. It runs every
test without coverage.

Because this is a package rather than an application, feature tests boot a
minimal Laravel through `orchestra/testbench` rather than a full application
kernel.

## Compatibility matrix

There is no CI test workflow. Tests run locally: the weekly Dependabot sweep runs
each Dependabot pull request's tests on a local machine before it merges it.
The package supports one Laravel major, 13. [`composer.json`](../../../composer.json)
requires it, and `composer.lock` has one of its releases. To check the lowest
versions that the package allows, run `composer update --prefer-lowest` in a copy
of the checkout, and run the suite there. Tests run on SQLite, so `pdo_sqlite`
must be installed.

## Runtime dependencies the suite cannot see

`orchestra/testbench` installs `laravel/framework`, so every package that the
framework requires is present when the suite runs. A runtime import that only
`laravel/framework` supplies therefore passes every test, and still fails for a
consumer that requires only `illuminate/database` and `illuminate/support`.
[`ComposerRequirementsTest`](../../../tests/Unit/ComposerRequirementsTest.php)
reads `composer.json` directly to keep `symfony/uid` and `ramsey/uuid` in
`require`, and uses `composer/semver` to check that each constraint admits the
versions that Laravel 13 requires.

The same test checks the PHP constraint with the releases on each side of every
minor version's security floor, and checks that `config.platform.php` and
`composer.lock` agree with it. When you raise a floor, change the constraint in
`composer.json`, and change `config.platform.php` if it is below the new floor.
Then run `composer update --lock` and update the versions in the test. The suite
runs on the PHP that is installed, not on `config.platform.php`.

The package guard covers `symfony/uid` and `ramsey/uuid` only. The HTTP layer —
controllers, requests, and resources — also imports `Illuminate\Http`,
`Illuminate\Foundation`,
`Illuminate\Routing`, `Illuminate\Validation`, and `symfony/http-foundation`.
`require` does not declare those packages, so the HTTP layer works only in a
host that installs `laravel/framework`. The models, repositories, and
`UuidUtil` do not need it: the only packages outside `illuminate/database` and
`illuminate/support` that they load at runtime are the two the guard checks.
The models also import `OpenApi\Attributes` from `zircote/swagger-php`, which
is a development dependency only. PHP loads an attribute class only when code
instantiates the attribute through reflection, and nothing in `src/` does, so
those imports need no runtime package.

## Coverage badge

[`util/generate-coverage-badge.php`](../../../util/generate-coverage-badge.php)
reads the first `N% covered` figure out of the generated HTML report — the line
coverage percentage — and writes an SVG badge that the root
[`README.md`](../../../README.md) references.

## What to test when changing this package

- **A new model** needs a feature test for its relationships and a factory in
  `database/factories/`.
- **A new migration column** needs its `comment()` — see
  [Conventions](/style/conventions.md) — and an assertion that the column is
  fillable if it is writable.
- **A new route** needs a feature test covering the success path and the
  validation-failure path, since validation is the package's only enforced
  control. See [Input Validation](/security/input-validation.md).
- **A new endpoint or schema** needs its path or schema name asserted in
  `tests/Unit/OpenApi/OpenApiDocumentTest.php`, which generates the OpenAPI
  document from `src/` and fails when it is empty or when a representative
  attribute stops being read. See
  [OpenAPI Generation](/features/openapi-generation.md).

## Verify service and repository tests by mutation

A test that passes against a gutted implementation protects nothing, and it
reads as coverage. Confirm the test by **removing the behaviour and watching the
test fail**, rather than by reading the code:

1. Delete or neutralise the behaviour under test.
2. Run the test. It must fail, and the failure message must name the behaviour
   you removed.
3. Restore the implementation and confirm the suite is green again.

Three shapes of test in this package go wrong without that check:

- **Transaction rollback.** Assert on state re-read from the database, and
  inject the failure at a point where earlier writes have already run. A failure
  raised before any rows are written tests an empty transaction, and passes with
  the transaction removed.
- **Persistence.** Assert against a re-read row, not the in-memory model.
  `$model->only(...)` on the instance you just passed in cannot tell
  `update()` from `fill()`, because both leave the same attributes in memory.
- **Absence.** `assertDatabaseMissing` is also true when the code under test did
  nothing at all. Pair it with proof that the work was attempted — catch the
  specific injected failure and assert it fired.

Catch the narrowest exception type you can. `PHPUnit\Framework\AssertionFailedError`
and `Illuminate\Database\QueryException` both extend `RuntimeException`, so a
`catch (RuntimeException)` swallows assertion failures and real database errors
alike, and hides the defects the test exists to detect.

## How to inject a failure

Prefer a **collaborator seam**: subclass the dependency and make it fail. See
[`ReparseTransactionTest`](../../../tests/Feature/Services/ReparseTransactionTest.php),
where `FailingParagraphService` stands in for a mid-rebuild error. This reads
clearly and survives refactoring.

Fall back to a **query listener** only when the code under test has no
injectable collaborator.
[`SeriesServiceTest::failOnInsertInto()`](../../../tests/Feature/Services/SeriesServiceTest.php)
is the worked example: `SeriesService` takes no constructor dependencies, and
`BelongsToMany::attach()` writes through the pivot query builder without firing
Eloquent model events, so no cheaper seam exists. Anchor the match on the insert
target — `b_series` is a prefix of `b_series_books`, so a substring test matches
the wrong table.

## Foreign keys are enforced in feature tests

The `testing` connection in
[`Tests\Feature\TestCase`](../../../tests/Feature/TestCase.php) sets
`foreign_key_constraints => true`. Laravel issues `PRAGMA foreign_keys=ON` when
it opens the connection. The order is what makes the setting work: the pragma
must be issued when the connection opens, because SQLite ignores it inside a
transaction and `RefreshDatabase` opens one before `setUp()` runs. A
`PRAGMA foreign_keys=ON` statement in `setUp()` is therefore a no-op, and the
package carried one until issue #21.

The setting gives no signal when it is missing. If it is removed, all other
tests continue to pass, and the database accepts rows that point to identifiers
that do not exist.
[`ForeignKeyConstraintTest`](../../../tests/Feature/Database/ForeignKeyConstraintTest.php)
therefore pins it directly. It asserts that `PRAGMA foreign_keys` reports `1` at
a non-zero transaction level, that an unknown foreign key raises
`QueryException` naming the constraint, and that the cascade and `set null`
behaviour in [Database Schema](/data/models/database-schema.md) is what the
database does. It also pins the one deliberate exception: `b_annotations`
declares no foreign key, so a deleted sentence leaves its annotations behind.

If a test asserts on a rollback, do not use an unknown foreign key as the
trigger. The violation aborts the insert, so no rows exist for the rollback to
undo and the test asserts against an empty transaction. Use a collaborator seam
or a query listener instead.

# Citations

- Verified 2026-09-06 by execution — with `SeriesService`'s two
  `DB::transaction()` calls removed and `ChapterRepository::update()` changed to
  `fill()` without saving, `SeriesServiceTest` and `ChapterRepositoryTest` at
  `staging` reported `OK (19 tests, 33 assertions)`. Each mutant applied
  separately against the tests on this branch kills exactly one test.
- Verified 2026-09-06 by execution — `PHPUnit\Framework\AssertionFailedError`
  and `Illuminate\Database\QueryException` both report `true` for
  `is_subclass_of(..., 'RuntimeException')`.
- Verified 2026-09-08 by execution — with `foreign_key_constraints` removed from
  the `testing` connection, five of the six tests in `ForeignKeyConstraintTest`
  fail: the pragma reads `0`, the unknown foreign key is accepted, no cascade
  runs, and the publisher id is not nulled. The sixth pins the absence of a
  constraint on `b_annotations` and passes either way, which is why the other
  five carry the enforcement claim. Restoring the setting returns the full suite
  to `OK (267 tests, 876 assertions)`.
- Verified 2026-09-08 against vendor source —
  `Illuminate\Database\Connectors\SQLiteConnector::configureForeignKeyConstraints()`
  returns early when `foreign_key_constraints` is absent from the connection
  array; `laravel/framework`'s `config/database.php` defaults it to `true` and
  `orchestra/testbench-core`'s `LoadConfiguration` defaults it to `false`.
- Verified 2026-12-04 by execution on PHP 8.6.0 with no coverage driver —
  `./vendor/bin/phpunit` printed "No tests executed!" with PHPUnit 12.5.43
  (unchanged `staging`) and 12.5.45; with 12.5.45 it exited 1.
  `--no-coverage` reported `OK (312 tests, 1008 assertions)`.
- Verified 2026-09-04 against git HEAD — suite names, directories, and the
  `<source><include>./src</include></source>` block read from `phpunit.xml`.
- Verified 2026-10-24 against git history — `.github/workflows/tests.yaml` was
  removed; `.github/` holds only `dependabot.yml`.
- Verified 2026-10-24 against the resolved dependencies — `composer why
symfony/uid` lists `laravel/framework`, which `orchestra/testbench` installs.
- Verified 2026-09-04 against git HEAD — `composer.json` `require-dev` includes
  `orchestra/testbench`.
- Verified 2026-09-04 against git HEAD —
  `util/generate-coverage-badge.php::getCoveragePercentageFromHtml()` matches
  `/>([0-9]+\.[0-9]+)% covered/` and takes the first occurrence.
