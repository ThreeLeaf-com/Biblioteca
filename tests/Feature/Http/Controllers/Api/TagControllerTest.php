<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\Biblioteca\Http\Resources\TagResource;
use ThreeLeaf\Biblioteca\Models\Tag;
use PHPUnit\Framework\Attributes\TestWith;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use ThreeLeaf\Biblioteca\Http\Controllers\Api\TagController;
use PHPUnit\Framework\Attributes\Test;

/** Test {@link TagController}. */
class TagControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    /**
     * {@link TagController::index()}.
     * @see {@link TagResource::collection()}
     */
    #[Test]
    public function indexTag(): void
    {
        $tags = Tag::factory()->count(3)->create();

        $expectedData = TagResource::collection($tags)->response()->getData(true);

        $response = $this->getJson(route('tags.index'));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link TagController::store()}.
     * @see {@link TagRequest::rules()}
     * @see {@link TagResource::toArray()}
     */
    #[Test]
    public function storeTag(): void
    {
        $data = [
            'name' => $this->faker->regexify('[A-Za-z0-9]{20}'),
        ];

        $response = $this->postJson(route('tags.store'), $data);
        $response->assertStatus(HttpCodes::HTTP_CREATED);

        $tag = Tag::latest()->first();
        $expectedData = (new TagResource($tag))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Tag::TABLE_NAME, $data);
    }

    /**
     * {@link TagController::show()}.
     * @see {@link TagResource::toArray()}
     */
    #[Test]
    public function showTag(): void
    {
        $tag = Tag::factory()->create();

        $expectedData = (new TagResource($tag))->response()->getData(true);

        $response = $this->getJson(route('tags.show', $tag->tag_id));

        $response->assertStatus(HttpCodes::HTTP_OK)
            ->assertJson($expectedData);
    }

    /**
     * {@link TagController::update()}.
     * @see {@link TagRequest::rules()}
     * @see {@link TagResource::toArray()}
     */
    #[Test]
    public function updateTag(): void
    {
        $tag = Tag::factory()->create(['name' => 'Original Tag']);
        $updatedData = [
            'name' => 'Updated Tag Name',
        ];

        $response = $this->putJson(route('tags.update', $tag->tag_id), $updatedData);
        $response->assertStatus(HttpCodes::HTTP_OK);

        $tag->refresh();
        $expectedData = (new TagResource($tag))->response()->getData(true);

        $response->assertJson($expectedData);
        $this->assertDatabaseHas(Tag::TABLE_NAME, $updatedData);
    }

    /** {@link TagController::destroy()}. */
    #[Test]
    public function destroyTag(): void
    {
        $tag = Tag::factory()->create();

        $response = $this->deleteJson(route('tags.destroy', $tag->tag_id));

        $response->assertStatus(HttpCodes::HTTP_NO_CONTENT);
        $this->assertDatabaseMissing(Tag::TABLE_NAME, [
            'tag_id' => $tag->tag_id,
        ]);
    }

    /**
     * {@link TagController::store()} rejects a name that is in use.
     * @see {@link TagRequest::rules()}
     */
    #[Test]
    public function storeDuplicateTagIsRejected(): void
    {
        $existing = Tag::factory()->create();

        $this->postJson(route('tags.store'), ['name' => $existing->name])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['name']);
        $this->assertDatabaseCount(Tag::TABLE_NAME, 1);
    }

    /**
     * {@link TagController::store()} rejects a name that is not a string before any query uses it.
     * @see {@link TagRequest::rules()}
     */
    #[Test]
    public function storeTagWithArrayNameIsRejected(): void
    {
        DB::enableQueryLog();

        $this->postJson(route('tags.store'), ['name' => ['Fiction']])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['name']);

        $this->assertSame([], DB::getQueryLog());
    }

    /**
     * {@link TagController::update()} accepts the tag's own name and rejects the name of a different tag, on the
     * package route and on a resource route, where the parameter is named <code>tag</code>.
     * @see {@link TagRequest::rules()}
     */
    #[Test]
    #[TestWith(['api/tags'])]
    #[TestWith(['resource/tags'])]
    public function updateTagChecksOnlyOtherTags(string $path): void
    {
        Route::apiResource('resource/tags', TagController::class);
        $existing = Tag::factory()->create(['name' => 'First']);
        $tag = Tag::factory()->create(['name' => 'Second']);

        $this->putJson("$path/$tag->tag_id", ['name' => 'Second'])
            ->assertStatus(HttpCodes::HTTP_OK);
        $this->putJson("$path/$tag->tag_id", ['name' => $existing->name])
            ->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY)
            ->assertJsonValidationErrors(['name']);
        $this->assertDatabaseHas(Tag::TABLE_NAME, ['tag_id' => $tag->tag_id, 'name' => 'Second']);
    }
}
