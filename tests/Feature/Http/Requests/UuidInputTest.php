<?php

namespace Tests\Feature\Http\Requests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Models\Annotation;
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Models\Figure;
use ThreeLeaf\Biblioteca\Models\Paragraph;
use ThreeLeaf\Biblioteca\Models\Publisher;
use ThreeLeaf\Biblioteca\Models\Sentence;
use ThreeLeaf\Biblioteca\Models\Series;
use ThreeLeaf\Biblioteca\Models\Tag;

/**
 * Test that the validation of a request never puts a value that is not a UUID into a query.
 *
 * A database with a native UUID type fails on such a query, and SQLite, which runs the tests, does not. So the tests
 * look at the values of the queries, not only at the status.
 */
class UuidInputTest extends TestCase
{
    use RefreshDatabase;

    /** A value that is not a UUID. */
    private const string INVALID = 'not-a-uuid';

    /**
     * Every ID in the body of a create or an update.
     *
     * @return array<string, array{0: string, 1: class-string, 2: string}> The path, the model and the field.
     */
    public static function bodyIds(): array
    {
        return [
            'reference of an annotation' => ['annotations', Annotation::class, 'reference_id'],
            'author of a book' => ['books', Book::class, 'author_id'],
            'publisher of a book' => ['books', Book::class, 'publisher_id'],
            'book of a chapter' => ['chapters', Chapter::class, 'book_id'],
            'chapter of a figure' => ['figures', Figure::class, 'chapter_id'],
            'chapter of a paragraph' => ['paragraphs', Paragraph::class, 'chapter_id'],
            'paragraph of a sentence' => ['sentences', Sentence::class, 'paragraph_id'],
            'author of a series' => ['series', Series::class, 'author_id'],
            'book of a series' => ['series', Series::class, 'book_ids.0'],
        ];
    }

    /**
     * An invalid ID in the body is a 422, and no query contains it.
     *
     * @param string       $path  The path of the resource.
     * @param class-string $model The model of the resource.
     * @param string       $field The field with the ID.
     */
    #[Test]
    #[DataProvider('bodyIds')]
    public function invalidIdInBodyReachesNoQuery(string $path, string $model, string $field): void
    {
        $record = $model::factory()->create();

        foreach ([self::INVALID, [self::INVALID]] as $value) {
            $data = $record->only($record->getFillable());
            data_set($data, $field, $value);

            $this->assertRejectedWithoutQuery('POST', "api/$path", $data, $field);
            $this->assertRejectedWithoutQuery('PUT', "api/$path/{$record->getKey()}", $data, $field);
        }
    }

    /** A chapter update without a number has one more rule on the book, which compares the stored number. */
    #[Test]
    public function invalidBookReachesNoQueryWhenChapterKeepsItsNumber(): void
    {
        $chapter = Chapter::factory()->create();

        $this->assertRejectedWithoutQuery('PUT', "api/chapters/$chapter->chapter_id", ['book_id' => self::INVALID], 'book_id');
    }

    /** An invalid ID in the filter of the list of chapters is a 422, and no query contains it. A value in the body is no filter. */
    #[Test]
    public function invalidBookInFilterReachesNoQuery(): void
    {
        $compact = str_replace('-', '', Chapter::factory()->create()->book_id);

        foreach (['bookId=' . self::INVALID, 'bookId[]=' . self::INVALID, "bookId=$compact", 'bookId=0'] as $query) {
            $this->assertRejectedWithoutQuery('GET', "api/chapters?$query", [], 'bookId');
            $this->assertSame([], DB::getQueryLog(), $query);
        }
        $this->json('GET', 'api/chapters', ['bookId' => self::INVALID])->assertOk()->assertJsonCount(1, 'data');
    }

    /** An invalid ID in the list of tags or genres of a book is a 422, and no query contains it. */
    #[Test]
    public function invalidTagOrGenreReachesNoQuery(): void
    {
        $book = Book::factory()->create();

        $this->assertRejectedWithoutQuery('POST', "api/books/$book->book_id/tags", ['tag_ids' => [self::INVALID]], 'tag_ids.0');
        $this->assertRejectedWithoutQuery('POST', "api/books/$book->book_id/genres", ['genre_ids' => [self::INVALID]], 'genre_ids.0');
    }

    /**
     * Every request with a unique rule, which ignores the record that the route names.
     *
     * @return array<string, array{0: string, 1: class-string, 2: string}> The path, the model and the field with the rule.
     */
    public static function uniqueRules(): array
    {
        return [
            'author' => ['authors', Author::class, 'last_name'],
            'book' => ['books', Book::class, 'title'],
            'chapter' => ['chapters', Chapter::class, 'chapter_number'],
            'paragraph' => ['paragraphs', Paragraph::class, 'paragraph_number'],
            'publisher' => ['publishers', Publisher::class, 'name'],
            'sentence' => ['sentences', Sentence::class, 'sentence_number'],
            'series' => ['series', Series::class, 'title'],
            'tag' => ['tags', Tag::class, 'name'],
        ];
    }

    /**
     * An invalid ID in the route is not a record to ignore: the duplicate is a 422, and no query contains the ID.
     *
     * @param string       $path  The path of the resource.
     * @param class-string $model The model of the resource.
     * @param string       $field The field with the unique rule.
     */
    #[Test]
    #[DataProvider('uniqueRules')]
    public function invalidIdInRouteReachesNoUniqueRule(string $path, string $model, string $field): void
    {
        $record = $model::factory()->create();

        $this->assertRejectedWithoutQuery('PUT', "api/$path/" . self::INVALID, $record->only($record->getFillable()), $field);
    }

    /**
     * Send a request, and assert that it is a 422 and that no query contained the invalid value.
     *
     * @param string               $method The HTTP method.
     * @param string               $path   The path.
     * @param array<string, mixed> $data   The body.
     * @param string               $field  The field with the error.
     */
    private function assertRejectedWithoutQuery(string $method, string $path, array $data, string $field): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->json($method, $path, $data)
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors([$field]);

        $bindings = array_merge([], ...array_column(DB::getQueryLog(), 'bindings'));
        $this->assertNotContains(self::INVALID, $bindings, "$method $path");
    }
}
