<?php

namespace ThreeLeaf\Biblioteca\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Http\Requests\Concerns\ReadsUuidInput;
use ThreeLeaf\Biblioteca\Models\Chapter;
use ThreeLeaf\Biblioteca\Models\Paragraph;

/**
 * The {@link Paragraph} {@link FormRequest} class used to validate incoming requests.
 *
 * @mixin Paragraph
 */
#[OA\Schema(
    schema: 'ParagraphRequest',
    required: ['chapter_id', 'paragraph_number', 'content'],
    properties: [
        new OA\Property(
            property: 'chapter_id',
            type: 'string',
            example: 'f7f9d3e0-434b-11ed-b878-0242ac120002',
            description: 'UUID of the associated chapter',
        ),
        new OA\Property(
            property: 'paragraph_number',
            type: 'integer',
            example: 1,
            description: 'Number of the paragraph in the chapter',
        ),
        new OA\Property(
            property: 'content',
            type: 'string',
            example: 'This is the first paragraph of the chapter.',
            description: 'Content of the paragraph',
        ),
    ],
)]
class ParagraphRequest extends FormRequest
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
     * @return array<string, mixed> The validation rules for the paragraph request.
     */
    public function rules(): array
    {
        return [
            'chapter_id' => ['bail', 'required', 'uuid', 'exists:' . Chapter::TABLE_NAME . ',chapter_id'],
            'paragraph_number' => [
                'bail',
                'required',
                'integer',
                'min:1',
                Rule::unique(Paragraph::TABLE_NAME)
                    ->where('chapter_id', $this->uuidInput('chapter_id'))
                    /* The package routes name the parameter paragraph_id; Route::apiResource() names it paragraph. */
                    ->ignore(
                        $this->uuidRouteParameter('paragraph_id') ?? $this->uuidRouteParameter('paragraph'),
                        'paragraph_id'
                    ),
            ],
            'content' => ['required', 'string'],
        ];
    }

    /**
     * Get the custom validation message for the composite unique key.
     *
     * @return array<string, string> The message, keyed by attribute and rule.
     * @noinspection PhpMissingParentCallCommonInspection
     */
    public function messages(): array
    {
        return [
            'paragraph_number.unique' => 'This chapter already has a paragraph with this number.',
        ];
    }
}
