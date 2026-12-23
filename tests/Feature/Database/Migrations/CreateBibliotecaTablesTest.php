<?php

namespace Tests\Feature\Database\Migrations;

use Closure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;

/**
 * Test the migration that creates the Biblioteca tables.
 *
 * MySQL, MariaDB, and PostgreSQL reject a drop of a table that another table still references.
 * SQLite accepts it, so a rollback on the test database does not show a wrong drop order. This
 * test compares the SQL statements instead of running them.
 */
class CreateBibliotecaTablesTest extends TestCase
{
    /** down() drops every table that up() creates, in the exact reverse order. */
    #[Test]
    public function downDropsTablesInReverseCreateOrder(): void
    {
        $migration = $this->migration();

        $created = $this->tablesNamedBy('/^create table "(\w+)"/', fn () => $migration->up());
        $dropped = $this->tablesNamedBy('/^drop table if exists "(\w+)"/', fn () => $migration->down());

        $this->assertCount(18, $created);
        $this->assertSame(array_reverse($created), $dropped);
    }

    /**
     * Load the migration under test.
     *
     * @return Migration The migration instance.
     */
    private function migration(): Migration
    {
        return require __DIR__ . '/../../../../database/migrations/2024_10_07_000000_create_bibliotecha_tables.php';
    }

    /**
     * Get the table names in the SQL statements a callback would run, in order, without running them.
     *
     * @param string  $pattern  A pattern that captures the table name of a matching statement.
     * @param Closure $callback The callback that runs schema statements.
     *
     * @return string[] The table names.
     */
    private function tablesNamedBy(string $pattern, Closure $callback): array
    {
        $tables = [];
        foreach (DB::pretend($callback) as $statement) {
            if (preg_match($pattern, $statement['query'], $matches) === 1) {
                $tables[] = $matches[1];
            }
        }

        return $tables;
    }
}
