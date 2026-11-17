<?php

namespace App\Contracts;

use App\Models\Patient;
use App\Services\PatientTimeline;
use Illuminate\Support\Collection;

/**
 * A module's contribution to the patient's timeline. List the class in a file under config/timeline_modules/ (each file returns a list of
 * class names). Each event is an array with the same keys PatientTimeline builds: type, date (Carbon, start of day), entered (Carbon),
 * title, detail, amount (string|null), tone, icon (bootstrap-icons class), url (string|null), badge (array{label, class}|null).
 * Use {@see PatientTimeline::makeEvent()} to build one. Only return what the signed-in user may see.
 */
interface PatientTimelineSource
{
    /** @return Collection<int, array<string, mixed>> */
    public function events(Patient $patient, int $limit): Collection;
}
