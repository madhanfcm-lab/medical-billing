<?php

use App\Models\ApiToken;

return [
    'types' => ['api_token' => 'API token'],
    'morph' => ['api_token' => ApiToken::class],
];
