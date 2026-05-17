<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SourceKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind'        => ['required', Rule::enum(SourceKind::class)],
            'name'        => ['required', 'string', 'max:160'],
            'config'      => ['required', 'array'],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['string'],
        ];
    }
}
