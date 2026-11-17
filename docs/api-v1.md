# Clinic Billing API v1

Base URL: `https://<your-clinic-host>/api/v1`. JSON in, JSON out. Send `Accept: application/json` (the API answers JSON regardless) and, for POST, `Content-Type: application/json`.

## Conventions

- **Auth**: `Authorization: Bearer <token>` on every call except `POST /auth/login`.
- **Branch**: a person works in one branch at a time. Send `X-Branch: <branch id>` (or `all` for an overview, if you work in 2+ branches), or `?branch=<id>`. Nothing sent = your home branch (the oldest you may use). A branch you cannot use is `403`. Writes are not allowed in `all`.
- **Envelope**: `{"data": ..., "meta": {...}, "links": {...}, "message": "..."}`.
- **Errors**: `{"message": "...", "errors": {"field": ["..."]}}` (`errors` for 422 only).
- **Paging**: `?page=1&per_page=25` (default 25, max 100), `?sort=asc|desc` (default `desc`). Lists return `meta` (`current_page`, `last_page`, `per_page`, `total`, ...) and `links` (`first`, `last`, `prev`, `next`).
- **Money**: strings with two decimals, rupees: `"1250.00"`. Dates `YYYY-MM-DD`, times `HH:MM`, timestamps ISO 8601.
- **Status codes**: 200 OK, 201 created, 401 missing/invalid/expired token, 402 clinic subscription read-only (writes refused), 403 not allowed, 404 not found (also for other clinics'/branches' records), 405, 422 validation, 429 rate limited (`Retry-After` header), 500.
- **Limits**: 120 requests/min per token, 300/min per IP, login 5/min per e-mail+IP.

Roles: **admin** everything; **receptionist** patients, appointments (read + book), visits, invoices, payments, plans; **doctor** read-only, only own patients/appointments/visits. A doctor's `GET /patients/{id}` of someone they never treated is `403`. `GET /dashboard/summary` is admin only.

---

## Authentication

### POST /auth/login
No token needed. `device_name` (optional label) and `abilities` (optional, narrows the token; default all) are accepted.

```http
POST /api/v1/auth/login
{"email": "rita@clinic.test", "password": "secret", "device_name": "Rita's phone", "abilities": ["patients:read", "appointments:read", "appointments:write"]}
```
```json
201
{
  "data": {
    "token": "7|q3Zk...40 random chars...",
    "token_type": "Bearer",
    "expires_at": "2026-12-17T10:00:00+05:30",
    "abilities": ["patients:read", "appointments:read", "appointments:write"],
    "user": {"id": 4, "name": "Rita", "email": "rita@clinic.test", "phone": null, "role": "receptionist", "permissions": ["api.access", "appointments.manage", "..."], "doctor_id": null},
    "branches": [{"id": 1, "name": "Main Branch", "code": "MAIN"}]
  },
  "message": "Signed in."
}
```
Errors: `401` wrong credentials (same message whether the e-mail exists or not), `403` deactivated login / suspended clinic / role without API access, `422` missing or invalid fields, `429` too many attempts.

### GET /auth/me
```json
{"data": {
  "user": {"id": 4, "name": "Rita", "role": "receptionist", "permissions": ["..."], "doctor_id": null, "email": "rita@clinic.test", "phone": null},
  "clinic": {"name": "Harya Dental Care"},
  "branches": [{"id": 1, "name": "Main Branch", "code": "MAIN"}],
  "current_branch": {"id": 1, "name": "Main Branch"},
  "subscription": {"state": "active", "read_only": false, "covered_until": "2027-01-31"},
  "current_token": {"name": "Rita's phone", "abilities": ["*"], "expires_at": "2026-12-17T10:00:00+05:30", "last_used_at": "2026-11-17T10:05:00+05:30"}
}}
```
`current_branch` is `"all"` in all-branches mode. When `subscription.read_only` is true, show the app read-only.

### POST /auth/logout
Revokes the token used for the call. `{"message": "Signed out."}`. Works even when the clinic is read-only.

### POST /auth/logout-all
Revokes every token of this person. `{"message": "Signed out of all devices.", "meta": {"revoked": 2}}`

---

## Patients (`patients.view`)

### GET /patients
Filters: `search` (name, phone or UHID contains), `gender` (`male|female|other`).
```json
{"data": [{
  "id": 12, "uhid": "PAT-2026-00012", "name": "Asha Verma", "gender": {"value": "female", "label": "Female"},
  "date_of_birth": "1990-04-02", "age": "36 yrs", "phone": "9876543210", "alternate_phone": null, "email": null, "address": "12 MG Road",
  "blood_group": {"value": "O+", "label": "O+"}, "allergies": "Penicillin",
  "emergency_contact": {"name": "Ravi", "phone": "9876500000"}, "branch": {"id": 1, "name": "Main Branch"}, "created_at": "2026-10-01T09:30:00+05:30"
}], "links": {"first": "...", "last": "...", "prev": null, "next": null}, "meta": {"current_page": 1, "per_page": 25, "total": 1, "last_page": 1}}
```
### GET /patients/{id}
`{"data": {same object}}`. `404` outside your clinic/branch, `403` for a doctor who has not treated the patient.

