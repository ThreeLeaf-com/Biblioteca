---
type: Security Control
title: Input Validation
description: How Laravel form requests constrain incoming data, and the limits of that protection.
resource: src/Http/Requests
tags: [security, validation, laravel]
timestamp: 2026-12-24T00:00:00Z
---

# Input Validation

Validation is the one protection the package implements itself. Thirteen
`FormRequest` classes live in
[`src/Http/Requests/`](../../../src/Http/Requests), one per entity that has an
HTTP surface. Laravel resolves them before the controller method runs, so on the
routes that use them an invalid payload does not reach a model.

Since 2.3.0 that includes the four book-pivot routes, which previously
validated nothing. `books.addTags` and `books.addGenres` now take
`BookTagRequest` and `BookGenreRequest`, each requiring an array whose every
element is a UUID present in the referenced table. `books.removeTag` and
`books.removeGenre` still take no request object — they carry no body — but
resolve their path identifier with `findByUrlId()` rather than passing it
straight to `detach()`, so an unknown one is a 404 rather than a silent no-op.

Validation is all-or-nothing per request: a batch containing one unknown
identifier attaches none of it. See [REST Endpoints](/api/rest-endpoints.md).

`SeriesRequest` also caps its `book_ids` array at 1,000 entries
(`SeriesRequest::MAX_BOOK_IDS`) and rejects a repeated entry with
`distinct:ignore_case`, because the `uuid` rule accepts upper case and `exists`
matches without regard to case on MySQL, MariaDB and PostgreSQL. Each entry
costs an `exists` query, and the books are linked inside a transaction, so the
cap bounds the work one request can cause. The other array inputs (`tag_ids`,
`genre_ids`) have no size cap.

## What the rules cover

Rules are declared as arrays, not pipe-delimited strings. Four kinds of
constraint appear:

- **Presence and type** — `['required', 'string', 'max:255']`.
- **Format** — `url` for image and cover URLs, `date` for publication dates,
  `integer` for ordering columns.
- **Referential existence** — foreign keys are checked with `exists:`, for
  example `['bail', 'required', 'uuid', 'exists:' . Author::TABLE_NAME . ',author_id']`
  in [`BookRequest`](../../../src/Http/Requests/BookRequest.php). This stops a
  write that would otherwise fail at the database constraint. The `uuid` rule
  runs first, with `bail`, so a non-string value (an array, for example) is a
  422 and never reaches the `exists` query, which would fail with a 500.
  [`UuidBeforeExistsTest`](../../../tests/Feature/Http/Requests/UuidBeforeExistsTest.php)
  checks this order in every request class, and
  [`UuidInputTest`](../../../tests/Feature/Http/Requests/UuidInputTest.php)
  checks that no query of the validation contains an invalid ID.
- **Uniqueness** — each unique key below has a matching
  `Rule::unique()->ignore(...)` rule, with a `where(...)` scope when the key is
  composite, so a duplicate is a 422 and not a database error:

  | Request            | Unique key                             | Error on           | Ignores route parameter         |
  | ------------------ | -------------------------------------- | ------------------ | ------------------------------- |
  | `AuthorRequest`    | `first_name` + `last_name`             | `last_name`        | `author_id` or `author`         |
  | `PublisherRequest` | `name`                                 | `name`             | `publisher_id` or `publisher`   |
  | `BookRequest`      | `title` + `author_id` + `publisher_id` | `title`            | `book_id` or `book`             |
  | `SeriesRequest`    | `title` + `author_id`                  | `title`            | `series_id` or `series`         |
  | `ChapterRequest`   | `book_id` + `chapter_number`           | `chapter_number`   | `chapter_id` or `chapter`       |
  | `ParagraphRequest` | `chapter_id` + `paragraph_number`      | `paragraph_number` | `paragraph_id` or `paragraph`   |
  | `SentenceRequest`  | `paragraph_id` + `sentence_number`     | `sentence_number`  | `sentence_id` or `sentence`     |
  | `TagRequest`       | `name`                                 | `name`             | `tag_id` or `tag`               |

  Each request with a composite key also sets a custom `.unique` message that
  names the whole key, for example "A book with this title, author and publisher
  already exists."

  The scope values come from other inputs, and the unique rule is built before
  those inputs are validated. Laravel writes each scope value into a rule string
  and parses it back, so a value with quotes and backslashes can add a `where`
  on a column of the client's choosing, and the query then fails with a 500.
  The
  [`ReadsUuidInput`](../../../src/Http/Requests/Concerns/ReadsUuidInput.php)
  trait passes a scope value only when it is a well-formed UUID string; anything
  else becomes null, and the request fails on that input's own `uuid` rule. The
  same trait reads the id to ignore from the route parameter, and passes it only
  when it is a UUID. The controllers take the key as a plain string route
  parameter and look up the record themselves, so `ignore()` reads
  the route parameter and does not depend on a model binding. The
  package routes name that parameter `<entity>_id`, and `Route::apiResource()`
  names it `<entity>` (`{author}`, `{book}`, `{series}`). Every request in the
  table reads both names, as a plain string or as a bound model. A bound model
  needs the host application's own controller: the package controllers look up
  the plain key themselves, so a bound model does not work with them. These names are part of
  the contract: a host application that registers any other name loses the
  ignore, and an update that keeps its own key fails as a duplicate of itself.

  `AuthorRequest` scopes its rule on `first_name`, which is
  free text and has no format to check, so it passes the scope as a closure. A
  closure binds the value in the query and never writes it into a rule string.
  A `first_name` that is not a string becomes null, and the request fails on
  that input's own `string` rule.

  On `chapters.store`, a request without `chapter_number` skips the rule, and
  `ChapterService` assigns one more than the book's highest number (1 for a
  book with no chapters). On `chapters.update`, a request
  without `chapter_number` keeps the stored number. When it also moves the
  chapter to another `book_id`, the rule runs on `book_id` with the stored
  number, so a clash in the target book is a 422 on `book_id`.

  **Limits.** The rule and the index give the same answer because the rule is
  a plain `=` query: on MariaDB both follow the column collation (by default
  case- and accent-insensitive), and the SQLite test database compares bytes.
  Validation and the write are separate steps, so two concurrent requests with
  the same key can both pass validation, and the second write still fails at
  the index. The same race applies to `ChapterService` auto-numbering. A host
  application that needs a clean response in that window can render
  `Illuminate\Database\UniqueConstraintViolationException` as a 409.

