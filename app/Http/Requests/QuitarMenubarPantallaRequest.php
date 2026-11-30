<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuitarMenubarPantallaRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route middleware and MenubarItemService authorize `update menubar-items`.
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['screen' => 'required|string|max:255'];
    }

    public function attributes(): array
    {
        return ['screen' => 'pantalla actual'];
    }
}