## Doctors (`appointments.view`)
### GET /doctors
`{"data": [{"id": 3, "name": "Dr. Rao", "specialization": "Dentist"}]}` Active doctors, for choosing one when booking.

## Appointments

### GET /appointments (`appointments.view`)
Filters: `status` (`scheduled|confirmed|checked_in|completed|cancelled|no_show`), `doctor_id`, `patient_id`, `date`, `from`, `to` (dates). Sorted by date and time (`sort`).
```json
{"data": [{
  "id": 31, "booking_number": "APT-2026-00031", "status": {"value": "scheduled", "label": "Awaiting confirmation"}, "type": null,
  "appointment_date": "2026-11-18", "appointment_time": "10:00", "time_label": "10:00 AM", "duration_minutes": 15, "reason": "Pain",
  "patient": {"id": 12, "uhid": "PAT-2026-00012", "name": "Asha Verma", "phone": "9876543210"},
  "doctor": {"id": 3, "name": "Dr. Rao", "specialization": "Dentist"}, "branch": {"id": 1, "name": "Main Branch"},
  "visit_id": null, "confirmed_at": null, "cancelled_at": null, "cancel_reason": null, "created_at": "2026-11-17T08:00:00+05:30"
}], "links": {}, "meta": {}}
```
### GET /appointments/{id}
Single object. Doctors only reach their own appointments (`403` otherwise).

### POST /appointments (`appointments.manage`, ability `appointments:write`)
Same rules as the web booking form: the doctor must be working then (hours, break, leave), no clash with the doctor's other appointments unless `allow_overlap` is true, the date is not in the past, the slot does not run past midnight, patient and doctor belong to your clinic and the branch you are working in.
```http
POST /api/v1/appointments
X-Branch: 1
{"patient_id": 12, "doctor_id": 3, "appointment_date": "2026-11-20", "appointment_time": "14:30", "duration_minutes": 30, "appointment_type": null, "reason": "Scaling", "allow_overlap": false}
```
`duration_minutes`: 10, 15 (default), 20, 30, 45, 60 or 90. A walk-in can be registered in the same call: omit `patient_id` and send `"new_patient": {"name": "Walk In", "gender": "male", "phone": "9000011111"}` (needs `patients.manage`).
```json
201
{"data": {"id": 40, "booking_number": "APT-2026-00040", "status": {"value": "scheduled", "label": "Awaiting confirmation"}, "...": "..."}, "message": "Appointment booked. It is waiting for the patient to confirm."}
```
```json
422
{"message": "The doctor already has an appointment from 02:30 PM to 03:00 PM. Pick another time, or tick “Book anyway”.", "errors": {"appointment_time": ["The doctor already has an appointment from 02:30 PM to 03:00 PM. Pick another time, or tick “Book anyway”."]}}
```
Other errors: `403` (doctors cannot book, token lacks `appointments:write`), `402` (read-only clinic), `422` with `errors.branch` when `X-Branch: all`.

## Visits (`visits.view`)
### GET /visits, GET /visits/{id}
Filters: `patient_id`, `doctor_id`, `from`, `to`. Doctors see only their own visits.
```json
{"data": [{"id": 5, "visit_date": "2026-11-10", "patient": {"id": 12, "uhid": "PAT-2026-00012", "name": "Asha Verma", "phone": "9876543210"},
  "doctor": {"id": 3, "name": "Dr. Rao", "specialization": "Dentist"}, "chief_complaint": "Toothache", "diagnosis": "Caries", "treatment_given": "Filling", "notes": null, "created_at": "2026-11-10T10:00:00+05:30"}]}
```

