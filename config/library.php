<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Library Settings
    |--------------------------------------------------------------------------
    |
    | These values can be overridden through the .env file.
    |
    */

    'name' => env(
        'LIBRARY_NAME',
        'GMVCC–Tinambac Library'
    ),

    'default_borrowing_days' => (int) env(
        'LIBRARY_DEFAULT_BORROWING_DAYS',
        7
    ),

    'max_active_books' => (int) env(
        'LIBRARY_MAX_ACTIVE_BOOKS',
        5
    ),

    'max_renewals' => (int) env(
        'LIBRARY_MAX_RENEWALS',
        2
    ),

    'renewal_days' => (int) env(
        'LIBRARY_RENEWAL_DAYS',
        7
    ),

    'fine_per_day' => (float) env(
        'LIBRARY_FINE_PER_DAY',
        5
    ),

    'community_service_hours_per_day' => (float) env(
        'LIBRARY_COMMUNITY_SERVICE_HOURS_PER_DAY',
        1
    ),

];
