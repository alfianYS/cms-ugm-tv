<?php

return [
    'max_image_mb' => (int) env('MEDIA_MAX_IMAGE_MB', 10),
    'max_video_mb' => (int) env('MEDIA_MAX_VIDEO_MB', 200),
    'allowed_image' => explode(',', env('MEDIA_ALLOWED_IMAGE', 'jpg,jpeg,png')),
    'allowed_video' => explode(',', env('MEDIA_ALLOWED_VIDEO', 'mp4')),
];
