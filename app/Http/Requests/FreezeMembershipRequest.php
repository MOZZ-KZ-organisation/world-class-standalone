<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class FreezeMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules()
    {
        return [
            'uid' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (!$this->start_date || !$this->end_date) return;
            $start = Carbon::parse($this->start_date);
            $end   = Carbon::parse($this->end_date);
            if ($start->diffInDays($end) > 29) {
                $validator->errors()->add(
                    'end_date',
                    'Период заморозки не может превышать 30 дней'
                );
            }
        });
    }
}
