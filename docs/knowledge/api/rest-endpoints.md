---
type: API Endpoint Group
title: REST Endpoints
description: The example API route file, the resource endpoints it declares, and the request and response contracts behind them.
resource: routes/api.php
tags: [api, rest, routes, openapi]
timestamp: 2026-12-24T00:00:00Z
---

# REST Endpoints

[`routes/api.php`](../../../routes/api.php) declares the package's HTTP surface.
Its own header comment states that the file **is an example only** — the host
application decides whether to load it and what middleware to wrap it in. See
[Authorization Boundary](/security/authorization-boundary.md).

## Resource groups

Eleven entities expose the same five-route shape, where `{entity}` is one of
`authors`, `books`, `publishers`, `series`, `tags`, `genres`, `chapters`,
`paragraphs`, `sentences`, `figures`, or `annotations`:

| Method   | Path            | Route name         |
| -------- | --------------- | ------------------ |
| `GET`    | `{entity}`      | `{entity}.index`   |
| `GET`    | `{entity}/{id}` | `{entity}.show`    |
| `POST`   | `{entity}`      | `{entity}.store`   |
| `PUT`    | `{entity}/{id}` | `{entity}.update`  |
| `DELETE` | `{entity}/{id}` | `{entity}.destroy` |

Path parameters are named after the entity key, not `id` — `authors/{author_id}`,
`chapters/{chapter_id}`. The `genres` routes are the one inconsistency: their
show, update, and destroy paths bind `{tag_id}` rather than `{genre_id}`. The
binding still works because the parameter is read positionally, but the name is
misleading.

`series` has no plural form, so its index and its show route share the `series`
segment: `GET series` and `GET series/{series_id}`.

`series.store` and `series.update` accept an optional `book_ids` array of at
most 1,000 distinct book IDs (`SeriesRequest::MAX_BOOK_IDS`). A repeated ID
(compared without regard to case), an unknown ID, or a longer array is a 422.
Both routes pass the validated data to
[`SeriesService`](../../../src/Services/SeriesService.php), which writes the
series and links the books in one transaction. The books get the numbers 1, 2,
3 … in the order of the array. The response includes the `author` and `books`
relations. On `series.update`, a non-empty `book_ids` replaces the current
books; an empty or absent `book_ids` leaves them unchanged.

A `store` or `update` that would duplicate a unique key is a 422, not a database
error: an author with the same `first_name` and `last_name` (error on
`last_name`), a publisher with the same `name`, a book with the same `title`,
`author_id` and `publisher_id`, a series with the same `title` and `author_id`
(error on `title`), a chapter with the same `book_id` and `chapter_number`
(error on `chapter_number`), a paragraph with the same `chapter_id` and
`paragraph_number` (error on `paragraph_number`), a sentence with the same
`paragraph_id` and `sentence_number` (error on `sentence_number`), or a tag with
the same `name`. An
`update` that keeps the record's own key is accepted. A `chapters.update` that
moves a chapter to another book without `chapter_number` keeps the stored
number, and a clash in the target book is a 422 on `book_id`. See
[Input Validation](/security/input-validation.md).

## Non-resource routes

| Method   | Path                                | Route name          | Purpose                                    |
| -------- | ----------------------------------- | ------------------- | ------------------------------------------ |
| `GET`    | `library`                           | `library.index`     | Returns `series_ids` and `book_ids` arrays |
| `POST`   | `books/{book_id}/tags`              | `books.addTags`     | Attaches tags to a book                    |
| `DELETE` | `books/{book_id}/tags/{tag_id}`     | `books.removeTag`   | Detaches one tag                           |
| `POST`   | `books/{book_id}/genres`            | `books.addGenres`   | Attaches genres to a book                  |
| `DELETE` | `books/{book_id}/genres/{genre_id}` | `books.removeGenre` | Detaches one genre                         |

`library.index` is the only aggregate endpoint. It is served by
[`LibraryController`](../../../src/Http/Controllers/Api/LibraryController.php),
which plucks the two id columns and returns them as a JSON object — a cheap
manifest for a client that wants to discover what the library holds before
fetching detail.

## Request and response contracts

The five-route resource shape validates through a `FormRequest` in
[`src/Http/Requests/`](../../../src/Http/Requests) and returns a `JsonResource`
or `ResourceCollection` from
[`src/Http/Resources/`](../../../src/Http/Resources) — see
[Input Validation](/security/input-validation.md).

