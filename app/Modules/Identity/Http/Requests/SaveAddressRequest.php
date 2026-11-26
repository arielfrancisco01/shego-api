<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SaveAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => AddressRules::normalise($this->all())['phone']]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return AddressRules::rules();
    }
}
