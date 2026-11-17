<?php

/*
| Patient medical records. Admin gets everything.
| Doctors work with clinical records. The front desk gets NONE of these on purpose: receptionists keep seeing the allergy /
| blood group / emergency contact summary on the patient page (that comes with patients.view) but not history, notes,
| prescriptions or documents. A clinic that wants its desk to scan reports can give a role `records.documents` from the database.
*/
return [
    'permissions' => ['records.view', 'records.manage', 'prescriptions.manage', 'records.documents'],
    'roles' => [
        'doctor' => ['records.view', 'records.manage', 'prescriptions.manage', 'records.documents'],
    ],
];
