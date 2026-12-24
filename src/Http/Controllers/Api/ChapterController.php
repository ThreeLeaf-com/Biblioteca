<?php

namespace ThreeLeaf\Biblioteca\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use ThreeLeaf\Biblioteca\Http\Controllers\Controller;
use ThreeLeaf\Biblioteca\Http\Requests\ChapterRequest;
use ThreeLeaf\Biblioteca\Http\Resources\ChapterResource;
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Services\ChapterService;

/**
 * Controller for {@link Chapter}.
 */
#[OA\Tag(name: 'Biblioteca/Chapters', description: 'API Endpoints for managing Chapters in Biblioteca')]
class ChapterController extends Controller
{

    public function __construct(
        private readonly ChapterService $chapterService,
    )
    {
    }

    /**
     * Display a listing of the chapters.
     *
     * An invalid <code>bookId</code> must not reach the query, because a database with a native UUID type fails on it.
     *
     * @param Request $request The request object
     *
     * @return ResourceCollection<ChapterResource> The {@link ChapterResource}
     */
    #[OA\Get(
        path: '/api/chapters',
        summary: 'Get a list of chapters',
        tags: ['Biblioteca/Chapters'],
        parameters: [
            new OA\Parameter(
                name: 'bookId',
                in: 'query',
                description: 'ID of the book. Without it, the list has the chapters of all books. An ID that no book has gives an empty list',
                schema: new OA\Schema(type: 'string', format: 'uuid'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    required: ['data'],
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/ChapterResource'),
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 422, description: 'Validation failed'),
        ],
    )]
    public function index(Request $request): ResourceCollection
    {
        /* Only the query string: a value in a body does not filter the list. */
        $filter = Validator::make($request->query(), ['bookId' => ['nullable', 'uuid']])->validate();
        $chapters = $this->chapterService->getAll($filter['bookId'] ?? null);

        return ChapterResource::collection($chapters);
    }

    /**
     * Store a newly created chapter in storage.
     *
     * @param ChapterRequest $request The chapter request
     *
     * @return JsonResponse The {@link ChapterResource}
     */
    #[OA\Post(
        path: '/api/chapters',
        summary: 'Create a new chapter',
        tags: ['Biblioteca/Chapters'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChapterRequest'),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Chapter created successfully',
                content: new OA\JsonContent(
                    required: ['data'],
                    properties: [new OA\Property(property: 'data', ref: '#/components/schemas/ChapterResource')],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 422, description: 'Validation failed'),
        ],
    )]
    public function store(ChapterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $chapter = $this->chapterService->create($data);

        return (new ChapterResource($chapter))
            ->response()
            ->setStatusCode(HttpCodes::HTTP_CREATED);
    }

    /**
     * Display the specified chapter.
     *
     * @param string $chapter_id The chapter ID.
     *
     * @return JsonResource The {@link ChapterResource}
     */
    #[OA\Get(
        path: '/api/chapters/{chapter_id}',
        summary: 'Get a specific chapter by ID',
        tags: ['Biblioteca/Chapters'],
        parameters: [
            new OA\Parameter(
                name: 'chapter_id',
                in: 'path',
                required: true,
                description: 'ID of the chapter',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    required: ['data'],
                    properties: [new OA\Property(property: 'data', ref: '#/components/schemas/ChapterResource')],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 404, description: 'Chapter not found'),
        ],
    )]
    public function show(string $chapter_id): JsonResource
    {
        $chapter = $this->findByUrlId(Chapter::query(), $chapter_id);

        return new ChapterResource($chapter);
    }

    /**
     * Update an existing chapter in storage.
     *
     * @param ChapterRequest $request    The validated request containing the updated chapter data.
     * @param string         $chapter_id The chapter ID.
     *
     * @return JsonResource The {@link ChapterResource}
     */
    #[OA\Put(
        path: '/api/chapters/{chapter_id}',
        summary: 'Update an existing chapter',
        tags: ['Biblioteca/Chapters'],
        parameters: [
            new OA\Parameter(
                name: 'chapter_id',
                in: 'path',
                required: true,
                description: 'ID of the chapter',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChapterRequest'),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Chapter updated successfully',
                content: new OA\JsonContent(
                    required: ['data'],
                    properties: [new OA\Property(property: 'data', ref: '#/components/schemas/ChapterResource')],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 404, description: 'Chapter not found'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ],
    )]
    public function update(ChapterRequest $request, string $chapter_id): JsonResource
    {
        $chapter = $this->findByUrlId(Chapter::query(), $chapter_id);
        $data = $request->validated();
        $chapter = $this->chapterService->update($chapter, $data);

        return new ChapterResource($chapter);
    }

    /**
     * Remove the specified chapter from storage.
     *
     * @param string $chapter_id The chapter ID.
     *
     * @return JsonResponse A JSON response with HTTP status code 204 (No Content) indicating successful deletion.
     */
    #[OA\Delete(
        path: '/api/chapters/{chapter_id}',
        summary: 'Delete a specific chapter',
        tags: ['Biblioteca/Chapters'],
        parameters: [
            new OA\Parameter(
                name: 'chapter_id',
                in: 'path',
                required: true,
                description: 'ID of the chapter',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Chapter deleted successfully'),
            new OA\Response(response: 404, description: 'Chapter not found'),
        ],
    )]
    public function destroy(string $chapter_id): JsonResponse
    {
        $this->requireUuid(Chapter::class, $chapter_id);
        $chapter = $this->chapterService->findOrFail($chapter_id);
        $this->chapterService->delete($chapter);

        return response()->json(null, HttpCodes::HTTP_NO_CONTENT);
    }
}
