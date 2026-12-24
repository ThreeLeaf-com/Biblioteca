<?php

namespace ThreeLeaf\Biblioteca\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Models\Series;

/**
 * The {@link Series} {@link JsonResource} class used to shape API output.
 *
 * @mixin Series
 */
#[OA\Schema(
    schema: 'SeriesResource',
    properties: [
        new OA\Property(
            property: 'series_id',
            type: 'string',
            example: 'b1234567-89ab-cdef-0123-456789abcdef',
            description: 'UUID of the series',
        ),
        new OA\Property(
            property: 'title',
            type: 'string',
            example: 'Mystery Chronicles',
            description: 'Title of the series',
        ),
        new OA\Property(
            property: 'subtitle',
            type: 'string',
            example: 'The Complete Cases',
            description: 'Subtitle of the series',
        ),
        new OA\Property(
            property: 'description',
            type: 'string',
            example: 'A captivating series of mystery books.',
            description: 'Description of the series',
        ),
        new OA\Property(
            property: 'author',
            ref: '#/components/schemas/AuthorResource',
            description: 'The author associated with the series',
        ),
        new OA\Property(
            property: 'books',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/BookResource'),
            description: 'Books that are part of this series',
        ),
    ],
)]
class SeriesResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     *
     * @return array<string, mixed> The transformed series resource.
     */
    public function toArray(Request $request): array
    {
        return [
            'series_id' => $this->series_id,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'description' => $this->description,
            'author' => new AuthorResource($this->whenLoaded('author')),
            'books' => BookResource::collection($this->whenLoaded('books')),
        ];
    }
}
