<?php

// Only the rules Mizarel uses: the others fall back to the English messages.
return [
    'boolean' => 'Il campo :attribute deve essere vero o falso.',
    'confirmed' => 'La conferma di :attribute non corrisponde.',
    'email' => 'Il campo :attribute deve essere un indirizzo email valido.',
    'file' => 'Il campo :attribute deve essere un file.',
    'in' => 'Il valore di :attribute non è valido.',
    'integer' => 'Il campo :attribute deve essere un numero intero.',
    'max' => [
        'file' => 'Il file :attribute non può superare :max KB.',
        'numeric' => 'Il campo :attribute non può superare :max.',
        'string' => 'Il campo :attribute non può superare :max caratteri.',
    ],
    'min' => [
        'numeric' => 'Il campo :attribute deve essere almeno :min.',
        'string' => 'Il campo :attribute deve avere almeno :min caratteri.',
    ],
    'regex' => 'Il formato di :attribute non è valido.',
    'required' => 'Il campo :attribute è obbligatorio.',
    'required_if' => 'Il campo :attribute è obbligatorio.',
    'string' => 'Il campo :attribute deve essere un testo.',
    'unique' => 'Questo :attribute è già usato.',
    'current_password' => 'La password non è corretta.',
    'password' => [
        'min' => 'La password deve avere almeno :min caratteri.',
    ],

    'attributes' => [
        'name' => 'nome',
        'email' => 'email',
        'password' => 'password',
        'scope' => 'ambito',
        'type' => 'tipo',
        'description' => 'descrizione',
        'body' => 'testo',
        'title' => 'titolo',
        'slug' => 'nome nell\'indirizzo',
        'file' => 'file',
        'note' => 'nota',
        'key' => 'chiave',
        'role' => 'ruolo',
        'position' => 'ordine',
    ],
];
