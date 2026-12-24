<?php

namespace Tests\Feature\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use OpenApi\Generator;
use OpenApi\Utils\SourceFinder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Models\Annotation;
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Models\Figure;
use ThreeLeaf\Biblioteca\Models\Genre;
use ThreeLeaf\Biblioteca\Models\Paragraph;
use ThreeLeaf\Biblioteca\Models\Publisher;
use ThreeLeaf\Biblioteca\Models\Sentence;
use ThreeLeaf\Biblioteca\Models\Series;
use ThreeLeaf\Biblioteca\Models\Tag;

/**
 * Test that the OpenAPI document describes the real responses of the API.
 *
 * Each documented operation that answers with a body is called, and the body is compared with the documented schema:
 * the types, the required keys, and no key that the document does not name.
 */
class OpenApiResponseTest extends TestCase
{
    use RefreshDatabase;

    /** The model of each resource path. */
    private const array MODELS = [
        'annotations' => Annotation::class,
        'authors' => Author::class,
        'books' => Book::class,
        'chapters' => Chapter::class,
        'figures' => Figure::class,
        'genres' => Genre::class,
        'paragraphs' => Paragraph::class,
        'publishers' => Publisher::class,
        'sentences' => Sentence::class,
        'series' => Series::class,
        'tags' => Tag::class,
    ];

    /**
     * The relations that each resource path returns, for a list, a create, a read and an update. The document tells
     * clients about them in the description of each key. A path that is not here returns no relation.
     */
    private const array RELATIONS = [
        'get /api/authors' => ['books'],
        'post /api/authors' => ['books'],
        'get /api/authors/{author_id}' => ['books'],
        'put /api/authors/{author_id}' => ['books'],
        'get /api/books' => ['author', 'genres', 'publisher', 'series', 'tags'],
        'get /api/books/{book_id}' => ['author', 'genres', 'publisher', 'series', 'tags'],
        'get /api/series' => ['author', 'books'],
        'post /api/series' => ['author', 'books'],
        'get /api/series/{series_id}' => ['author', 'books'],
        'put /api/series/{series_id}' => ['author', 'books'],
    ];

    /** @var array<string, int> The number of items that were checked at each place of a list in a response. */
    private array $lists = [];

    /** @var array<string, true> The properties, as <code>Schema.key</code>, that were null in a response. */
    private array $nulls = [];

    /** Every documented response body has the documented structure, also when the optional columns are empty. */
    #[Test]
    public function responsesMatchTheDocument(): void
    {
        $document = $this->document();
        $checked = 0;

        foreach ($document['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $status = current(array_filter(array_keys($operation['responses']), fn (int $status) => $status < 300));
                if ($status === 204) {
                    continue;
                }

                foreach ([false, true] as $empty) {
                    $name = "$method $path" . ($empty ? ' with empty columns' : '');
                    /* Few records at a time: the names of the factories are random, and authors need unique ones. */
                    DB::beginTransaction();
                    $response = $this->send($method, $path, $empty);

                    $response->assertStatus($status);
                    $this->assertArrayHasKey('content', $operation['responses'][$status], $name);
                    $schema = $operation['responses'][$status]['content']['application/json']['schema'];
                    $this->assertMatchesSchema($schema, $response->json(), $document, $name);

                    if (isset($schema['properties']['data'])) {
                        $this->assertRelations($schema['properties']['data'], $response, $document, "$method $path");
                    }
                    DB::rollBack();
                }
                $checked++;
            }
        }

        $this->assertSame(49, $checked, 'Four operations for each of eleven resources, the library, and four for the tags and genres of a book.');
        $this->assertSame(
            ['post /api/authors.data.books', 'post /api/series.data.books'],
            array_keys(array_filter($this->lists, fn (int $count) => $count === 0)),
            'Only a new author and a new series have an empty list. The items of any other empty list were not checked.'
        );

        $nullable = [];
        foreach ($document['components']['schemas'] as $name => $schema) {
            foreach (str_ends_with($name, 'Resource') ? $schema['properties'] : [] as $key => $property) {
                if ($property['nullable'] ?? false) {
                    $nullable[] = "$name.$key";
                }
            }
        }
        $this->assertEqualsCanonicalizing($nullable, array_keys($this->nulls), 'Each value that can be null was null once.');
    }

