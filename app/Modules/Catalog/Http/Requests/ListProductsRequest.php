<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Actions\ListProducts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:60'],
            'slugs' => [
                'nullable', 'string', 'max:4000',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && count(explode(',', $value)) > ListProducts::MAX_SLUGS) {
                        $fail('Máximo de '.ListProducts::MAX_SLUGS.' produtos por pedido.');
                    }
                },
            ],
            // Preços em unidades menores (ex.: 2850000 = 28 500,00 Kz).
            'price_min' => ['nullable', 'integer', 'min:0'],
            'price_max' => ['nullable', 'integer', 'min:0'],
            'on_sale' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
            'rating_min' => ['nullable', 'numeric', 'between:0,5'],
            'sort' => ['nullable', Rule::in(ListProducts::SORTS)],
            'per_page' => ['nullable', 'integer', 'between:1,48'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
