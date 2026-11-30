<?php

/*
| What each permission means in plain words, grouped for the "Roles & access" screen.
| `admin_only` permissions can never be given to another role (they control who can log in, settings, branches and API access).
| `needs` says which "view" permission must come with an action (you cannot dispense what you cannot see).
*/
return [
    'admin_only' => ['users.manage', 'settings.manage', 'branches.manage', 'api.access'],

    'groups' => [
        'Front desk' => [
            'dashboard.view' => 'See the dashboard',
            'patients.view' => 'See patients', 'patients.manage' => 'Register and edit patients',
            'appointments.view' => 'See appointments and the waiting queue', 'appointments.manage' => 'Book, check in and change appointments',
            'visits.view' => 'See visits', 'visits.manage' => 'Record and edit visits',
            'followups.view' => 'See follow-ups', 'followups.manage' => 'Schedule and change follow-ups',
            'enquiries.view' => 'See enquiries', 'enquiries.manage' => 'Handle enquiries',
        ],
        'Clinical' => [
            'consultations.view' => 'Read consultations', 'consultations.manage' => 'Write and finalize consultations',
            'records.view' => 'Read medical records', 'records.manage' => 'Edit history, conditions, medications and notes', 'records.documents' => 'See and attach patient documents',
            'prescriptions.manage' => 'Write prescriptions and keep the medicine list',
            'dental.view' => 'See dental charts and plans', 'dental.manage' => 'Edit dental charts and plans', 'dental.files' => 'Attach dental files',
        ],
        'Investigations' => [
            'investigations.view' => 'See investigation requests and results', 'investigations.request' => 'Request tests',
            'investigations.result' => 'Record test results', 'investigations.bill' => 'Bill tests', 'investigations.manage' => 'Keep the test catalogue',
        ],
        'Care plans' => [
            'care_plans.view' => 'See treatment plans', 'care_plans.manage' => 'Write and change treatment plans', 'care_plans.bill' => 'Bill treatment plans',
        ],
        'Pharmacy' => [
            'pharmacy.view' => 'See the dispensing queue', 'pharmacy.dispense' => 'Dispense medicines (takes stock)', 'pharmacy.bill' => 'Bill dispensed medicines',
        ],
        'Billing and money' => [
            'invoices.view' => 'See bills', 'invoices.create' => 'Create bills', 'invoices.cancel' => 'Cancel bills',
            'payments.collect' => 'Take payments and issue receipts',
            'emi.view' => 'See instalment plans', 'emi.manage' => 'Create and change instalment plans', 'emi.reschedule' => 'Reschedule instalments', 'emi.cancel' => 'Cancel instalment plans',
            'expenses.view' => 'See expenses', 'expenses.manage' => 'Record expenses', 'expenses.approve' => 'Approve expenses',
            'finance.pnl' => 'See profit and loss',
            'gst.view' => 'See GST reports', 'gst.export' => 'Export GST reports',
        ],
        'Stock' => [
            'inventory.view' => 'See stock', 'inventory.manage' => 'Receive stock, record usage and transfers', 'inventory.adjust' => 'Adjust stock and change stock settings',
            'suppliers.manage' => 'Keep suppliers',
        ],
        'Team' => [
            'employees.manage' => 'Keep the employee list',
            'attendance.view' => 'See attendance', 'attendance.manage' => 'Mark attendance', 'attendance.edit_past' => 'Change past attendance',
            'salary.manage' => 'Keep salary structures',
            'payroll.view' => 'See payroll', 'payroll.manage' => 'Prepare payroll', 'payroll.approve' => 'Approve payroll', 'payroll.pay' => 'Pay salaries', 'payroll.self' => 'See own payslips',
        ],
        'Reports and set-up' => [
            'reports.view' => 'See reports', 'audit.view' => 'See the audit log',
            'masters.manage' => 'Keep services, departments and doctors', 'schedules.manage' => 'Set doctors\' working hours and leave',
        ],
    ],

    'needs' => [
        'patients.manage' => 'patients.view', 'appointments.manage' => 'appointments.view', 'visits.manage' => 'visits.view', 'followups.manage' => 'followups.view',
        'enquiries.manage' => 'enquiries.view', 'consultations.manage' => 'consultations.view', 'records.manage' => 'records.view', 'records.documents' => 'patients.view',
        'prescriptions.manage' => 'records.view', 'dental.manage' => 'dental.view', 'dental.files' => 'dental.view',
        'investigations.request' => 'investigations.view', 'investigations.result' => 'investigations.view', 'investigations.bill' => 'investigations.view', 'investigations.manage' => 'investigations.view',
        'care_plans.manage' => 'care_plans.view', 'care_plans.bill' => 'care_plans.view',
        'pharmacy.dispense' => 'pharmacy.view', 'pharmacy.bill' => 'pharmacy.view',
        'invoices.create' => 'invoices.view', 'invoices.cancel' => 'invoices.view', 'payments.collect' => 'invoices.view',
        'emi.manage' => 'emi.view', 'emi.reschedule' => 'emi.view', 'emi.cancel' => 'emi.view',
        'expenses.manage' => 'expenses.view', 'expenses.approve' => 'expenses.view', 'gst.export' => 'gst.view',
        'inventory.manage' => 'inventory.view', 'inventory.adjust' => 'inventory.view', 'suppliers.manage' => 'inventory.view',
        'attendance.manage' => 'attendance.view', 'attendance.edit_past' => 'attendance.view', 'payroll.manage' => 'payroll.view', 'payroll.approve' => 'payroll.view', 'payroll.pay' => 'payroll.view',
    ],
];
