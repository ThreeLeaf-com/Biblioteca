<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Models\Annotation;
use ThreeLeaf\Biblioteca\Models\Paragraph;
use ThreeLeaf\Biblioteca\Models\Sentence;

/** Test the migration that indexes the {@link Annotation} reference columns. */
class IndexAnnotationReferencesTest extends TestCase
{
    use RefreshDatabase;

    /** The name that Laravel generates for the index on a connection without a table prefix. */
    private const INDEX = 'b_annotations_reference_id_reference_type_index';

    /** The columns of the index, in order. */
    private const COLUMNS = ['reference_id', 'reference_type'];

    /** A fresh install has the index after all migrations have run. */
    #[Test]
    public function freshInstallHasIndex(): void
    {
        $this->assertSame(self::COLUMNS, $this->indexColumns());
    }

    /** down() drops the index and keeps the rows, and up() adds the index to a table that has rows. */
    #[Test]
    public function downAndUpKeepRows(): void
    {
        $paragraph = Paragraph::factory()->create();
        $annotation = $paragraph->annotations()->create(['content' => 'A note']);

        $this->migration()->down();

        $this->assertNull($this->indexColumns());
        $this->assertDatabaseHas('b_annotations', ['annotation_id' => $annotation->annotation_id]);

        $this->migration()->up();

        $this->assertSame(self::COLUMNS, $this->indexColumns());
        $this->assertSame(
            [$annotation->annotation_id],
            $paragraph->annotations()->pluck('annotation_id')->all()
        );
    }

    /**
     * Two installs with different table prefixes can share one database, because the index name has the prefix.
     *
     * SQLite, like PostgreSQL, needs a different name for each index. With <code>prefix_indexes</code> off, the
     * indexes of the first migration collide before this one runs.
     */
    #[Test]
    public function installsWithDifferentPrefixesShareDatabase(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'biblioteca-prefix-');

        try {
            foreach (['one', 'two'] as $name) {
                config(["database.connections.$name" => [
                    'driver' => 'sqlite',
                    'database' => $file,
                    'prefix' => "{$name}_",
                    'prefix_indexes' => true,
                    'foreign_key_constraints' => true,
                ]]);
                $this->artisan('migrate', ['--database' => $name])->assertSuccessful();
            }

            $this->assertContains('one_' . self::INDEX, $this->indexNames('one', 'b_annotations'));
            $this->assertContains('two_' . self::INDEX, $this->indexNames('two', 'b_annotations'));
            $this->assertContains('two_b_books_author_id_index', $this->indexNames('two', 'b_books'));

            foreach (['2026_12_24_000000_index_book_author', '2026_12_23_000000_index_annotation_references'] as $migration) {
                $path = realpath(__DIR__ . "/../../../../database/migrations/$migration.php");
                $this->artisan('migrate:rollback', ['--database' => 'two', '--path' => $path, '--realpath' => true])
                    ->assertSuccessful();
            }

            $this->assertContains('one_' . self::INDEX, $this->indexNames('one', 'b_annotations'));
            $this->assertNotContains('two_' . self::INDEX, $this->indexNames('two', 'b_annotations'));
            $this->assertNotContains('two_b_books_author_id_index', $this->indexNames('two', 'b_books'));
        } finally {
            DB::purge('one');
            DB::purge('two');
            unlink($file);
        }
    }

    /** The annotation queries of a paragraph, a sentence and an eager load use the index. */
    #[Test]
    public function relationReadsUseIndex(): void
    {
        $sentence = Sentence::factory()->create();

        DB::enableQueryLog();
        $sentence->paragraph->annotations()->get();
        $sentence->annotations()->get();
        Sentence::with('annotations')->get();
        $queries = array_filter(
            DB::getQueryLog(),
            fn (array $query) => str_contains($query['query'], 'from "b_annotations"')
        );
        DB::disableQueryLog();

        $this->assertCount(3, $queries);
        foreach ($queries as $query) {
            $plan = DB::select('EXPLAIN QUERY PLAN ' . $query['query'], $query['bindings']);

            $this->assertStringContainsString(
                self::INDEX,
                implode("\n", array_column($plan, 'detail')),
                $query['query']
            );
        }
    }

    /**
     * Load the migration under test.
     *
     * @return Migration The migration instance.
     */
    private function migration(): Migration
    {
        return require __DIR__ . '/../../../../database/migrations/2026_12_23_000000_index_annotation_references.php';
    }

    /**
     * Get the names of the indexes of a table.
     *
     * @param string $connection The connection name.
     * @param string $table      The table name without the prefix of the connection.
     *
     * @return string[] The index names, with their prefix.
     */
    private function indexNames(string $connection, string $table): array
    {
        return array_column(Schema::connection($connection)->getIndexes($table), 'name');
    }

    /**
     * Get the columns of the index under test.
     *
     * @return string[]|null The column names in index order, or null when the index does not exist.
     */
    private function indexColumns(): ?array
    {
        return array_column(Schema::getIndexes('b_annotations'), 'columns', 'name')[self::INDEX] ?? null;
    }
}
