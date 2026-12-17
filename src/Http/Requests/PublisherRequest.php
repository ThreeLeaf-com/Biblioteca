<?php

namespace ThreeLeaf\Biblioteca\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use ThreeLeaf\Biblioteca\Http\Requests\Concerns\ReadsUuidInput;
use ThreeLeaf\Biblioteca\Models\Publisher;

/**
 * The {@link Publisher} {@link FormRequest} class used to validate incoming requests.
 *
 * @mixin Publisher
 */
#[OA\Schema(
    schema: 'PublisherRequest',
    required: ['name'],
    properties: [
        new OA\Property(
            property: 'name',
            type: 'string',
            example: 'ThreeLeaf Publishing',
            description: 'Name of the publisher',
        ),
        new OA\Property(
            property: 'address',
            type: 'string',
            example: '123 Publishing Lane, New York, NY',
            description: 'Address of the publisher',
        ),
        new OA\Property(
            property: 'website',
            type: 'string',
            example: 'https://threeleaf.com',
            description: 'Website of the publisher',
        ),
    ],
)]
class PublisherRequest extends FormRequest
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
     * @return array<string, mixed> The validation rules for the publisher request.
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                /* The package routes name the parameter publisher_id; Route::apiResource() names it publisher. */
                Rule::unique(Publisher::TABLE_NAME)->ignore(
                    $this->uuidRouteParameter('publisher_id') ?? $this->uuidRouteParameter('publisher'),
                    'publisher_id'
                ),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
        ];
    }
}
