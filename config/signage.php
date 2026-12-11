<?php

return [
    'driver' => env('SIGNAGE_DRIVER', 'fake'),
    'fake_should_fail' => env('FAKE_PUBLISHER_SHOULD_FAIL', false),
    'fake_unpublish_should_fail' => env('FAKE_UNPUBLISHER_SHOULD_FAIL', false),
    'fake_displays' => [],
];