    /**
     * The number of a chapter, paragraph or sentence comes back as an integer, also when the request sent another form
     * that the validation accepts. A chapter with content is read again after it was parsed, and one without is not.
     */
    #[Test]
    #[TestWith(['chapters', 'chapter_number', null, '7', 7])]
    #[TestWith(['chapters', 'chapter_number', null, '+7', 7])]
    #[TestWith(['chapters', 'chapter_number', null, true, 1])]
    #[TestWith(['chapters', 'chapter_number', 'Some text.', '7', 7])]
    #[TestWith(['paragraphs', 'paragraph_number', 'Some text.', '+7', 7])]
    #[TestWith(['paragraphs', 'paragraph_number', 'Some text.', true, 1])]
    #[TestWith(['sentences', 'sentence_number', 'Some text.', '+7', 7])]
    #[TestWith(['sentences', 'sentence_number', 'Some text.', true, 1])]
    public function numberComesBackAsInteger(string $entity, string $key, ?string $content, string|bool $sent, int $returned): void
    {
        $document = $this->document();
        $record = self::MODELS[$entity]::factory()->create();
        $keyName = $record->getKeyName();
        $data = [...$record->only($record->getFillable()), 'content' => $content, $key => $sent];

        foreach (['put' => "/api/$entity/{{$keyName}}", 'post' => "/api/$entity"] as $method => $path) {
            if ($method === 'post') {
                $record->delete();
            }
            $response = $this->json($method, str_replace("{{$keyName}}", $record->getKey(), $path), $data);

            $response->assertSuccessful()->assertJsonPath("data.$key", $returned);
            $schema = $document['paths'][$path][$method]['responses'][$response->getStatusCode()];
            $this->assertMatchesSchema($schema['content']['application/json']['schema'], $response->json(), $document, $path);
        }

        $this->getJson("/api/$entity/" . $response->json("data.$keyName"))->assertJsonPath("data.$key", $returned);
    }

