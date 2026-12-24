<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Models\Book;

/** Test the migration that indexes the author of a {@link Book}. */
class IndexBookAuthorTest extends TestCase
{
    use RefreshDatabase;

    /** The name of the index. */
    private const INDEX = 'b_books_author_id_index';

    /** The query behind the books of an author uses the index. */
    #[Test]
    public function relationReadUsesIndex(): void
    {
        $query = Book::factory()->create()->author->books()->toBase();

        $plan = DB::select('EXPLAIN QUERY PLAN ' . $query->toSql(), $query->getBindings());

        $this->assertStringContainsString(self::INDEX, implode("\n", array_column($plan, 'detail')));
    }

    /** down() drops the index and keeps the rows, and up() adds the index to a table that has rows. */
    #[Test]
    public function downAndUpKeepRows(): void
    {
        $book = Book::factory()->create();

        $this->migration()->down();

        $this->assertNotContains(self::INDEX, $this->indexNames());
        $this->assertDatabaseHas(Book::TABLE_NAME, ['book_id' => $book->book_id]);

        $this->migration()->up();

        $this->assertContains(self::INDEX, $this->indexNames());
        $this->assertDatabaseHas(Book::TABLE_NAME, ['book_id' => $book->book_id]);
    }

    /** A host can have its own index on the column, with a different name. The migration adds none and drops none. */
    #[Test]
    public function indexOfHostIsKept(): void
    {
        $this->migration()->down();
        Schema::table(Book::TABLE_NAME, fn (Blueprint $table) => $table->index('author_id', 'host_index'));

        $this->migration()->up();

        $this->assertNotContains(self::INDEX, $this->indexNames());

        $this->migration()->down();

        $this->assertContains('host_index', $this->indexNames());
    }

    /** MySQL and MariaDB index the foreign key themselves, so the migration runs no statement there. */
    #[Test]
    #[TestWith(['mysql'])]
    #[TestWith(['mariadb'])]
    public function databaseWithForeignKeyIndexIsNotChanged(string $driver): void
    {
        config(["database.connections.$driver" => ['driver' => $driver, 'database' => 'unused', 'prefix' => '']]);
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection($driver);

        try {
            $queries = DB::pretend(function (): void {
                $this->migration()->up();
                $this->migration()->down();
            });
        } finally {
            DB::setDefaultConnection($default);
        }

        $this->assertSame([], $queries);
    }

    /**
     * Load the migration under test.
     *
     * @return Migration The migration instance.
     */
    private function migration(): Migration
    {
        return require __DIR__ . '/../../../../database/migrations/2026_12_24_000000_index_book_author.php';
    }

    /**
     * Get the names of the indexes of the books table.
     *
     * @return string[] The index names.
     */
    private function indexNames(): array
    {
        return array_column(Schema::getIndexes(Book::TABLE_NAME), 'name');
    }
}
