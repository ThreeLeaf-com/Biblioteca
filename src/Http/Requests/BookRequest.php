<?php

namespace ThreeLeaf\Biblioteca\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Http\Requests\Concerns\ReadsUuidInput;
use ThreeLeaf\Biblioteca\Models\Author;
use ThreeLeaf\Biblioteca\Models\Book;
use ThreeLeaf\Biblioteca\Models\Publisher;

/**
 * The {@link Book} {@link FormRequest} class used to validate incoming requests.
 */
#[OA\Schema(
    schema: 'BookRequest',
    required: ['title', 'author_id', 'publisher_id'],
    properties: [
        new OA\Property(
            property: 'title',
            type: 'string',
            example: 'The Great Adventure',
            description: 'Title of the book',
        ),
        new OA\Property(
            property: 'author_id',
            type: 'string',
            format: 'uuid',
            example: 'f7f9d3e0-434b-11ed-b878-0242ac120002',
            description: 'ID of the author of the book',
        ),
        new OA\Property(
            property: 'publisher_id',
            type: 'string',
            format: 'uuid',
            example: 'a1b2c3d4-434b-11ed-b878-0242ac120002',
            description: 'ID of the publisher of the book',
        ),
        new OA\Property(
            property: 'published_date',
            type: 'string',
            format: 'date',
            example: '2023-10-07',
            description: 'Published date of the book',
        ),
        new OA\Property(
            property: 'edition',
            type: 'string',
            example: 'First',
            description: 'Edition of the book',
        ),
        new OA\Property(property: 'locale', type: 'string', example: 'en', description: 'Locale of the book'),
        new OA\Property(
            property: 'suggested_citation',
            type: 'string',
            example: 'Doe, J. (2023). The Great Adventure.',
            description: 'Suggested citation for the book',
        ),
        new OA\Property(
            property: 'cover_image_url',
            type: 'string',
            example: 'http://example.com/cover.jpg',
            description: 'URL of the book\'s cover image',
        ),
        new OA\Property(
            property: 'summary',
            type: 'string',
            example: 'An intriguing tale of mystery and discovery.',
            description: 'Summary of the book',
        ),
        new OA\Property(
            property: 'number_in_series',
            type: 'integer',
            example: 1,
            description: 'Must be an integer, but is not stored and not returned. The order of the books in a series is set with the book_ids of the series',
        ),
    ],
)]
class BookRequest extends FormRequest
{
    use ReadsUuidInput;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool True if the user is authorized, otherwise false.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed> The validation rules for the book request.
     */
    public function rules(): array
    {
        return [
            'title' => [
                'required',
                'string',
                'max:255',
                Rule::unique(Book::TABLE_NAME)
                    ->where('author_id', $this->uuidInput('author_id'))
                    ->where('publisher_id', $this->uuidInput('publisher_id'))
                    /* The package routes name the parameter book_id; Route::apiResource() names it book. */
                    ->ignore(
                        $this->uuidRouteParameter('book_id') ?? $this->uuidRouteParameter('book'),
                        'book_id'
                    ),
            ],
            'author_id' => ['bail', 'required', 'uuid', 'exists:' . Author::TABLE_NAME . ',author_id'],
            'publisher_id' => ['bail', 'required', 'uuid', 'exists:' . Publisher::TABLE_NAME . ',publisher_id'],
            'published_date' => ['nullable', 'date'],
            'edition' => ['nullable', 'string', 'max:100'],
            'locale' => ['nullable', 'string', 'max:10'],
            'suggested_citation' => ['nullable', 'string'],
            'cover_image_url' => ['nullable', 'url'],
            'summary' => ['nullable', 'string'],
            'number_in_series' => ['nullable', 'integer'],
        ];
    }

    /**
     * Get the custom validation messages for the composite unique key.
     *
     * @return array<string, string> The messages, keyed by attribute and rule.
     * @noinspection PhpMissingParentCallCommonInspection
     */
    public function messages(): array
    {
        return [
            'title.unique' => 'A book with this title, author and publisher already exists.',
        ];
    }
}
