<?php

// Private workspace files (shared library and student reports).
// The effective per-file limit is also capped by PHP's upload_max_filesize/post_max_size on the host.
return [
    'max_file_mb' => max(1, (int) env('UPLOADS_MAX_FILE_MB', 10)),
    'workspace_quota_mb' => max(1, (int) env('UPLOADS_WORKSPACE_QUOTA_MB', 500)),
];
