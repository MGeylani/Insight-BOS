<?php

/*
 * Operations: backups and the system status page.
 */
return [
    // Days a backup is kept (older ones are removed from the storage provider and from the list).
    'backup_keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    // When set, the backup archive is encrypted (AES-256) with this password. Keep it somewhere other than the server.
    'backup_password' => env('BACKUP_PASSWORD'),
    // Include the .env file in the archive (it holds the keys needed to rebuild the server).
    'backup_env' => (bool) env('BACKUP_INCLUDE_ENV', true),
    // Tables whose rows are not worth keeping (their structure still is).
    'backup_skip_data' => ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'],
    // A backup older than this many hours raises a warning on the status page.
    'backup_max_age_hours' => 26,

    // Phase 11 — performance.
    // Files bigger than this go to the cloud storage in the background (queue run by the Scheduler each minute).
    'background_upload_mb' => (int) env('BACKGROUND_UPLOAD_MB', 5),
    // Requests slower than this are logged (storage/logs/slow.log) and listed on the status page.
    'slow_request_ms' => (int) env('SLOW_REQUEST_MS', 2000),
    // Queries slower than this are logged with the request that ran them.
    'slow_query_ms' => (int) env('SLOW_QUERY_MS', 500),
];
