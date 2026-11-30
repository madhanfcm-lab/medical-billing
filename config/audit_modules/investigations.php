<?php

use App\Models\Investigation;
use App\Models\InvestigationItem;
use App\Models\InvestigationRequest;

return [
    'types' => ['investigation' => 'Investigation (catalogue)', 'investigation_request' => 'Investigation request', 'investigation_item' => 'Investigation'],
    'morph' => ['investigation' => Investigation::class, 'investigation_request' => InvestigationRequest::class, 'investigation_item' => InvestigationItem::class],
];
