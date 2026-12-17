<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name'  => ['sometimes', 'required', 'string', 'max:255'],
            'last_name'   => ['sometimes', 'nullable', 'string', 'max:255'],
            'second_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'birthdate'   => ['sometimes', 'nullable', 'date', 'before:today'],
            'email'       => ['sometimes', 'nullable', 'email', 'max:255'],
        ];
    }
}
