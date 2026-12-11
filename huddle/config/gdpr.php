<?php

return [

    /*
  |--------------------------------------------------------------------------
  | Data controller
  |--------------------------------------------------------------------------
  |
  | Contact details shown on the privacy policy page.
  |
  */

    'controller_name' => env('GDPR_CONTROLLER_NAME', config('app.name')),

    'contact_email' => env('GDPR_CONTACT_EMAIL'),

    /*
  |--------------------------------------------------------------------------
  | Privacy policy
  |--------------------------------------------------------------------------
  */

    'policy_version' => env('GDPR_POLICY_VERSION', '1.0'),

    /*
  |--------------------------------------------------------------------------
  | Erasure placeholder account
  |--------------------------------------------------------------------------
  |
  | Historical records that must keep a user reference are reassigned to this
  | non-loginable account when a member is erased.
  |
  */

    'placeholder_email' => env('GDPR_PLACEHOLDER_EMAIL', 'gdpr-placeholder@invalid'),

    'placeholder_name' => env('GDPR_PLACEHOLDER_NAME', 'Deleted member'),

    /*
    |--------------------------------------------------------------------------
    | Requests and retention
    |--------------------------------------------------------------------------
    |
    | Retention rules stay in the database and do nothing until an
    | administrator creates and approves them. These defaults are deadlines
    | and file lifetimes, not statutory retention periods.
    |
    */

    'request_due_days' => (int) env('GDPR_REQUEST_DUE_DAYS', 30),

    'export_retention_days' => (int) env('GDPR_EXPORT_RETENTION_DAYS', 30),

];
