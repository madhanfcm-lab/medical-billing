<?php

/*
| Consultations and therapy plans (specialty templates). Admin gets everything. Doctors work with them, on visits they own (VisitPolicy:
| a doctor only reaches their own visits). The front desk gets NONE on purpose, exactly like the medical records (records.php): clinical
| content is not for the desk. A clinic that wants it can give a role consultations.view from the database.
*/
return [
    'permissions' => ['consultations.view', 'consultations.manage'],
    'roles' => [
        'doctor' => ['consultations.view', 'consultations.manage'],
    ],
];