- **IDs in the URL** — every controller looks up its record with
  [`Controller::findByUrlId()`](../../../src/Http/Controllers/Controller.php).
  An ID that is not a UUID is a 404 and reaches no query, because a database with
  a native UUID type fails on it. The check is in the controllers and not on the
  package routes, so that the routes of a host application have it too. A form
  request runs before the controller, so an update with an invalid ID and an
  invalid body is a 422. A new controller method must use `findByUrlId()`, or
  `requireUuid()` before its own lookup, and not a plain `findOrFail()`. The ID
  must have the standard form with hyphens, as in a request body. A native UUID
  column also accepts other forms, for example without hyphens. Laravel creates
  one on PostgreSQL, and on MariaDB 10.7 or later with the `mariadb` driver.

- **The `bookId` filter of `chapters.index`** — the only query parameter that
  the package reads. The controller checks it with the `uuid` rule, so an invalid
  value is a 422 and reaches no query.

Table names come from the model `TABLE_NAME` constants rather than string
literals, so a rule cannot drift away from the schema.

## Mass-assignment protection

Each of the 15 entity models declares an explicit `$fillable` list, so a payload
key that passes validation but is not fillable is dropped at the model boundary.
`BookTag` and `BookGenre` declare none; they are protected instead by Eloquent's
default `$guarded = ['*']`. See [Domain Model](/data/models/domain-model.md).

## Polymorphic reference constraint

`Annotation` is polymorphic: `reference_type` decides the class Eloquent resolves
when the reference is read. An unconstrained value there is a class lookup
driven by stored data, so the column is constrained in two layers.

`Annotation::REFERENCE_TYPES` is the allow-list, and as of 3.0.0 it is an
`alias => class` map: `b_paragraphs => Paragraph`, `b_sentences => Sentence`.
`BibliotecaServiceProvider::boot()` registers exactly that map with
`Relation::morphMap()`, so the allow-list and the morph map cannot drift apart.
A value is accepted when it *denotes* one of the two models:

- resolved through the application's morph map first, so a host that has aliased
  either model keeps working (Eloquent writes `getMorphClass()`, which is the
  alias under such a map);
- then through this package's own aliases, so rows written by 3.0.0 still resolve
  in a process where the morph map was never registered. That fallback matches
  **exactly**, as `Relation::getMorphedModel()` does. A case-insensitive match
  there would be reached only for a value the application's map declined on
  letter case alone, and would then answer with this package's class rather than
  the host's — letting a caller choose the model, and any global scopes on it, by
  varying the case of an otherwise valid alias;
- compared case-insensitively, since PHP resolves class names that way;
- satisfied by a subclass, so a host may annotate its own `Paragraph` subclass.

A morph map can *alias* a permitted model. It cannot widen the set: an alias
pointing at any other class is rejected exactly as the class name would be.

