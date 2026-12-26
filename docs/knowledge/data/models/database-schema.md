---
type: Database Table
title: Database Schema
description: The b_-prefixed tables created by the package migrations, their keys, unique constraints, indexes, and foreign-key cascade behaviour.
resource: database/migrations/2024_10_07_000000_create_bibliotecha_tables.php
tags: [data, schema, migrations]
timestamp: 2026-12-26T00:00:00Z
---

# Database Schema

One migration,
[`2024_10_07_000000_create_bibliotecha_tables.php`](../../../../database/migrations/2024_10_07_000000_create_bibliotecha_tables.php),
creates every table. Later migrations in the same directory change those tables.
The service provider loads all of them into the host application — see
[System Overview](/architecture/system-overview.md).

## Naming

All eighteen tables carry the `b_` prefix. The models derive their table names
from
[`BibliotecaConstants::TABLE_PREFIX`](../../../../src/Constants/BibliotecaConstants.php);
the migration writes the prefixed names as literals and does not reference the
constant, so a change to the constant alone would desynchronise the two. The
tables are:
`b_authors`, `b_publishers`, `b_series`, `b_books`, `b_chapters`,
`b_paragraphs`, `b_sentences`, `b_bibliographies`, `b_figures`, `b_genres`,
`b_indices`, `b_notes`, `b_table_of_contents`, `b_tags`, `b_book_tags`,
`b_book_genres`, `b_series_books`, `b_annotations`.

## Column conventions

- **Primary keys** are `uuid` columns named after the entity — `book_id`,
  `chapter_id`, `toc_id` — not `id`. See
  [UUID Identifiers](/features/uuid-identifiers.md).
- **Timestamps** are always
  `$table->timestamp(Model::CREATED_AT)->useCurrent()` and
  `$table->timestamp(Model::UPDATED_AT)->useCurrent()->useCurrentOnUpdate()`.
- **Every table and every column carries a `comment()`.** This is a hard
  convention — see [Conventions](/style/conventions.md).

## Ordering constraints

The text hierarchy is ordered, and the ordering is enforced in the database
rather than in application code:

| Table          | Unique constraint                  |
| -------------- | ---------------------------------- |
| `b_books`      | `(title, author_id, publisher_id)` |
| `b_chapters`   | `(book_id, chapter_number)`        |
| `b_paragraphs` | `(chapter_id, paragraph_number)`   |
| `b_sentences`  | `(paragraph_id, sentence_number)`  |

> **Caveat — `b_books` when `publisher_id` is `NULL`:** On SQLite, MySQL,
> MariaDB, and PostgreSQL (by default), unique indexes treat `NULL` values as
> distinct, so the `(title, author_id, publisher_id)` constraint does **not**
> prevent duplicate `(title, author_id, NULL)` rows. Two paths can produce them:
>
> 1. **Publisher deletion (`onDelete('set null')`).** Two books with the same
>    `(title, author_id)` under two different publishers are accepted on insert.
>    Deleting both publishers sets `publisher_id` to `NULL` on both rows, leaving
>    two `(title, author_id, NULL)` rows. A third insert with the same
>    `(title, author_id)` and `publisher_id = NULL` is then also accepted,
>    including through Eloquent, because its derived key (computed with an empty
>    `o=` segment) differs from the keys derived for the two earlier publishers.
> 2. **Derived-key reuse after deleting a reassigned book.** When host code
>    creates a book without a publisher, assigns a publisher to it, creates a
>    second book with the original fields (which receives the next key in the
>    `DerivesUuidKey` sequence), and deletes the first book, the original
>    derived key is free again. Creating another book with the same fields and a
>    null publisher reuses that freed key and inserts a second
>    `(title, author_id, NULL)` row. See
>    [UUID Identifiers](/features/uuid-identifiers.md).
>
> The REST API requires `publisher_id` (`BookRequest`), so the second path is
> reachable only through host code or direct writes; the first path can still
> occur after publisher deletions. Keeping the existing constraint preserves
> backward compatibility and cross-driver portability (SQLite, MySQL, MariaDB,
> PostgreSQL) across 3.x releases. Enforcing uniqueness for null publishers would
> require a schema change in a major release (for example, a partial unique index
> or generated column, a sentinel publisher, or removing `publisher_id` from the
> unique key).

