# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [3.1.0] - 2026-12-24

Versions 3.0.0 to 3.0.4 below were never published. An application that comes
from 2.3.0 on Packagist gets all of their changes with this version, among them
the breaking change of `reference_type` in 3.0.0. The tags 2.3.1 and 2.3.2 are
not on Packagist either; their code is that of 3.0.1 and 3.0.4. The
[upgrade notes](docs/user-guide/README.md#upgrading-from-2x-to-310) list
everything to check, in one place.

### Added

- **An index for annotation reads.** A new migration adds an index on
  `reference_id` and `reference_type` to `b_annotations`. Laravel generates its
  name, so the name follows the table prefix settings of the connection. Before, each read of `$paragraph->annotations` or
  `$sentence->annotations` read the whole table. Run the migrations after the
  upgrade; on a very large table the index takes time to build. No data changes.
  To drop only the two new indexes again, run `migrate:rollback --step=2` while
  these are the last migrations that ran. Without `--step`, Laravel rolls back
  the whole last batch, which on a fresh install includes the tables. A host that
  ran this migration from a development branch has the index with the fixed name
  `b_annotations_reference_index`: reads work, but a rollback does not find the
  index. Rename it to `b_annotations_reference_id_reference_type_index`, with
  your prefix, first.
  ([#23](https://github.com/ThreeLeaf-com/Biblioteca/issues/23),
  [#72](https://github.com/ThreeLeaf-com/Biblioteca/issues/72))
- **An index for the books of an author.** A new migration adds an index on
  `author_id` to `b_books` on PostgreSQL and SQLite. MySQL and MariaDB already
  have one for the foreign key, so the migration changes nothing there. It also
  adds nothing if you have your own index on that column. A rollback drops the
  index by its generated name, `b_books_author_id_index`, also when you created
  an index with that name yourself.
  ([#72](https://github.com/ThreeLeaf-com/Biblioteca/issues/72))

### Changed

- **Laravel 12 is no longer supported.** The package requires
  `illuminate/database` and `illuminate/support` `^13.0`, and `symfony/uid`
  `^7.4 || ^8.0` as Laravel 13 does. In an application with Laravel 12, Composer
  does not install this version: use `^2.3`, which supports Laravel 12 and 13. On
  PHP 8.6, use Laravel 13.32 or later; older releases can fail on a deprecation in
  Laravel itself.
  ([#76](https://github.com/ThreeLeaf-com/Biblioteca/issues/76))
- **API change: the `author` object in book and series responses has no `books`
  key.** Up to 3.0.4, `books` was there but always `[]`. The endpoints of
  authors (`GET`, `POST` and `PUT` `authors`) still return `books`, now with the
  IDs of the author's books; see "Fixed". A client that reads
  `book.author.books` must read the author instead. Host code that builds an
  `AuthorResource` itself gets `books` only if it loads the relation first, for
  example with `$author->load('books')`.
  ([#72](https://github.com/ThreeLeaf-com/Biblioteca/issues/72))
- **The create of an author, publisher, series, book, chapter, paragraph or
  sentence does at least one more read,** of the primary key. It makes the old name of a
  renamed record usable again; see "Fixed".
  ([#72](https://github.com/ThreeLeaf-com/Biblioteca/issues/72))
- **PHP releases without the security fixes of 2026-12-17 are refused, and PHP
  8.2 is no longer supported.** The package now requires PHP
  `~8.3.38 || ~8.4.29 || ~8.5.14 || ^8.6.1` instead of `>=8.2`. On an older PHP
  release, Composer does not install this version and can select an older one:
  update PHP first. PHP 8.2 gets no security fixes after 2026-12-31.
  ([#63](https://github.com/ThreeLeaf-com/Biblioteca/issues/63))
- **API change: `GET /api/chapters?bookId=...` with an invalid `bookId` is a 422.**
  A value that is not a UUID gave an empty list on SQLite, MySQL and MariaDB and
  a 500 on PostgreSQL, `bookId[]=...` was a 500 on every database, and `bookId=0`
  listed the chapters of all books. A UUID
  without hyphens is a 422 too; PostgreSQL accepted it, and so did MariaDB 10.7 or
  later with the `mariadb` driver. A UUID that no book has still gives an empty
  list, and an empty `bookId` still lists the chapters of all books.
  ([#79](https://github.com/ThreeLeaf-com/Biblioteca/issues/79))
- **API change: chapter, paragraph and sentence numbers are always integers.**
  A create or an update that sent `"7"` or `"+7"` as `chapter_number`,
  `paragraph_number` or `sentence_number` could return the value as it was sent,
  and a later read returned the integer. The models now cast the three attributes,
  also in host code: `$chapter->chapter_number` is an integer as soon as it is
  set. The ID of a new record is derived from the integer too, so `"+7"` and `7`
  give the same ID.
  ([#79](https://github.com/ThreeLeaf-com/Biblioteca/issues/79))

- **Behaviour change: your own update routes need a known parameter name.** The
  unique rules of books, series, chapters (new in 3.0.4), paragraphs, sentences and
  tags ignore the record that the route parameter `<entity>_id` or `<entity>`
  names. On a route of yours with another name, such as `{id}`, an update that keeps
  its own unique values is a 422 as a duplicate of itself. Rename the parameter.
  ([#76](https://github.com/ThreeLeaf-com/Biblioteca/issues/76))

### Removed

- **`number_in_series` in the body of a book.** The API checked that it was an
  integer and then dropped it. It is now ignored like every unknown field, so a
  value that is not an integer is no longer a 422. The `book_ids` of a series set
  the order of its books.
  ([#79](https://github.com/ThreeLeaf-com/Biblioteca/issues/79))

### Fixed

- **Behaviour change: `Author::books()` now returns the author's books.** The
  relation used `book_id` as its foreign key instead of `author_id`, so
  `$author->books` was always empty and `$author->books()->create([...])`
  failed because it did not set `author_id`. The `books` array of an author in an
  author response had the same defect: it was always `[]` and now lists the IDs
  of the author's books. `$author->books()->update([...])` and `->delete()` in
  host code matched no rows before, and now change or delete the author's books.
  Host code that worked around the empty relation with its
  own query can use the relation.
  ([#24](https://github.com/ThreeLeaf-com/Biblioteca/issues/24))
- **`migrate:rollback` works on MySQL and MariaDB.** `down()` in the migration
  that creates the tables dropped some tables before the tables that reference
  them, for example `b_sentences` before `b_notes`. With foreign key checks on,
  the database rejected the drop and left twelve of the eighteen tables. The
  tables are now dropped in the exact reverse of the create order. `up()` is
  unchanged, so an installed schema is not affected. If an earlier rollback
  stopped part-way, run `migrate:rollback` again after the upgrade.
  ([#11](https://github.com/ThreeLeaf-com/Biblioteca/issues/11))
- **An update that keeps an author's or publisher's own name is accepted.**
  `AuthorRequest` and `PublisherRequest` read the route parameters `author` and
  `publisher`, but the package routes name them `author_id` and `publisher_id`.
  The unique rule therefore ignored no record, and the `PUT` answered 422 as a
  duplicate of itself. On a `Route::apiResource()` route, where the parameter is
  a plain string, the same code answered 500. Both requests now accept either
  parameter name, as a string or as a bound model. The name of a different
  author or publisher is still a 422.
  ([#9](https://github.com/ThreeLeaf-com/Biblioteca/issues/9))
- **Book, series and chapter updates work on `Route::apiResource()` routes.**
  `BookRequest`, `SeriesRequest` and `ChapterRequest` read only the parameter
  names of the package routes, such as `book_id`. On a resource route, where the
  name is `book`, an update that kept its own key answered 422 as a duplicate of
  itself. Moving a chapter to a book that already uses its number answered 500
  there, and is now a 422 on `book_id`. The package routes are not affected.
  ([#9](https://github.com/ThreeLeaf-com/Biblioteca/issues/9))
- **An author `first_name` is never parsed as part of the unique rule.** An
  array value is now a 422, not a 500. A string with quotes and backslashes is
  compared as plain text, so on Laravel versions that write the scope value into
  a rule string it can no longer add a column to the rule's query.
  ([#9](https://github.com/ThreeLeaf-com/Biblioteca/issues/9))

- **The old name of a renamed record can be used again.** An author, publisher,
  series, book, chapter, paragraph or sentence gets an ID that is derived from
  its identifying fields, and keeps that ID after a rename, a new number or a
  move. A new record with the old fields then got the same ID, and the create
  failed with a database error (500). It now gets another ID. No stored ID and no
  stored data changes, and a duplicate of a stored record is still rejected. Host
  code that computes an ID from the fields must look up the record by its fields
  instead if records can be renamed.
  ([#72](https://github.com/ThreeLeaf-com/Biblioteca/issues/72))
- **A duplicate tag, paragraph or sentence is now a 422, not a 500.** This
  applies to a tag `name`, to a `paragraph_number` in the same chapter and to a
  `sentence_number` in the same paragraph, on create and on update. An update
  that keeps the record's own value is accepted, also on `Route::apiResource()`
  routes. A `chapter_id` or `paragraph_id` that is not a UUID is rejected before
  the database reads it.
  ([#72](https://github.com/ThreeLeaf-com/Biblioteca/issues/72))
- **A figure with a `chapter_id` that is not a UUID is a 422, not a 500, on
  PostgreSQL.** The value is now checked before the database reads it, as in all
  other requests. SQLite, MySQL and MariaDB already answered 422.
  ([#80](https://github.com/ThreeLeaf-com/Biblioteca/issues/80))
- **An ID in the URL that is not a UUID is a 404, not a 500, on PostgreSQL.**
  This applies to every endpoint that names a record in its URL, also on routes
  that you register for the package controllers yourself. The ID no longer
  reaches the database. SQLite, MySQL and MariaDB already answered 404 when no
  record had the ID. The body is still checked first: an update with an invalid
  body stays a 422. **Behaviour change:** the ID must have the standard form with
  hyphens. A UUID without hyphens is now a 404; PostgreSQL accepted it, and so did
  MariaDB 10.7 or later with the `mariadb` driver. A record whose key is not a
  UUID is a 404 too. A host application can have stored one in a database that
  keeps keys as text: the lists still show it, but these endpoints no longer
  read, change or delete it.
  ([#81](https://github.com/ThreeLeaf-com/Biblioteca/issues/81))
- **OpenAPI: corrected responses and schemas.** Every create and update lists
  a 422 and none lists a 400. `BookResource` has a UUID string as `book_id`, an
  array as `series`, and no `number_in_series`. `SeriesResource` has `title` and
  `subtitle` instead of `name`. `ChapterResource` has no `figures`. The responses
  themselves did not change.
  ([#72](https://github.com/ThreeLeaf-com/Biblioteca/issues/72))
- **OpenAPI: the document describes the real responses.** The API itself did not
  change. If you generate a client from the document, generate it again: the
  types of the responses change.
  - A resource or a list of resources is in `data`, as the API returns it.
  - Each resource schema lists the keys that are always present as `required`,
    and marks the values that can be null. The description of every other key
    says when it is present. The package endpoints never load `books` of a tag,
    genre or publisher, `chapters` of a book, `paragraphs` of a chapter,
    `sentences` of a paragraph, or `reference` of an annotation.
  - The two endpoints for the tags of a book describe their `message`.
  ([#75](https://github.com/ThreeLeaf-com/Biblioteca/issues/75))

## [3.0.4] - 2026-11-07

### Fixed

- **A duplicate book, series or chapter is now a 422, not a 500.**
  `BookRequest`, `SeriesRequest` and `ChapterRequest` now validate the
  composite unique keys of their tables: book `title` + `author_id` +
  `publisher_id`, series `title` + `author_id`, and chapter `book_id` +
  `chapter_number`. The error is on `title` (books, series) or
  `chapter_number` (chapters). An update that keeps the record's own key is
  accepted; the rule ignores the record named by the `book_id`, `series_id`
  or `chapter_id` route parameter. A chapter update that moves the chapter to
  another book without `chapter_number` keeps its stored number; a clash in the
  target book is a 422 on `book_id`. Each error has a message that names the
  whole key. Before, the duplicate reached the database and the
  `QueryException` answered 500.
  ([#47](https://github.com/ThreeLeaf-com/Biblioteca/issues/47))
- **A non-UUID `author_id`, `publisher_id` or `book_id` is a 422, not a 500.**
  These inputs are now checked as UUIDs before the `exists` query, so an array
  value no longer fails with "Array to string conversion". The unique rules use
  these inputs as scope values only when they are UUIDs, so a crafted value
  cannot add a column to the rule's query. The OpenAPI `BookRequest` schema
  now types `author_id` and `publisher_id` as UUID strings, `SeriesRequest`
  and `ChapterRequest` mark their IDs as UUIDs, and the chapter store and
  update operations list 422.

## [3.0.3] - 2026-11-07

### Fixed

- **`POST /api/series` now links the books named in `book_ids`.**
  `SeriesController::store()` called `Series::create()` directly instead of
  `SeriesService::create()`, so `SeriesRequest` validated `book_ids` and the
  controller then dropped them. A series created through the API had no books.
  `store()` now uses the service, as `update()` already did. The books are
  linked in the order given, and the `201` response includes the `author` and
  `books` relations. A consumer that overrode `store()` to work around the
  defect can remove the override.
  ([#46](https://github.com/ThreeLeaf-com/Biblioteca/issues/46))

### Changed

- **Behaviour change: `book_ids` on `POST /api/series` and
  `PUT /api/series/{series_id}` is stricter.** A repeated ID (compared without
  regard to case) and an array longer than 1,000 entries
  (`SeriesRequest::MAX_BOOK_IDS`) are now a 422. Before, a repeated ID was
  silently linked once, and there was no size limit. The books are linked with
  batched inserts instead of three queries per book. The OpenAPI document lists
  422, not 400, for validation errors on these two routes.
  ([#46](https://github.com/ThreeLeaf-com/Biblioteca/issues/46))
- **Development:** `zircote/swagger-php` is now a direct development
  requirement (`^6.18 || ^7.0`). `util/generate-open-api.php` and
  `OpenApiDocumentTest` import `OpenApi\Utils\SourceFinder`. swagger-php 7
  removed `OpenApi\SourceFinder`; the `Utils` class exists in 6.18 and in 7.
  ([#46](https://github.com/ThreeLeaf-com/Biblioteca/issues/46))

## [3.0.2] - 2026-10-24

### Fixed

- **`symfony/uid` and `ramsey/uuid` are now declared runtime dependencies.**
  `UuidUtil` imports `Symfony\Component\Uid\Uuid`, and the models that use
  `HasUuids` generate their keys through `Str`, which needs `ramsey/uuid`.
  `composer.json` required neither, and `illuminate/support` only suggests
  them. A consumer that installed this package with `illuminate/database` and
  `illuminate/support` but without `laravel/framework` got a
  `Class "Symfony\Component\Uid\Uuid" not found` error on the first
  `UuidUtil` call, and a `Class "Ramsey\Uuid\Uuid" not found` error on the
  first insert into a model such as `Tag`. The test suite did not catch it,
  because `orchestra/testbench` installs `laravel/framework`, which requires
  both packages.

  The package now requires `symfony/uid` `^7.2 || ^8.0` and `ramsey/uuid`
  `^4.7`. Each range covers what Laravel 12 and Laravel 13 require
  (`symfony/uid` `^7.2` and `^7.4 || ^8.0`; `ramsey/uuid` `^4.7` for both), so
  a Laravel application already has a matching version and nothing changes for
  it. A consumer without `laravel/framework` gets both packages installed. A
  consumer that worked around the defect by requiring them directly can keep
  or remove those requirements.
  ([#41](https://github.com/ThreeLeaf-com/Biblioteca/issues/41))

## [3.0.1] - 2026-09-07

### Fixed

- **The OpenAPI document is generated again.** swagger-php 6.7.1 reads docblock
  `@OA\*` annotations only when `doctrine/annotations` is installed, and it is
  not a dependency of this package. Every annotation in the package — 653 lines
  across 54 files — was inert, and `composer install` wrote
  `{"openapi":"3.0.0"}` with no paths and no schemas. A consumer generating a
  client from the specification got an empty document.

  The annotations are now PHP attributes (`#[OA\...]`), which swagger-php reads
  with no extra dependency. `doctrine/annotations` was not adopted: Composer
  reports it as abandoned. Attributes are not a permanent home either —
  swagger-php's roadmap deprecates the whole classic pipeline, annotations and
  attributes alike, in v7 — but they are the form that works today. The
  migration is behaviour-preserving; the generated document is identical to the
  one the annotations produced, at 28 paths and 42 schemas.

  This is a source-level change only. No model, route, request, or response
  behaviour changes, and nothing a consumer calls has a different shape. Host
  code that scans this package's source for `@OA\*` docblocks — there is no
  documented reason to — will no longer find any.
  ([#20](https://github.com/ThreeLeaf-com/Biblioteca/issues/20))

- **An incomplete OpenAPI document fails the build.** `util/generate-open-api.php`
  caught its own exceptions, printed them, and exited `0`, so the build reported
  success on a document with nothing in it. It now exits `1` on a `Throwable`
  and on a document with zero paths, zero schemas, or no `Info` block, checked
  before the document is written and before anything reports success. The
  generator is wired to `post-update-cmd` as well as `post-install-cmd`, so
  `composer update` — which is how CI installs — runs the gate too, and
  `tests/Unit/OpenApi/OpenApiDocumentTest.php` asserts the same properties from
  the test suite.
  ([#20](https://github.com/ThreeLeaf-com/Biblioteca/issues/20))

- **Two errors in the published document are corrected.** Both predate this
  release and became visible only now that the document is generated at all.
  `AnnotationController::update()` published `PUT /api/annotations/{id}` while
  every other annotation operation published `/api/annotations/{annotation_id}`,
  so one resource appeared in the document as two unrelated paths and the update
  operation was missing from the one a reader would look at. (An OpenAPI path
  parameter is a placeholder, so a generated client still called the right URL —
  the harm was to the document, not to the request.) `LibraryController::index()`
  tagged itself `Biblioteca` while the class declares `Biblioteca/Library`, so
  swagger-php dropped the declared tag and its description and synthesised a
  placeholder whose description is just its own name. The first correction merges the two path entries, leaving 27 paths and 42
  schemas.
  ([#20](https://github.com/ThreeLeaf-com/Biblioteca/issues/20))

## [3.0.0] - 2026-09-06

### Changed

- **BREAKING: `Annotation.reference_type` stores a morph alias, not a class
  name.** The package now registers a morph map for the two models an
  annotation can reference, so the column holds `b_paragraphs` or
  `b_sentences` where it previously held
  `ThreeLeaf\Biblioteca\Models\Paragraph` or
  `ThreeLeaf\Biblioteca\Models\Sentence`. The persisted discriminator no longer
  names a PHP class, and the API no longer publishes the package's internal
  namespace.

  **This breaks silently.** Host code that compares `reference_type` to a class
  name, or queries on one, still runs and simply stops matching. Audit for
  `where('reference_type', ...)`, `$annotation->reference_type === Foo::class`,
  and any client asserting on the API response before upgrading. Convert such
  code to `Annotation::REFERENCE_TYPES`, which is now an `alias => class` map,
  or to `$model->getMorphClass()`.

  Writes are compatible: a submitted class name — in any letter case, with or
  without a leading backslash — is still accepted and is normalized to the
  alias, so an existing API client keeps working without a change.

  `Annotation::REFERENCE_TYPES` changed shape with it, from a list of classes to
  an `alias => class` map. `in_array($class, …, true)` and `foreach (… as
  $class)` still work; an indexed read such as `REFERENCE_TYPES[0]` does not.

  **The morph map is application-global.** It changes `getMorphClass()` for
  `Paragraph` and `Sentence` everywhere in the host application, not only inside
  `b_annotations` — and only `b_annotations` gets a data migration. If any table
  of your own stores these class names in a morph type column, its relations
  will silently stop matching until you rewrite them. The upgrade notes give the
  audit and the `UPDATE`.

  A data migration rewrites existing rows. Rows holding a value the package
  never wrote are left untouched: they cannot be distinguished from a host
  application's own discriminator, and the model already refuses to resolve an
  impermissible one. Auditing them is the operator's decision. Rolling the
  migration back is for downgrading to 2.x — doing it while still running 3.0.0
  leaves the code querying aliases against class names.

  The map is registered with `Relation::morphMap()`, not
  `Relation::enforceMorphMap()`, so no `requireMorphMap()` flag is imposed on
  the host application. A host that registers its own alias for either model
  from a service provider's `boot()` takes precedence, because package providers
  boot first. The package claims the `b_paragraphs` and `b_sentences` aliases; a
  host that has already given either name to one of its own models will find
  those annotations start raising `InvalidReferenceTypeException` on read, and
  Laravel reports no conflict — check before upgrading.

  This is the second half of the work begun in
  [#13](https://github.com/ThreeLeaf-com/Biblioteca/issues/13). The security
  fix itself shipped in 2.2.0 with no shape change, so `^2.0` consumers receive
  it on a routine update; only this cosmetic and structural change requires the
  major bump.
  ([#14](https://github.com/ThreeLeaf-com/Biblioteca/issues/14))

## [2.3.0] - 2026-09-05

### Fixed

- **The book tag and genre endpoints validate their input.** `addTags()` and
  `addGenres()` took a bare `Illuminate\Http\Request` and passed `tag_ids` /
  `genre_ids` straight to `syncWithoutDetaching()` with no `array`, `uuid` or
  `exists:` rule, and `removeTag()` / `removeGenre()` took no request object at
  all. On the add routes, malformed or unknown identifiers reached the database
  and surfaced as foreign-key errors (HTTP 500) rather than a 422; on the remove
  routes an unknown identifier was a silent no-op returning 200. They now use
  `BookTagRequest` and `BookGenreRequest`, and the remove routes resolve their
  path identifier with `findOrFail()`, so an unknown one is a 404.

  Three shapes that previously returned `200` now return `422`: an absent
  `tag_ids` / `genre_ids`, an empty array, and `null`. Each attached nothing
  before, so the outcome is unchanged — only the status. A batch containing one
  unknown identifier now attaches none of it rather than the valid half.
  Advisory:
  [GHSA-8ph5-c5p6-vhf9](https://github.com/ThreeLeaf-com/Biblioteca/security/advisories/GHSA-8ph5-c5p6-vhf9).

- **Chapter and paragraph re-parse is now atomic.**
  `ChapterService::parseChapterContents()` and
  `ParagraphService::parseParagraphContents()` delete every child row before
  writing replacements, because the child tables are unique on their position
  columns. That sequence was not wrapped in a transaction, so a failure
  part-way through left the paragraphs, and their sentences, deleted and not
  restored. Both now run in `DB::transaction()`.

  Chapter parsing calls paragraph parsing, and Laravel nests the inner
  transaction as a savepoint, so sentences written during a chapter rebuild
  cannot commit independently of it. One caller-visible consequence: a deadlock
  raised inside the nested transaction now surfaces as
  `Illuminate\Database\DeadlockException`, which is not a `QueryException`, so
  host code catching `QueryException` around chapter parsing no longer catches
  that case. Advisory:
  [GHSA-f6xp-r5g7-8wq7](https://github.com/ThreeLeaf-com/Biblioteca/security/advisories/GHSA-f6xp-r5g7-8wq7).

## [2.2.0] - 2026-09-05

### Security

- `Annotation.reference_type` is constrained to models the package permits —
  `Paragraph` and `Sentence`. The column names the class Eloquent resolves when
  the polymorphic reference is read, and it was previously validated only as a
  string, so a caller could store an arbitrary class name. It is now checked at
  the API boundary and on every ordinary model write, and again when the
  reference is resolved. An impermissible value raises
  `ThreeLeaf\Biblioteca\Exceptions\InvalidReferenceTypeException`.

### Changed

- **Breaking for some callers, deliberately.** Two request shapes that used to
  return `201` now return `422`:
  - a `reference_type` that does not denote `Paragraph` or `Sentence`;
  - a `reference_id` that is not an existing row in the table that type names.
    `reference_id` was previously validated as a UUID only, so dangling
    references were accepted.

  Both were part of the vulnerability rather than a supported contract. This
  ships as a minor release so that installations tracking `^2.0` receive the fix
  from a routine `composer update`.

- A `reference_type` submitted in a different letter case is now stored in its
  canonical class form, so the parent's `annotations()` relation still matches
  it. A morph alias registered by the host application is stored exactly as
  given.

### Notes for upgraders

If your annotation endpoints were reachable on an earlier release, audit the
column before upgrading — see *Upgrading from 2.1.0 or earlier* in
[the user guide](docs/user-guide/README.md). Nothing is cleaned up
automatically, because an automatic sweep cannot distinguish a hostile row from
a legitimate one whose morph map is not registered in the process running
migrations.

Two paths remain outside the guards and are documented in
[Input Validation](docs/knowledge/security/input-validation.md): writes that
skip Eloquent's attribute pipeline, and the relationship-existence query family,
which reads the column directly. Both require a row this package will not write,
and neither is reachable through its API.
