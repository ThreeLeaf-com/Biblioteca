<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Resources\ParagraphResource;
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Models\Paragraph;
use PHPUnit\Framework\Attributes\TestWith;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use ThreeLeaf\Biblioteca\Http\Controllers\Api\ParagraphController;
use PHPUnit\Framework\Attributes\Test;

/** Test {@link ParagraphController}. */
class ParagraphControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    /**
     * {@link ParagraphController::index()}.
     * @see {@link ParagraphResource::collection()}
     */
    #[Test]
    public function indexParagraph(): void
    {
        $paragraphs = Paragraph::factory()->count(3)->create();

        $expectedData = ParagraphResource::collection($paragraphs)->response()->getData(true);

        $response = $this->getJson(route('paragraphs.index'));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link ParagraphController::store()}.
     * @see {@link ParagraphRequest::rules()}
     * @see {@link ParagraphResource::toArray()}
     */
    #[Test]
    public function storeParagraph(): void
    {
        $chapter = Chapter::factory()->create();
        $data = [
            'chapter_id' => $chapter->chapter_id,
            'paragraph_number' => $this->faker->unique()->numberBetween(1, 1000),
            'content' => $this->faker->paragraph(),
        ];

        $response = $this->postJson(route('paragraphs.store'), $data);
        $response->assertStatus(HttpCodes::HTTP_CREATED);

        $paragraph = Paragraph::latest()->first();
        $expectedData = (new ParagraphResource($paragraph))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Paragraph::TABLE_NAME, $data);
    }

    /**
     * {@link ParagraphController::show()}.
     * @see {@link ParagraphResource::toArray()}
     */
    #[Test]
    public function showParagraph(): void
    {
        $paragraph = Paragraph::factory()->create();

        $expectedData = (new ParagraphResource($paragraph))->response()->getData(true);

        $response = $this->getJson(route('paragraphs.show', $paragraph->paragraph_id));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link ParagraphController::update()}.
     * @see {@link ParagraphRequest::rules()}
     * @see {@link ParagraphResource::toArray()}
     */
    #[Test]
    public function updateParagraph(): void
    {
        $paragraph = Paragraph::factory()->create(['content' => 'Original content']);
        $updatedData = [
            'chapter_id' => $paragraph->chapter_id,
            'paragraph_number' => $this->faker->unique()->numberBetween(1, 1000),
            'content' => 'Updated paragraph content',
        ];

        $response = $this->putJson(route('paragraphs.update', $paragraph->paragraph_id), $updatedData);
        $response->assertStatus(HttpCodes::HTTP_OK);

        $paragraph->refresh();
        $expectedData = (new ParagraphResource($paragraph))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Paragraph::TABLE_NAME, $updatedData);
    }

    /**
     * {@link ParagraphController::destroy()}.
     */
    #[Test]
    public function destroyParagraph(): void
    {
        $paragraph = Paragraph::factory()->create();

        $response = $this->deleteJson(route('paragraphs.destroy', $paragraph->paragraph_id));

        $response->assertStatus(HttpCodes::HTTP_NO_CONTENT);
        $this->assertDatabaseMissing(Paragraph::TABLE_NAME, [
            'paragraph_id' => $paragraph->paragraph_id,
        ]);
    }

    /**
     * {@link ParagraphController::store()} rejects a number that the chapter already uses, and accepts it for a
     * different chapter.
     * @see {@link ParagraphRequest::rules()}
     */
    #[Test]
    public function storeDuplicateParagraphIsRejected(): void
    {
        $existing = Paragraph::factory()->create(['paragraph_number' => 1]);
        $data = ['paragraph_number' => 1, 'content' => 'Text.'];

        $this->postJson(route('paragraphs.store'), ['chapter_id' => $existing->chapter_id, ...$data])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['paragraph_number' => 'This chapter already has a paragraph with this number.']);
        $this->postJson(route('paragraphs.store'), ['chapter_id' => Chapter::factory()->create()->chapter_id, ...$data])
            ->assertStatus(HttpCodes::HTTP_CREATED);
    }

    /**
     * {@link ParagraphController::update()} accepts the paragraph's own number and rejects the number of a different
     * paragraph, on the package route and on a resource route, where the parameter is named <code>paragraph</code>.
     * @see {@link ParagraphRequest::rules()}
     */
    #[Test]
    #[TestWith(['api/paragraphs'])]
    #[TestWith(['resource/paragraphs'])]
    public function updateParagraphChecksOnlyOtherParagraphs(string $path): void
    {
        Route::apiResource('resource/paragraphs', ParagraphController::class);
        $existing = Paragraph::factory()->create(['paragraph_number' => 1]);
        $paragraph = Paragraph::factory()->create(['chapter_id' => $existing->chapter_id, 'paragraph_number' => 2]);
        $data = ['chapter_id' => $existing->chapter_id, 'content' => 'New text.'];

        $this->putJson("$path/$paragraph->paragraph_id", ['paragraph_number' => 2, ...$data])
            ->assertStatus(HttpCodes::HTTP_OK)
            ->assertJsonPath('data.content', 'New text.');
        $this->putJson("$path/$paragraph->paragraph_id", ['paragraph_number' => 1, ...$data])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['paragraph_number']);
        $this->assertDatabaseHas(Paragraph::TABLE_NAME, ['paragraph_id' => $paragraph->paragraph_id, 'paragraph_number' => 2]);
    }

    /**
     * {@link ParagraphController::store()} rejects a chapter ID that is not a UUID string before any query uses it. A
     * database with a native UUID type fails on such a query; SQLite does not.
     * @see {@link ParagraphRequest::rules()}
     */
    #[Test]
    public function storeParagraphWithInvalidChapterIdIsRejected(): void
    {
        foreach ([['not-a-uuid'], 'not-a-uuid'] as $chapterId) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->postJson(route('paragraphs.store'), ['chapter_id' => $chapterId, 'paragraph_number' => 1, 'content' => 'Text.'])
                ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
                ->assertJsonValidationErrors(['chapter_id']);

            $this->assertNotContains('not-a-uuid', array_merge(...array_column(DB::getQueryLog(), 'bindings')));
        }
    }
}
