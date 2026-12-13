<?php

namespace App\Http\Requests;

use App\Enums\GameType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GameIndexRequest extends FormRequest
{
    /**
     * Campos por los que se puede ordenar el listado y su columna en BD.
     *
     * @var array<string, string>
     */
    public const SORTABLE_COLUMNS = [
        'rating' => 'rating',
        'release' => 'first_release_date',
        'name' => 'name',
        'votes' => 'rating_count',
    ];

    /**
     * El catálogo es público.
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
        $sortValues = collect(array_keys(self::SORTABLE_COLUMNS))
            ->flatMap(fn (string $field): array => [$field, "-{$field}"])
            ->all();

        return [
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
            'platform' => ['sometimes', 'string', 'max:255'],
            'genre' => ['sometimes', 'string', 'max:255'],
            'franchise' => ['sometimes', 'string', 'max:255'],
            'theme' => ['sometimes', 'string', 'max:255'],
            'mode' => ['sometimes', 'string', 'max:255'],
            'year_from' => ['sometimes', 'integer', 'min:1950', 'max:2100'],
            'year_to' => ['sometimes', 'integer', 'min:1950', 'max:2100', Rule::when($this->filled('year_from'), 'gte:year_from')],
            'type' => ['sometimes', Rule::enum(GameType::class)],
            'min_votes' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'sort' => ['sometimes', Rule::in($sortValues)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ];
    }

    /**
     * Columna y dirección de ordenación a partir del parámetro "sort" (prefijo "-" = descendente).
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function sorting(): array
    {
        $sort = $this->validated('sort', '-rating');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        return [
            'column' => self::SORTABLE_COLUMNS[ltrim($sort, '-')],
            'direction' => $direction,
        ];
    }
}
