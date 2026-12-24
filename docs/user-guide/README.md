# Biblioteca User Guide

This guide is for the **application developer** who installs Biblioteca into a
Laravel application. It covers installation, the models, and the API routes.

For internal engineering detail, see the
[Technical Manual](../knowledge/index.md).

## Contents

1. [What Biblioteca gives you](#what-biblioteca-gives-you)
2. [Requirements](#requirements)
3. [Installation](#installation)
4. [Working with the models](#working-with-the-models)
5. [Using the API routes](#using-the-api-routes)
6. [Before you go to production](#before-you-go-to-production)
7. [Troubleshooting](#troubleshooting)

## What Biblioteca gives you

Biblioteca is a Laravel package that models written material. It supplies
Eloquent models, database migrations, and factories for:

| Entity                | What it represents                           |
| --------------------- | -------------------------------------------- |
| **Author**            | The writer of one or more books              |
| **Publisher**         | The publisher of a book                      |
| **Series**            | An ordered collection of books by an author  |
| **Book**              | A single work                                |
| **Chapter**           | An ordered division of a book                |
| **Paragraph**         | An ordered division of a chapter             |
| **Sentence**          | An ordered division of a paragraph           |
| **Note**              | A footnote or endnote on a sentence          |
| **Annotation**        | Free-text comment on a paragraph or sentence |
| **Figure**            | An illustration in a chapter                 |
| **Bibliography**      | A reference entry for a book                 |
| **Index**             | A term and the page it appears on            |
| **Table of contents** | A chapter title and its page number          |
| **Tag**               | A free-form label on a book                  |
| **Genre**             | A category on a book                         |

It also supplies optional API controllers, form requests, JSON resources, and an
example route file.

It does **not** supply authentication, authorization, a user interface, or a
configuration file.

## Requirements

- PHP 8.3.38 or later in 8.3, 8.4.29 or later in 8.4, 8.5.14 or later in 8.5,
  or 8.6.1 or any later PHP 8 release. Older releases do not
  have the
  [security fixes of 2026-12-17](https://www.php.net/archive/2026.php#2026-12-17-1).
  On an older release or PHP 8.2, Composer does not install this version. It can
  select an older version of the package instead.
- Laravel 13.32 or later in Laravel 13. Older releases can fail on a PHP 8.6
  deprecation in Laravel itself. On Laravel 12, use version `^2.3`
- A PDO-capable database

Versions 2.1.0 to 2.3.0 support Laravel 12 and 13. Version 2.0.0 supports
Laravel 12 only. For Laravel 10, use version `^1.0`.

## Installation

**1. Require the package.**

```bash
composer require threeleaf/biblioteca
```

There is no publish step. The package registers itself through Laravel package
discovery, and its service provider publishes no assets and no configuration
file — it only loads the migrations.

**2. Run the migrations.**

```bash
php artisan migrate
```

This creates eighteen tables, all prefixed `b_`, so they will not collide with
your own. See the
[Database Schema](../knowledge/data/models/database-schema.md) concept for the
full list.

**3. On SQLite, keep foreign keys on.**

Set `foreign_key_constraints` to `true` on the connection in
`config/database.php`. Laravel's default configuration does this, but a
connection array without the key, or `DB_FOREIGN_KEYS=false`, turns enforcement
off. The [cascading deletes](#deletes-cascade) then do not run, and deleted
records leave orphans. Turning enforcement on later does not remove orphans that
already exist. MySQL, MariaDB, and PostgreSQL need no setting.

## Working with the models

The models are ordinary Eloquent models in the `ThreeLeaf\Biblioteca\Models`
namespace.

Note that four of them — `Bibliography`, `Index`, `Note`, and
`TableOfContents` — have no controller, no request, and no route. They are
reachable through Eloquent only.

### Create an author and a book

```php
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;

$author = Author::create([
    'first_name' => 'Ada',
    'last_name'  => 'Example',
    'biography'  => 'Ada Example writes adventure fiction...',
]);

$book = Book::create([
    'title'          => 'The Great Adventure',
    'author_id'      => $author->author_id,
    'published_date' => now(),
    'summary'        => 'A thrilling tale of adventure...',
]);

echo $book->author->first_name;
```

Primary keys are UUIDs named after the entity — `author_id`, `book_id`,
`chapter_id` — not `id`. They are generated for you.

For `Author`, `Publisher`, `Series`, `Book`, `Chapter`, `Paragraph`, and
`Sentence` the id is **deterministic**: it is a UUID v5 hashed from the row's own
identifying fields. That makes re-imports idempotent as long as no record is
renamed; look records up by their fields if yours can be. It also means that two
authors with the same first and last name collide on the primary key. An id does
not change when you rename the record. A new record with the old name of a
renamed one gets a different id. The remaining models get their key from
Laravel's `HasUuids`, which is time-ordered rather than random — do not treat any
of these ids as unguessable. See
[UUID Identifiers](../knowledge/features/uuid-identifiers.md).

### Add a chapter, and let the text parse itself

You can create chapters, paragraphs, and sentences by hand:

```php
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Models\Paragraph;

$chapter = Chapter::create([
    'book_id'        => $book->book_id,
    'chapter_number' => 1,
    'title'          => 'Chapter 1: The Beginning',
]);

$paragraph = Paragraph::create([
    'chapter_id'       => $chapter->chapter_id,
    'paragraph_number' => 1,
    'content'          => 'This is the first paragraph of the chapter...',
]);
```

Or you can write the chapter's `content` through `ChapterService` and let the
package split it for you. Each line becomes a paragraph, and each sentence
becomes a `Sentence` row:

```php
use ThreeLeaf\Biblioteca\Services\ChapterService;

$chapterService = app(ChapterService::class);

$chapter = $chapterService->create([
    'book_id' => $book->book_id,
    'title'   => 'Chapter 1: The Beginning',
    'content' => "The lamp was still burning when she reached the landing. She set it down and listened.\nBelow, the front door closed.",
]);
```

If `chapter_number` is omitted, the service assigns the next one for that book.

> **Important:** parsing replaces the chapter's paragraphs and sentences every
> time the chapter is created or updated through the service. Any edit made
> directly to a `Paragraph` or `Sentence` row is discarded on the next chapter
> update. Treat the chapter's `content` as the authority.
>
> The replace is atomic as of 2.3.0: the old rows are deleted before the new
> ones are written, but both happen in one transaction, so a failure in between
> rolls the delete back and your existing rows are never lost. On 2.2.0 and
> earlier it was not, and such a failure left the rows deleted — wrap your own
> `ChapterService` calls in `DB::transaction()` on those releases. See
> [Chapter Text Parsing](../knowledge/features/chapter-text-parsing.md).

Writing a `Paragraph` directly does **not** re-parse its sentences — only a
write to the parent chapter does that.

### Query relationships

```php
$booksByAuthor = Author::find($author->author_id)->books;

foreach ($booksByAuthor as $book) {
    echo $book->title;
}

$chapters   = $book->chapters;
$tags       = $book->tags;
$genres     = $book->genres;
$publisher  = $book->publisher;
```

### Deletes cascade

Deleting an author deletes that author's books, and with them every chapter,
paragraph, sentence, note, figure, index entry, and table-of-contents entry
beneath. Deleting a publisher does **not** delete its books; their
`publisher_id` is set to `null` instead. On SQLite, this needs
`foreign_key_constraints`; see [Installation](#installation).

Annotations are the exception to the cascade: they carry no foreign key, so
deleting a paragraph or a sentence leaves its annotations behind. Clean them up
yourself if that matters to you.

### Annotations attach only to paragraphs and sentences

An annotation attaches to either a paragraph or a sentence, and `reference_type`
says which:

```php
$annotation = Annotation::create([
    'reference_id' => $paragraph->paragraph_id,
    'reference_type' => Paragraph::class,
    'content' => 'The date here is disputed.',
]);
```

Or let the relation set it for you, which is less to get wrong:

```php
$annotation = $paragraph->annotations()->create([
    'content' => 'The date here is disputed.',
]);
```

The value has to denote `Paragraph` or `Sentence`. Their class names work in any
letter case, as does a subclass of either, and so does a morph alias — yours if
you have registered one, or the package's own. Anything else throws
`InvalidReferenceTypeException`, and the API returns `422` for the same values.
The API also rejects a `reference_id` that is not a real row in the matching
table.

The check runs when the reference is _read_ as well as written, so a row holding
something impermissible raises rather than resolving.

#### What gets stored

**Since 3.0.0 the column stores a morph alias, not a class name.** Unless you
have registered an alias of your own — see below — the stored and returned value
is `b_paragraphs` or `b_sentences`, whatever form you submitted:

```php
$annotation->reference_type;    // 'b_paragraphs', not 'ThreeLeaf\Biblioteca\Models\Paragraph'
```

The package registers those two aliases with `Relation::morphMap()`. Three
consequences worth knowing:

- If you register your own alias for `Paragraph` or `Sentence` **from a service
  provider's `boot()`**, yours wins — package providers boot first, and the last
  registration takes precedence — and your alias is what gets stored, so your own
  relations keep working. Registering from `register()` or `bootstrap/app.php`
  runs _before_ this package and does **not** win.
- **Do not use `b_paragraphs` or `b_sentences` for your own models.** The package
  claims those names, and Laravel does not report a collision. If you already
  use one, `Paragraph::getMorphClass()` falls back to the class name, the data
  migration then writes `b_paragraphs` anyway, and reads of those rows resolve to
  _your_ model — which is not a permitted reference type, so previously working
  annotations start throwing `InvalidReferenceTypeException`. Check before you
  upgrade.
- **The morph map is application-global.** It changes `getMorphClass()` for
  `Paragraph` and `Sentence` everywhere, not just in `b_annotations` — see the
  upgrade section.

The package does _not_ call `Relation::enforceMorphMap()`, so no
`requireMorphMap()` flag is set on your application and your other unmapped
morphs are unaffected.

### Upgrading from 2.x to 3.1.0

Packagist offers no 3.0.x version, so this is the step from 2.3.0 to 3.1.0. It
covers every change since 2.3.0. From 2.2.0 or earlier, also read the entries for
your later 2.x versions in the [changelog](../../CHANGELOG.md), and from 2.1.0 or
earlier [this section](#upgrading-from-210-or-earlier). The Git tags 2.3.1 and 2.3.2
are not on Packagist and contain 3.0.x code. If you installed one of them from
Git, or a 3.0.x version, the morph alias steps below are already done.

#### 1. Prepare the application

1. Update PHP to a release that the package accepts; see
   [Requirements](#requirements).
2. Update the application to Laravel 13.32 or later. Version 2.3.0 supports Laravel 12 and
   13, so you can do this first and keep 2.3.0 during that step.
3. Read [Morph aliases](#morph-aliases) below, and check your morph map and your
   own polymorphic tables.
4. Back up the database.

#### 2. Update the package and migrate

A constraint such as `^2.3` does not select 3.1.0. Change it:

```bash
php artisan down
composer require "threeleaf/biblioteca:^3.1"
php artisan migrate --force
php artisan up
```

Use maintenance mode also for small tables. Until the migrations have run, the new
code finds no annotation of a paragraph or a sentence, and gives no error.

Composer also installs `symfony/uid` and `ramsey/uuid` if you do not have them.
A Laravel application already has both.

Three migrations run:

| Migration                                            | What it does                                                                                       |
| ---------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `2026_09_06_000000_alias_annotation_reference_types` | Rewrites `b_annotations.reference_type` from the class name to the morph alias                     |
| `2026_12_23_000000_index_annotation_references`      | Adds an index to `b_annotations`, so that reading annotations no longer reads the whole table      |
| `2026_12_24_000000_index_book_author`                | Adds an index on the author of a book on PostgreSQL and SQLite. MySQL and MariaDB already have one |

On very large tables this takes time: the first one is one `UPDATE` for each class,
and the others build an index.

#### 3. Check your PHP code

- **Annotations:** `reference_type` holds `b_paragraphs` or `b_sentences`, not a
  class name, and `Annotation::REFERENCE_TYPES` is an `alias => class` map. Code
  that compares class names stops matching without an error. See
  [Morph aliases](#morph-aliases).
- **`$author->books` returns the author's books.** Before, it was always empty.
  In the same way, `$author->books()->update([...])` and `->delete()` matched
  nothing before, and **now change or delete the author's books**.
- **`AuthorResource`** has a `books` key only when the relation is loaded, for
  example with `$author->load('books')`.
- **Numbers are integers.** `chapter_number` of a `Chapter`, `paragraph_number`
  of a `Paragraph` and `sentence_number` of a `Sentence` are cast. After
  `$chapter->chapter_number = '7'`, reading it gives `7`, not `'7'`.
- **IDs of renamed records.** A new author, publisher, series, book, chapter,
  paragraph or sentence that has the old name or number of a renamed record gets
  another ID. Before, the insert failed. Code that computes an ID from the fields
  must look up the record by its fields instead. Each create reads the primary
  key one more time.
- **`SeriesService`** links books with batched inserts and no longer calls
  `Series::attachBook()`. An override of that method is not used there.
- **Your own subclasses of the package:** the controllers have two new protected
  methods, `findByUrlId()` and `requireUuid()`, and `SeriesController::store()`
  uses `SeriesService`. The form requests of books, series, chapters, paragraphs,
  sentences and tags have unique rules and, except for tags, a `messages()`
  method. `BookRequest` has no rule for `number_in_series`. If you override
  `rules()`, `messages()` or `store()`, compare your method with the new one.
- **The message of `InvalidReferenceTypeException`** has a new text.

#### 4. Check your API clients

Requests that got a success answer before and can now fail:

| Request                                                                                                                                                                 | 2.3.0                                                                           | 3.1.0                                                                                     |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| An ID in the URL without hyphens                                                                                                                                        | The record on PostgreSQL and on MariaDB 10.7 or later with the `mariadb` driver | `404` on every database                                                                   |
| `author_id` or `publisher_id` of a book without hyphens                                                                                                                 | Accepted on the same databases                                                  | `422`                                                                                     |
| `GET chapters?bookId=...` with a value that is not a UUID with hyphens                                                                                                  | Usually an empty list                                                           | `422`                                                                                     |
| The same ID two times in `book_ids` of a series                                                                                                                         | Accepted: `PUT` linked it one time, `POST` ignored `book_ids`                   | `422`                                                                                     |
| An update of a book, series, chapter, paragraph, sentence or tag that keeps its own unique values, on your own route whose parameter is not `<entity>_id` or `<entity>` | `200`                                                                           | `422`, as a duplicate of itself. [Rename the parameter](#option-a--write-your-own-routes) |
| More than 1,000 `book_ids`                                                                                                                                              | Accepted                                                                        | `422`                                                                                     |

Responses that change:

| Response                                                                   | 2.3.0                            | 3.1.0                                                                   |
| -------------------------------------------------------------------------- | -------------------------------- | ----------------------------------------------------------------------- |
| `books` of an author, in the author endpoints                              | Always `[]`                      | The IDs of the author's books                                           |
| `books` of the `author` object in a book or a series                       | Always `[]`                      | No such key                                                             |
| `reference_type` of an annotation                                          | A class name                     | `b_paragraphs` or `b_sentences`. Requests can still send the class name |
| The number of a chapter, paragraph or sentence after a create or an update | A string if the request sent one | An integer                                                              |
| `POST series`                                                              | Ignored `book_ids`               | Links the books, and returns `author` and `books`                       |

Requests that failed before and now have another answer:

| Request                                                       | 2.3.0                              | 3.1.0 |
| ------------------------------------------------------------- | ---------------------------------- | ----- |
| A duplicate book, series, chapter, paragraph, sentence or tag | `500`                              | `422` |
| An update that keeps the name of its own author or publisher  | `422`, or `500` on resource routes | `200` |
| A create with the old name or number of a renamed record      | `500`                              | `201` |
| An ID in the URL that is not a UUID                           | `404`, or `500` on PostgreSQL      | `404` |
| An ID in the body that is not a UUID, or an array             | `422` or `500`                     | `422` |

`number_in_series` in the body of a book was checked but never stored. It is now
ignored like every unknown field; the `book_ids` of a series set the order.

**A stored key that is not a UUID** can exist if your application wrote it to a
database that keeps keys as text. The lists still show such a record, but the
endpoints for one record answer `404`.

**OpenAPI:** the package now has PHP attributes instead of docblock annotations,
and the document describes the real responses. If you generate a client from it,
generate it again.

#### 5. If you must go back

Roll back the three migrations **before** you install 2.3.0 again. `--step` counts
the migrations of the whole application, so first run `php artisan migrate:status`
and check that these three are the last ones that ran. If newer migrations of your
own ran after them, `--step=3` would roll back those instead: restore the backup,
or roll back your own migrations first. If the three are the last ones, use:

```bash
php artisan down
php artisan migrate:rollback --step=3 --force
composer require "threeleaf/biblioteca:^2.3"
php artisan up
```

**If you came from a 3.0.x version,** use `--step=2`, not `--step=3`, and then
require the version that you had, not 2.3.0. Only the two index migrations are new
for you. Version 3.0.x needs the morph alias migration: without it, the
annotations of a paragraph or a sentence do not load.

Without `--step`, Laravel rolls back the whole last batch. Do not run 3.1.0 with
the first migration rolled back: the code would write and query aliases, but the
rows would hold class names, and `$paragraph->annotations()` would return
nothing without an error. If you gave either alias to a model of your own, do not
roll that migration back at all: `down()` restores those rows as the package's
class.

#### Morph aliases

**Before you upgrade**, confirm your own `Relation::morphMap()` does not already
use the names `b_paragraphs` or `b_sentences`. If it does, rename your entries
first — the package claims both, and the collision is silent.

##### Your own polymorphic tables may also be affected

`Relation::morphMap()` is application-global. After the upgrade,
`(new Paragraph)->getMorphClass()` returns `b_paragraphs` **everywhere**, not
only inside `b_annotations` — and only `b_annotations` gets a data migration.

So if any table of your own stores these class names in a morph type column — a
`comments.commentable_type`, an `activity_log.subject_type`, an
`attachments.attachable_type` — its relations will silently stop matching. Find
them and rewrite them yourself:

```sql
UPDATE comments SET commentable_type = 'b_paragraphs'
 WHERE commentable_type = 'ThreeLeaf\Biblioteca\Models\Paragraph';
```

On MySQL and MariaDB, write each backslash two times.

If you registered your own alias for either model, the data migration writes
_your_ alias rather than the package's, so `b_annotations` needs nothing further.

##### Audit your own code, because this change breaks silently

Nothing throws; comparisons simply stop matching. Start with:

```bash
grep -rn 'reference_type' app/ database/ routes/ tests/
grep -rn 'Biblioteca\\Models\\\(Paragraph\|Sentence\)' app/ database/
```

Look for:

```php
// Stops matching — the column no longer holds a class name.
Annotation::where('reference_type', Paragraph::class)->get();
if ($annotation->reference_type === Paragraph::class) { … }
```

Write these instead:

```php
Annotation::where('reference_type', (new Paragraph())->getMorphClass())->get();
if ($annotation->reference instanceof Paragraph) { … }
```

`Annotation::REFERENCE_TYPES` changed shape too, from a list of classes to an
`alias => class` map. `in_array($class, Annotation::REFERENCE_TYPES, true)` and
`foreach (… as $class)` are unaffected; `Annotation::REFERENCE_TYPES[0]` now
fails on an undefined key, and `array_keys(…)` gives the stored values.

The value also travels outside PHP, so check the other surfaces that carry it:
seeders and test fixtures, front-end code asserting on the API response, and any
search index, export, or downstream store that already persisted
`reference_type`.

API clients that send a class name keep working — the value is normalized to the
alias on the way in — but any client _asserting_ on `reference_type` in a
response has to be updated.

Rows holding a value the package never wrote are left alone by the migration.
See the audit query below.

### Upgrading from 2.1.0 or earlier

Earlier releases did not constrain `reference_type`, so the annotation endpoints
accepted any value there. If those endpoints were reachable, audit the column
before you upgrade:

```sql
SELECT reference_type, COUNT(*) AS total
  FROM b_annotations
 GROUP BY reference_type;
```

Before the upgrade, a legitimate row holds the class name of `Paragraph` or
`Sentence`. After it, the row holds `b_paragraphs` or `b_sentences`: the data
migration rewrites the class names that it recognises, so a row that still names a
class is one that it did not recognise. Aliases and subclasses of your own are
legitimate too. Anything else was not written by this package.

Nothing is cleaned up for you. That is deliberate: an automatic sweep cannot
distinguish a hostile row from a legitimate one whose morph map simply is not
registered in the process running migrations, and clearing the second would
destroy real data. Decide what those rows are and remove them yourself.

Until you do, be aware of two gaps the guards cannot close. Writes that skip
Eloquent's attribute pipeline — `Annotation::insert()`, `upsert()`,
`query()->update()`, and raw SQL — are not checked. And relationship-existence
queries (`has()`, `doesntHave()`, `whereHasMorph()`) read the column directly, so
they will still instantiate whatever an impermissible row names. Both need a row
this package will not write; neither is reachable through its API.

## Using the API routes

The package ships an example route file at
`vendor/threeleaf/biblioteca/routes/api.php` with full CRUD routes for eleven
entities plus an aggregate `GET library` endpoint. See
[REST Endpoints](../knowledge/api/rest-endpoints.md) for the complete list.

Send `Accept: application/json` with every request. Without it, Laravel can
answer a validation error with a redirect instead of a `422`, also for
`GET chapters?bookId=...`.

### Option A — write your own routes

Point your own routes at the package's controllers, or at your own:

```php
use ThreeLeaf\Biblioteca\Http\Controllers\Api\AuthorController;

Route::apiResource('authors', AuthorController::class);
```

Name the route parameter `<entity>_id` (as the example file does) or `<entity>`
(as `Route::apiResource()` does), for example `{author_id}` or `{author}`. With
any other name, an update that keeps the record's own unique key fails as a
duplicate of itself. The package controllers need the plain key, not a bound
model.

`Route::apiResource()` also registers `PATCH`. The form requests validate it like
a `PUT`: send all required fields, not only the changed ones.

### Option B — include the example file

```php
require base_path('vendor/threeleaf/biblioteca/routes/api.php');
```

**Read the warning below before doing this.**

## Before you go to production

**The package's routes have no authentication and no authorization.** Every
route in the example file — including every `POST`, `PUT`, and `DELETE` — is
declared without middleware, and every form request's `authorize()` method
returns `true`.

Combined with cascading deletes, an exposed `DELETE authors/{author_id}` will
remove an author's entire library.

Validation is not authorization: a well-formed payload from an anonymous caller
is still accepted. And validation covers request _bodies_ — the routes that take
only path parameters look up the record, which reports a missing
row but nothing about who asked.

Before exposing any of these routes:

1. Wrap the write routes in your own auth middleware:

    ```php
    Route::middleware(['auth', 'role:admin'])->group(function () {
        require base_path('vendor/threeleaf/biblioteca/routes/api.php');
    });
    ```

2. Decide whether read routes should be public.
3. Add rate limiting — the package sets none.
4. Add tenant or ownership scoping if your data is not shared. The models carry
   no owner column and no policy.
5. **Escape every free-text field when rendering.** Nothing is sanitized:
   `content`, `summary`, `biography`, `title`, `subtitle`, `suggested_citation`,
   `caption`, `figure_label`, and `description` are all stored exactly as
   submitted. Do not treat that list as exhaustive.
6. **Do not trust the `*_image_url` fields as safe URLs.** Laravel's `url` rule
   accepts any of 312 schemes in `scheme://host` form, `file://` and
   `chrome-extension://` among them. Restrict the scheme to `http` and `https`
   before putting one in an `src` or `href`.
7. **Bound your text sizes.** No `max:` rule applies to any text column, so
   chapters, paragraphs, sentences, and annotations are unbounded unless your
   application limits them.

See [Authorization Boundary](../knowledge/security/authorization-boundary.md).

## Troubleshooting

**Migrations do not run.** The service provider loads them in `boot()` via
package discovery. If you have disabled discovery, register
`ThreeLeaf\Biblioteca\Providers\BibliotecaServiceProvider` yourself.

**A chapter's paragraphs disappeared.** They were replaced by a re-parse. See
the warning under [Add a chapter](#add-a-chapter-and-let-the-text-parse-itself).

**Two chapters got the same number.** `chapter_number` is assigned by reading
the current maximum, with no lock. Under concurrent creates the
`(book_id, chapter_number)` unique constraint rejects the loser. Retry, or pass
`chapter_number` explicitly.

**Sentences split in the wrong place.** The sentence splitter looks for terminal
punctuation followed by whitespace and a capital letter, so `Dr. Smith` splits
and non-Latin scripts do not split at all. Create `Sentence` rows directly if
you need different behaviour.

**A `genres` route rejects your parameter name.** The `genres` show, update, and
destroy routes bind `{tag_id}` rather than `{genre_id}`. The value is still the
genre id.

**OpenAPI docs are stale.** In a checkout of this package they regenerate on
`composer install` and on `composer update`. Composer does not run these hooks
for a package that your application installs. See
[OpenAPI Generation](../knowledge/features/openapi-generation.md).
