<?php

namespace App\Http\Requests\Communications;

use Illuminate\Foundation\Http\FormRequest;

class SearchConsentClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->current_team_id !== null && $this->user()?->can('read comunicaciones')
            && $this->user()?->can('manage comunicaciones');
    }

    public function rules(): array
    {
        return ['buscar' => ['nullable', 'string', 'max:100']];
    }

    public function attributes(): array
    {
        return ['buscar' => 'búsqueda de cliente'];
    }
}
