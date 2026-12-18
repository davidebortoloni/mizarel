<?php

// Only the rules Mizarel uses: the others fall back to the English messages.
return [
    'boolean' => 'Le champ :attribute doit être vrai ou faux.',
    'confirmed' => 'La confirmation du champ :attribute ne correspond pas.',
    'email' => 'Le champ :attribute doit être une adresse e-mail valide.',
    'file' => 'Le champ :attribute doit être un fichier.',
    'in' => 'La valeur du champ :attribute n\'est pas valide.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'max' => [
        'file' => 'Le fichier :attribute ne peut pas dépasser :max Ko.',
        'numeric' => 'Le champ :attribute ne peut pas dépasser :max.',
        'string' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
    ],
    'min' => [
        'numeric' => 'Le champ :attribute doit être au moins égal à :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'regex' => 'Le format du champ :attribute n\'est pas valide.',
    'required' => 'Le champ :attribute est obligatoire.',
    'required_if' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être un texte.',
    'unique' => 'La valeur du champ :attribute est déjà utilisée.',
    'current_password' => 'Le mot de passe est incorrect.',
    'password' => [
        'min' => 'Le mot de passe doit contenir au moins :min caractères.',
    ],

    'attributes' => [
        'name' => 'nom',
        'email' => 'e-mail',
        'password' => 'mot de passe',
        'scope' => 'espace',
        'type' => 'type',
        'description' => 'description',
        'body' => 'texte',
        'title' => 'titre',
        'slug' => 'nom dans l\'adresse',
        'file' => 'fichier',
        'note' => 'note',
        'key' => 'clé',
        'role' => 'rôle',
        'position' => 'ordre',
    ],
];
