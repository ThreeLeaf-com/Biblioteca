<?php

namespace Tests\Feature\Models;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;

/** Test {@link Author}. */
class AuthorTest extends TestCase
{
    use RefreshDatabase;

    /** {@link Author::books()} returns every book of the author, and no book of another author. */
    #[Test]
    public function books(): void
    {
        $author = Author::factory()->create();
        $otherAuthor = Author::factory()->create();
        $books = Book::factory()->count(2)->for($author)->create();
        $otherBook = Book::factory()->for($otherAuthor)->create();

        $this->assertEqualsCanonicalizing(
            $books->pluck('book_id')->all(),
            Author::findOrFail($author->author_id)->books->pluck('book_id')->all()
        );
        $this->assertSame(
            [$otherBook->book_id],
            Author::findOrFail($otherAuthor->author_id)->books->pluck('book_id')->all()
        );
    }

    /** {@link Author::books()} sets the author of a book created through the relation. */
    #[Test]
    public function booksCreate(): void
    {
        $author = Author::factory()->create();

        $book = $author->books()->create(['title' => 'A Book Created Through Its Author']);

        $this->assertDatabaseHas(Book::TABLE_NAME, [
            'book_id' => $book->book_id,
            'author_id' => $author->author_id,
        ]);
    }
}
