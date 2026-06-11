<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProviderKeyRequest extends FormRequest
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
            'provider_id' => ['required', 'uuid', 'exists:providers,id'],
            'label' => ['required', 'string', 'max:255'],
            'key' => ['required', 'string', 'min:8', 'max:500'],
        ];
    }
}
