<?php

namespace ThreeLeaf\Biblioteca\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Http\Requests\Concerns\ReadsUuidInput;
use ThreeLeaf\Biblioteca\Models\Author;

/**
 * The {@link Author} {@link FormRequest} class used to validate incoming requests.
 *
 * @mixin Author
 */
#[OA\Schema(
    title: 'AuthorRequest',
    description: 'Request body for creating or updating an author',
    required: ['first_name', 'last_name'],
    properties: [
        new OA\Property(
            property: 'first_name',
            type: 'string',
            description: 'First name of the author',
            example: 'John',
        ),
        new OA\Property(
            property: 'last_name',
            type: 'string',
            description: 'Last name of the author',
            example: 'Marsh',
        ),
        new OA\Property(
            property: 'biography',
            type: 'string',
            description: 'Short biography of the author',
            example: 'John Marsh is an accomplished author known for his contributions to modern literature.',
        ),
        new OA\Property(
            property: 'author_image_url',
            type: 'string',
            format: 'url',
            description: 'URL to the author\'s profile image',
            example: 'https://example.com/images/authors/john-marsh.jpg',
        ),
    ],
)]
class AuthorRequest extends FormRequest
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
     * @return array<string, mixed> The validation rules for the author request.
     */
    public function rules(): array
    {
        $firstName = $this->input('first_name');

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(Author::TABLE_NAME)
                    /* A closure binds the value as it is. Laravel can write a plain where() value into a rule
                       string and parse it back, which changes the meaning of quotes and backslashes. */
                    ->where(fn (Builder $query) => $query->where('first_name', is_string($firstName) ? $firstName : null))
                    /* The package routes name the parameter author_id; Route::apiResource() names it author. */
                    ->ignore(
                        $this->uuidRouteParameter('author_id') ?? $this->uuidRouteParameter('author'),
                        'author_id'
                    ),
            ],
            'biography' => ['nullable', 'string'],
            'author_image_url' => ['nullable', 'url', 'max:255'],
        ];
    }

    /**
     * This function returns custom validation error messages for the author request.
     *
     * @return array<string, string> An associative array where the keys are validation rule names and the values are custom error messages.
     * @noinspection PhpMissingParentCallCommonInspection
     */
    public function messages(): array
    {
        return [
            'last_name.unique' => 'An author with this first name and last name combination already exists.',
        ];
    }
}
