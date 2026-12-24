<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Resources\SentenceResource;
use ThreeLeaf\Biblioteca\Models\Paragraph;
use ThreeLeaf\Biblioteca\Models\Sentence;
use PHPUnit\Framework\Attributes\TestWith;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use ThreeLeaf\Biblioteca\Http\Controllers\Api\SentenceController;
use PHPUnit\Framework\Attributes\Test;

/** Test {@link SentenceController}. */
class SentenceControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    /**
     * {@link SentenceController::index()}.
     * @see {@link SentenceResource::collection()}
     */
    #[Test]
    public function indexSentence(): void
    {
        $sentences = Sentence::factory()->count(3)->create();

        $expectedData = SentenceResource::collection($sentences)->response()->getData(true);

        $response = $this->getJson(route('sentences.index'));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link SentenceController::store()}.
     * @see {@link SentenceRequest::rules()}
     * @see {@link SentenceResource::toArray()}
     */
    #[Test]
    public function storeSentence(): void
    {
        $paragraph = Paragraph::factory()->create();
        $data = [
            'paragraph_id' => $paragraph->paragraph_id,
            'sentence_number' => $this->faker->unique()->numberBetween(1, 1000),
            'content' => $this->faker->sentence(),
        ];

        $response = $this->postJson(route('sentences.store'), $data);
        $response->assertStatus(HttpCodes::HTTP_CREATED);

        $sentence = Sentence::latest()->first();
        $expectedData = (new SentenceResource($sentence))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Sentence::TABLE_NAME, $data);
    }

    /**
     * {@link SentenceController::show()}.
     * @see {@link SentenceResource::toArray()}
     */
    #[Test]
    public function showSentence(): void
    {
        $sentence = Sentence::factory()->create();

        $expectedData = (new SentenceResource($sentence))->response()->getData(true);

        $response = $this->getJson(route('sentences.show', $sentence->sentence_id));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link SentenceController::update()}.
     * @see {@link SentenceRequest::rules()}
     * @see {@link SentenceResource::toArray()}
     */
    #[Test]
    public function updateSentence(): void
    {
        $sentence = Sentence::factory()->create(['content' => 'Original Content']);
        $updatedData = [
            'paragraph_id' => $sentence->paragraph_id,
            'sentence_number' => $this->faker->unique()->numberBetween(1, 1000),
            'content' => 'Updated sentence content.',
        ];

        $response = $this->putJson(route('sentences.update', $sentence->sentence_id), $updatedData);
        $response->assertStatus(HttpCodes::HTTP_OK);

        $sentence->refresh();
        $expectedData = (new SentenceResource($sentence))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Sentence::TABLE_NAME, $updatedData);
    }

    /** {@link SentenceController::destroy()}. */
    #[Test]
    public function destroySentence(): void
    {
        $sentence = Sentence::factory()->create();

        $response = $this->deleteJson(route('sentences.destroy', $sentence->sentence_id));

        $response->assertStatus(HttpCodes::HTTP_NO_CONTENT);
        $this->assertDatabaseMissing(Sentence::TABLE_NAME, [
            'sentence_id' => $sentence->sentence_id,
        ]);
    }

    /**
     * {@link SentenceController::store()} rejects a number that the paragraph already uses, and accepts it for a
     * different paragraph.
     * @see {@link SentenceRequest::rules()}
     */
    #[Test]
    public function storeDuplicateSentenceIsRejected(): void
    {
        $existing = Sentence::factory()->create(['sentence_number' => 1]);
        $data = ['sentence_number' => 1, 'content' => 'Text.'];

        $this->postJson(route('sentences.store'), ['paragraph_id' => $existing->paragraph_id, ...$data])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['sentence_number' => 'This paragraph already has a sentence with this number.']);
        $this->postJson(route('sentences.store'), ['paragraph_id' => Paragraph::factory()->create()->paragraph_id, ...$data])
            ->assertStatus(HttpCodes::HTTP_CREATED);
    }

    /**
     * {@link SentenceController::update()} accepts the sentence's own number and rejects the number of a different
     * sentence, on the package route and on a resource route, where the parameter is named <code>sentence</code>.
     * @see {@link SentenceRequest::rules()}
     */
    #[Test]
    #[TestWith(['api/sentences'])]
    #[TestWith(['resource/sentences'])]
    public function updateSentenceChecksOnlyOtherSentences(string $path): void
    {
        Route::apiResource('resource/sentences', SentenceController::class);
        $existing = Sentence::factory()->create(['sentence_number' => 1]);
        $sentence = Sentence::factory()->create(['paragraph_id' => $existing->paragraph_id, 'sentence_number' => 2]);
        $data = ['paragraph_id' => $existing->paragraph_id, 'content' => 'New text.'];

        $this->putJson("$path/$sentence->sentence_id", ['sentence_number' => 2, ...$data])
            ->assertStatus(HttpCodes::HTTP_OK)
            ->assertJsonPath('data.content', 'New text.');
        $this->putJson("$path/$sentence->sentence_id", ['sentence_number' => 1, ...$data])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['sentence_number']);
        $this->assertDatabaseHas(Sentence::TABLE_NAME, ['sentence_id' => $sentence->sentence_id, 'sentence_number' => 2]);
    }

    /**
     * {@link SentenceController::store()} rejects a paragraph ID that is not a UUID string before any query uses it. A
     * database with a native UUID type fails on such a query; SQLite does not.
     * @see {@link SentenceRequest::rules()}
     */
    #[Test]
    public function storeSentenceWithInvalidParagraphIdIsRejected(): void
    {
        foreach ([['not-a-uuid'], 'not-a-uuid'] as $paragraphId) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->postJson(route('sentences.store'), ['paragraph_id' => $paragraphId, 'sentence_number' => 1, 'content' => 'Text.'])
                ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
                ->assertJsonValidationErrors(['paragraph_id']);

            $this->assertNotContains('not-a-uuid', array_merge(...array_column(DB::getQueryLog(), 'bindings')));
        }
    }
}
