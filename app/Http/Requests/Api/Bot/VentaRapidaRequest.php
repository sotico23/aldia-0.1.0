<?php

namespace App\Http\Requests\Api\Bot;

use Illuminate\Foundation\Http\FormRequest;

class VentaRapidaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Telegram entrega `message.from.id` como número; n8n puede
            // reenviarlo como número o string. Se normaliza a string en el
            // controlador antes de buscar en `users.telegram_id`.
            'telegram_id' => ['nullable', 'required_without:sender_id'],
            'sender_id' => ['nullable', 'required_without:telegram_id'],
            'cliente_texto' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto' => ['required', 'string', 'max:255'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
