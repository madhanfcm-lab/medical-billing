<?php

use App\Services\RecordsTimelineSource;

// Phase 2 (dental) and later modules add their own source the same way: a file in this folder returning a list of classes.
return [RecordsTimelineSource::class];
