<?php

declare(strict_types=1);

namespace Lab\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación para cambiar los alcances de una API Key.
 *
 * `scopes` es obligatorio pero puede ser null (quita la restricción).
 */
final class UpdateApiKeyScopesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scopes' => ['present', 'nullable', 'array', 'min:1'],
            'scopes.*' => ['string', 'distinct', 'max:32', Rule::exists('permissions', 'name')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'scopes.present' => 'Indica los alcances (o null para no restringir)',
            'scopes.min' => 'Selecciona al menos un permiso',
            'scopes.*.exists' => 'El permiso seleccionado no existe',
        ];
    }
}
