<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index the author of a book.
 *
 * `$author->books` selects rows by `author_id`, and a delete of an author looks for its books.
 * The unique index of the table starts with `title`, so it does not help either of them.
 *
 * MySQL and MariaDB already have an index for the foreign key. They would replace it with this
 * one and then refuse to drop it, so the migration changes nothing there. It also adds nothing
 * when the host application has its own index on the column.
 */
return new class extends Migration {

    /**
     * Add the index.
     *
     * @return void
     */
    public function up(): void
    {
        if ($this->foreignKeyHasIndex() || Schema::hasIndex('b_books', ['author_id'])) {
            return;
        }

        Schema::table('b_books', function (Blueprint $table): void {
            $table->index(['author_id']);
        });
    }

    /**
     * Drop the index with the generated name, which can start with a table prefix. The book rows, and an
     * index with another name, are not changed.
     *
     * @return void
     */
    public function down(): void
    {
        if ($this->foreignKeyHasIndex()) {
            return;
        }

        foreach (Schema::getIndexes('b_books') as $index) {
            if ($index['columns'] === ['author_id'] && str_ends_with($index['name'], 'b_books_author_id_index')) {
                Schema::table('b_books', function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index['name']);
                });
            }
        }
    }

    /**
     * Tell whether the database creates an index for each foreign key.
     *
     * @return bool True on MySQL and MariaDB.
     */
    private function foreignKeyHasIndex(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
