<?php

namespace ThreeLeaf\Biblioteca\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Models\Book;

/**
 * The {@link Book} {@link JsonResource} class used to shape API output.
 *
 * @mixin Book
 */
#[OA\Schema(
    schema: 'BookResource',
    required: [
        'book_id',
        'title',
        'published_date',
        'edition',
        'locale',
        'suggested_citation',
        'cover_image_url',
        'summary',
    ],
    properties: [
        new OA\Property(
            property: 'book_id',
            type: 'string',
            example: 'b1234567-89ab-cdef-0123-456789abcdef',
            description: 'UUID of the book',
        ),
        new OA\Property(
            property: 'title',
            type: 'string',
            example: 'The Great Adventure',
            description: 'Title of the book',
        ),
        new OA\Property(
            property: 'author',
            allOf: [new OA\Schema(ref: '#/components/schemas/AuthorResource')],
            description: 'Author of the book. Present in the responses that list or show books; absent after a create or an update, and in the books of a series',
        ),
        new OA\Property(
            property: 'publisher',
            type: 'object',
            allOf: [new OA\Schema(ref: '#/components/schemas/PublisherResource')],
            nullable: true,
            description: 'Publisher of the book, or null. Present in the responses that list or show books; absent after a create or an update, and in the books of a series',
        ),
        new OA\Property(
            property: 'series',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/SeriesResource'),
            description: 'Series to which the book belongs. Present in the responses that list or show books; absent after a create or an update, and in the books of a series',
        ),
        new OA\Property(
            property: 'published_date',
            type: 'string',
            format: 'date',
            example: '2023-10-07',
            description: 'Published date of the book',
            nullable: true,
        ),
        new OA\Property(
            property: 'edition',
            type: 'string',
            example: 'First',
            description: 'Edition of the book',
            nullable: true,
        ),
        new OA\Property(property: 'locale', type: 'string', example: 'en', description: 'Locale of the book', nullable: true),
        new OA\Property(
            property: 'suggested_citation',
            type: 'string',
            example: 'Doe, J. (2023). The Great Adventure.',
            description: 'Suggested citation for the book',
            nullable: true,
        ),
        new OA\Property(
            property: 'cover_image_url',
            type: 'string',
            example: 'http://example.com/cover.jpg',
            description: 'URL of the book\'s cover image',
            nullable: true,
        ),
        new OA\Property(
            property: 'summary',
            type: 'string',
            example: 'An intriguing tale of mystery and discovery.',
            description: 'Summary of the book',
            nullable: true,
        ),
        new OA\Property(
            property: 'tags',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/TagResource'),
            description: 'Tags associated with the book. Present in the responses that list or show books; absent after a create or an update, and in the books of a series',
        ),
        new OA\Property(
            property: 'genres',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/GenreResource'),
            description: 'Genres associated with the book. Present in the responses that list or show books; absent after a create or an update, and in the books of a series',
        ),
        new OA\Property(
            property: 'chapters',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/ChapterResource'),
            description: 'Chapters of the book. The package endpoints do not return this key. It is present only when the host application has loaded the relation',
        ),
    ],
)]
class BookResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     *
     * @return array<string, mixed> The transformed book resource.
     */
    public function toArray(Request $request)
    {
        return [
            'book_id' => $this->book_id,
            'title' => $this->title,
            'author' => new AuthorResource($this->whenLoaded('author')),
            'publisher' => new PublisherResource($this->whenLoaded('publisher')),
            'series' => SeriesResource::collection($this->whenLoaded('series')),
            'published_date' => $this->published_date?->toDateString(),
            'edition' => $this->edition,
            'locale' => $this->locale,
            'suggested_citation' => $this->suggested_citation,
            'cover_image_url' => $this->cover_image_url,
            'summary' => $this->summary,
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'genres' => GenreResource::collection($this->whenLoaded('genres')),
            'chapters' => ChapterResource::collection($this->whenLoaded('chapters')),
        ];
    }
}
