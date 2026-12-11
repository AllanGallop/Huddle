<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Membership numbers
    |--------------------------------------------------------------------------
    |
    | Generated numbers use this prefix plus the member id. Imported numbers
    | are kept as supplied. Nothing here is an organisation-specific fee.
    |
    */

    'number_prefix' => env('MEMBERSHIP_NUMBER_PREFIX', 'M'),

    'default_currency' => env('MEMBERSHIP_DEFAULT_CURRENCY', 'GBP'),

    'new_member_fee_minor' => 2000,

    'existing_member_fee_minor' => 1000,

    'late_renewal_month' => 1,

    'late_renewal_day' => 31,

    /*
    |--------------------------------------------------------------------------
    | Claiming
    |--------------------------------------------------------------------------
    |
    | A matching name, date of birth, and email sends a verification message
    | when mail is enabled. An administrator can still create a link by hand.
    |
    */

    'mail_enabled' => (bool) env('MEMBERSHIP_MAIL_ENABLED', true),

    'claim_ttl_minutes' => (int) env('MEMBERSHIP_CLAIM_TTL_MINUTES', 60),

    'claim_lookup_per_minute' => (int) env('MEMBERSHIP_CLAIM_LOOKUP_PER_MINUTE', 5),

    'claim_code_attempts' => (int) env('MEMBERSHIP_CLAIM_CODE_ATTEMPTS', 5),

    /*
    |--------------------------------------------------------------------------
    | Spreadsheet import
    |--------------------------------------------------------------------------
    */

    'import_max_kilobytes' => (int) env('MEMBERSHIP_IMPORT_MAX_KILOBYTES', 1024),

    'import_max_rows' => (int) env('MEMBERSHIP_IMPORT_MAX_ROWS', 2000),

    'import_retention_hours' => (int) env('MEMBERSHIP_IMPORT_RETENTION_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Required contact fields for data-quality review
    |--------------------------------------------------------------------------
    |
    | These are completeness checks, not a claim that every organisation
    | collects the same details.
    |
    */

    'required_fields' => ['name', 'email'],

];
