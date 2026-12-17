<?php

namespace App\FormFields;

use TCG\Voyager\FormFields\AbstractHandler;

/**
 * Выпадающий список для внешнего ключа (club_id, user_id, ...).
 * Сохраняется как обычное поле (значение приходит под именем колонки), поэтому
 * не зависит от особенностей relationship-полей Voyager.
 *
 * details: {"model": "App\\Models\\Club", "label": "name" | "name,phone", "key": "id"}
 */
class ForeignSelectFormField extends AbstractHandler
{
    protected $codename = 'foreign_select';

    public function createContent($row, $dataType, $dataTypeContent, $options)
    {
        return view('voyager::formfields.foreign_select', [
            'row'             => $row,
            'options'         => $options,
            'dataType'        => $dataType,
            'dataTypeContent' => $dataTypeContent,
        ]);
    }
}
