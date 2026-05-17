<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AskRequest extends FormRequest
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
            'question'        => ['required', 'string', 'min:3', 'max:1000'],
            'conversation_id' => ['nullable', 'ulid', 'exists:conversations,id'],
            'channel'         => ['nullable', Rule::in(['slack', 'teams', 'whatsapp', 'web'])],
            // Hint: caller can ask us to refuse rather than answer if
            // confidence is low. Defaults to true — silence beats
            // confident-wrong.
            'refuse_if_low_confidence' => ['sometimes', 'boolean'],
        ];
    }
}
