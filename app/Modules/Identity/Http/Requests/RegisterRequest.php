<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Shared\Support\Phone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        $this->merge([
            'email' => Str::lower(trim((string) $this->input('email'))),
            'phone' => Phone::normalize(is_scalar($phone) ? (string) $phone : null),
        ]);
    }

    /** @return array<string, array<int, ValidationRule|Password|string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'regex:'.Phone::E164_REGEX],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
