<?php

// Only the rules Mizarel uses: the others fall back to the English messages.
return [
    'boolean' => 'Das Feld :attribute muss wahr oder falsch sein.',
    'confirmed' => 'Die Bestätigung von :attribute stimmt nicht überein.',
    'email' => 'Das Feld :attribute muss eine gültige E-Mail-Adresse sein.',
    'file' => 'Das Feld :attribute muss eine Datei sein.',
    'in' => 'Der Wert von :attribute ist ungültig.',
    'integer' => 'Das Feld :attribute muss eine ganze Zahl sein.',
    'max' => [
        'file' => 'Die Datei :attribute darf höchstens :max KB groß sein.',
        'numeric' => 'Das Feld :attribute darf höchstens :max sein.',
        'string' => 'Das Feld :attribute darf höchstens :max Zeichen haben.',
    ],
    'min' => [
        'numeric' => 'Das Feld :attribute muss mindestens :min sein.',
        'string' => 'Das Feld :attribute muss mindestens :min Zeichen haben.',
    ],
    'regex' => 'Das Format von :attribute ist ungültig.',
    'required' => 'Das Feld :attribute ist erforderlich.',
    'required_if' => 'Das Feld :attribute ist erforderlich.',
    'string' => 'Das Feld :attribute muss ein Text sein.',
    'unique' => ':attribute wird bereits verwendet.',
    'current_password' => 'Das Passwort ist nicht korrekt.',
    'password' => [
        'min' => 'Das Passwort muss mindestens :min Zeichen haben.',
    ],

    'attributes' => [
        'name' => 'Name',
        'email' => 'E-Mail',
        'password' => 'Passwort',
        'scope' => 'Bereich',
        'type' => 'Typ',
        'description' => 'Beschreibung',
        'body' => 'Text',
        'title' => 'Titel',
        'slug' => 'Name in der Adresse',
        'file' => 'Datei',
        'note' => 'Notiz',
        'key' => 'Kürzel',
        'role' => 'Rolle',
        'position' => 'Reihenfolge',
    ],
];
