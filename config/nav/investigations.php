<?php

return [
    ['title' => 'Clinical', 'items' => [
        ['Investigations', 'bi-clipboard2-pulse', 'investigations.index', 'investigations.index|investigations.patient|investigations.create', 'investigations.view'],
        ['Test catalogue', 'bi-card-checklist', 'investigations.catalogue.index', 'investigations.catalogue.*', 'investigations.manage'],
    ]],
];
