<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules\Unique;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Controllers\Api\AuthorController;
use ThreeLeaf\Biblioteca\Http\Requests\AuthorRequest;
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
        $this->assertStringStartsWith('select "book_id", "author_id" from', DB::getQueryLog()[1]['query']);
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

        $response->assertJsonPath('data.books', []);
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
     * {@link AuthorController::update()} lists the IDs of the author's books.
     * @see {@link AuthorResource::toArray()}
     */
    #[Test]
    public function updateAuthorWithBooks(): void
    {
        $author = Author::factory()->create();
        $book = Book::factory()->for($author)->create();

        $response = $this->putJson(route('authors.update', $author), ['first_name' => 'Ana', 'last_name' => 'Silva']);

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJsonPath('data.books', [$book->book_id]);
    }

    /**
     * {@link AuthorController::update()} accepts a request that keeps the author's own name.
     * @see {@link AuthorRequest::rules()}
     */
    #[Test]
    public function updateAuthorKeepingOwnName(): void
    {
        $author = Author::factory()->create();

        $response = $this->putJson(route('authors.update', $author), [
            'first_name' => $author->first_name,
            'last_name' => $author->last_name,
            'biography' => 'A new biography.',
        ]);

        $response->assertStatus(HttpCodes::HTTP_OK);
        $this->assertDatabaseHas(Author::TABLE_NAME, [
            'author_id' => $author->author_id,
            'biography' => 'A new biography.',
        ]);
    }

    /**
     * {@link AuthorController::update()} rejects the name of a different author.
     * @see {@link AuthorRequest::rules()}
     */
    #[Test]
    public function updateAuthorToNameOfAnotherAuthorIsRejected(): void
    {
        $existing = Author::factory()->create(['first_name' => 'Ana', 'last_name' => 'Silva']);
        $author = Author::factory()->create(['first_name' => 'Ana', 'last_name' => 'Costa']);

        $response = $this->putJson(route('authors.update', $author), [
            'first_name' => $existing->first_name,
            'last_name' => $existing->last_name,
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors([
                'last_name' => 'An author with this first name and last name combination already exists.',
            ]);
        $this->assertDatabaseHas(Author::TABLE_NAME, [
            'author_id' => $author->author_id,
            'last_name' => 'Costa',
        ]);
    }

    /**
     * {@link AuthorController::update()} compares both names: a shared last name is not a duplicate.
     * @see {@link AuthorRequest::rules()}
     */
    #[Test]
    public function updateAuthorToLastNameOfAnotherAuthor(): void
    {
        Author::factory()->create(['first_name' => 'Ana', 'last_name' => 'Silva']);
        $author = Author::factory()->create(['first_name' => 'Rui', 'last_name' => 'Costa']);

        $response = $this->putJson(route('authors.update', $author), [
            'first_name' => 'Rui',
            'last_name' => 'Silva',
        ]);

        $response->assertStatus(HttpCodes::HTTP_OK);
    }

    /**
     * {@link AuthorController::update()} accepts the author's own name on a resource route, where the
     * parameter is named <code>author</code>.
     * @see {@link AuthorRequest::rules()}
     */
    #[Test]
    public function updateAuthorKeepingOwnNameOnResourceRoute(): void
    {
        Route::apiResource('resource/authors', AuthorController::class);
        $author = Author::factory()->create();

        $response = $this->putJson("resource/authors/$author->author_id", [
            'first_name' => $author->first_name,
            'last_name' => $author->last_name,
        ]);

        $response->assertStatus(HttpCodes::HTTP_OK);
    }

    /**
     * {@link AuthorController::store()} rejects the name of an existing author.
     * @see {@link AuthorRequest::rules()}
     */
    #[Test]
    public function storeDuplicateAuthorIsRejected(): void
    {
        $existing = Author::factory()->create();

        $response = $this->postJson(route('authors.store'), [
            'first_name' => $existing->first_name,
            'last_name' => $existing->last_name,
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['last_name']);
        $this->assertDatabaseCount(Author::TABLE_NAME, 1);
    }

    /**
     * {@link AuthorController::store()} stores a first name with quotes and backslashes as plain text.
     * The value must not add a column to the unique rule's scope.
     * @see {@link AuthorRequest::rules()}
     */
    #[Test]
    public function storeAuthorWithQuotesAndBackslashesInFirstName(): void
    {
        $data = ['first_name' => '\\",nope.zzz,"1', 'last_name' => 'Silva'];

        $this->postJson(route('authors.store'), $data)->assertStatus(HttpCodes::HTTP_CREATED);

        $this->assertDatabaseHas(Author::TABLE_NAME, $data);

        $this->postJson(route('authors.store'), $data)
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['last_name']);
    }

    /**
     * {@link AuthorRequest::rules()} keeps the first name out of the rule string, on every Laravel version.
     * Some versions parse that string back, and a crafted value can then change the query.
     */
    #[Test]
    public function firstNameIsNotWrittenIntoUniqueRuleString(): void
    {
        $rules = AuthorRequest::create('/', 'POST', ['first_name' => 'Ana'])->rules();
        $uniqueRules = array_filter($rules['last_name'], fn ($rule) => $rule instanceof Unique);

        $this->assertCount(1, $uniqueRules);
        $this->assertStringNotContainsString('first_name', (string) reset($uniqueRules));
    }

    /**
     * {@link AuthorController::store()} answers 422 when the first name is not a string.
     * @see {@link AuthorRequest::rules()}
     */
    #[Test]
    public function storeAuthorWithArrayFirstNameIsRejected(): void
    {
        $response = $this->postJson(route('authors.store'), [
            'first_name' => [['Ana', 'Rui']],
            'last_name' => 'Silva',
        ]);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['first_name']);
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
