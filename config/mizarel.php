<?php

return [

    // The time zone of the dates written for agents and of the nightly jobs (backup, mirror).
    'timezone' => env('MIZAREL_TIMEZONE', 'UTC'),

    // Where the source code of this installation can be read. The AGPL asks whoever offers Mizarel
    // to its users over a network, modified, to let them get the code: point this to your fork.
    'source_url' => env('MIZAREL_SOURCE_URL', 'https://github.com/davidebortoloni/mizarel'),

    // The public demo: everyone gets in without logging in, as a visitor who can only read, and every night the
    // whole content is deleted and made again (mizarel:demo-reset). Never turn it on where your team works.
    'demo' => (bool) env('MIZAREL_DEMO', false),

    // Other sites the pictures in entries and documents may come from, space separated
    // (for example https://wiki.example.com). Empty: only pictures kept in Mizarel are shown.
    'csp_img_src' => env('MIZAREL_CSP_IMG_SRC', ''),

    // Where «#2754» in an entry points to: a link with {id} in place of the number, for example
    // https://redmine.example.com/issues/{id} or https://github.com/acme/app/issues/{id}. Empty: no links.
    'ticket_url' => env('MIZAREL_TICKET_URL', ''),

    // After how many days an entry that nobody touched or confirmed shows up in «To review».
    'review_after_days' => [
        'project' => (int) env('MIZAREL_REVIEW_PROJECT_DAYS', 45),
        'default' => (int) env('MIZAREL_REVIEW_DAYS', 180),
    ],

    // How long an invitation link stays valid.
    'invite_days' => (int) env('MIZAREL_INVITE_DAYS', 7),

    // How many days a personal key for agents works after it is created; 0: it never expires.
    'key_days' => (int) env('MIZAREL_KEY_DAYS', 365),

    // The password that encrypts the nightly backup zip with AES-256. Empty: the backup is not encrypted.
    'backup_password' => env('MIZAREL_BACKUP_PASSWORD', ''),

    /*
    | The documentation kept in the team's repositories, mirrored every night
    | (deploy/repo-docs.sh fetches, mizarel:repo-docs imports). Read-only in
    | Mizarel: it is changed in the repository. One line per repository: the
    | Mizarel scope it goes to and the branch it is read from. If the scope
    | does not exist yet, the repository waits; changing the scope here moves
    | its documents on the next night.
    |
    | `remote` is the address git clones from, with %s in place of the name of
    | the repository. `file_url` is the page of a file on the web, with {repo},
    | {branch} and {path}, for example https://github.com/acme/{repo}/blob/{branch}/{path}
    | (GitHub) or https://bitbucket.org/acme/{repo}/src/{branch}/{path} (Bitbucket).
    */
    'repository_docs' => [
        'remote' => env('MIZAREL_REPO_REMOTE', ''),
        'file_url' => env('MIZAREL_REPO_FILE_URL', ''),

        'repositories' => [
            // 'backend' => ['scope' => 'backend', 'branch' => 'main'],
        ],

        'extensions' => ['md', 'markdown', 'txt', 'pdf', 'docx', 'odt'],

        // Any path with one of these folders is left out: code of others, agents' skills and plans, secrets, tests.
        'skip_folders' => ['vendor', 'node_modules', 'storage', 'public', 'superpowers', 'secrets', 'tests', 'test', 'fixtures', 'raw_data', 'dist', 'build'],

        // Files that are not documentation of ours.
        'skip_files' => '/^(changelog|license|licence|claude|agents|code_of_conduct|contributing|security|copying)(\.[a-z]+)?$/i',

        'max_kb' => 20 * 1024,
    ],

];