What is *stored* is `Relation::getMorphAlias()` of the resolved model — the alias
under the package's map, or the host's own alias where the host has registered
one, or the class name where nothing aliases it. `MorphOneOrMany` constrains on
`getMorphClass()`, the same lookup, with a case-sensitive comparison on most
engines, so storing anything else would leave the annotation readable through its
own `reference` yet missing from `$paragraph->annotations()`. Reading it from the
morph map rather than from `REFERENCE_TYPES` is what makes the host's map
authoritative when the two disagree — including in the degenerate case where no
map is registered and both sides fall back to the class name.

The value is read from an instance built without its constructor, so no host
subclass constructor runs during validation of an unauthenticated request.
`Relation::getMorphAlias()` would avoid the instance altogether but is not
equivalent: it consults the morph map alone, and a subclass may instead set its
discriminator by overriding `getMorphClass()`, which the map cannot see.

The map is registered with `Relation::morphMap()`, never
`Relation::enforceMorphMap()`. The latter also sets `requireMorphMap()`, a
process-global flag that would make every unmapped morph in the *host*
application throw — a package must not impose that on the application that
installs it. The trade-off is that the package cannot detect a host claiming
`b_paragraphs` or `b_sentences` for one of its own models, which would silently
repoint the alias; nor a host calling `morphMap($map, false)`, which removes
these entries entirely. Laravel reports neither.

**At the HTTP boundary**, `AnnotationRequest` validates `reference_type` through
the same resolver the model uses — not a literal `Rule::in` list, which would
reject aliases, subclasses and case variants and leave a morph-map host with no
working route. `reference_id` is then checked with `Rule::exists()` against the
table the resolved class names.

**At the model boundary**, the same check applies to ordinary model writes and
to the model's own read paths:

| Path                                                           | Guard                                       |
| -------------------------------------------------------------- | ------------------------------------------- |
| `Annotation::create()`, `fill()`, `$a->reference_type = …`      | `setReferenceTypeAttribute()`               |
| `$annotation->reference` (lazy)                                | `Annotation::getActualClassNameForMorph()`  |
| `Annotation::with('reference')`, `->load()` (eager)            | `ReferenceMorphTo::createModelByType()`     |

All three raise `InvalidReferenceTypeException`.

The lazy and eager paths need separate guards because they resolve differently.
`HasRelationships::morphInstanceTo()` calls
`static::getActualClassNameForMorph()`, which late static binding routes to
`Annotation`. `MorphTo::createModelByType()` calls
`Model::getActualClassNameForMorph()` — statically, on the base class — so an
override on `Annotation` never runs there.

### What these guards do not cover

Eloquent does not run mutators when hydrating from the database, nor for writes
that skip the model's attribute pipeline. `Annotation::insert()`,
`Annotation::upsert()`, `Annotation::query()->update()`,
`setRawAttributes()` followed by `save()`, and a direct `INSERT` all store
whatever they are given. Treat that as the shape of the gap rather than a closed
list: any API that writes an attribute without passing through the mutator
belongs to it.

Reads have an equivalent gap. The relationship-existence family — `has()`,
`doesntHave()`, `whereHasMorph()` and their `or`/`Not` variants — reads
`reference_type` values straight from the table and instantiates them without
going through `Annotation` at all. A row holding an impermissible class is
therefore still constructed by those queries.

Both gaps require a row that this package will not write. They matter to one
population: an installation that ran a release without these guards and may have
had such a row stored through the then-unvalidated API. **If you are upgrading,
audit the column** — the user guide has the query. Remediation is deliberately
left to the operator rather than done by migration: an automatic sweep cannot
tell an attacker's row from a legitimate one whose morph map simply is not
registered in the migration process, and clearing the second is data loss.

## What this control does not do

`authorize()` returns `true` in all thirteen form requests. **Validation is not
authorization.** A request can be perfectly well-formed and still come from
someone with no right to make it. See
[Authorization Boundary](/security/authorization-boundary.md).

Nor does validation cover:

- **Content sanitization.** No free-text field is sanitized anywhere. That
  includes `content`, `summary`, `biography`, `title`, `subtitle`,
  `suggested_citation`, `caption`, `figure_label`, and `description` — every one
  is stored exactly as submitted. Escape on output; do not treat the list above
  as exhaustive, and do not assume any field is safe.
- **URL fields are weakly constrained.** `author_image_url`, `cover_image_url`,
  `chapter_image_url`, and `image_url` carry Laravel's `url` rule, which accepts
  roughly two hundred schemes — `data:`, `file:`, `blob:`, `view-source:` and
  `chrome-extension:` among them. A value that passes `url` is **not** safe to drop into an `src` or
  `href`. Constrain the scheme yourself.
