<?php

/*
|--------------------------------------------------------------------------
| Validation Language Lines
|--------------------------------------------------------------------------
|
| Only the rules this application uses; any other rule falls back to the
| English line (APP_FALLBACK_LOCALE).
|
*/

return [

    'between' => [
        'numeric' => 'El campo :attribute debe estar entre :min y :max.',
        'string' => 'El campo :attribute debe tener entre :min y :max caracteres.',
    ],
    'boolean' => 'El campo :attribute debe ser verdadero o falso.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'email' => 'El campo :attribute debe ser una dirección de correo válida.',
    'enum' => 'El valor de :attribute no es válido.',
    'gte' => [
        'numeric' => 'El campo :attribute debe ser mayor o igual que :value.',
    ],
    'in' => 'El valor de :attribute no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'lowercase' => 'El campo :attribute debe estar en minúsculas.',
    'max' => [
        'numeric' => 'El campo :attribute no puede ser mayor que :max.',
        'string' => 'El campo :attribute no puede tener más de :max caracteres.',
    ],
    'min' => [
        'numeric' => 'El campo :attribute debe ser al menos :min.',
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'required' => 'El campo :attribute es obligatorio.',
    'required_with' => 'El campo :attribute es obligatorio cuando se indica :values.',
    'string' => 'El campo :attribute debe ser un texto.',
    'unique' => 'Ya existe una cuenta con ese :attribute.',

    'attributes' => [
        'body' => 'texto',
        'email' => 'correo electrónico',
        'name' => 'nombre',
        'password' => 'contraseña',
        'per_page' => 'resultados por página',
        'q' => 'búsqueda',
        'score' => 'nota',
        'sort' => 'orden',
        'title' => 'título',
        'year_from' => 'año desde',
        'year_to' => 'año hasta',
    ],

];