**An ID in the URL that names no record is a 404,** also when it is not a UUID.
See [Input Validation](/security/input-validation.md).

**Only author responses list an author's books.** `authors.index`,
`authors.show`, `authors.store` and `authors.update` return the IDs in `books`.
The `author` object in a book or series response has no `books` key.
`AuthorResource` returns the key only when the relation is loaded, and only
`AuthorController` loads it. The index routes have no pagination, so a list of
all the author's books in each book would make the response grow with the square
of the number of books.

A resource is in `data`: `{"data": {...}}` for one record and `{"data": [...]}`
for a list. A related record is in the response only when the endpoint loads it:

| Endpoints                                 | Relations in the response                          |
| ----------------------------------------- | -------------------------------------------------- |
| `authors`: index, show, store, update     | `books` (IDs)                                      |
| `books`: index, show                      | `author`, `publisher`, `series`, `tags`, `genres`  |
| `books`: store, update                    | none                                               |
| `series`: index, show, store, update      | `author`, `books`                                  |
| All other entities                        | none                                               |

A related record does not contain its own relations.

`chapter_number`, `paragraph_number` and `sentence_number` accept an integer in
any form that Laravel's `integer` rule accepts, for example `"7"`. The models
cast them, so every response has an integer.

The `book_ids` of a series set the order of its books. The body of a book has no
field for it.

`GET chapters?bookId={book_id}` lists the chapters of one book. A `bookId` that is
not a UUID is a 422. An empty `bookId` is no filter, and a UUID that no book has
gives an empty list.

**The five non-resource routes return no resource.** `library.index`,
`books.addTags`, `books.removeTag`, `books.addGenres`, and `books.removeGenre`
return a plain `response()->json([...])`. Two of them — `books.addTags` and
`books.addGenres` — do validate through a `FormRequest` as of 2.3.0.

Since 2.3.0 the two book-pivot routes that take a body do use a form request:
`books.addTags` takes `BookTagRequest` and `books.addGenres` takes
`BookGenreRequest`, each requiring an array whose every element is a UUID
present in the referenced table. A batch containing one unknown identifier
attaches none of it.

`books.removeTag` and `books.removeGenre` carry no body, so they take no request
object, but they look up their path identifier — an unknown
one is a 404 rather than the silent 200 it used to be.

Before 2.3.0 none of the four validated anything, and an unknown identifier
surfaced as a database foreign-key error rather than a 422. See
[Input Validation](/security/input-validation.md) and
[Authorization Boundary](/security/authorization-boundary.md).

Controllers return `Illuminate\Http\JsonResponse` and use
`Symfony\Component\HttpFoundation\Response` constants for status codes rather
than integer literals.

## Machine-readable specification

Controllers, form requests, resources, models, and enums all carry `#[OA\...]`
attributes. The generated OpenAPI document is the authoritative contract — see
[OpenAPI Generation](/features/openapi-generation.md). Tags are namespaced
`Biblioteca/<Entity>` so the package's operations stay grouped when merged into
a host application's specification.

# Citations

- Verified 2026-12-24 by execution — `indexBookDoesNotListBooksOfAuthor` and
  `indexSeriesDoesNotListBooksOfAuthor` find each book ID once in the response.

- Verified 2026-09-05 against git HEAD — `BookController::addTags()` and
  `addGenres()` accept `BookTagRequest` / `BookGenreRequest`; `removeTag()` and
  `removeGenre()` call `Tag::findOrFail()` / `Genre::findOrFail()`.

- Verified 2026-09-04 against git HEAD — every route, route name, and path
  parameter enumerated from `routes/api.php`.
- Verified 2026-09-04 against git HEAD — the `genres` show, update, and destroy
  routes bind `{tag_id}` in `routes/api.php`.
- Verified 2026-09-04 against git HEAD — `LibraryController::index()` returns
  `series_ids` and `book_ids` via `Series::pluck()` and `Book::pluck()`.
- Verified 2026-09-04 against git HEAD — the four book-pivot methods in
  `BookController` take no `FormRequest`; `LibraryController::index()` returns
  `response()->json()`.
- Verified 2026-09-04 against git HEAD — `AuthorController` imports
  `Symfony\Component\HttpFoundation\Response as HttpCodes` and carries an
  `#[OA\Tag(name: 'Biblioteca/Authors')]` attribute.
