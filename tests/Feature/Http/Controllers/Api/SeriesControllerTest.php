<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Controllers\Api\SeriesController;
use ThreeLeaf\Biblioteca\Http\Requests\SeriesRequest;
use ThreeLeaf\Biblioteca\Http\Resources\AuthorResource;
use ThreeLeaf\Biblioteca\Http\Resources\SeriesResource;
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;
use ThreeLeaf\Biblioteca\Models\Series;
use PHPUnit\Framework\Attributes\Test;

/** Test {@link SeriesController}. */
class SeriesControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    /**
     * {@link SeriesController::index()}.
     * @see {@link SeriesResource::collection()}
     */
    #[Test]
    public function indexSeries(): void
    {
        $seriesCollection = Series::factory()->count(3)->create();

        $expectedData = SeriesResource::collection($seriesCollection)->response()->getData(true);

        $response = $this->getJson(route('series.index'));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link SeriesController::index()} names the author of each series but does not list the author's books,
     * so each book is in the response only once.
     * @see {@link AuthorResource::toArray()}
     */
    #[Test]
    public function indexSeriesDoesNotListBooksOfAuthor(): void
    {
        $author = Author::factory()->create();
        $books = Series::factory()->count(3)->for($author)->create()->map(function (Series $series) use ($author) {
            $book = Book::factory()->for($author)->create();
            $series->attachBook($book->book_id);

            return $book;
        });
        DB::enableQueryLog();

        $response = $this->getJson(route('series.index'));

        $response->assertStatus(HttpCodes::HTTP_OK);
        $this->assertCount(3, DB::getQueryLog());
        foreach ($response->json('data') as $series) {
            $this->assertSame($author->author_id, $series['author']['author_id']);
            $this->assertArrayNotHasKey('books', $series['author']);
        }
        foreach ($books as $book) {
            $this->assertSame(1, substr_count($response->getContent(), $book->book_id));
        }
    }

    /**
     * {@link SeriesController::store()}.
     * @see {@link SeriesRequest::rules()}
     * @see {@link SeriesResource::toArray()}
     */
    #[Test]
    public function storeSeries(): void
    {
        $author = Author::factory()->create();
        $data = [
            'title' => $this->faker->sentence(),
            'subtitle' => $this->faker->sentence(5),
            'description' => $this->faker->paragraph(),
            'author_id' => $author->author_id,
        ];

        $response = $this->postJson(route('series.store'), $data);
        $response->assertStatus(HttpCodes::HTTP_CREATED);

        $series = Series::latest()->first();
        $expectedData = (new SeriesResource($series))->response()->getData(true);

        $response->assertJson($expectedData)
            ->assertJsonPath('data.author.author_id', $author->author_id)
            ->assertJsonCount(0, 'data.books');
        $this->assertDatabaseHas(Series::TABLE_NAME, $data);
        $response->assertJsonMissingPath('data.author.books');
    }

    /**
     * {@link SeriesController::store()} links the books named in `book_ids`, in order.
     *
     * Regression guard: when `store()` called `Series::create()` directly, the
     * validated `book_ids` were dropped and the new series had no books.
     *
     * @see {@link SeriesService::create()}
     */
    #[Test]
    public function storeSeriesWithBookIds(): void
    {
        $author = Author::factory()->create();
        $books = Book::factory()->count(2)->create();
        $bookIds = [$books[1]->book_id, $books[0]->book_id];
        $data = [
            'title' => $this->faker->sentence(),
            'author_id' => $author->author_id,
            'book_ids' => $bookIds,
        ];

        $response = $this->postJson(route('series.store'), $data);

        $response->assertStatus(HttpCodes::HTTP_CREATED)
            ->assertJsonPath('data.author.author_id', $author->author_id)
            ->assertJsonPath('data.books.0.book_id', $bookIds[0])
            ->assertJsonPath('data.books.1.book_id', $bookIds[1]);

        $series = Series::findOrFail($response->json('data.series_id'));
        $this->assertSame($bookIds, $series->books()->pluck(Book::TABLE_NAME . '.book_id')->all());
        $this->assertSame([1, 2], $series->books()->pluck('number')->map(fn($number) => (int)$number)->all());
    }

    /**
     * {@link SeriesController::store()} rejects a `book_ids` entry that names no book, and creates nothing.
     *
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeSeriesWithUnknownBookIdIsRejected(): void
    {
        $author = Author::factory()->create();
        $book = Book::factory()->create();

        $response = $this->postJson(route('series.store'), [
            'title' => $this->faker->sentence(),
            'author_id' => $author->author_id,
            'book_ids' => [$book->book_id, $this->faker->uuid()],
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors('book_ids.1');
        $this->assertDatabaseCount(Series::TABLE_NAME, 0);
    }

    /**
     * {@link SeriesController::store()} rejects a repeated `book_ids` entry, which would otherwise be linked once.
     *
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeSeriesWithRepeatedBookIdIsRejected(): void
    {
        $author = Author::factory()->create();
        $books = Book::factory()->count(2)->create();

        $response = $this->postJson(route('series.store'), [
            'title' => $this->faker->sentence(),
            'author_id' => $author->author_id,
            'book_ids' => [$books[0]->book_id, $books[1]->book_id, $books[0]->book_id],
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['book_ids.0', 'book_ids.2']);
        $this->assertDatabaseCount(Series::TABLE_NAME, 0);
    }

    /**
     * {@link SeriesController::store()} rejects the same book ID repeated in a different letter case.
     *
     * Some databases match UUIDs without regard to case, so both copies would name one book.
     *
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeSeriesWithCaseVariantBookIdIsRejected(): void
    {
        $author = Author::factory()->create();
        $book = Book::factory()->create();

        $response = $this->postJson(route('series.store'), [
            'title' => $this->faker->sentence(),
            'author_id' => $author->author_id,
            'book_ids' => [$book->book_id, strtoupper($book->book_id)],
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['book_ids.0', 'book_ids.1']);
        $this->assertDatabaseCount(Series::TABLE_NAME, 0);
    }

    /**
     * {@link SeriesController::store()} rejects more than {@link SeriesRequest::MAX_BOOK_IDS} book IDs.
     *
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeSeriesWithTooManyBookIdsIsRejected(): void
    {
        $author = Author::factory()->create();
        $bookIds = array_map(fn() => $this->faker->uuid(), range(0, SeriesRequest::MAX_BOOK_IDS));

        $response = $this->postJson(route('series.store'), [
            'title' => $this->faker->sentence(),
            'author_id' => $author->author_id,
            'book_ids' => $bookIds,
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors('book_ids');
        $this->assertDatabaseCount(Series::TABLE_NAME, 0);
    }

    /**
     * {@link SeriesController::show()}.
     * @see {@link SeriesResource::toArray()}
     */
    #[Test]
    public function showSeries(): void
    {
        $series = Series::factory()->create();

        $expectedData = (new SeriesResource($series))->response()->getData(true);

        $response = $this->getJson(route('series.show', $series->series_id));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
        $response->assertJsonPath('data.author.author_id', $series->author_id)
            ->assertJsonMissingPath('data.author.books');
    }

    /**
     * {@link SeriesController::update()}.
     * @see {@link SeriesRequest::rules()}
     * @see {@link SeriesResource::toArray()}
     */
    #[Test]
    public function updateSeries(): void
    {
        $series = Series::factory()->create(['title' => 'Original Title']);
        $updatedData = [
            'title' => 'Updated Series Title',
            'subtitle' => $this->faker->sentence(5),
            'description' => 'Updated description for the series.',
            'author_id' => $series->author_id,
        ];

        $response = $this->putJson(route('series.update', $series->series_id), $updatedData);
        $response->assertStatus(HttpCodes::HTTP_OK);

        $series->refresh();
        $expectedData = (new SeriesResource($series))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Series::TABLE_NAME, $updatedData);
        $response->assertJsonPath('data.author.author_id', $series->author_id)
            ->assertJsonMissingPath('data.author.books');
    }

    /**
     * {@link SeriesController::destroy()}.
     */
    #[Test]
    public function destroySeries(): void
    {
        $series = Series::factory()->create();

        $response = $this->deleteJson(route('series.destroy', $series->series_id));

        $response->assertStatus(HttpCodes::HTTP_NO_CONTENT);
        $this->assertDatabaseMissing(Series::TABLE_NAME, [
            'series_id' => $series->series_id,
        ]);
    }

    /**
     * {@link SeriesController::store()} rejects a series whose title and author match an existing series.
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeDuplicateSeriesIsRejected(): void
    {
        $existing = Series::factory()->create();

        $response = $this->postJson(route('series.store'), [
            'title' => $existing->title,
            'author_id' => $existing->author_id,
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['title' => 'This author already has a series with this title.']);
        $this->assertSame(1, Series::where('title', $existing->title)->count());
    }

    /**
     * {@link SeriesController::store()} accepts a series title that another author already uses.
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeSeriesWithSameTitleForOtherAuthor(): void
    {
        $existing = Series::factory()->create();
        $author = Author::factory()->create();

        $response = $this->postJson(route('series.store'), [
            'title' => $existing->title,
            'author_id' => $author->author_id,
        ]);

        $response->assertStatus(HttpCodes::HTTP_CREATED);
    }

    /**
     * {@link SeriesController::update()} rejects a change that makes a series duplicate another series.
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function updateSeriesToDuplicateIsRejected(): void
    {
        $existing = Series::factory()->create();
        $series = Series::factory()->create(['author_id' => $existing->author_id]);

        $response = $this->putJson(route('series.update', $series->series_id), [
            'title' => $existing->title,
            'author_id' => $existing->author_id,
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['title']);
        $this->assertDatabaseHas(Series::TABLE_NAME, ['series_id' => $series->series_id, 'title' => $series->title]);
    }

    /**
     * {@link SeriesController::update()} accepts a series that keeps its own title and author.
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function updateSeriesKeepingItsOwnKey(): void
    {
        $series = Series::factory()->create();

        $response = $this->putJson(route('series.update', $series->series_id), [
            'title' => $series->title,
            'author_id' => $series->author_id,
            'subtitle' => 'New Subtitle',
        ]);

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJsonPath('data.subtitle', 'New Subtitle');
    }

    /**
     * {@link SeriesController::update()} accepts the series' own key on a resource route, where the parameter
     * is named <code>series</code>, and still rejects the key of a different series.
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function updateSeriesOnResourceRoute(): void
    {
        Route::apiResource('resource/series', SeriesController::class);
        $existing = Series::factory()->create(['title' => 'First Title']);
        $series = Series::factory()->create(['title' => 'Second Title', 'author_id' => $existing->author_id]);

        $this->putJson("resource/series/$series->series_id", [
            'title' => 'Second Title',
            'subtitle' => 'New',
            'author_id' => $series->author_id,
        ])
            ->assertStatus(HttpCodes::HTTP_OK)
            ->assertJsonPath('data.subtitle', 'New');
        $this->putJson("resource/series/$series->series_id", [
            'title' => 'First Title',
            'author_id' => $series->author_id,
        ])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['title']);
    }

    /**
     * {@link SeriesController::store()} answers 422, not 500, when a key input is an array.
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeSeriesWithArrayAuthorIdIsRejected(): void
    {
        $existing = Series::factory()->create();

        $response = $this->postJson(route('series.store'), [
            'title' => $existing->title,
            'author_id' => [[$existing->author_id, $existing->series_id]],
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['author_id'])
            ->assertJsonMissingValidationErrors(['title']);
    }

    /**
     * {@link SeriesController::store()} answers 422, not 500, when a key input carries quotes and
     * backslashes that would otherwise add a column to the unique rule's scope.
     * The added column is qualified, because SQLite reads an unknown quoted column name as a string.
     * @see {@link SeriesRequest::rules()}
     */
    #[Test]
    public function storeSeriesWithCraftedAuthorIdIsRejected(): void
    {
        $existing = Series::factory()->create();

        $response = $this->postJson(route('series.store'), [
            'title' => $existing->title,
            'author_id' => '\\",nope.zzz,"1',
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['author_id']);
    }
}
