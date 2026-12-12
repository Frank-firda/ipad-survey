<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SQLite backup retention
    |--------------------------------------------------------------------------
    |
    | Daily backups written by `db:backup` are kept for this many days.
    | Older files that match the backup name pattern are deleted.
    |
    */

    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Backup directory
    |--------------------------------------------------------------------------
    */

    'directory' => storage_path('app/backups'),

];
