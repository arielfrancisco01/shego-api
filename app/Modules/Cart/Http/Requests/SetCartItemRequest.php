<?php

declare(strict_types=1);

namespace App\Modules\Cart\Http\Requests;

use App\Modules\Cart\Models\Cart;
use Illuminate\Foundation\Http\FormRequest;

final class SetCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'product' => ['required', 'string', 'max:160'],
            'variant_id' => ['nullable', 'string', 'size:26'],
            'quantity' => ['required', 'integer', 'between:0,'.Cart::MAX_PER_LINE],
        ];
    }
}