Because of these constraints, re-parsing a chapter must replace the existing
child rows rather than append to them — see
[Chapter Text Parsing](/features/chapter-text-parsing.md).

## Cascade behaviour

Foreign keys use `onDelete('cascade')` throughout, with one exception:
`b_books.publisher_id` uses `onDelete('set null')`, because `publisher_id` is
nullable and a book outlives its publisher. Nulling `publisher_id` places the
row outside the uniqueness guard on `(title, author_id, publisher_id)` — see
[Ordering constraints](#ordering-constraints).

Cascading means deleting one author removes that author's books **and series**,
and with them every chapter, paragraph, sentence, note, figure, index entry,
table-of-contents entry, and pivot row beneath. Callers should treat an `Author`
delete as a large, irreversible operation.

This behaviour is covered by
[`ForeignKeyConstraintTest`](../../../../tests/Feature/Database/ForeignKeyConstraintTest.php),
which runs against a test database that enforces foreign keys — see
[Testing Strategy](/testing/strategy.md).

None of it happens unless the database enforces the constraints. SQLite's engine
default is off. Laravel's shipped `config/database.php` sets
`foreign_key_constraints` to `true`, but the SQLite connector skips the pragma
when the key is **absent** from the connection array, so a hand-built connection
array, or `DB_FOREIGN_KEYS=false`, gets orphans rather than cascades. Testbench
defaults the key to `false` — the opposite of Laravel — which is why this
package's own feature tests were unenforced before issue #21.

`b_annotations` declares **no** foreign key. It cannot: `reference_id` is
polymorphic and may point at either `b_paragraphs` or `b_sentences`. Annotation
rows are therefore not cascaded away when their target is deleted, and an
application that deletes text should clean them up itself.

`reference_type` is a plain `string` column, so the database does not constrain
what it holds. Since 3.0.0 it stores a morph alias — `b_paragraphs` or
`b_sentences` — rather than a class name. `Annotation` constrains ordinary model
writes and its own read paths; writes that skip the attribute pipeline, and the
relationship-existence query family, are not covered. See
[Input Validation](/security/input-validation.md).

A second migration,
`2026_09_06_000000_alias_annotation_reference_types.php`, rewrites rows written
by earlier releases from the class name to the alias. It matches
case-insensitively, because PHP resolves class names that way, and matches the
`\`-prefixed form, which releases before 2.2.0 could store verbatim. Its
class⇄alias pairs and table name are **frozen literals, not references to
`Annotation::REFERENCE_TYPES`**: a migration is replayed by every fresh install
and must keep doing what it did when it was written, so a later change to that
constant cannot retroactively alter what a 2.x upgrade writes.

The target alias is read from the morph map, so a host that registers its own
alias for one of these models has that alias written rather than the package's —
otherwise the migrated rows would not match the relation the host's own
`getMorphClass()` constrains on. Where the map holds no alias for the class, the
rewrite is skipped rather than forced to the package alias: that state means a
host has displaced the package's entry, and 3.0.0 stores the class name there
too, so the untouched rows keep matching.

`down()` restores the class names, in canonical letter case, and is intended for
a downgrade to 2.x. It is less conservative than `up()`: it rewrites the
package's aliases whoever wrote them. Rows holding a value the package never
wrote are left untouched in both directions.

A third migration, `2026_12_23_000000_index_annotation_references.php`, adds the
index `b_annotations_reference_id_reference_type_index` on
`(reference_id, reference_type)`. Laravel generates the name, as for all other
indexes of the package, so the name contains the table prefix of a connection
that sets `prefix_indexes`. PostgreSQL needs a different index name for each
prefix in a schema, and SQLite in a database file. Do not name an index in a
migration. The queries behind `$paragraph->annotations` and `$sentence->annotations` filter on
these two columns, and without the index each one reads the whole table. The
migration that creates the table does not declare the index, because installed
hosts do not run that migration again. A fresh install runs all the migrations,
so every host gets the same schema. `down()` drops the index and does not change
the rows.

A fourth migration, `2026_12_24_000000_index_book_author.php`, adds an index on
`b_books.author_id` on PostgreSQL and SQLite. `$author->books` and the cascade
from an author filter on this column, and the unique index of the table starts
with `title`. MySQL and MariaDB create an index for each foreign key. An explicit
index would replace it there, and the database would then refuse to drop the
explicit one, so the migration changes nothing on these two. It also adds
nothing when the host has its own index on the column.

## Composite primary keys

`b_book_tags`, `b_book_genres`, and `b_series_books` declare
`$table->primary([...])` over two UUID columns rather than a surrogate key.
`b_series_books` adds an integer `number` column for the position of the book in
the series. See [Domain Model](/data/models/domain-model.md).

## Reversibility

`down()` drops all eighteen tables in the exact reverse of the order in which
`up()` creates them, so each table is dropped before the tables it references.
MySQL, MariaDB, and PostgreSQL need this order: they reject a drop of a table
that another table still references, whatever the rows hold. MySQL and MariaDB
do not roll back schema changes, so a rejected drop leaves the schema with only
some of its tables.

SQLite does not show a wrong order. `DROP TABLE` there performs an implicit
`DELETE FROM`, and every foreign key here is `CASCADE` or `SET NULL`, so the
delete satisfies the constraint.
[`CreateBibliotecaTablesTest`](../../../../tests/Feature/Database/Migrations/CreateBibliotecaTablesTest.php)
therefore compares the order of the SQL statements instead of running them. Add a
new table in a new migration: installed hosts do not run this one again. If a
migration creates several tables, drop them in the reverse of the create order.

# Citations

- Verified 2026-12-26 by execution on SQLite —
  `ForeignKeyConstraintTest::deletingBothPublishersAllowsDuplicateBooksWithNullPublisher`
  confirms deleting two publishers leaves two `(title, author_id, NULL)` rows
  and allows a third Eloquent insert with the same title and author;
  `DerivesUuidKeyTest::deletingReassignedBookAllowsDuplicateWithoutPublisher`
  confirms deleting a book after assigning a publisher frees its derived key and
  allows a duplicate `(title, author_id, NULL)` row.
- Verified 2026-12-24 by execution on MariaDB 11.8 and PostgreSQL 17 — an
  installed schema with rows gets the annotation index from `migrate`, the index
  on `b_books.author_id` appears on PostgreSQL only, a rollback of two steps
  restores the earlier indexes and keeps the rows, and two installs with
  different prefixes migrate in one database.
- Verified 2026-09-08 by execution — `ForeignKeyConstraintTest` deletes through
  the query builder, not Eloquent, and the database removes the book's
  chapters, paragraphs, and sentences, removes an author's books, series,
  `b_series_books`, `b_book_tags`, and `b_book_genres` rows, sets
  `b_books.publisher_id` to null when the publisher goes, and leaves a deleted
  sentence's annotations in place.
- Verified 2026-09-08 by execution — `migrate:rollback` on the foreign-key
  enforcing test connection completes without error against the migrated
  schema.
- Verified 2026-09-04 against git HEAD — table list, `primary()` declarations,
  `unique()` constraints, and `onDelete()` modes read from
  `database/migrations/2024_10_07_000000_create_bibliotecha_tables.php`.
- Verified 2026-09-04 against git HEAD — `b_books.publisher_id` is the only
  foreign key using `onDelete('set null')`; all others use `cascade`.
- Verified 2026-09-04 against git HEAD — the `b_annotations` `Schema::create`
  block declares `reference_id` and `reference_type` and no `foreign()` call.
- Verified 2026-09-04 against git HEAD — `BibliotecaConstants::TABLE_PREFIX` is
  `'b_'`, and the migration's `Schema::create` calls pass literal names
  (`'b_authors'`, `'b_books'`, …) rather than the constant.
- Verified 2026-12-17 by execution on MariaDB 11.8 and MySQL 8.4 with
  `foreign_key_checks` on — `migrate:rollback` with rows in the author, book,
  sentence, note, and bibliography tables drops all eighteen tables.
- Verified 2026-12-23 by execution on MariaDB 11.8 and 10.6 — an installed 3.x
  schema with annotation rows gets the index from `migrate`, `EXPLAIN` shows the
  index for lazy and eager reads of the relation, and a rollback of one step
  drops only the index and keeps every row.
