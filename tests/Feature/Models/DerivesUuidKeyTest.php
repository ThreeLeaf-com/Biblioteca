<?php

namespace Tests\Feature\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Models\Paragraph;
use ThreeLeaf\Biblioteca\Models\Publisher;
use ThreeLeaf\Biblioteca\Models\Sentence;
use ThreeLeaf\Biblioteca\Models\Series;
use ThreeLeaf\Biblioteca\Services\ChapterService;
use ThreeLeaf\Biblioteca\Traits\DerivesUuidKey;

/** Test {@link DerivesUuidKey}. */
class DerivesUuidKeyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The models that derive their key, each with a change of an identifying field.
     *
     * @return array<string, array{0: class-string<Model>, 1: string, 2: array<string, mixed>}> The model class, the
     *                                                                                         route group and the change.
     */
    public static function renames(): array
    {
        return [
            'author' => [Author::class, 'authors', ['last_name' => 'Renamed']],
            'publisher' => [Publisher::class, 'publishers', ['name' => 'Renamed']],
            'series' => [Series::class, 'series', ['title' => 'Renamed']],
            'book' => [Book::class, 'books', ['title' => 'Renamed']],
            'chapter' => [Chapter::class, 'chapters', ['chapter_number' => 5000]],
            'paragraph' => [Paragraph::class, 'paragraphs', ['paragraph_number' => 5000]],
            'sentence' => [Sentence::class, 'sentences', ['sentence_number' => 5000]],
        ];
    }

    /**
     * The old name of a renamed record can be created again, and the renamed record keeps its key and data.
     *
     * @param class-string<Model>  $model  The model class.
     * @param string               $routes The name prefix of the routes.
     * @param array<string, mixed> $change The new value of an identifying field.
     */
    #[Test]
    #[DataProvider('renames')]
    public function oldNameOfRenamedRecordCanBeCreatedAgain(string $model, string $routes, array $change): void
    {
        $data = array_filter($model::factory()->make()->only((new $model)->getFillable()), fn ($value) => $value !== null);
        $old = $model::create($data);
        $old->update($change);
        $stored = $old->fresh()->getAttributes();

        $response = $this->postJson(route("$routes.store"), $data);

        $response->assertStatus(HttpCodes::HTTP_CREATED);
        $newKey = $response->json('data.' . $old->getKeyName());
        $this->assertNotSame($old->getKey(), $newKey);
        $this->assertTrue(Str::isUuid($newKey));
        $this->assertSame($stored, $old->fresh()->getAttributes());
        $this->assertEquals($data[key($change)], $model::findOrFail($newKey)->getAttribute(key($change)));
    }

    /** A new record whose derived key is free gets the derived key, as before. */
    #[Test]
    public function freeKeyIsDerived(): void
    {
        $name = ['first_name' => 'Ann', 'last_name' => 'Lee'];
        $derived = (new Author($name))->author_id;

        $this->assertSame($derived, Author::create($name)->author_id);
    }

    /**
     * A duplicate of a book without a publisher is still rejected. The unique index does not see it, because
     * the publisher is null; only the primary key does.
     */
    #[Test]
    public function duplicateBookWithoutPublisherIsRejected(): void
    {
        $data = ['title' => 'Untitled', 'author_id' => Author::factory()->create()->author_id];
        Book::create($data);

        $this->expectException(UniqueConstraintViolationException::class);

        Book::create($data);
    }

    /**
     * After a book without a publisher got one, its old fields can be stored once more, and not more often.
     */
    #[Test]
    public function oldFieldsWithoutPublisherAreStoredOnlyOnce(): void
    {
        $data = ['title' => 'Untitled', 'author_id' => Author::factory()->create()->author_id];
        Book::create($data)->update(['publisher_id' => Publisher::factory()->create()->publisher_id]);
        Book::create($data);

        $this->expectException(UniqueConstraintViolationException::class);

        Book::create($data);
    }

    /**
     * Deleting a book that was reassigned from a null publisher to a publisher frees its derived key, so creating
     * another book with the original fields stores a second row with a null publisher.
     */
    #[Test]
    public function deletingReassignedBookAllowsDuplicateWithoutPublisher(): void
    {
        $data = ['title' => 'Untitled', 'author_id' => Author::factory()->create()->author_id];
        $first = Book::create($data);
        $derivedKey = $first->book_id;

        $first->update(['publisher_id' => Publisher::factory()->create()->publisher_id]);
        $second = Book::create($data);
        $this->assertNotSame($derivedKey, $second->book_id);

        $first->delete();
        $third = Book::create($data);

        $this->assertSame($derivedKey, $third->book_id);
        $this->assertSame(
            2,
            DB::table(Book::TABLE_NAME)
                ->where('title', $data['title'])
                ->where('author_id', $data['author_id'])
                ->whereNull('publisher_id')
                ->count(),
        );
    }

    /** The same old name can be used again after each rename, and every record keeps its own key. */
    #[Test]
    public function oldNameCanBeUsedAfterEachRename(): void
    {
        $keys = [];
        foreach (['Second', 'Third', 'Fourth'] as $newName) {
            $publisher = Publisher::create(['name' => 'First']);
            $keys[] = $publisher->publisher_id;
            $publisher->update(['name' => $newName]);
        }

        $this->assertCount(3, array_unique($keys));
        $this->assertSame(['Second', 'Third', 'Fourth'], array_map(fn ($key) => Publisher::find($key)->name, $keys));
    }

    /** A record that a global scope of a host model hides still holds its key. */
    #[Test]
    public function recordHiddenByGlobalScopeIsFound(): void
    {
        $name = ['name' => 'First Press'];
        Publisher::create($name)->update(['name' => 'Renamed']);
        $model = new class extends Publisher {
            protected static function booted(): void
            {
                static::addGlobalScope('hidden', fn ($query) => $query->where('name', 'none'));
            }
        };

        $model->fill($name)->save();

        $this->assertDatabaseCount(Publisher::TABLE_NAME, 2);
    }

    /** A key that the caller has read or set is not replaced, because other records can already use it. */
    #[Test]
    public function keyThatWasReadIsNotReplaced(): void
    {
        $name = ['name' => 'First Press'];
        Publisher::create($name)->update(['name' => 'Renamed']);
        $publisher = new Publisher($name);
        $publisher->getKey();

        $this->expectException(UniqueConstraintViolationException::class);

        $publisher->save();
    }

    /**
     * A chapter can be parsed again after one of its paragraphs was moved to another chapter. Each parse gives the
     * new paragraphs and sentences the same keys, so their annotations stay attached.
     */
    #[Test]
    public function chapterIsParsedAgainAfterParagraphWasMoved(): void
    {
        $service = $this->app->make(ChapterService::class);
        $chapter = $service->create([
            'book_id' => Book::factory()->create()->book_id,
            'title' => 'One',
            'content' => "First paragraph.\nSecond paragraph.",
        ]);
        $moved = $chapter->paragraphs()->first();
        $target = Chapter::factory()->create();
        $moved->update(['chapter_id' => $target->chapter_id]);

        $service->parseChapterContents($chapter);
        $keys = fn (): array => $chapter->paragraphs()->with('sentences')->get()
            ->flatMap(fn (Paragraph $paragraph) => [$paragraph->getKey(), ...$paragraph->sentences->modelKeys()])->all();
        $firstKeys = $keys();
        $service->parseChapterContents($chapter);

        $this->assertCount(4, $firstKeys);
        $this->assertSame($firstKeys, $keys());
        $this->assertSame([1, 2], $chapter->paragraphs()->pluck('paragraph_number')->all());
        $this->assertSame($target->chapter_id, $moved->fresh()->chapter_id);
    }

    /** The check costs one read of the primary key for each new record, and none for an update. */
    #[Test]
    public function checkCostsOneQueryForEachCreate(): void
    {
        DB::enableQueryLog();

        $publisher = Publisher::create(['name' => 'First Press']);
        $this->assertCount(2, DB::getQueryLog());

        $publisher->update(['name' => 'Renamed']);
        $this->assertCount(3, DB::getQueryLog());
    }
}