    /** The document has every route of the package, and no other. The names of the path parameters can differ. */
    #[Test]
    public function documentHasEveryRoute(): void
    {
        $documented = [];
        foreach ($this->document()['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = "$method $path";
            }
        }
        $registered = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                $registered[] = strtolower($route->methods()[0]) . " /{$route->uri()}";
            }
        }
        $withoutNames = fn (array $operations): array => preg_replace('/\{\w+}/', '{}', $operations);

        $this->assertNotEmpty($registered);
        $this->assertEqualsCanonicalizing($withoutNames($registered), $withoutNames($documented));
    }

    /** Every key that a resource can leave out says in the document when it is present. */
    #[Test]
    public function optionalKeysAreExplained(): void
    {
        $explained = 0;

        foreach ($this->document()['components']['schemas'] as $name => $schema) {
            if (!str_ends_with($name, 'Resource')) {
                continue;
            }
            foreach (array_diff_key($schema['properties'], array_flip($schema['required'])) as $key => $property) {
                $this->assertMatchesRegularExpression('/\bpresent\b/i', $property['description'] ?? '', "$name.$key");
                $explained++;
            }
        }

        $this->assertSame(15, $explained);
    }

    /**
     * Generate the document from the source of the package.
     *
     * @return array<string, mixed> The document as a client reads it.
     */
    private function document(): array
    {
        $openApi = (new Generator())->generate(new SourceFinder([__DIR__ . '/../../../src']), validate: false);

        return json_decode($openApi->toJson(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Call an operation with records that exist and a body that is valid.
     *
     * @param string $method The HTTP method in lower case.
     * @param string $path   The documented path.
     * @param bool   $empty  True to use records without values in the columns that allow null.
     *
     * @return TestResponse The response.
     */
    private function send(string $method, string $path, bool $empty): TestResponse
    {
        $segments = explode('/', substr($path, strlen('/api/')));
        if ($segments === ['library']) {
            Series::factory()->create()->attachBook(Book::factory()->create()->book_id);

            return $this->getJson($path);
        }

        $record = $this->record($segments[0], $empty);
        if ($empty && $method === 'get') {
            /* The API requires these values, but a row that the host application wrote can lack them. A book also
               loses its publisher when the publisher is deleted. */
            $record->update(array_fill_keys([
                'books' => ['publisher_id'],
                'chapters' => ['title'],
                'figures' => ['caption', 'image_url'],
                'paragraphs' => ['content'],
            ][$segments[0]] ?? [], null));
        }
        $data = $record->only($record->getFillable());
        if ($method === 'post' && count($segments) === 1) {
            $record->delete();
        }
        if (isset($segments[2])) {
            $related = self::MODELS[$segments[2]]::factory()->create();
            $record->{$segments[2]}()->sync($related);
            $data = [($segments[2] === 'tags' ? 'tag_ids' : 'genre_ids') => [$related->getKey()]];
        }

        $keys = [$record->getKey(), isset($segments[2]) ? $related->getKey() : null];
        $url = preg_replace_callback('/\{\w+}/', function () use (&$keys) {
            return array_shift($keys);
        }, $path);

        return $this->json($method, $url, $method === 'get' ? [] : $data);
    }

    /**
     * Store a record, with every relation that its resource can return.
     *
     * @param string $entity The first segment of the path.
     * @param bool   $empty  True to leave the columns that allow null empty.
     *
     * @return Model The stored record.
     */
    private function record(string $entity, bool $empty): Model
    {
        $model = self::MODELS[$entity];
        $record = $model::factory()->create();
        $url = 'https://example.com/1';
        $optional = [
            'authors' => ['biography' => 'Text', 'author_image_url' => $url],
            'books' => [
                'published_date' => '2026-12-24',
                'edition' => 'First',
                'locale' => 'en',
                'suggested_citation' => 'Text',
                'cover_image_url' => $url,
                'summary' => 'Text',
            ],
            'chapters' => ['summary' => 'Text', 'chapter_image_url' => $url, 'content' => 'Text'],
            'figures' => ['description' => 'Text'],
            'genres' => ['description' => 'Text'],
            'publishers' => ['address' => 'Text', 'website' => $url],
            'series' => ['subtitle' => 'Text', 'description' => 'Text'],
        ][$entity] ?? [];
        $record->update($empty ? array_fill_keys(array_keys($optional), null) : $optional);
        if ($record instanceof Book) {
            $record->tags()->attach(Tag::factory()->create());
            $record->genres()->attach(Genre::factory()->create());
            Series::factory()->create()->attachBook($record->book_id);
        }
        if ($record instanceof Author) {
            Book::factory()->for($record)->create();
        }
        if ($record instanceof Series) {
            $record->attachBook(Book::factory()->create()->book_id);
        }

        return $record;
    }

    /**
     * Assert that a value has the structure of a schema.
     *
     * This covers the parts of the specification that the package uses.
     *
     * @param array<string, mixed> $schema   The schema.
     * @param mixed                $value    The value from the response.
     * @param array<string, mixed> $document The document that holds the referenced schemas.
     * @param string               $at       The place of the value, for the failure message.
     */
    private function assertMatchesSchema(array $schema, mixed $value, array $document, string $at): void
    {
        if ($schema['nullable'] ?? false) {
            $this->assertArrayHasKey('type', $schema, "$at can be null, but OpenAPI 3.0 needs a type beside nullable.");
        }
        if ($value === null) {
            $this->assertTrue($schema['nullable'] ?? false, "$at is null, but the document does not allow it.");

            return;
        }
        if (isset($schema['oneOf'])) {
            $types = array_column($schema['oneOf'], null, 'type');
            $this->assertArrayHasKey(get_debug_type($value) === 'int' ? 'integer' : get_debug_type($value), $types, $at);
            $schema = $types[is_int($value) ? 'integer' : 'string'];
        }

        foreach ($schema['allOf'] ?? [] as $part) {
            $this->assertMatchesSchema($part, $value, $document, $at);
        }
        if (isset($schema['allOf'])) {
            return;
        }
        if (isset($schema['$ref'])) {
            $this->assertMatchesSchema($this->resolve($schema, $document), $value, $document, $at);

            return;
        }

        $this->assertArrayHasKey('type', $schema, "$at has no type in the document.");
        switch ($schema['type']) {
            case 'object':
                $this->assertIsArray($value, $at);
                $this->assertArrayHasKey('required', $schema, "$at does not say which keys are always present.");
                $this->assertSame([], array_diff($schema['required'], array_keys($value)), "$at has no value for these required keys.");
                $this->assertSame([], array_diff(array_keys($value), array_keys($schema['properties'])), "$at has keys that the document does not name.");
                foreach ($value as $key => $item) {
                    if ($item === null && isset($schema['name'])) {
                        $this->nulls["{$schema['name']}.$key"] = true;
                    }
                    $this->assertMatchesSchema($schema['properties'][$key], $item, $document, "$at.$key");
                }
                break;
            case 'array':
                $this->assertIsList($value, $at);
                $place = preg_replace('/ with empty columns|\.\d+/', '', $at);
                $this->lists[$place] = ($this->lists[$place] ?? 0) + count($value);
                foreach ($value as $index => $item) {
                    $this->assertMatchesSchema($schema['items'], $item, $document, "$at.$index");
                }
                break;
            case 'integer':
                $this->assertIsInt($value, $at);
                break;
            case 'string':
                $this->assertIsString($value, $at);
                if (isset($schema['pattern'])) {
                    $this->assertMatchesRegularExpression("/{$schema['pattern']}/", $value, $at);
                }
                if (($schema['format'] ?? null) === 'date') {
                    $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $value, $at);
                }
                break;
            default:
                $this->fail("$at has the type {$schema['type']}, which this test does not know.");
        }
    }

    /**
     * Assert that a response has exactly the optional keys that {@link RELATIONS} lists, and that a related record
     * has none.
     *
     * @param array<string, mixed> $schema    The schema of the data.
     * @param TestResponse         $response  The response.
     * @param array<string, mixed> $document  The document that holds the referenced schemas.
     * @param string               $operation The method and the path.
     */
    private function assertRelations(array $schema, TestResponse $response, array $document, string $operation): void
    {
        $relations = self::RELATIONS[$operation] ?? [];
        $resource = $this->resolve($schema['items'] ?? $schema, $document);

        foreach (isset($schema['items']) ? $response->json('data') : [$response->json('data')] as $record) {
            $this->assertEqualsCanonicalizing($relations, $this->optionalKeys($resource, $record), $operation);

            foreach ($relations as $relation) {
                $property = $resource['properties'][$relation];
                $reference = $property['allOf'][0] ?? $property['items'];
                if (!isset($reference['$ref'])) {
                    continue;
                }
                foreach (isset($property['items']) ? $record[$relation] : array_filter([$record[$relation]]) as $related) {
                    $keys = $this->optionalKeys($this->resolve($reference, $document), $related);
                    $this->assertSame([], $keys, "$operation: $relation");
                }
            }
        }
    }

    /**
     * Get the keys of a record that its schema does not require.
     *
     * @param array<string, mixed> $schema The schema of the record.
     * @param array<string, mixed> $record The record from the response.
     *
     * @return string[] The keys.
     */
    private function optionalKeys(array $schema, array $record): array
    {
        return array_values(array_diff(array_keys($record), $schema['required']));
    }

    /**
     * Get the schema that a reference names.
     *
     * @param array<string, mixed> $schema   The schema with the reference.
     * @param array<string, mixed> $document The document.
     *
     * @return array<string, mixed> The referenced schema, with its name as <code>name</code>.
     */
    private function resolve(array $schema, array $document): array
    {
        $name = basename($schema['$ref']);

        return ['name' => $name, ...$document['components']['schemas'][$name]];
    }
}
