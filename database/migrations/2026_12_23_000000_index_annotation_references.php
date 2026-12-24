<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index the annotation reference columns.
 *
 * `$paragraph->annotations` and `$sentence->annotations` select rows by `reference_id` and
 * `reference_type`. Without this index the database reads the whole table for each of them.
 *
 * The index is added here and not in the migration that creates the table, because an
 * installed host does not run that migration again. A fresh install runs both.
 *
 * Laravel generates the name, as it does for the other indexes. A generated name follows the
 * table prefix settings of the connection; PostgreSQL and SQLite need a different name for each prefix.
 */
return new class extends Migration {

    /**
     * Add the index.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('b_annotations', function (Blueprint $table): void {
            $table->index(['reference_id', 'reference_type']);
        });
    }

    /**
     * Drop the index. The annotation rows are not changed.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('b_annotations', function (Blueprint $table): void {
            $table->dropIndex(['reference_id', 'reference_type']);
        });
    }
};
