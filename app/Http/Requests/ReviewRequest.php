<?php

namespace App\Http\Requests;

use App\Models\Review;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReviewRequest extends FormRequest
{
    /**
     * Cualquier usuario autenticado puede valorar (la ruta ya exige sesión).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * La nota es obligatoria; la reseña es opcional, pero título y texto van juntos.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'score' => ['required', 'integer', 'between:'.Review::MIN_SCORE.','.Review::MAX_SCORE],
            'title' => ['nullable', 'required_with:body', 'string', 'max:120'],
            'body' => ['nullable', 'required_with:title', 'string', 'min:20', 'max:5000'],
        ];
    }
}
