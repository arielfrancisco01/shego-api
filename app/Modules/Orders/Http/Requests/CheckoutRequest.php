<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Requests;

use App\Modules\Identity\Http\Requests\AddressRules;
use App\Modules\Payments\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = ['idempotency_key' => $this->header('Idempotency-Key')];

        $address = $this->input('address');
        if (is_array($address)) {
            $merge['address'] = AddressRules::normalise($address);
        }

        $this->merge($merge);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:10', 'max:80'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            // Ou uma morada guardada, ou uma morada nova (nunca as duas).
            'address_id' => ['nullable', 'string', 'size:26', 'required_without:address', 'prohibits:address'],
            'address' => ['nullable', 'array', 'required_without:address_id'],
            'save_address' => ['sometimes', 'boolean'],
            ...AddressRules::rules('address.', 'address'),
        ];
    }
}
