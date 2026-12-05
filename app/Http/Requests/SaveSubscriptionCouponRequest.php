<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveSubscriptionCouponRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('Master');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => Str::upper(trim($this->input('code')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'required', 'string', 'max:64', 'regex:/\A[A-Z0-9_-]+\z/',
                Rule::unique('subscription_coupons', 'code')->ignore($this->route('coupon')?->getKey()),
            ],
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
            'active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Ingresa un código.',
            'code.regex' => 'Usa letras, números, guiones o guiones bajos.',
            'code.unique' => 'Este código ya se ha registrado.',
            'days.required' => 'Ingresa la cantidad de días.',
            'days.integer' => 'La cantidad de días debe ser un número entero.',
            'days.min' => 'El cupón debe otorgar al menos un día.',
            'days.max' => 'El cupón no puede otorgar más de 3650 días.',
        ];
    }
}
