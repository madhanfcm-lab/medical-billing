<?php

/*
| Dermatology consultation template ("Structured template"): complaint and duration, site, lesion morphology, diagnosis, plan and a
| repeating procedure log. Photographs are not stored here: they use the Phase 4 clinical documents of the patient.
*/
return [
    'key' => 'dermatology',
    'version' => 1,
    'title' => 'Dermatology consultation',
    'documents' => true,
    'sections' => [
        ['key' => 'complaint', 'title' => 'Complaint', 'columns' => 2, 'fields' => [
            ['key' => 'complaint', 'type' => 'textarea', 'label' => 'Complaint', 'required' => true, 'maxlength' => 2000],
            ['key' => 'duration', 'type' => 'text', 'label' => 'Duration', 'maxlength' => 100, 'placeholder' => 'e.g. 3 weeks'],
            ['key' => 'site', 'type' => 'text', 'label' => 'Site', 'maxlength' => 150, 'placeholder' => 'e.g. both forearms'],
        ]],
        ['key' => 'morphology', 'title' => 'Lesion morphology', 'columns' => 2, 'fields' => [
            ['key' => 'lesion_type', 'type' => 'select', 'label' => 'Lesion type', 'options' => [
                'macule' => 'Macule', 'patch' => 'Patch', 'papule' => 'Papule', 'plaque' => 'Plaque', 'nodule' => 'Nodule', 'vesicle' => 'Vesicle', 'bulla' => 'Bulla',
                'pustule' => 'Pustule', 'wheal' => 'Wheal', 'scale' => 'Scale', 'crust' => 'Crust', 'erosion' => 'Erosion', 'ulcer' => 'Ulcer', 'other' => 'Other',
            ]],
            ['key' => 'lesion_size', 'type' => 'text', 'label' => 'Size', 'maxlength' => 100, 'placeholder' => 'e.g. 2 x 3 cm'],
            ['key' => 'lesion_colour', 'type' => 'text', 'label' => 'Colour', 'maxlength' => 100],
            ['key' => 'distribution', 'type' => 'select', 'label' => 'Distribution', 'options' => [
                'localised' => 'Localised', 'generalised' => 'Generalised', 'symmetrical' => 'Symmetrical', 'flexural' => 'Flexural', 'extensor' => 'Extensor',
                'sun_exposed' => 'Sun-exposed areas', 'dermatomal' => 'Dermatomal', 'linear' => 'Linear',
            ]],
        ]],
        ['key' => 'diagnosis', 'title' => 'Diagnosis and plan', 'columns' => 1, 'fields' => [
            ['key' => 'diagnosis', 'type' => 'textarea', 'label' => 'Diagnosis', 'required' => true, 'maxlength' => 2000],
            ['key' => 'plan', 'type' => 'textarea', 'label' => 'Treatment plan', 'maxlength' => 3000],
        ]],
        ['key' => 'procedures', 'title' => 'Procedures', 'columns' => 1, 'fields' => [
            ['key' => 'procedure_log', 'type' => 'rows', 'label' => 'Procedure log', 'max_rows' => 40, 'help' => 'One line per procedure (for example cryotherapy, peel, biopsy, laser session)', 'rows' => [
                ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'max_date' => 'today', 'default' => 'today'],
                ['key' => 'procedure', 'label' => 'Procedure', 'type' => 'text', 'required' => true, 'maxlength' => 150],
                ['key' => 'site', 'label' => 'Site', 'type' => 'text', 'maxlength' => 150],
                ['key' => 'note', 'label' => 'Note', 'type' => 'text', 'maxlength' => 300],
            ]],
        ]],
    ],
];
