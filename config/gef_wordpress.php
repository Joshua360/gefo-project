<?php

return [
    'enabled' => filter_var(
        env('GEF_WORDPRESS_ENABLED', false),
        FILTER_VALIDATE_BOOLEAN
    ),
];