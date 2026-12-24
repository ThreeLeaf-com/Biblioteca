<?php

namespace Tests\Feature\Http\Requests;

use Illuminate\Validation\Rules\Exists;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Models\Sentence;

/**
 * Test the order of the rules in every request class. {@link UuidInputTest} tests the behaviour.
 *
 * Each <code>exists</code> rule of the package reads a UUID column. A database with a native UUID type fails on a
 * value that is not a UUID, and SQLite, which runs the tests, does not. So the order is checked here.
 */
class UuidBeforeExistsTest extends TestCase
{
    /** In every request class, a value is checked as a UUID before a query looks for it. */
    #[Test]
    public function uuidRuleComesBeforeExistsRule(): void
    {
        $checked = [];

        foreach (glob(__DIR__ . '/../../../../src/Http/Requests/*Request.php') as $file) {
            $class = 'ThreeLeaf\\Biblioteca\\Http\\Requests\\' . basename($file, '.php');
            /* The annotation request adds its rule only for a valid reference type. */
            $request = $class::create('/', 'POST', ['reference_type' => Sentence::TABLE_NAME]);

            foreach ($request->rules() as $attribute => $rules) {
                $rules = is_string($rules) ? explode('|', $rules) : $rules;
                foreach ($rules as $position => $rule) {
                    if ($rule instanceof Exists || (is_string($rule) && str_starts_with($rule, 'exists:'))) {
                        $name = basename($file, '.php') . ".$attribute";
                        $this->assertSame([], array_diff(['bail', 'uuid'], array_slice($rules, 0, $position)), $name);
                        $checked[] = $name;
                    }
                }
            }
        }

        $this->assertSame([
            'AnnotationRequest.reference_id',
            'BookGenreRequest.genre_ids.*',
            'BookRequest.author_id',
            'BookRequest.publisher_id',
            'BookTagRequest.tag_ids.*',
            'ChapterRequest.book_id',
            'FigureRequest.chapter_id',
            'ParagraphRequest.chapter_id',
            'SentenceRequest.paragraph_id',
            'SeriesRequest.author_id',
            'SeriesRequest.book_ids.*',
        ], $checked);
    }
}
