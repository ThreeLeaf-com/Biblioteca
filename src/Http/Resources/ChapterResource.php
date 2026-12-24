<?php

namespace ThreeLeaf\Biblioteca\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Models\Chapter;

/**
 * The {@link Chapter} {@link JsonResource} class used to shape API output.
 *
 * This resource provides a structured representation of a chapter, including
 * its key attributes like title, summary, and related paragraphs and figures.
 *
 * @mixin Chapter
 */
#[OA\Schema(
    schema: 'ChapterResource',
    required: ['chapter_id', 'book_id', 'chapter_number', 'title', 'summary', 'content', 'chapter_image_url'],
    properties: [
        new OA\Property(
            property: 'chapter_id',
            type: 'string',
            example: 'b1234567-89ab-cdef-0123-456789abcdef',
            description: 'UUID of the chapter',
        ),
        new OA\Property(
            property: 'book_id',
            type: 'string',
            example: 'f7f9d3e0-434b-11ed-b878-0242ac120002',
            description: 'UUID of the associated book',
        ),
        new OA\Property(
            property: 'chapter_number',
            oneOf: [new OA\Schema(type: 'integer'), new OA\Schema(type: 'string', pattern: '^\d+$')],
            example: 1,
            description: 'Number of the chapter in the book. A string only after a create or an update that sent a string of digits for a chapter without content',
        ),
        new OA\Property(
            property: 'title',
            type: 'string',
            example: 'The Mysterious Beginning',
            description: 'Title of the chapter',
            nullable: true,
        ),
        new OA\Property(
            property: 'summary',
            type: 'string',
            example: 'This chapter introduces the main mystery.',
            description: 'A brief summary of the chapter',
            nullable: true,
        ),
        new OA\Property(
            property: 'content',
            type: 'string',
            example: 'This is a paragraph.',
            description: 'The chapter content',
            nullable: true,
        ),
        new OA\Property(
            property: 'chapter_image_url',
            type: 'string',
            example: 'https://example.com/chapter1.jpg',
            description: 'URL of the chapter’s image',
            nullable: true,
        ),
        new OA\Property(
            property: 'paragraphs',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/ParagraphResource'),
            description: 'Paragraphs in this chapter. The package endpoints do not return this key. It is present only when the host application has loaded the relation',
        ),
    ],
)]
class ChapterResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     *
     * @return array<string, mixed> The transformed chapter resource.
     */
    public function toArray(Request $request): array
    {
        return [
            'chapter_id' => $this->chapter_id,
            'book_id' => $this->book_id,
            'chapter_number' => $this->chapter_number,
            'title' => $this->title,
            'summary' => $this->summary,
            'content' => $this->content,
            'chapter_image_url' => $this->chapter_image_url,
            'paragraphs' => ParagraphResource::collection($this->whenLoaded('paragraphs')),
        ];
    }
}