- **Size limits on text bodies.** No `max:` rule bounds any `text` column —
  chapter, paragraph, sentence, and annotation `content`, plus `biography`,
  `summary`, `suggested_citation`, and `description`. Bound them in your own
  application, and remember that a large chapter also multiplies into paragraph
  and sentence rows. See
  [Chapter Text Parsing](/features/chapter-text-parsing.md).

# Citations

- Verified 2026-12-24 by execution on PostgreSQL 17 — read, update and delete with
  an ID that is not a UUID answer 404 for all eleven resources, and so do the tag
  and genre endpoints of a book. The same on MariaDB 11.8 (native UUID column
  with the `mariadb` driver) and 10.6 (text column), which answered 404 before
  the change too.

- Verified 2026-09-06 against git HEAD — `Annotation::REFERENCE_TYPES` maps
  `Paragraph::TABLE_NAME` to `Paragraph::class` and `Sentence::TABLE_NAME` to
  `Sentence::class`, and `BibliotecaServiceProvider::boot()` passes that same
  constant to `Relation::morphMap()`; `AnnotationRequest::rules()` resolves the
  submitted type through `Annotation::resolveReferenceType()` rather than a
  literal `Rule::in` list.
- Verified 2026-09-06 by execution — `Relation::requiresMorphMap()` is `false`
  after the provider boots, and a host alias registered for `Paragraph` after
  boot is the value stored by `Annotation::create()`.
- Verified 2026-09-05 by execution — `Annotation::create()`,
  `$annotation->reference`, `Annotation::with('reference')` and
  `->load('reference')` each raise `InvalidReferenceTypeException` for an
  unpermitted type, including for a row inserted through the query builder.
- Verified 2026-09-05 by execution — `has()`, `doesntHave()` and
  `whereHasMorph()` each construct a canary class planted through
  `DB::table()->insert()`, confirming the documented read gap.
- Verified 2026-09-05 by execution — `Annotation::insert()` stores an
  impermissible reference type, confirming the documented write gap.
- Verified 2026-09-05 by execution — with `Relation::morphMap(['paragraph' =>
  Paragraph::class])` registered, `$paragraph->annotations()->create()` stores
  `'paragraph'`, both read paths resolve it back to `Paragraph`, and
  `POST /annotations` with `'paragraph'` returns 201 and is returned by
  `$paragraph->annotations()`.
- Verified 2026-09-05 against Laravel 12/13 —
  `HasRelationships::morphInstanceTo()` calls
  `static::getActualClassNameForMorph()` while `MorphTo::createModelByType()`
  calls `Model::getActualClassNameForMorph()`.
- Verified 2026-09-04 against git HEAD — all 13 files in `src/Http/Requests/`
  implement `authorize(): bool` returning `true`.
- Verified 2026-09-05 against git HEAD — `addTags()` and `addGenres()` accept
  `BookTagRequest` / `BookGenreRequest`; `removeTag()` and `removeGenre()` call
  `Tag::findOrFail()` / `Genre::findOrFail()` before detaching.
- Verified 2026-09-05 by execution — against the pre-2.3.0 controller, five
  tests covering malformed, non-UUID, unknown and partially valid identifiers
  all fail; against 2.3.0 they pass.
- Verified 2026-11-07 against git HEAD — `BookRequest::rules()` uses
  `'exists:' . Author::TABLE_NAME . ',author_id'` after `bail` and `uuid`.
- Verified 2026-11-07 by execution — duplicate store and update requests for
  books, series and chapters answer 422 with the error on the key field; an
  update that keeps its own key answers 200; an array `author_id` or `book_id`
  answers 422; a scope value with quotes and backslashes answers 422; moving a
  chapter to a book that already uses its number answers 422 on `book_id`
  (feature tests in `tests/Feature/Http/Controllers/Api/`).
- Verified 2026-12-17 by execution — an update that keeps the author's or
  publisher's own name answers 200 on the package routes and on
  `Route::apiResource()` routes; the name of a different author or publisher
  answers 422; an array `first_name` answers 422; a `first_name` with quotes and
  backslashes is stored as plain text.
- Verified 2026-09-04 against git HEAD — `Book` declares `protected $fillable`;
  `BookTag` and `BookGenre` declare none.
- Verified 2026-12-17 by execution — on `Route::apiResource()` routes, an update
  that keeps the key of its own book, series or chapter answers 200, the key of a
  different one answers 422, and moving a chapter to a book that already uses its
  number answers 422 on `book_id`.
- Verified 2026-12-17 against git HEAD — `routes/api.php` declares
  `authors/{author_id}` and `publishers/{publisher_id}`, and both `update()`
  methods take the key as a plain string.
- Verified 2026-09-04 against git HEAD — no `max:` rule appears on any `content`,
  `biography`, `summary`, `suggested_citation`, or `description` field in
  `src/Http/Requests/`.
