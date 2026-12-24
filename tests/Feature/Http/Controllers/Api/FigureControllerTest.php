<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Resources\FigureResource;
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Models\Figure;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/** Test {@link FigureController}. */
class FigureControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    /**
     * {@link FigureController::index()}.
     * @see {@link FigureResource::collection()}
     */
    #[Test]
    public function indexFigure(): void
    {
        $figures = Figure::factory()->count(3)->create();

        $expectedData = FigureResource::collection($figures)->response()->getData(true);

        $response = $this->getJson(route('figures.index'));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link FigureController::store()}.
     * @see {@link FigureRequest::rules()}
     * @see {@link FigureResource::toArray()}
     */
    #[Test]
    public function storeFigure(): void
    {
        $chapter = Chapter::factory()->create();
        $data = [
            'chapter_id' => $chapter->chapter_id,
            'figure_label' => $this->faker->lexify('Fig ???'),
            'caption' => $this->faker->sentence(),
            'image_url' => $this->faker->imageUrl(),
            'description' => $this->faker->paragraph(),
        ];

        $response = $this->postJson(route('figures.store'), $data);
        $response->assertStatus(HttpCodes::HTTP_CREATED);

        $figure = Figure::latest()->first();
        $expectedData = (new FigureResource($figure))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Figure::TABLE_NAME, $data);
    }

    /**
     * {@link FigureController::show()}.
     * @see {@link FigureResource::toArray()}
     */
    #[Test]
    public function showFigure(): void
    {
        $figure = Figure::factory()->create();

        $expectedData = (new FigureResource($figure))->response()->getData(true);

        $response = $this->getJson(route('figures.show', $figure->figure_id));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link FigureController::update()}.
     * @see {@link FigureRequest::rules()}
     * @see {@link FigureResource::toArray()}
     */
    #[Test]
    public function updateFigure(): void
    {
        $figure = Figure::factory()->create(['caption' => 'Original Caption']);
        $updatedData = [
            'chapter_id' => $figure->chapter_id,
            'figure_label' => $this->faker->lexify('Fig ???'),
            'caption' => 'Updated Caption',
            'image_url' => $this->faker->imageUrl(),
            'description' => $this->faker->paragraph(),
        ];

        $response = $this->putJson(route('figures.update', $figure->figure_id), $updatedData);
        $response->assertStatus(HttpCodes::HTTP_OK);

        $figure->refresh();
        $expectedData = (new FigureResource($figure))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Figure::TABLE_NAME, $updatedData);
    }

    /**
     * {@link FigureController::destroy()}.
     */
    #[Test]
    public function destroyFigure(): void
    {
        $figure = Figure::factory()->create();

        $response = $this->deleteJson(route('figures.destroy', $figure->figure_id));

        $response->assertStatus(HttpCodes::HTTP_NO_CONTENT);
        $this->assertDatabaseMissing(Figure::TABLE_NAME, [
            'figure_id' => $figure->figure_id,
        ]);
    }

    /**
     * {@link FigureController::store()} and {@link FigureController::update()} reject a chapter ID that is not a UUID
     * string before any query uses it. A database with a native UUID type fails on such a query; SQLite does not.
     * @see {@link FigureRequest::rules()}
     */
    #[Test]
    #[TestWith(['not-a-uuid'])]
    #[TestWith([['not-a-uuid']])]
    public function invalidChapterIdIsRejectedBeforeAnyQuery(string|array $chapterId): void
    {
        $figure = Figure::factory()->create();
        $data = [...$figure->only($figure->getFillable()), 'chapter_id' => $chapterId];

        foreach (['post' => route('figures.store'), 'put' => route('figures.update', $figure)] as $method => $url) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->json($method, $url, $data)
                ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
                ->assertJsonValidationErrors(['chapter_id']);

            $this->assertNotContains('not-a-uuid', array_merge(...array_column(DB::getQueryLog(), 'bindings')));
        }
    }
}
