<?php

return [
    'approved_smtp_hosts' => array_values(array_filter(array_map('strtolower', array_map('trim', explode(',', (string) env('OPERATIONS_APPROVED_SMTP_HOSTS', '')))))),
    'approved_redis_hosts' => array_values(array_filter(array_map('strtolower', array_map('trim', explode(',', (string) env('OPERATIONS_APPROVED_REDIS_HOSTS', '')))))),
    'retryable_job_classes' => array_values(array_filter(array_map('trim', explode(',', (string) env('OPERATIONS_RETRYABLE_JOB_CLASSES', ''))))),
];
