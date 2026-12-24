<?php

namespace Tests\Feature\Http\Resources;

use Illuminate\Http\Request;
use OpenApi\Generator;
use OpenApi\Utils\SourceFinder;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;

/** Test that the OpenAPI schema of each API resource names the keys that the resource returns. */
class ResourceSchemaTest extends TestCase
{
    /** Each schema has exactly the keys of its resource; a relation counts also when it is not loaded. */
    #[Test]
    public function schemasNameTheReturnedKeys(): void
    {
        $directory = __DIR__ . '/../../../../src/Http/Resources';
        $document = (new Generator())->generate(new SourceFinder([$directory]), validate: false);
        $files = glob("$directory/*Resource.php");

        $this->assertCount(count($files), $document->components->schemas);
        foreach ($document->components->schemas as $schema) {
            $resource = "ThreeLeaf\\Biblioteca\\Http\\Resources\\$schema->schema";
            $model = 'ThreeLeaf\\Biblioteca\\Models\\' . substr($schema->schema, 0, -strlen('Resource'));

            $this->assertEqualsCanonicalizing(
                array_keys((new $resource(new $model()))->toArray(new Request())),
                array_map(static fn ($property) => $property->property, $schema->properties),
                $schema->schema
            );
        }
    }

    /** The book ID is a UUID string, and a book can be in more than one series. */
    #[Test]
    public function bookSchemaHasTheReturnedTypes(): void
    {
        $document = (new Generator())->generate(
            new SourceFinder([__DIR__ . '/../../../../src/Http/Resources']),
            validate: false
        );
        $schema = array_column($document->components->schemas, null, 'schema')['BookResource'];
        $properties = array_column($schema->properties, null, 'property');

        $this->assertSame('string', $properties['book_id']->type);
        $this->assertSame('array', $properties['series']->type);
        $this->assertSame('#/components/schemas/SeriesResource', $properties['series']->items->ref);
    }
}
