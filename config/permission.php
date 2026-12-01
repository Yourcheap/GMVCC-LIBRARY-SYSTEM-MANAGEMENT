<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Permission Configuration
    |--------------------------------------------------------------------------
    |
    | The GMVCC Library System uses its own role middleware, so no external
    | permission package is required for the basic administrator, librarian,
    | assistant librarian, and student roles.
    |
    */

    'enabled' => true,

    'roles' => [
        'administrator',
        'librarian',
        'assistant_librarian',
        'student',
    ],

];
