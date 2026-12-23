<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Resources\AuthorResource;
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;
use PHPUnit\Framework\Attributes\Test;

/** Test {@link AuthorController}. */
class AuthorControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    /**
     * {@link AuthorController::index()}.
     * @see {@link AuthorResource::collection()}
     */
    #[Test]
    public function indexAuthor(): void
    {
        $authors = Author::factory()->count(3)->create();

        $response = $this->getJson(route('authors.index'));

        $response->assertStatus(HttpCodes::HTTP_OK);

        foreach ($authors as $author) {
            $response->assertJsonFragment([
                'author_id' => $author->author_id,
                'first_name' => $author->first_name,
                'last_name' => $author->last_name,
                'biography' => $author->biography,
                'author_image_url' => $author->author_image_url,
                'books' => [],
            ]);
        }
    }

    /**
     * {@link AuthorController::index()} lists the IDs of each author's books, and loads them in one query.
     * @see {@link AuthorResource::toArray()}
     */
    #[Test]
    public function indexAuthorWithBooks(): void
    {
        $author = Author::factory()->create();
        $bookIds = Book::factory()->count(2)->for($author)->create()->pluck('book_id');
        $otherBook = Book::factory()->create();
        $authorWithoutBooks = Author::factory()->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('authors.index'));

        $response->assertStatus(HttpCodes::HTTP_OK);
        $this->assertCount(2, DB::getQueryLog());
        $booksByAuthor = $response->collect('data')->pluck('books', 'author_id');
        $this->assertEqualsCanonicalizing($bookIds->all(), $booksByAuthor[$author->author_id]);
        $this->assertSame([$otherBook->book_id], $booksByAuthor[$otherBook->author_id]);
        $this->assertSame([], $booksByAuthor[$authorWithoutBooks->author_id]);
    }

    /**
     * {@link AuthorController::store()}.
     * @see {@link AuthorRequest::rules()}
     * @see {@link AuthorResource::toArray()}
     */
    #[Test]
    public function storeAuthor(): void
    {
        $data = [
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'biography' => $this->faker->paragraph(),
            'author_image_url' => $this->faker->imageUrl(),
        ];

        $response = $this->postJson(route('authors.store'), $data);
        $response->assertStatus(HttpCodes::HTTP_CREATED);

        foreach ($data as $field => $value) {
            $response->assertJsonFragment([$field => $value]);
        }

        $this->assertDatabaseHas(Author::TABLE_NAME, $data);
    }

    /**
     * {@link AuthorController::show()}.
     * @see {@link AuthorResource::toArray()}
     */
    #[Test]
    public function showAuthor(): void
    {
        $author = Author::factory()->create();

        $expectedData = (new AuthorResource($author))->response()->getData(true);

        $response = $this->getJson(route('authors.show', $author));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link AuthorController::show()} lists the IDs of the author's books.
     * @see {@link AuthorResource::toArray()}
     */
    #[Test]
    public function showAuthorWithBooks(): void
    {
        $author = Author::factory()->create();
        $book = Book::factory()->for($author)->create();
        Book::factory()->create();

        $response = $this->getJson(route('authors.show', $author));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJsonPath('data.books', [$book->book_id]);
    }

    /**
     * {@link AuthorController::update()}.
     * @see {@link AuthorRequest::rules()}
     * @see {@link AuthorResource::toArray()}
     */
    #[Test]
    public function updateAuthor(): void
    {
        $author = Author::factory()->create();
        $updatedData = [
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'biography' => $this->faker->paragraph(),
            'author_image_url' => $this->faker->imageUrl(),
        ];

        $response = $this->putJson(route('authors.update', $author), $updatedData);
        $response->assertStatus(HttpCodes::HTTP_OK);

        $author->refresh();
        $expectedData = (new AuthorResource($author))->response()->getData(true);

        $response->assertJson($expectedData);

        $this->assertDatabaseHas(Author::TABLE_NAME, $updatedData);
    }

    /**
     * {@link AuthorController::destroy()}.
     */
    #[Test]
    public function destroyAuthor(): void
    {
        $author = Author::factory()->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertStatus(HttpCodes::HTTP_NO_CONTENT);

        $this->assertDatabaseMissing(Author::TABLE_NAME, [
            'author_id' => $author->author_id,
        ]);

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertStatus(HttpCodes::HTTP_NOT_FOUND);
    }
}
