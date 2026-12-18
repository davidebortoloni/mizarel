<?php

// Only the rules Mizarel uses: the others fall back to the English messages.
return [
    'boolean' => 'El campo :attribute debe ser verdadero o falso.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'email' => 'El campo :attribute debe ser una dirección de email válida.',
    'file' => 'El campo :attribute debe ser un archivo.',
    'in' => 'El valor de :attribute no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'max' => [
        'file' => 'El archivo :attribute no puede superar los :max KB.',
        'numeric' => 'El campo :attribute no puede superar :max.',
        'string' => 'El campo :attribute no puede superar los :max caracteres.',
    ],
    'min' => [
        'numeric' => 'El campo :attribute debe ser al menos :min.',
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'regex' => 'El formato de :attribute no es válido.',
    'required' => 'El campo :attribute es obligatorio.',
    'required_if' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser un texto.',
    'unique' => 'Este valor de :attribute ya está en uso.',
    'current_password' => 'La contraseña no es correcta.',
    'password' => [
        'min' => 'La contraseña debe tener al menos :min caracteres.',
    ],

    'attributes' => [
        'name' => 'nombre',
        'email' => 'email',
        'password' => 'contraseña',
        'scope' => 'ámbito',
        'type' => 'tipo',
        'description' => 'descripción',
        'body' => 'texto',
        'title' => 'título',
        'slug' => 'nombre en la dirección',
        'file' => 'archivo',
        'note' => 'nota',
        'key' => 'clave',
        'role' => 'rol',
        'position' => 'orden',
    ],
];
