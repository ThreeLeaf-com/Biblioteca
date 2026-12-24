---
type: Architecture
title: System Overview
description: What the Biblioteca package provides, what the host application must supply, and how the two connect.
resource: src/Providers/BibliotecaServiceProvider.php
tags: [architecture, laravel, package]
timestamp: 2026-12-23T00:00:00Z
---

# System Overview

Biblioteca is a **library package**, not an application. It is installed with
Composer into a host Laravel application. It has no HTTP kernel, no
authentication, no user interface, and no deployment target of its own.

## What the package supplies

| Area          | Location                                               |
| ------------- | ------------------------------------------------------ |
| Models        | [`src/Models/`](../../../src/Models)                   |
| Migrations    | [`database/migrations/`](../../../database/migrations) |
| Factories     | [`database/factories/`](../../../database/factories)   |
| Repositories  | [`src/Repositories/`](../../../src/Repositories)       |
| Services      | [`src/Services/`](../../../src/Services)               |
| HTTP layer    | [`src/Http/`](../../../src/Http)                       |
| Example route | [`routes/api.php`](../../../routes/api.php)            |
| Enums         | [`src/Enums/`](../../../src/Enums)                     |
| Traits        | [`src/Traits/`](../../../src/Traits)                   |
| Utilities     | [`src/Utils/`](../../../src/Utils)                     |

## What the host application supplies

- A database connection. The package declares `ext-pdo` and
  `illuminate/database`; it does not choose an engine.
- Route registration. [`routes/api.php`](../../../routes/api.php) is an example
  file. The host application decides whether to load it, where to mount it, and
  what middleware to apply. See
  [Authorization Boundary](/security/authorization-boundary.md).
- Authentication and authorization. The package has none.

## Service provider

[`BibliotecaServiceProvider`](../../../src/Providers/BibliotecaServiceProvider.php)
is auto-discovered through the `extra.laravel.providers` entry in
[`composer.json`](../../../composer.json). It does two things in `boot()`:

- calls `loadMigrationsFrom()` on the package migration directory, so the host
  application picks up the schema with a normal `php artisan migrate`;
- registers a morph map through `Relation::morphMap()`, aliasing `Paragraph` and
  `Sentence` to their prefixed table names so `Annotation.reference_type` stores
  a stable discriminator rather than a class name. `morphMap()` and not
  `enforceMorphMap()`, which would impose the process-global `requireMorphMap()`
  flag on the host. See
  [Domain Model](/data/models/domain-model.md).

The morph map is the one place this package reaches outside its own tables.
`Relation::$morphMap` is process-global and `Model::getMorphClass()` consults it
unconditionally, so after 3.0.0 these two models report `b_paragraphs` and
`b_sentences` in **every** polymorphic relation in the host application — a
host-owned `commentable_type` or `subject_type` column holding the old class
names included. The package migrates only its own table. This is the widest
blast radius in the package and is documented as an upgrade step in the
[User Guide](../../user-guide/README.md).

Registration happens in `boot()` rather than `register()` so that a host
registering its own map from a provider's `boot()` runs last and wins:
`morphMap()` prepends, and `getMorphClass()` takes the first match. A host that
registers from `register()` or `bootstrap/app.php` runs first and is overridden
by this package instead.

The `register()` method binds nothing.

## Framework support

[`composer.json`](../../../composer.json) requires PHP
`~8.3.38 || ~8.4.29 || ~8.5.14 || ^8.6.1` and `illuminate/database` and
`illuminate/support` at `^13.0`. Laravel 12 is not supported: on PHP 8.6, the
first request of its test suite fails on a deprecation in Laravel 12 itself.
There is no CI; see [Testing Strategy](/testing/strategy.md).

The PHP constraint has one range for each minor version. Each range starts at
the release that contains the
[security fixes of 2026-12-17](https://www.php.net/archive/2026.php#2026-12-17-1).
The first three ranges use `~`, not `^`: `^8.3.38` also accepts 8.4.0, which
does not have the fixes. PHP 8.2 is excluded because its security support ends
on 2026-12-31.

`config.platform.php` is `8.5.14`, so Composer resolves `composer.lock` for a
patched release on every machine. Composer ignores this setting when the
package is a dependency, so it has no effect on a host application.

In this repository, Composer checks the platform value and not the PHP that
runs. `composer install` therefore does not refuse an unpatched local PHP. Run
`php -v` to check your version.

The locked Symfony 8 packages need PHP 8.4.1 or later. To develop on PHP 8.3,
run `composer config platform.php 8.3.38`, and then run `composer update`. Do
not commit the changes that these commands make.

`composer.json` also requires two packages that `illuminate/support` only suggests:
`symfony/uid` at `^7.4 || ^8.0`, because `UuidUtil` imports
`Symfony\Component\Uid\Uuid`, and `ramsey/uuid` at `^4.7`, because the
`HasUuids` models generate their keys through `Str::uuid7()`. Each range
covers what Laravel 13 requires, so it never forces a Laravel
application to change its installed version. See
[UUID Identifiers](/features/uuid-identifiers.md).

## Table namespace

Every table this package creates carries a `b_` prefix, which keeps the package
schema from colliding with host-application tables. The models build their table
names from
[`BibliotecaConstants::TABLE_PREFIX`](../../../src/Constants/BibliotecaConstants.php);
the migration hardcodes the same prefix as literals.
See [Database Schema](/data/models/database-schema.md).

# Citations

- Verified 2026-09-06 against git HEAD — `src/Providers/BibliotecaServiceProvider.php`
  `boot()` calls `loadMigrationsFrom()` and `Relation::morphMap()`, and no other
  method; `register()` has an empty body.
- Verified 2026-09-04 against git HEAD — `composer.json` `require` block and
  `extra.laravel.providers` entry.
- Verified 2026-12-23 against php.net — 8.3.38, 8.4.29, 8.5.14 and 8.6.1 are the
  security releases of 2026-12-17. `composer update --dry-run` with each of them
  as the platform resolves; with 8.2.37, 8.4.28 or 8.6.0 it refuses.
- Verified 2026-10-24 against Packagist metadata — laravel/framework 12.x
  requires `symfony/uid` `^7.2` and 13.x requires `^7.4 || ^8.0`; both
  require `ramsey/uuid` `^4.7`.
- Verified 2026-09-04 against git HEAD — the header comment of `routes/api.php`
  states the file is an example only.
