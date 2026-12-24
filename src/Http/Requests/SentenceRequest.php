<?php

namespace ThreeLeaf\Biblioteca\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Http\Requests\Concerns\ReadsUuidInput;
use ThreeLeaf\Biblioteca\Models\Paragraph;
use ThreeLeaf\Biblioteca\Models\Sentence;

/**
 * The {@link Sentence} {@link FormRequest} class used to validate incoming requests.
 *
 * @mixin Sentence
 */
#[OA\Schema(
    schema: 'SentenceRequest',
    required: ['paragraph_id', 'sentence_number', 'content'],
    properties: [
        new OA\Property(
            property: 'paragraph_id',
            type: 'string',
            example: 'f7f9d3e0-434b-11ed-b878-0242ac120002',
            description: 'UUID of the associated paragraph',
        ),
        new OA\Property(
            property: 'sentence_number',
            type: 'integer',
            example: 1,
            description: 'Number of the sentence within the paragraph',
        ),
        new OA\Property(
            property: 'content',
            type: 'string',
            example: 'This is the first sentence of the paragraph.',
            description: 'Content of the sentence',
        ),
    ],
)]
class SentenceRequest extends FormRequest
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
     * @return array<string, mixed> The validation rules for the sentence request.
     */
    public function rules(): array
    {
        return [
            'paragraph_id' => ['bail', 'required', 'uuid', 'exists:' . Paragraph::TABLE_NAME . ',paragraph_id'],
            'sentence_number' => [
                'bail',
                'required',
                'integer',
                'min:1',
                Rule::unique(Sentence::TABLE_NAME)
                    ->where('paragraph_id', $this->uuidInput('paragraph_id'))
                    /* The package routes name the parameter sentence_id; Route::apiResource() names it sentence. */
                    ->ignore(
                        $this->uuidRouteParameter('sentence_id') ?? $this->uuidRouteParameter('sentence'),
                        'sentence_id'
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
            'sentence_number.unique' => 'This paragraph already has a sentence with this number.',
        ];
    }
}
