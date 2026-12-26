<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'query' => [
                'nullable',
                'string',
                'min:3',
                'max:100',
                'regex:/^[a-zA-Z0-9\s\-_@.ğüşıöçĞÜŞİÖÇ]+$/',
            ],
            'q' => [
                'nullable',
                'string',
                'min:3',
                'max:100',
                'regex:/^[a-zA-Z0-9\s\-_@.ğüşıöçĞÜŞİÖÇ]+$/',
            ],
            'source' => [
                'nullable',
                'string',
                'regex:/^[a-zA-Z0-9-_]+$/', // Slugs are usually lowercase, numbers, and dashes, but YouTube adds random base64url characters
                'max:100',
            ],
            'source_name' => [
                'nullable',
                'string',
                'max:100',
            ],
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $q = $this->input('q') ?? $this->input('query', '');

        $this->merge([
            'q' => is_string($q) ? trim(strip_tags($q)) : '',
            'query' => is_string($q) ? trim(strip_tags($q)) : '',
        ]);
    }
}
