<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use TCG\Voyager\Http\Controllers\VoyagerUserController as BaseController;

/**
 * Пользователи в админке. Отличие от стандартного: телефон приводится к единому
 * формату и проверяется на уникальность до сохранения (иначе «8 701…» и «+7701…»
 * считались бы разными номерами, а дубль падал бы ошибкой БД).
 */
class VoyagerUserController extends BaseController
{
    public function store(Request $request)
    {
        $this->preparePhone($request);
        $request->validate(['phone' => ['nullable', Rule::unique('users', 'phone')]]);

        return parent::store($request);
    }

    public function update(Request $request, $id)
    {
        $this->preparePhone($request);
        $request->validate(['phone' => ['nullable', Rule::unique('users', 'phone')->ignore($id)]]);

        return parent::update($request, $id);
    }

    private function preparePhone(Request $request): void
    {
        if ($request->has('phone')) {
            $request->merge(['phone' => User::normalizePhone($request->input('phone'))]);
        }
    }
}
