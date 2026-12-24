<?php

namespace Tests\Feature\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Controllers\Controller;
use ThreeLeaf\Biblioteca\Models\Book;
use ThreeLeaf\Biblioteca\Models\Genre;
use ThreeLeaf\Biblioteca\Models\Tag;

/**
 * Test that an ID in the URL that is not a UUID is a 404 and reaches no query.
 *
 * A database with a native UUID type fails on such a query, and SQLite, which runs the tests, does not. So the tests
 * look at the values of the queries, not only at the status.
 *
 * @see Controller::findByUrlId()
 */
class UrlIdTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Values that are not a UUID: a word, a UUID with a wrong letter, with one character more, with a line break at
     * its end, and without hyphens.
     */
    private const array INVALID = [
        'not-a-uuid',
        'g7f9d3e0-434b-11ed-b878-0242ac120002',
        'f7f9d3e0-434b-11ed-b878-0242ac1200021',
        'f7f9d3e0-434b-11ed-b878-0242ac120002%0A',
        'f7f9d3e0434b11edb8780242ac120002',
    ];

    /** Every package route with an ID in the URL answers 404 for a value that is not a UUID. */
    #[Test]
    public function packageRoutesAnswerNotFound(): void
    {
        $this->assertSame(37, $this->checkRoutesWithParameters('api/'));
    }

    /** The routes that a host application registers for the package controllers answer 404 too. */
    #[Test]
    public function resourceRoutesOfHostAnswerNotFound(): void
    {
        foreach (glob(__DIR__ . '/../../../../src/Http/Controllers/Api/*Controller.php') as $file) {
            $name = basename($file, 'Controller.php');
            if ($name !== 'Library') {
                Route::apiResource('host/' . strtolower($name), "ThreeLeaf\\Biblioteca\\Http\\Controllers\\Api\\{$name}Controller");
            }
        }

        $this->assertSame(33, $this->checkRoutesWithParameters('host/'));
    }

    /** A valid book with an invalid tag or genre is a 404, and the book keeps its tags and genres. */
    #[Test]
    public function invalidTagOrGenreOfBookIsNotFound(): void
    {
        $book = Book::factory()->create();
        $book->tags()->attach(Tag::factory()->create());
        $book->genres()->attach(Genre::factory()->create());

        foreach (['tags', 'genres'] as $relation) {
            foreach (self::INVALID as $id) {
                $this->assertNotFoundWithoutQuery('DELETE', "api/books/$book->book_id/$relation/$id", []);
            }
            $this->assertSame(1, $book->$relation()->count());
        }
    }

    /** A UUID that no record has is still a 404 with the same message, and a UUID in upper case is accepted. */
    #[Test]
    public function unknownUuidIsNotFound(): void
    {
        $id = (string)Str::uuid();
        $unknown = $this->getJson("api/tags/$id")->assertStatus(HttpCodes::HTTP_NOT_FOUND)->json('message');
        $invalid = $this->getJson('api/tags/not-a-uuid')->assertStatus(HttpCodes::HTTP_NOT_FOUND)->json('message');

        $this->assertSame(str_replace($id, 'not-a-uuid', $unknown), $invalid);

        DB::enableQueryLog();
        $this->getJson('api/tags/' . strtoupper($id))->assertStatus(HttpCodes::HTTP_NOT_FOUND);
        $this->assertCount(1, DB::getQueryLog());
    }

    /**
     * Send a request with each invalid ID to every route that has a parameter.
     *
     * @param string $prefix The start of the paths to check.
     *
     * @return int The number of routes.
     */
    private function checkRoutesWithParameters(string $prefix): int
    {
        $count = 0;

        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with($route->uri(), $prefix) || $route->parameterNames() === []) {
                continue;
            }

            $method = $route->methods()[0];
            $data = $method === 'PUT' || $method === 'POST' ? $this->validData($route->getActionMethod(), $route->getControllerClass()) : [];
            foreach (self::INVALID as $id) {
                $this->assertNotFoundWithoutQuery($method, preg_replace('/\{\w+}/', $id, $route->uri()), $data);
            }
            $count++;
        }

        return $count;
    }

    /**
     * Get a body that passes the validation, so that the request reaches the controller.
     *
     * @param string $action     The method of the controller.
     * @param string $controller The controller class.
     *
     * @return array<string, mixed> The body.
     */
    private function validData(string $action, string $controller): array
    {
        if ($action === 'addTags') {
            return ['tag_ids' => [Tag::factory()->create()->tag_id]];
        }
        if ($action === 'addGenres') {
            return ['genre_ids' => [Genre::factory()->create()->genre_id]];
        }

        /** @var class-string<Model> $model */
        $model = 'ThreeLeaf\\Biblioteca\\Models\\' . basename(str_replace(['\\', 'Controller'], ['/', ''], $controller));
        $record = $model::factory()->create();
        $data = $record->only($record->getFillable());
        /* The values must be free, because no record is ignored for an ID that names none. */
        $record->delete();

        return $data;
    }

    /**
     * Send a request, and assert that it is a 404 and that no query contained the ID.
     *
     * @param string               $method The HTTP method.
     * @param string               $path   The path.
     * @param array<string, mixed> $data   The body.
     */
    private function assertNotFoundWithoutQuery(string $method, string $path, array $data): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->json($method, $path, $data);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame(HttpCodes::HTTP_NOT_FOUND, $response->getStatusCode(), "$method $path: {$response->getContent()}");
        $this->assertStringContainsString('No query results for model', $response->json('message'), "$method $path");
        foreach (array_merge(...array_column($queries, 'bindings')) as $value) {
            $this->assertNotContains($value, array_map(rawurldecode(...), self::INVALID), "$method $path");
        }
    }
}
