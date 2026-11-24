<?php

declare(strict_types=1);

namespace App\Modules\Cart\Http\Requests;

use App\Modules\Cart\Models\Cart;
use Illuminate\Foundation\Http\FormRequest;

final class MergeCartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:50'],
            'items.*.product' => ['required', 'string', 'max:160'],
            'items.*.quantity' => ['required', 'integer', 'between:1,'.Cart::MAX_PER_LINE],
        ];
    }
}
