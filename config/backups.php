<?php

return [
    'root' => storage_path('app/private/backups'),
    'directory_source' => base_path(),
    'max_directory_files' => (int) env('BACKUP_MAX_DIRECTORY_FILES', 250000),
    'max_directory_bytes' => (int) env('BACKUP_MAX_DIRECTORY_BYTES', 20 * 1024 * 1024 * 1024),
    'eligible_disk_drivers' => ['s3', 'ftp', 'sftp'],
];
