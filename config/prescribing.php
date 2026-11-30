<?php

/*
| The fixed choices of the prescription form (one place, so the form, validation, printing and the catalogue always agree).
| Keys are stored; labels are shown. These are only wording lists: the system records the doctor's choices, it never suggests a treatment or a dose.
*/
return [
    'dosage_forms' => [
        'tablet' => 'Tablet', 'capsule' => 'Capsule', 'syrup' => 'Syrup', 'suspension' => 'Suspension', 'injection' => 'Injection',
        'cream' => 'Cream', 'ointment' => 'Ointment', 'gel' => 'Gel', 'lotion' => 'Lotion', 'eye_drops' => 'Eye drops', 'ear_drops' => 'Ear drops',
        'nasal_drops' => 'Nasal drops', 'oral_drops' => 'Oral drops', 'inhaler' => 'Inhaler', 'powder' => 'Powder / sachet', 'suppository' => 'Suppository',
        'patch' => 'Patch', 'mouthwash' => 'Mouthwash', 'other' => 'Other',
    ],

    'routes' => [
        'oral' => 'Oral', 'sublingual' => 'Sublingual', 'topical' => 'Topical (skin)', 'im' => 'Intramuscular (IM)', 'iv' => 'Intravenous (IV)',
        'sc' => 'Subcutaneous (SC)', 'intradermal' => 'Intradermal', 'ophthalmic' => 'Eye', 'otic' => 'Ear', 'nasal' => 'Nasal', 'inhalation' => 'Inhalation',
        'rectal' => 'Rectal', 'vaginal' => 'Vaginal', 'transdermal' => 'Transdermal (patch)', 'dental' => 'Dental / oral cavity', 'other' => 'Other',
    ],

    // What one dose is counted in, and what a quantity is counted in.
    'units' => [
        'tablet' => 'tablet(s)', 'capsule' => 'capsule(s)', 'ml' => 'ml', 'mg' => 'mg', 'g' => 'g', 'mcg' => 'mcg', 'iu' => 'IU', 'drop' => 'drop(s)',
        'puff' => 'puff(s)', 'spoon' => 'teaspoon(s)', 'sachet' => 'sachet(s)', 'vial' => 'vial(s)', 'ampoule' => 'ampoule(s)', 'application' => 'application(s)',
        'patch' => 'patch(es)', 'bottle' => 'bottle(s)', 'tube' => 'tube(s)', 'strip' => 'strip(s)', 'unit' => 'unit(s)',
    ],

    'frequencies' => [
        'od' => 'Once daily', 'bd' => 'Twice daily', 'tds' => 'Three times daily', 'qid' => 'Four times daily',
        'q_hours' => 'Every N hours', 'schedule' => 'Morning – afternoon – night', 'prn' => 'As needed (PRN)', 'stat' => 'Once, immediately (STAT)', 'other' => 'Other (describe)',
    ],

    'timings' => [
        'before_food' => 'Before food', 'after_food' => 'After food', 'with_food' => 'With food', 'empty_stomach' => 'On an empty stomach',
        'bedtime' => 'At bedtime', 'any_time' => 'Any time', 'other' => 'See instructions',
    ],

    'duration_units' => ['days' => 'day(s)', 'weeks' => 'week(s)', 'months' => 'month(s)'],

    // Forms that are injected: a route is required for them when the prescription is finalized.
    'injectable_forms' => ['injection'],
    // Frequencies that need no duration (a single dose, or "as needed").
    'no_duration_frequencies' => ['prn', 'stat'],
    'max_items' => 30,
];