## Invoices (`invoices.view`)
### GET /invoices
Filters: `status` (`unpaid|partially_paid|paid|cancelled`), `patient_id`, `doctor_id`, `due_only` (1 = balance > 0), `from`, `to`. Doctors: invoices of patients they treated.
### GET /invoices/{id}
```json
{"data": {
  "id": 9, "invoice_number": "INV-2026-00009", "invoice_date": "2026-11-17", "status": {"value": "partially_paid", "label": "Partially Paid"},
  "patient": {"id": 12, "uhid": "PAT-2026-00012", "name": "Asha Verma", "phone": "9876543210"}, "doctor": {"id": 3, "name": "Dr. Rao", "specialization": "Dentist"}, "visit_id": 5,
  "subtotal": "1000.00", "discount_amount": "0.00", "discount_reason": null, "tax_amount": "0.00", "grand_total": "1000.00", "paid_amount": "300.00", "balance_amount": "700.00",
  "notes": null, "cancelled_at": null, "cancel_reason": null,
  "items": [{"id": 14, "description": "Filling", "quantity": 2, "unit_price": "500.00", "discount_amount": "0.00", "gst_percent": "0.00", "tax_amount": "0.00", "line_total": "1000.00"}],
  "payments": [{"id": 21, "receipt_number": "RCP-2026-00021", "type": {"value": "invoice", "label": "invoice"}, "payment_date": "2026-11-17", "amount": "300.00", "mode": {"value": "upi", "label": "UPI"}, "reference_no": "UTR123", "balance_after": "700.00", "notes": null, "created_at": "2026-11-17T10:00:00+05:30"}],
  "created_at": "2026-11-17T09:55:00+05:30"
}}
```

## Payments (`payments.collect`, or `invoices.view` for own patients)
### GET /payments, GET /payments/{id}
Filters: `patient_id`, `invoice_id`, `mode` (`cash|upi|card|bank_transfer|cheque`), `type` (`invoice|emi`), `from`, `to`.
```json
{"data": [{"id": 21, "receipt_number": "RCP-2026-00021", "type": {"value": "invoice", "label": "invoice"}, "payment_date": "2026-11-17", "amount": "300.00",
  "mode": {"value": "upi", "label": "UPI"}, "reference_no": "UTR123", "balance_after": "700.00", "notes": null,
  "patient": {"id": 12, "uhid": "PAT-2026-00012", "name": "Asha Verma", "phone": "9876543210"}, "invoice": {"id": 9, "invoice_number": "INV-2026-00009"}, "created_at": "2026-11-17T10:00:00+05:30"}]}
```

## Treatment plans (`dental.view`, ability `treatments:read`)
### GET /treatment-plans
Filters: `status` (`pending|planned|in_progress|completed|cancelled`), `patient_id`, `doctor_id`. List items have no `items` (use the detail).
### GET /treatment-plans/{id}
```json
{"data": {
  "id": 3, "title": "Upper right restoration", "status": {"value": "planned", "label": "Planned"}, "diagnosis": "Caries 16", "notes": null,
  "start_date": "2026-11-17", "target_date": null,
  "patient": {"id": 12, "uhid": "PAT-2026-00012", "name": "Asha Verma", "phone": "9876543210"}, "doctor": {"id": 3, "name": "Dr. Rao", "specialization": "Dentist"},
  "items": [{"id": 6, "service": {"id": 2, "name": "Filling"}, "description": "Filling", "teeth": ["16"], "priority": {"value": "normal", "label": "Normal"}, "status": {"value": "planned", "label": "Planned"},
    "estimated_price": "800.00", "discount_amount": "100.00", "net_amount": "700.00", "planned_date": null, "completed_on": null, "billed": false, "invoice_number": null, "doctor": null}],
  "total_amount": "700.00", "progress": {"done": 0, "total": 1}, "created_at": "2026-11-17T09:00:00+05:30"
}}
```
X-ray, clinical-note and consent files are not part of the API.

## Dashboard (`reports.view`: admin only, ability `dashboard:read`)
### GET /dashboard/summary
Query: `preset` (`today|yesterday|last_7_days|last_30_days|this_month` (default)`|previous_month|this_year|custom`), `from`/`to` (required for `custom`, max 366 days), `doctor_id`. Numbers follow the accounting basis in `docs/phase-3-analytics.md`, for the branch you are working in (or all).
```json
{"data": {
  "period": {"preset": "this_month", "from": "2026-11-01", "to": "2026-11-17", "label": "01-11-2026 to 17-11-2026", "days": 17},
  "doctor_id": null,
  "collections": [{"key": "collected_today", "label": "Today's collection", "type": "money", "value": "300.00", "hint": null}],
  "cards": [{"key": "billed", "label": "Total billed", "type": "money", "value": "2000.00", "hint": "2 invoices dated in the period, cancelled excluded"},
            {"key": "unpaid_invoices", "label": "Unpaid invoices", "type": "int", "value": 1, "hint": "..."}],
  "payment_methods": [{"mode": "upi", "label": "UPI", "n": 1, "amount": "300.00", "share": 100.0}]
}}
```
`type` is `money` (rupee string) or `int`.

---

## Error examples
```json
401 {"message": "Unauthenticated."}
402 {"message": "Your subscription ended on 01-11-2026. You can still view everything, but nothing new can be saved until it is renewed."}
403 {"message": "You do not have permission to do that."}
404 {"message": "Not found."}
422 {"message": "The appointment date field is required.", "errors": {"appointment_date": ["Please choose the appointment date."]}}
429 {"message": "Too many requests. Slow down and try again shortly."}
```
