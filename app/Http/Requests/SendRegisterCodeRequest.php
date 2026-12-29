<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class SendRegisterCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => User::normalizePhone($this->input('phone'))]);
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Введите номер телефона.',
            'phone.unique'   => 'Этот номер уже зарегистрирован. Войдите в аккаунт.',
        ];
    }

    public function rules(): array
    {
        return [
            'name'       => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date', 'before:today'],
            'email'      => ['required', 'email'],
            'phone'      => ['required', 'string', 'unique:users,phone'],
            'club_id'    => ['required', 'exists:clubs,id'],
        ];
    }
}
