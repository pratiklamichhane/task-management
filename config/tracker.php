<?php

return [

    'workspace' => env('TRACKER_WORKSPACE_NAME', 'Pixel Loop'),

    'attachments' => [
        'disk' => env('ATTACHMENT_DISK', 'local'),
        'max_kb' => (int) env('ATTACHMENT_MAX_KB', 20480),
        'mimes' => [
            'image/png',
            'image/jpeg',
            'image/webp',
            'image/gif',
            'application/pdf',
            'text/plain',
            'text/csv',
            'text/markdown',
            'application/zip',
            'application/x-zip-compressed',
            'video/mp4',
            'video/webm',
            'video/quicktime',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ],
        'extensions' => [
            'png', 'jpg', 'jpeg', 'webp', 'gif', 'pdf', 'txt', 'zip',
            'mp4', 'webm', 'mov', 'csv', 'md', 'doc', 'docx', 'xls', 'xlsx',
        ],
    ],

    /*
    | Trello attachment URLs in a board export are not public. Leave these
    | empty and the import records each file as unavailable. Never commit
    | real values.
    */
    'trello' => [
        'key' => env('TRELLO_API_KEY'),
        'token' => env('TRELLO_TOKEN'),
    ],

];
