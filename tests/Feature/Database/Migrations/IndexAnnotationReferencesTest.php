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

    /** The name of the index, which `down()` needs to drop it. */
    private const INDEX = 'b_annotations_reference_index';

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
     * Get the columns of the index under test.
     *
     * @return string[]|null The column names in index order, or null when the index does not exist.
     */
    private function indexColumns(): ?array
    {
        return array_column(Schema::getIndexes('b_annotations'), 'columns', 'name')[self::INDEX] ?? null;
    }
}
