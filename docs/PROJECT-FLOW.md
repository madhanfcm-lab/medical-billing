# Clinic application: complete project flow

How the whole application works, written one workflow at a time: who does what, in which order, the rules the application enforces, and what it records. It describes what is built and running. Diagrams use [Mermaid](https://mermaid.js.org/) (rendered by GitHub, GitLab and the VS Code Markdown preview).

## Contents

- [Status: what is built, designed and not started](#status-what-is-built-what-is-designed-what-is-not-started)
- [Overview](#overview): the system and the patient journey in one picture, vocabulary, people
- [1. Clinic lifecycle](#1-clinic-lifecycle)
- [2. Access and branches](#2-access-and-branches)
- [3. Setting up a clinic](#3-setting-up-a-clinic)
- [4. Front desk](#4-front-desk)
- [5. Consultation](#5-consultation)
- [6. Prescriptions](#6-prescriptions)
- [7. Investigations and plans](#7-investigations-and-plans)
- [8. Pharmacy and stock](#8-pharmacy-and-stock)
- [9. Billing, payments and instalments](#9-billing-payments-and-instalments)
- [10. Follow-ups, reminders and the daily jobs](#10-follow-ups-reminders-and-the-daily-jobs)
- [11. Back office](#11-back-office)
- [12. Patient portal, API and website](#12-patient-portal-api-and-website)
- [13. Rules that apply everywhere](#13-rules-that-apply-everywhere)
- [14. A day in a clinic, end to end](#14-a-day-in-a-clinic-end-to-end)
- [15. Data model](#15-data-model)
- [16. Future architecture: organization-wide patient identity (designed, not built)](#16-future-architecture-organization-wide-patient-identity)

## Status: what is built, what is designed, what is not started

Everything described in chapters 1 to 15 is **built and running** on the local database, backed by automated tests (the suite had 1,582 tests passing on SQLite at the last full run). Chapter 16 is a **design only**. Nothing is committed to git and nothing is deployed; "running" means on the development machine and its local database.

### Phases of the outpatient programme

| Phase | Scope | State | Evidence in the tests |
| --- | --- | --- | --- |
| A and A2 | Arrival workflow, waiting queue, walk-ins, duplicate guards, diagnoses as rows | **Done** | `OpdWorkflowTest` |
| Corrections | No-specialty fallback, allergy visibility, completion rule, diagnosis layout | **Done** | `OpdCorrectionsTest` |
| B | Medicine catalogue; structured, versioned, immutable prescriptions | **Done** | `PrescribingTest`, `PrescriptionImmutabilityTest` |
| C | Pharmacy dispensing and medicine billing | **Done** | `PharmacyDispensingTest` |
| **D** | **Investigations: catalogue, requests, results, billing** | **Done** (implemented, tested, applied locally) | `InvestigationsTest` |
| E | Whole-journey test, crash test of every screen, regression, final review | **Done** | `OpdEndToEndTest`, `AllScreensSmokeTest` |
| Extras | Roles and access screen, doctor logins, billing tidy-up | **Done** | `RoleAccessTest`, `DoctorLoginTest` |
| Phase 0 (ease layer) | Setup checklist, prescription templates, consultation speed tools, doctor-specialty link, care plans, trends, specialty document categories | **Done** | `SeedersAndSetupGuideTest`, `PrescriptionTemplatesTest`, `ConsultationSpeedTest`, `DoctorSpecialtyTest`, `CarePlansTest`, `MeasurementTrendsTest` |

> **About "Phase D".** In this project's numbering Phase D is **Investigations**, and it is complete. If another document describes Phase D as "not started", it is out of date. The work that has genuinely not started is listed below.

### Designed but not built

| Item | Where it is described |
| --- | --- |
| Organization-wide patient identity (one person recognised across the branches of a clinic) | [Chapter 16](#16-future-architecture-organization-wide-patient-identity) |
| Specialty modules beyond dental (general medicine follow-up list and medication review, eye, paediatrics, gynaecology, dermatology, ENT, orthopaedics, physiotherapy completion) | `docs/specialty-modules-vision-and-plan.md` |

### Not started

- The specialty modules above (only the shared foundation, Phase 0, exists).
- Languages other than English.
- Refunds and credit notes (a cancelled invoice keeps its payments on record; a billed test, procedure or dispensing cannot be reversed).
- A rebuilt public website with pricing and positioning drawn from the real product (the current website exists and works, but has not been reworked).
- Links to outside laboratories, and inpatient features: excluded by decision.

### Known limits of the built functionality

Nothing is under version control; real clinic staff have not used the application; it has not been stress-tested for concurrent use or large data, and has had no dedicated security review.

### How this document was checked

Each statement of built behaviour was checked against the code (services, controllers, enums, routes, scheduled commands) and, where tests exist, against the test that proves it. The review found and corrected these errors:

| Correction | Was | Now |
| --- | --- | --- |
| Platform-owner sign-in | Said to use two-step verification | There is **no** two-factor verification in this application |
| Appointment calendar | Said to show day, week and agenda | Month, week, day and list views |
| Enquiry statuses | Showed no reopen and no close reason | Closing needs a reason; a closed enquiry can be reopened; notes can be added |
| GST exports | Excel only | CSV and Excel |

Statements confirmed during the review include: the allergy banner on the consultation, prescription, dispensing, care-plan and investigation screens; the follow-up tabs (today, upcoming, missed, all); the audit log filters (module, event, person, dates); the terms and privacy pages; the API treatment-plans endpoint (dental plans); the three scheduled jobs; the 67 permissions; and every status list in chapter 13.

Limits of this check: the older modules (payroll, expenses, attendance, patient portal, API, website) were verified by reading the code and their existing tests, not by running them in a browser during this review. The Mermaid diagrams have not been previewed in a renderer.

---

## Overview

### The whole system in one picture

```mermaid
flowchart TB
    subgraph People
        R[Receptionist]
        D[Doctor]
        P[Pharmacist]
        L[Lab staff]
        A[Clinic admin]
        PT[Patient portal]
        O[Platform owner]
    end
    subgraph Clinic modules
        FD[Front desk: patients, appointments, queue, visits, follow-ups]
        CL[Clinical: consultations, prescriptions, investigations, care plans, dental, physiotherapy]
        PH[Pharmacy and stock: medicines, dispensing, batches, purchases]
        MO[Money: bills, GST, payments, receipts, instalments, expenses]
        TM[Team: employees, attendance, payroll]
        IN[Insights: reports, analytics, audit log]
    end
    subgraph Foundation
        F[Clinic and branch isolation, roles and access, audit, private files, subscriptions]
    end
    R --> FD
    D --> CL
    P --> PH
    L --> CL
    A --> TM
    A --> IN
    FD --> CL --> PH --> MO
    FD --> MO
    CL --> MO
    PT -.-> FD
    O -.-> F
    FD --- F
    CL --- F
    PH --- F
    MO --- F
    TM --- F
    IN --- F
```

### The patient journey in one picture

```mermaid
flowchart LR
    A[Register patient] --> B[Book or walk-in]
    B --> C[Check in, waiting queue]
    C --> D[Doctor consults]
    D --> E[Prescription]
    D --> F[Tests requested]
    D --> G[Care plan]
    D --> H[Consultation bill]
    E --> I[Pharmacy dispenses: the only step that moves stock]
    I --> J[Medicine bill]
    F --> K[Result recorded] --> L[Test bill]
    G --> M[Procedures done] --> N[Plan bill]
    H --> O[Payment and receipt]
    J --> O
    L --> O
    N --> O
    O --> Q[History: timeline, trends, follow-ups, audit log]
```

Writing a prescription, requesting a test or proposing a plan **never** creates a bill or takes stock. Each charge, and the single stock movement, happens in its own explicit step, and every step is audited.

### Vocabulary

- **Clinic** (organization): one customer. **Branch**: one location of a clinic. Patients, visits, bills, payments and stock belong to one branch; catalogues (services, medicines, tests, categories) belong to the clinic.
- **Visit**: one attendance of a patient on a day. A visit may be linked to an appointment.
- **UHID**: the patient number, such as `PAT-2026-00003`.
- **Final / draft**: a record that is locked (final) or still editable (draft).
- **Superseded**: replaced by a corrected version, kept unchanged for the record.

### People

| Who | What they do |
| --- | --- |
| Platform owner | Runs the product: creates clinics, tracks subscriptions, answers website enquiries. Separate admin address; belongs to no clinic. |
| Clinic admin | Sets up and runs one clinic: staff, prices, specialties, stock settings, roles and access, reports. |
| Receptionist | Patients, appointments, queue, billing, payments. |
| Doctor | Consults, prescribes, requests tests, writes care plans. Sees only their own patients. |
| Pharmacist | Dispenses medicines and bills them. |
| Lab technician | Records results of requested tests. |
| Patient | Optional portal login to see their own visits and bills. |

---

## 1. Clinic lifecycle

From a website visitor to a clinic in daily use, and how a subscription keeps it running.

```mermaid
flowchart TD
    V[Visitor on the website] --> E[Enquiry or demo request saved]
    E --> F[Platform owner follows up: statuses, notes, follow-up date]
    F --> C[Clinic created: branch, admin login, settings, web address]
    C --> S[Clinic admin signs in]
    S --> U[Setup checklist: specialties, doctors, prices, staff]
    U --> D[Daily use]
    D --> SUB{Subscription state}
    SUB -->|paid until a date| OK[Covered: full use]
    SUB -->|payment overdue| W[Reminder shown]
    W -->|grace days pass| RO[Read-only: view and print only]
    RO -->|renewed| OK
    W -->|renewed| OK
```

### 1. Website to enquiry

A visitor sends an enquiry, quote request or demo request from the public website. The submission is **saved first**, so a mail error never loses it, and the same submission sent twice (double click, refresh) is saved once. It appears in the platform owner's inbox. See [chapter 12](#12-patient-portal-api-and-website).

### 2. Creating a clinic

The platform owner creates the clinic. In one step the application creates:

- the clinic (organization) and its first branch;
- the clinic's first admin login, with a temporary password made to be read out over the phone (no look-alike characters);
- a free web address derived from the clinic name (for example `smile-dental`, then `smile-dental-2` if taken);
- the clinic's settings.

A newly created clinic is an untouched **placeholder** until it is set up.

### 3. First sign-in and set-up

The clinic admin signs in and follows the setup checklist ([chapter 3](#3-setting-up-a-clinic)). The clinic becomes a real, configured clinic when its name, branch details, first admin and specialty are confirmed. Confirming the specialty loads that specialty's starter departments, services and categories.

### 4. Subscription

The platform records what each clinic has paid and moves a **paid-until** date forward.

| Item | Rule |
| --- | --- |
| Payment methods | Cash, UPI, bank, cheque, or online through Razorpay for 1, 3, 6 or 12 months |
| Cover | A payment extends cover; a clinic still covered is extended from its current end date |
| Numbering | Platform payments get gap-free numbers such as `SUB-2026-00001`, one series for the whole platform |
| Undo | Only the most recent payment can be taken back (a mistake); older ones cannot be undone out of order |
| Overdue | The clinic sees a reminder with the days left |
| After the grace days | **Read-only**: everything can be viewed and printed, but nothing new can be saved (saving answers "payment required") until renewed |
| No trial or payment on record | Never restricted |

Read-only still allows switching branch and the subscription screens, so an admin can renew.

### Where this lives in the code

Organization creation: `OrganizationService`. Subscription payments: `SubscriptionService`, `OnlineSubscriptionService`, `RazorpayGateway`. Enforcement: `EnforceSubscription` middleware.

---

## 2. Access and branches

How people sign in, what they can see and do, and how clinics and branches stay separate.

### The flow for a staff member

```mermaid
flowchart TD
    A[Open the clinic's own address] --> B[Sign in with e-mail and password]
    B --> C{Login switched on?}
    C -->|no| X[Refused]
    C -->|yes| D[Find the clinic and the branches this person may work in]
    D --> E[Start in one branch]
    E --> F[Every list, search and page limited to that clinic and branch]
    F --> G[Menu shows only what the role allows]
    G --> H[Each action checked again on the server by the same permission list]
```

- A switched-off login is refused. Changing a password ends the person's other sessions.
- The **branch switcher** changes the working branch. An admin can also look across all branches.
- Typing the address of a hidden screen is refused: the menu is a convenience, the server check is the rule.

### Roles and permissions

Five roles ship by default, with default permissions (67 permissions in the system):

| Role | Typically can | Typically cannot |
| --- | --- | --- |
| Admin | Everything in the clinic: setup, users, roles and access, reports, stock settings | Nothing is hidden from the admin |
| Receptionist | Register, book, check in, bill, take payment, bill tests and care plans | Write prescriptions, enter results, dispense |
| Doctor | Consult, prescribe, request tests, write care plans | Bill, take payment, dispense; see other doctors' patients |
| Pharmacist | See the dispensing queue, dispense, bill medicines, take payment | Prescribe; change catalogue prices |
| Lab technician | See requested tests, record results | See bills, stock or the pharmacy |

#### Per-clinic adjustment (Settings, Roles and access)

Roles are shared by every clinic, so a clinic's admin never edits the shared role. Instead each clinic stores only its **differences** from the shared default:

- A row means "add this permission" or "take this permission away" for one role in one clinic. No row means the shared default, so nothing changes until an admin changes something.
- The adjustment is applied wherever a permission is checked (menu, buttons, routes, policies), because every check ends in one method (`User::hasPermissionTo`).
- The admin role is never affected. Permissions that control logins, settings, branches and API access can never be delegated.
- An action always comes with its "see" permission: ticking "Dispense medicines" also ticks "See the dispensing queue".
- Every change is written to the audit log with what was added and removed. "Reset to standard" removes the clinic's differences.

Code: `RolePermissionService`, table `organization_role_permissions`, config `permission_catalog.php` (labels, admin-only list, "needs" map).

### Doctors see their own patients

A doctor can open a patient only if they have a visit with that patient. A doctor needs a login linked to their doctor record; the admin can create one in a single step from the Doctors list ("Give login": new e-mail and password and branches, or link an existing user with the Doctor role).

### Clinic and branch isolation

| Layer | How it works |
| --- | --- |
| Clinic | Every clinic-owned record carries an organization id, and a global query scope limits every query to the signed-in person's clinic. Route model binding goes through the same scope. |
| Branch | Patients, visits, bills, payments, stock, prescriptions, dispensings and similar records also carry a branch id and a branch scope. |
| Shared catalogues | Services, medicines, tests, categories and suppliers belong to the clinic and are visible in every branch. |
| Not found, not forbidden | Another clinic's record answers "not found", so its existence is not revealed. |

### The three surfaces

The public website, the clinic application and the platform admin run on separate addresses with separate session cookies, so a login on one does not carry to another. Platform owners sign in on the admin address with their own login (there is **no two-factor verification** in this application today) and can open a clinic as support; that is recorded in the audit log as an impersonation.

### Patients and API

Patients may get a separate portal login, and external systems may use API tokens; see [chapter 12](#12-patient-portal-api-and-website).

---

## 3. Setting up a clinic

The admin's dashboard shows a **"Set up your clinic"** checklist with a progress bar. Each step opens the real screen and ticks itself from real data (never a stored flag). Six steps are basics; six are optional and can be marked **Not needed** so a clinic is not reminded about something it never uses.

```mermaid
flowchart LR
    B[Branch details] --> DR[Doctors]
    DR --> EM[Employees]
    EM --> SV[Services and fees]
    SV --> IC[Inventory categories]
    IC --> BS[Billing settings]
    BS -. optional .-> SP[Specialties]
    BS -. optional .-> DL[Doctor logins]
    BS -. optional .-> ST[Staff logins]
    BS -. optional .-> MD[Medicine list]
    BS -. optional .-> PH[Pharmacy decision]
    BS -. optional .-> TS[Test list]
```

| Step | Where | What is entered | What it unlocks |
| --- | --- | --- | --- |
| Branch details | Branches | Address and phone of each branch | Print on bills and prescriptions |
| Doctors | Doctors | Name, specialization, department, fee, qualifications | Booking, consultations, the doctor's fee on bills |
| Employees | Employees | Staff list with joining dates | Attendance and payroll |
| Services and fees | Services | Name, category, price, GST percent, HSN or SAC code | Every bill line, care plan line and test price |
| Inventory categories | Inventory | Groups for stock | Tidy purchases and usage |
| Billing settings | Settings | Clinic address, phone, GSTIN, invoice / receipt / patient number prefixes | The header of every bill and receipt |
| Specialties (optional) | Settings, Specialties | Which kinds of patients the clinic treats, one primary | The right consultation forms and starter services; other specialties stay hidden |
| Doctor logins (optional) | Doctors, Give login | E-mail, password, branches | The doctor can sign in and see their own patients |
| Staff logins (optional) | Users, then Roles and access | Name, role, branches | Receptionist, pharmacist, lab technician accounts; access can be fine-tuned |
| Medicine list (optional) | Medicines | Name, strength, form, route, optional stock link, price, GST, HSN, pack size | Doctors pick medicines in two taps; stocked medicines can be dispensed |
| Pharmacy (optional) | Inventory, Stock settings | One switch; the choice is remembered either way | Pharmacy screens appear. Off by default |
| Test list (optional) | Test catalogue | Name, type, optional link to a service price | Tests can be requested and billed |

### Specialties

A clinic has a set of **enabled specialties** and one **primary** specialty. The registry has ten: general medicine, dental, physiotherapy, eye care, dermatology, ENT, orthopaedics, paediatrics, gynaecology and custom. Each has starter departments, services (with prices to confirm), inventory categories and expense categories that are loaded when it is confirmed.

- A **clinic with one specialty** sees only that specialty's screens.
- A **clinic with several** is offered each one on a visit; a doctor linked to exactly one of them opens it directly (Doctors, "Specialties this doctor practises", shown only when the clinic has more than one).
- A **clinic whose specialty is not set** gets a basic consultation, so nothing is hidden or broken before review.
- Dental is a full module. Disabling dental is refused while any dental record exists.
- Care plans are available to clinics that treat more than teeth; a dental-only clinic uses its dental plans.

### Doctors' working hours

Doctors can have weekly working hours per branch, a break and leave. Rules, in order: leave always applies; a doctor with **no** schedule can be booked at any time (existing clinics keep working); a doctor **with** a schedule can only be booked on a listed weekday of that branch, inside the hours and outside the break. Double-booking is a separate rule that the front desk may override ("book anyway").

### Per-clinic switches and settings

| Setting | Default | Effect |
| --- | --- | --- |
| Pharmacy dispensing | Off | Pharmacy screens and routes exist only when on; prescribing is unaffected either way |
| Allow stock below zero | Off | Refuses usage, transfers and write-offs that need more than the shelf holds (dispensing refuses it regardless) |
| Expiry warning days | Configurable (1 to 365) | How far ahead expiring stock is flagged |
| Number prefixes | PAT, INV, RCP | Patient number, invoice number, receipt number prefixes |
| Brand | Clinic name, logo, accent colour | Sign-in page, prints, portal |

---

## 4. Front desk

Patients, enquiries, appointments, check-in and the waiting queue.

### Registering a patient

1. The receptionist enters name, gender, phone, date of birth, address, emergency contact and allergies.
2. The application issues the patient number (UHID) from a gap-free sequence with the clinic's prefix (for example `PAT-2026-00003`). The sequence row is locked inside a transaction, so two people registering at once can never get the same number.
3. If a patient with the **same name and birth date** already exists under another number, registration stops and asks for confirmation, so a duplicate is a conscious choice. Phone numbers are not unique (families share a number).
4. **Allergies** are held in three honest states: *recorded*, *no known allergies*, and *not recorded*. "Not recorded" is never shown as "none". The allergy banner is shown on the consultation, prescription, dispensing, care-plan and investigation screens.

Patients are kept (soft-deleted, never destroyed) and belong to one branch.

### Enquiries

A phone call, WhatsApp message or walk-in question is captured as an **enquiry** with a status:

```mermaid
stateDiagram-v2
    [*] --> New
    New --> Contacted: someone rang or messaged them
    New --> Booked: appointment made
    Contacted --> Booked: appointment made
    New --> Closed: reason required
    Contacted --> Closed: reason required
    Closed --> New: reopened
    Booked --> [*]
```

Notes can be added at any time. Closing an enquiry needs a reason, and a closed enquiry can be reopened. The same person asking twice is recognised. When the person is ready to book, they become a patient of the branch if they are not one already, matched on **mobile number and name** so a family sharing one number stays separate. The enquiry remembers who they became.

### Appointments

```mermaid
stateDiagram-v2
    [*] --> Scheduled: booked (awaiting confirmation)
    Scheduled --> Confirmed: patient rung or messaged
    Confirmed --> Scheduled: moved to another day, time or doctor
    Scheduled --> CheckedIn: patient arrives
    Confirmed --> CheckedIn: patient arrives
    CheckedIn --> InConsultation: doctor starts
    InConsultation --> Completed: consultation finalized
    Scheduled --> Cancelled: reason required
    Confirmed --> Cancelled: reason required
    Scheduled --> NoShow: slot passed
    Confirmed --> NoShow: slot passed
    CheckedIn --> Completed: closed without a consultation, reason audited
```

#### Booking

1. A booking starts as **Scheduled** (awaiting confirmation) until someone rings or messages the patient and marks it **Confirmed**, recording how (phone, WhatsApp, SMS, in person). Moving a confirmed appointment to another day, time or doctor sends it back to Scheduled.
2. The doctor must be working then: weekly hours, break and leave are checked per branch (see [chapter 3](#3-setting-up-a-clinic)).
3. A doctor can only be in one place, so an **overlapping booking is refused** unless the front desk chooses "book anyway".
4. An appointment has a type (consultation, follow-up, treatment, check-up, emergency), a length and a reason. The calendar offers month, week, day and list views, and shades what the doctor is not working.

#### Check-in

**Check in** marks the patient arrived and opens **today's visit** with the same doctor and reason, linked to the appointment. The patient joins the waiting queue and the queue shows how long they have waited. Check-in is only allowed on the day of the appointment.

#### Walk-ins

A walk-in is the same thing in one step: **one record**, created already checked in, with today's visit opened and linked, for a new or an existing patient (a new patient can be registered in the same step). It takes the doctor's slot and joins the same waiting queue as a booked patient.

#### The waiting queue

The queue lists, per doctor: expected today, waiting (checked in, in arrival order), with the doctor, and seen today. A doctor sees only their own patients. The doctor takes the next patient with **Start consultation** ([chapter 5](#5-consultation)).

#### Exceptions

| Situation | Rule |
| --- | --- |
| Patient never arrives | **No-show**, allowed only after the slot has passed |
| Booking withdrawn | **Cancelled**, a reason is required; only while the appointment is still open |
| Arrived but no consultation will happen | The front desk may close it **without a consultation**, only with a written reason that is audited, and never when a consultation exists for the visit |
| Second visit, same patient, doctor and day | Asks for confirmation |
| Finalizing the consultation | Completes the appointment automatically; saving a draft never does |

### Visits

A **visit** is one attendance. It carries the chief complaint, diagnosis and treatment summary (filled when the consultation is finalized), notes, the doctor, and links to the appointment, the consultation, prescriptions, tests and bills. Visits can also be created directly (for example while billing).

### Data and numbers

Tables: `patients`, `patient_medical_profiles`, `enquiries`, `appointments`, `visits`, `doctor_schedules`, `doctor_time_offs`. Numbers: `NumberGenerator` (UHID, invoice, receipt).

---

## 5. Consultation

### The flow

```mermaid
flowchart TD
    Q[Waiting queue: doctor starts the next patient] --> T{Which form?}
    T -->|only usable one| F
    T -->|one already started| F
    T -->|doctor practises exactly one specialty| F
    T -->|clinic's primary specialty| F
    T -->|none of those| CH[Doctor chooses] --> F
    F[Consultation form opens] --> W[Doctor fills the form]
    W --> DR[Save draft: autosave, Ctrl+S]
    DR --> W
    W --> FI{Finalize}
    FI -->|required fields or ranges wrong| W
    FI -->|ok| LK[Locked: visit summary updated, appointment completed, follow-up created once]
    LK --> RO[Admin or the finalizer can reopen as a draft, audited]
    RO --> W
```

Before the patient is moved to *In consultation*, the application decides where the doctor will write. If no usable form exists the start is refused with a clear message instead of leaving the patient stranded. A clinic with no specialty set gets a **basic consultation**.

### The screen

- Patient card, a red **allergy banner**, active conditions and current medicines, the **previous consultation** with its vitals, and the prescriptions already written for this visit.
- Sections: vitals (blood pressure, pulse, temperature, oxygen saturation, respiratory rate, weight, height, blood sugar with the test type), chief complaint with duration and severity, history, examination, diagnosis, advice, precautions, plan, follow-up date.
- **BMI** is calculated on the server; any submitted value is ignored. Numbers are range-checked; paired fields (right and left, systolic and diastolic) have dependent rules.
- **Diagnoses** are stored as rows (one primary plus extras), each with an optional code and note, so they can be searched and reported. Suggestions come from the clinic's own earlier diagnoses only.
- From the same screen the doctor opens the prescription form, requests tests or proposes a care plan, and for physiotherapy manages therapy plans and sessions.

### Speed tools

| Tool | Behaviour |
| --- | --- |
| Quick picks | One-tap complaint words appended to the complaint, no retyping |
| Copy from the previous visit | Fills only **empty** written fields (history, examination, diagnosis, advice, plan ...) from the patient's latest consultation of the **same specialty**; never today's complaint, measurements or dates; nothing is saved until the doctor saves |
| Autosave | A quiet background save of the draft about every 45 seconds; a value that needs attention is simply left for the doctor to see when saving; finalizing is never automatic |
| Unsaved warning | Leaving with unsaved changes asks first |
| Keyboard | Enter moves to the next field; Ctrl+S (Cmd+S) saves the draft |

### Draft and final

| Rule | How it works |
| --- | --- |
| One per specialty per visit | A visit has at most one consultation per specialty; saving again replaces the draft |
| Draft | Saved anytime; moves a waiting patient to *In consultation*; never completes the visit; does not rewrite the visit summary |
| Final | Requires the template's required fields (complaint and diagnosis for general forms) and every range to pass; locks the consultation; writes complaint, diagnosis and plan to the visit; completes the appointment; creates a follow-up if a follow-up date was entered (once) |
| Reopen | Only the admin or the person who finalized it; becomes a draft again; audited |
| Versioned data | Each consultation remembers which version of the form wrote it, so old records stay readable after a form changes |
| Doctor sees own patients | A doctor can open consultations only of patients they treat |

### Specialty forms

| Specialty | Form |
| --- | --- |
| General medicine | Vitals, complaint, examination, diagnosis, advice, plan, follow-up; chronic trends on the record |
| Eye care | Both eyes, visual acuity, refraction, examination, a printable spectacle prescription |
| Dermatology | Complaint, lesion morphology, diagnosis and plan, procedures |
| Physiotherapy | Assessment, history and findings; therapy plans and sessions |
| ENT, orthopaedics, paediatrics, gynaecology, custom | The shared basic form (extensible by adding a template file) |
| Dental | Its own full module (below) |

A new specialty form is added by dropping a template file into `config/consultation_templates/`; the form, validation, printing and display all follow the template.

### Dental module

Dental has the deepest module: a **tooth chart** derived from an append-only list of findings (the newest non-voided finding of a tooth is its current condition: healthy, caries, filling, crown, root canal, implant, bridge, sealant, fractured, impacted, missing, other), **treatment plans** whose status is derived from their procedures (pending, planned, in progress, completed, cancelled), **billing from approved procedures** through the normal invoice service, **attachments** (photos, X-rays) on a private disk, **notes**, and timeline entries.

### Trends

On the patient's medical record, a **Trends** tab shows blood pressure, pulse, temperature, oxygen, respiratory rate, weight, height, BMI and blood sugar over time, read from **final** consultations (nothing is copied or stored, so a corrected consultation corrects its history). It shows numbers and the change since the previous reading only: no normal ranges and no "abnormal" flags. Each specialty can add metrics in `config/trends.php`.

### Printing

A consultation can be printed or saved as PDF. The eye form has a separate spectacle prescription print.

---

## 6. Prescriptions

A prescription **records what the doctor decided**. It never takes stock and never creates a bill. Dispensing ([chapter 8](#8-pharmacy-and-stock)) and billing ([chapter 9](#9-billing-payments-and-instalments)) are separate steps.

### Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Draft: new prescription (blank, template or repeat last)
    Draft --> Draft: save draft
    Draft --> Final: finalize (checked for completeness)
    Draft --> [*]: discard draft
    Final --> CorrectionDraft: start correction (reason required)
    CorrectionDraft --> Final2: finalize version 2
    Final2 --> [*]
    Final --> Superseded: when version 2 is finalized
    Superseded --> [*]
    Final --> Dispensed: pharmacy dispenses
    Dispensed --> Dispensed: no correction possible, write a new prescription
```

### Writing one

1. From a consultation or a patient's medical record the doctor opens a new prescription. The **allergy banner** is on screen before any medicine is entered.
2. Each line is structured:

| Field | Values |
| --- | --- |
| Medicine | Picked from the clinic's catalogue (type-ahead) or typed freely |
| Strength, form, route | Form: tablet, capsule, syrup, suspension, injection, eye drops, inhaler, cream and more; route: oral, IM, IV, SC, topical, eye, ear, nasal, inhalation and more; **injections require a route** before finalizing |
| Dose | Amount and unit (tablet, ml, mg, drop, puff, vial and more) |
| Frequency | Once daily, twice, three times, four times, every N hours, morning-afternoon-night, as needed, once immediately, or described in words |
| Timing | Before or after food, with food, empty stomach, bedtime, any time |
| Duration, quantity, refills | Days, weeks or months; quantity in a unit; refills; optional start date; instruction and internal notes |

   The older free-text columns (dosage, frequency, duration) are still filled from the structured values, so every old record, print and timeline entry keeps working.

3. To start faster the doctor picks a saved **template** or **repeats the patient's last prescription**; either **only pre-fills the form**. Nothing is saved until the doctor reviews and saves.
4. **Save draft** keeps it editable. **Finalize** checks it is complete and locks it. Both can also save the medicines as a **template**.
5. A final prescription can be printed (patient, doctor, allergies, diagnosis, medicines, advice, signature line). Drafts print with a "not valid until finalized" mark; superseded ones print marked as replaced.

### Templates

- A template holds the medicine lines, the usual diagnosis and advice. It **never** holds a patient, a date, a start date or an internal note.
- Private to its owner unless the owner shares it with the clinic; the owner (or admin) can share, make private or delete it. Names are unique per owner (case and spacing ignored).
- A medicine that was switched off since the template was saved keeps its typed name but loses its catalogue link.

### Correcting a final prescription

A final prescription is **never edited**, not even by bulk database operations through the application. To change it the doctor starts a **correction**: a new draft (version 2) copied from it, linked to it, with a reason. When version 2 is finalized, version 1 becomes *Superseded* and stays on record unchanged. Only one open correction exists per prescription (asking again returns the open one).

### Rules

| Rule | Effect |
| --- | --- |
| Draft edits | Only the doctor who wrote it (or an admin) can edit or discard a draft |
| No deletion | A final or superseded prescription can never be deleted |
| Dispensed | Once any medicine has been dispensed on a prescription, it can no longer be corrected |
| Doctor identity | A doctor always writes under their own profile; others may choose the doctor |
| Catalogue | The medicine catalogue is shared by the clinic; a switched-off medicine stays on earlier prescriptions |
| Audit | Draft saved, finalized, correction started, superseded and printed are all recorded; the audit keeps the medicine lines as a snapshot |

Tables: `medicines`, `patient_prescriptions`, `patient_prescription_items`, `prescription_templates`. Service: `PrescriptionService`, `PrescriptionTemplateService`.

---

## 7. Investigations and plans

Tests (investigations), generic care plans, and the dental and therapy plans. **There is no link to outside laboratories**: results are entered by the clinic's own staff.

### Investigations

```mermaid
stateDiagram-v2
    [*] --> Requested: doctor requests (no charge yet)
    Requested --> InProgress: sample taken / started
    Requested --> Resulted: result recorded
    InProgress --> Resulted: result recorded
    Resulted --> Resulted: result amended (audited)
    Requested --> Cancelled: reason required
    InProgress --> Cancelled: reason required
    Resulted --> [*]
    Cancelled --> [*]
```

1. **Catalogue** (admin): each test has a name, a type (laboratory, imaging, ECG, other), optional preparation instructions, and an optional link to a **billing service**. The linked service owns the price, GST and HSN, so prices live in one place. A test with no linked service can be requested but not billed.
2. **Request** (doctor): choose catalogue tests and/or type a test that is not listed, with a date, visit and notes. The price, GST and HSN are **copied onto the test** when it is requested, so a later price change never alters an earlier request. The same test cannot be listed twice in one request. Requesting **never creates a bill**.
3. **Work** (lab technician, doctor): mark a test in progress; **enter the result** as text, a finding (normal, abnormal, critical), a report file (PDF, JPG, PNG, WebP), or a combination. A result needs words or a file. Files go to the private disk and are filed as ordinary patient documents; opening one is logged. A result can be amended; the audit says it changed but never copies the clinical text.
4. **Bill** (receptionist): choose priced, uncancelled, unbilled tests and bill them on **one invoice marked "investigation"**, separate from the consultation bill, optionally taking a payment at the same time. Each test can be billed once (unique key in the database). A **billed test cannot be cancelled** (no refunds in this module).
5. **Work list**: a queue of requested tests across the branch with filters (status, type, patient); a patient page shows the full history with result entry and billing.

Tables: `investigations`, `investigation_requests`, `investigation_items`; `patient_documents.investigation_item_id`; `invoice_items.investigation_item_id`. Service: `InvestigationService`.

### Care plans

A treatment or procedure plan with an **estimate**, for specialties without a dental-style chart (eye, skin, ENT, orthopaedics, gynaecology, general procedures). Dental-only clinics use dental plans instead.

```mermaid
stateDiagram-v2
    [*] --> Proposed
    Proposed --> Accepted: patient agrees
    Proposed --> InProgress: first procedure done
    Accepted --> InProgress: first procedure done
    InProgress --> Completed: every live procedure done
    Proposed --> Cancelled: nothing billed
    Accepted --> Cancelled: nothing billed
    InProgress --> Cancelled: nothing billed
```

- Lines come from the clinic's **service list** (price, GST, HSN copied when added) or are typed freely with their own price.
- Line status: planned, done (with a date), cancelled. The **plan status follows the lines by itself**.
- Lines and the plan can be changed while open. **Billed lines are locked** and cannot be removed or cancelled; a plan with anything billed cannot be cancelled as a whole.
- **Estimate** includes GST. A **printable estimate** states it is not a bill.
- **Billing** is separate and explicit: the chosen lines go on one invoice marked "care_plan", each line at most once (unique key), optionally with a payment. Lines with no catalogue service bill fine (they carry their own name and price).

Tables: `care_plans`, `care_plan_items`; `invoice_items.care_plan_item_id`. Permissions: `care_plans.view`, `care_plans.manage`, `care_plans.bill`.

### Dental plans

Procedures per tooth with a priority; the plan's status is **derived** from its procedures (all done = completed, some started or done = in progress). Billing turns approved procedures into a bill through the normal invoice service. Tables: `dental_plans`, `dental_plan_items`, `dental_findings`, `dental_notes`, `dental_attachments`.

### Therapy plans (physiotherapy)

A plan (active, completed, cancelled) with a number of planned sessions, and sessions recorded against it with modalities, within limits. Tables: `therapy_plans`, `therapy_sessions`.

---

## 8. Pharmacy and stock

Stock has **one engine** (`InventoryStockService`) and **one ledger** (`inventory_movements`). Pharmacy dispensing is a thin, optional layer on top of it; there is no second inventory system.

### How stock works

| Concept | Rule |
| --- | --- |
| Items | Clinic-wide catalogue (SKU, name, unit, category, minimum level, cost, "track batches", "track expiry"); stock is **per branch** |
| Lots (batches) | An item that tracks batches or expiry is split into lots with batch number, expiry date and quantity |
| Ledger | Every change appends a movement (receipt, usage, adjustment in/out, damaged, expired, correction, transfer in/out, purchase return, usage reversal, **dispense**) and updates the cached balance, in one transaction |
| Locking | The (branch, item) stock row is locked `FOR UPDATE`; several rows are always locked in a fixed order so two desks can never deadlock |
| Precision | Quantities are integer thousandths and money integer paise: no floats |
| Valuation | **Moving weighted average cost** per item per branch: value rises by what was paid on every receipt and falls by quantity times the current average on every removal; a removal that empties the shelf takes all remaining value |
| First expiry first | Removals take the earliest-expiry lot first; **expired lots are never used** unless a person picks one explicitly for a write-off |
| Negative stock | Refused unless the clinic switches "allow stock below zero" on; dispensing refuses it regardless |

### Purchasing and receiving

```mermaid
flowchart LR
    P[Purchase entered: supplier, lines with quantity, cost, batch, expiry] --> A{Receive now?}
    A -->|yes| R[Stock received into the branch at cost]
    A -->|no| W[Awaiting delivery: no stock yet]
    W -->|goods arrive| R
    W -->|cancel| C[Cancelled]
    R --> RT[Purchase return to supplier, if needed]
```

- A purchase is saved as awaiting delivery or received straight away; receiving is done exactly once (safe if clicked twice). Valuation uses the line cost before tax; tax is kept separately.
- A **received** purchase cannot be cancelled; correct it with an adjustment or a purchase return.
- A **purchase return** sends received goods back: stock leaves at the current average; the supplier credit is quantity times the purchase line cost; the difference is the "price difference" in the profit and loss. Limits per line: what was received minus earlier returns, and stock on hand.

### Other stock movements

| Action | Who | Rule |
| --- | --- | --- |
| Record usage | Stock staff | Items used up; optional lot (default earliest expiry first); can be **reversed** by a new row that returns the stock at the value it took out (the original row is never edited) |
| Adjust stock | Admin | A manual change with a reason: added, removed, damaged, expired or a count correction |
| Transfer | Stock staff | Between two branches of the **same** clinic; two linked ledger rows carrying the same lot and the cost the sender held; all or nothing; goods arrive immediately |
| Alerts | Everyone with stock view | Low stock (at or below minimum), expired lots, lots expiring within the warning window, earliest first |
| Valuation | Stock view | Stock value by item and branch |

### Pharmacy dispensing

Pharmacy is **off by default** (Stock settings). When switched on, finalized prescriptions can be dispensed by someone holding the pharmacy permissions.

```mermaid
flowchart TD
    S[Pharmacist opens a finalized prescription] --> C{Prescription final?}
    C -->|draft or superseded| X1[Refused]
    C -->|final| L[For each line: quantity to hand over now]
    L --> V{Line dispensable?}
    V -->|not a catalogue medicine, no linked stock item, switched off, no price, no stated quantity| X2[Line refused with the reason]
    V -->|yes| Q{Whole number, within what is still outstanding?}
    Q -->|no| X3[Refused: only N left to dispense]
    Q -->|yes| ST{Enough usable stock? expired lots not counted}
    ST -->|no| X4[Refused: only N in stock]
    ST -->|yes| CV{Converts exactly to stock units?}
    CV -->|no| X5[Refused]
    CV -->|yes| D[One transaction: lock prescription, lock stock, take earliest-expiry lots, record the dispensing with batch and expiry]
    D --> B[Billing is a separate step]
```

#### Rules

- **Prescribing never moves stock.** Only a confirmed dispensing does, and it uses the medicine's **linked stock item**.
- **Units.** The prescription counts in the medicine's prescribing unit (tablet, ml ...). The stock item may count in a bigger unit (a strip). The medicine's **pack size** says how many prescribing units one stock unit holds; stock leaving is quantity divided by pack size and must be an exact number of thousandths, otherwise the line is refused.
- **Partial dispensing** is supported with exact remaining quantities (prescribed, dispensed, left, in stock, price per line). Several dispensings can add up to the full amount; over-dispensing is refused.
- **All or nothing.** A dispensing with several lines is one transaction: if any line fails, nothing moves.
- **Duplicate protection.** Each confirmation carries a one-time key; the same confirmation submitted twice (double click, retry) is applied once. Every dispensing of a prescription is serialized on the prescription row.
- **Records.** Each dispensing keeps the medicine, batch, expiry, quantity, price, GST, HSN, who dispensed it, when and for which patient. These rows cannot be edited or deleted.
- **Dispensed means locked.** A prescription with any dispensing can no longer be corrected.
- **Insufficient stock** is refused with a line-level message and never produces negative stock.

#### Billing medicines

Billing a dispensing is its **own recorded step**, never automatic: the dispensing's lines go on **one invoice marked "pharmacy"**, optionally with a payment. A dispensed line is billed at most once (unique key in the database), and a dispensing is billed at most once. The consultation bill is never touched. Billing the medicines needs the pharmacy-billing permission; taking a payment needs the payment permission.

#### Catalogue fields for pharmacy

On each medicine (admin only): linked stock item, **pack size**, **selling price per unit**, **GST percent**, **HSN code**. A medicine can be prescribed whether or not it is stocked; only linked, priced medicines can be dispensed.

Tables: `inventory_items`, `inventory_categories`, `inventory_suppliers`, `inventory_stocks`, `inventory_batches`, `inventory_movements`, `inventory_purchases` (+ `_items`), `inventory_purchase_returns` (+ `_items`), `inventory_transfers` (+ `_items`), `medicines`, `dispensings`, `dispensing_lines`, `dispensing_batches`. Services: `InventoryStockService`, `InventoryPurchaseService`, `InventoryPurchaseReturnService`, `InventoryTransferService`, `InventoryAlertService`, `PharmacyService`.

---

## 9. Billing, payments and instalments

Money in the application is kept in **integer paise**; amounts are shown in rupees. A saved invoice is never rewritten: it is created once, paid against, or cancelled.

### How money moves

```mermaid
flowchart TD
    subgraph Sources of an invoice
        C[Consultation or service bill: front desk]
        M[Medicine bill: pharmacy, marked pharmacy]
        T[Test bill: marked investigation]
        P[Care plan bill: marked care_plan]
        DN[Dental procedures bill]
    end
    C --> INV[Invoice: unpaid, partially paid or paid]
    M --> INV
    T --> INV
    P --> INV
    DN --> INV
    INV --> PAY[Payment: cash, UPI, card, bank transfer, cheque]
    PAY --> RC[Receipt]
    PAY --> BAL[Invoice balance and status update]
    INV -->|big bill| EMI[EMI plan: schedule of instalments]
    EMI --> EP[Instalment payments, oldest due first]
    EP --> RC
    INV -->|mistake| CX[Cancelled: balance zero, payments stay on record]
```

### Creating an invoice

1. The receptionist chooses the patient, the invoice date (not in the future) and, optionally, the visit and doctor. "Record today's visit" can create the visit from the bill.
2. Lines come from the **service list** (up to 50): quantity, unit price (prefilled from the catalogue), line discount, GST percent. A **doctor-fee** line is named after the doctor and takes that doctor's consultation fee.
3. An optional **bill-level discount** (a fixed amount or a percent of the subtotal) needs a **reason**.
4. Optionally a payment is taken at the same time (partial or full).
5. The invoice is saved in one transaction with its lines, number and first payment; a failed payment leaves no half-made invoice.

Invoice numbers come from the gap-free sequence (`INV-2026-00021`). Cap: a line may not exceed 9,999,999.99 and the invoice must fit the money column.

#### The arithmetic (`InvoiceCalculator`)

| Step | Rule |
| --- | --- |
| Line gross | quantity x unit price |
| Line taxable | gross minus the line discount (the discount may not exceed the gross) |
| Line tax | round(taxable x GST percent / 100) |
| Subtotal | sum of line taxable amounts |
| Bill discount | comes off the subtotal (fixed rupees or percent) |
| Tax | sum of line tax, scaled by (subtotal minus discount) / subtotal, so the bill discount also reduces tax |
| Grand total | subtotal minus discount plus tax |

Everything is computed in integer paise and rounded half up. GST is **exclusive** (added on top). The invoice form's JavaScript mirrors these rules exactly so the preview and the saved bill agree. A bill with a zero total is saved as paid.

#### Invoice sources

An invoice has an optional **source**: none (an ordinary bill), `pharmacy` (medicines dispensed), `investigation` (tests), `care_plan` (plan procedures). Lines that bill something recorded elsewhere carry their own name, price and HSN and point at the record they bill (dispensing line, test, plan line), each unique, so it can be billed once. Such lines need no catalogue service.

### Invoice statuses

| Status | Meaning |
| --- | --- |
| Unpaid | Nothing paid yet |
| Partially paid | Some paid, balance remains |
| Paid | Balance zero |
| Cancelled | Cancelled with a reason; balance zero; **payments already received stay on record** (no refund is made by cancelling); refused while the invoice has an open EMI plan (cancel the plan first) |

### Payments and receipts

- **Collect due** on an invoice: amount (cannot exceed the balance and must be above zero), payment mode (cash, UPI, card, bank transfer, cheque), a **reference number for every non-cash mode**, the payment date (not in the future) and optional notes.
- The invoice row is locked while the payment is applied, so two people cannot overpay it. A cancelled invoice and an invoice on an open EMI plan refuse direct payments (take them through the plan).
- Every payment gets a **receipt** from the gap-free sequence (`RCP-...`), viewable and printable as a page or PDF.
- **Receive payment from the patient page:** one amount from the patient applied to their unpaid bills, **oldest first**. Each bill still gets its own receipt row (so each bill's history stays exact); the rows share a batch reference so **one combined receipt** can be printed for the one handover of cash.
- Taking a payment while billing (tests, plans, medicines) also needs the payment permission.

### EMI (instalment) plans

For a big treatment the clinic can split what is owed into monthly instalments.

```mermaid
stateDiagram-v2
    [*] --> Active: plan created with schedule (and optional down payment)
    Active --> Completed: every instalment paid
    Active --> Defaulted: admin marks defaulted
    Defaulted --> Active: reactivated
    Active --> Cancelled: cancelled
    Active --> Active: unpaid part rescheduled by admin, old schedule kept as snapshot
```

| Item | Rule |
| --- | --- |
| Creation | Treatment name, total, optional down payment (recorded as a payment), start date, due day, and either the **number of months** or the **monthly amount** (the other is derived); optionally tied to an invoice and a visit |
| Schedule | Covers total minus down payment. Months mode: each instalment is the amount divided by months rounded down to a whole rupee and the **last** instalment absorbs the rounding. Monthly mode: instalments of the monthly amount and the last one is the smaller remainder. The first due date is the first occurrence of the due day on or after the start date; a due day beyond a short month (31) falls on that month's last day |
| Instalment status | Pending, partially paid, paid, overdue |
| Payments | **Any amount** up to the plan balance; allocated to the oldest unpaid instalment first and the excess carries to the next; paying the whole balance is an early settlement. The plan row is locked while paying |
| Overdue | Unpaid instalments past their due date are flagged by a daily job and live in lists and the dashboard; a WhatsApp reminder link is offered |
| Reschedule (admin) | Replaces the unpaid part of the schedule; the old schedule is kept as a snapshot; paid instalments stay; a part-paid instalment is closed at what was paid |
| Dues | "EMI dues" lists what is due; dashboard figures count EMI money once |

Tables: `invoices`, `invoice_items`, `payments`, `emi_plans`, `emi_installments`, `emi_payment_allocations`, `emi_reschedules`, `number_sequences`. Services: `InvoiceService`, `InvoiceCalculator`, `PaymentService`, `PatientPaymentService`, `EmiService`, `EmiScheduleGenerator`, `EmiPaymentService`.

### Limits (by decision)

No refunds and no credit notes yet: a cancelled invoice keeps its payments on record, and a billed test, procedure or dispensing cannot be reversed.

---

## 10. Follow-ups, reminders and the daily jobs

### Follow-ups

A follow-up is a promise to see or contact a patient again.

```mermaid
stateDiagram-v2
    [*] --> Scheduled: created (by hand or from a finalized consultation's follow-up date)
    Scheduled --> Completed: patient came or was contacted
    Scheduled --> Rescheduled: moved; the old record is kept, the new one points back
    Scheduled --> Cancelled
    Scheduled --> Missed: daily job, nobody actioned it before today
```

- **Created** by hand (patient, doctor, date, optional time, reason, notes), or automatically **once** when a consultation is finalized with a follow-up date (and the person finalizing may manage follow-ups).
- **Contact** records how the patient was reached (phone, WhatsApp, SMS, in person) in the follow-up's notes; every contact is kept, and the follow-up stays open until completed, booked or cancelled.
- **Book** turns the follow-up into an appointment; **Complete and open a visit** completes it and links the new visit.
- **Reschedule** keeps the old record (status *Rescheduled*) and the new one points back to it.
- Lists show today's, upcoming and missed follow-ups; the dashboard counts missed ones.

### Reminders

The application does not send messages by itself. It prepares **WhatsApp links** with the message already written (follow-up reminder, EMI instalment reminder, appointment message) that staff open to send from their own WhatsApp.

### Scheduled jobs

These run through the Laravel scheduler (a cron entry running `php artisan schedule:run` every minute is required on the server).

| Time | Command | Effect |
| --- | --- | --- |
| 00:10 | `emi:mark-overdue` | Flags unpaid instalments past their due date (lists and the dashboard also compute this live) |
| 00:15 | `followups:mark-missed` | Scheduled follow-ups from before today that nobody actioned become Missed |
| 00:20 | `expenses:generate-recurring` | Creates every recurring expense that is due, as *submitted* for approval; idempotent |

Each job uses `withoutOverlapping`, so a slow run never doubles up.

---

## 11. Back office

Expenses, staff, attendance, payroll, and the reports that read everything.

### Expenses

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Submitted: submit
    Submitted --> Approved: approver approves
    Submitted --> Rejected: approver rejects
    Rejected --> Draft: edit again
    Approved --> Draft: approval reversed (reason required)
```

- Entries have a category, date, amount and notes. Only **draft** and **rejected** entries can be edited or deleted; submitted and approved entries are locked. Deletion is soft and the audit log keeps the history.
- **Only approved expenses count** in reports and the profit and loss.
- Every step runs in a transaction with the row locked, so two people cannot approve and edit at once. Who may do a step is decided by the expense policy (`expenses.manage`, `expenses.approve`).
- **Recurring expenses** (weekly, monthly, quarterly, yearly, with start and optional end date) create one expense per due date, as *submitted*, so a recurring rent still needs an approver. Generation is idempotent (a unique index on schedule and date) and changing a schedule never rewrites expenses that already exist.

### Employees and attendance

- The **employee list** holds staff for attendance and payroll. A person who can log in can be added to it in one click; the record stays in step with the login's name and phone, and a switched-off login leaves the active list.
- **Attendance** is marked on a daily sheet: present, absent, half day, leave. The sheet lists active employees who had joined by then, plus anyone who already has a record that day (history stays visible after someone is deactivated). Saving skips blank rows and untouched rows. Staff can correct up to **3 days** back; older dates need `attendance.edit_past`; future dates can never be marked. A monthly grid shows counts per employee.

### Payroll

```mermaid
flowchart LR
    ST[Salary structure per employee: basic plus earning and deduction lines] --> G[Generate a month from attendance]
    G --> D[Draft: entries can be refreshed and adjusted]
    D --> R[Reviewed]
    R -->|reopen| D
    R --> A[Approved: figures frozen]
    A --> P[Pay each entry: creates the salary payment]
    P --> PD[Run is Paid when every entry is settled]
    D -. reverse unpaid .-> RV[Reversed: kept for history, month can be generated again]
    A -. reverse unpaid with reason .-> RV
```

- **Salary structure**: a basic plus lines, each an earning or a deduction, either a fixed amount or a percent of the *earned* basic, with a flag saying whether a fixed line is prorated.
- **Calculation** (`PayrollCalculator`, pure arithmetic): the salary month is its calendar days; days before the joining date are not payable; present is a full day, half day is half, leave is paid (configurable), absent is unpaid, no record is paid (configurable); payable days divided by month days is the proration factor; money in integer paise, rounded half up. **No statutory deduction (PF, ESI, TDS) is ever computed**: only the lines the clinic put in the structure.
- **Adjustments** (a bonus, an advance recovery) apply to one month's entry. Refresh recalculates a draft entry from current attendance and keeps adjustments.
- **Approve** freezes the figures and pays nothing. **Pay** is a separate explicit action per entry and creates the `salary_payments` row, the one ledger of money paid. A paid entry cannot be reversed.
- Employees see their own payslips (`payroll.self`).

### Profit and loss

Two bases are always shown side by side and never mixed:

| Basis | Revenue | Minus |
| --- | --- | --- |
| **Cash** (headline "net operating result") | Receipts by payment date | Approved expenses by expense date |
| **Accrual** (billed) | Grand total of non-cancelled invoices by invoice date | The same approved expenses |

The billed column also carries an **inventory cost** block (stock consumed net of reversals, write-offs, count differences, the purchase-return price difference, and dispensed medicine), which is the cost of stock used and never changes the cash column.

### GST reports

Built from saved invoices on an accrual basis (by invoice date; cancelled invoices left out), always adding up to the invoices' own totals. They are **accountant aids, not GST returns**: nothing is filed or validated with the GST portal. CSV and Excel exports need `gst.export`.

### Analytics, reports and the audit log

- **Dashboard**: today's collection, month to date, outstanding, patients, staff present, needs-attention lists (overdue EMI, missed follow-ups, bills with a balance), stock alerts, charts of collection and payment modes.
- **Financial analytics**: cards and charts assembled from the same metrics, with no separate arithmetic.
- **Reports** (`reports.view`): a registry of 25 reports, each viewable on screen and exportable to **Excel and PDF**, filtered by date, branch and similar. Money: daily collection, invoices, payments, payment methods, outstanding dues, doctor revenue, branch revenue, EMI. Patients: follow-ups. Staff: attendance, salary, payroll (by run, employee, branch). Expenses: register, by category, by period, by branch, expenses versus collection, profit and loss. Stock: stock, low stock, expiry, movements, purchases, and a **reconciliation** that flags a stock balance that disagrees with the ledger.
- **Audit log**: who did what, when, from which address, with old and new values; filterable by module and person. Sensitive text (clinical notes, results, template content) is recorded as "changed", never copied. An action done while a platform owner was viewing as support records who impersonated.

Tables: `expense_categories`, `expenses`, `expense_recurrings`, `employees`, `attendances`, `payroll_structures`, `payroll_structure_lines`, `payroll_runs`, `payroll_entries`, `payroll_entry_lines`, `salary_payments`, `activity_logs`.

---

## 12. Patient portal, API and website

### Patient portal

A patient can have a separate login to see their own records. It is **separate from staff login** (its own address under `/patient`, its own session guard).

```mermaid
flowchart LR
    A[Admin creates a portal account on the patient page] --> B[Patient signs in at /patient/login]
    B --> H[Home]
    H --> V[Their visits and visit details]
    H --> BI[Their bills and bill details]
    A --> M[Admin can reset the password, switch it off, or view as the patient]
```

- The admin creates, resets and switches off a patient's portal account from the patient page, and can **view as the patient** (an exit control returns to staff view).
- The portal shows only that patient's visits and bills. Staff-only data (clinical notes, audit, other patients) is not reachable.
- Portal accounts belong to the clinic's patients and never cross clinics.

### API (version 1)

Token-based access for external systems, enabled per user with the `api.access` permission (never delegable).

| Method and path | Purpose |
| --- | --- |
| `POST /api/v1/auth/login`, `logout`, `logout-all`, `GET /auth/me` | Obtain and revoke tokens |
| `GET /api/v1/patients`, `/{id}` | Patients visible to the token's user |
| `GET /api/v1/doctors` | Doctors |
| `GET` and `POST /api/v1/appointments`, `GET /{id}` | List and book appointments (booking goes through the same appointment rules) |
| `GET /api/v1/visits`, `/{id}` | Visits |
| `GET /api/v1/invoices`, `/{id}`, `GET /payments`, `/{id}` | Bills and payments |
| `GET /api/v1/treatment-plans`, `/{id}` | Dental treatment plans |
| `GET /api/v1/dashboard/summary` | Dashboard figures |

Errors come back in a JSON envelope, and the same clinic and branch isolation applies as on the screens. Service: `ApiTokenService`.

### Public website and enquiries

The marketing website lives in the same application, on its own address and cookie.

| Page | Purpose |
| --- | --- |
| Home, Products, Product, Solutions, Features, About, FAQ, Privacy and terms | What the product is and does |
| Pricing and Request a quotation | Plans and a written quotation request |
| Book a demo / Request a demo, Contact | Enquiry forms |
| (Removed) Demo checkout | The old simulated checkout is no longer routed: its addresses redirect to the quotation form. **The website takes no online payment of any kind.** |

Flow: a visitor submits a form; the enquiry is **saved first** (a mail error never loses it; a double submission is saved once; mail then goes out best-effort); the platform owner sees it in the **website enquiries** inbox, sets its status, adds notes and a follow-up date, and acts on it ([chapter 1](#1-clinic-lifecycle)).

Content is editable by the platform owner without code, under **Website** in the platform panel: **Pages** (wording of every page and custom pages under `/p/`, saved as a draft, previewed, then published with a confirmation; per-page SEO, share image, menu and indexing), **Branding & contact** (logo, favicon, footer, social links, a switch to hide the whole site from search engines), **Products**, **Pricing** (four plans with branch, user and support limits; prices are free text and start as "On request"), **FAQ**, **Images** (JPG, PNG, WebP up to 4 MB; SVG is refused), **Enquiries** (search, filter, status, notes, follow-up date, CSV export) and a **Change log** of every change. The demo form asks for clinic name, contact person, clinic type, number of doctors and branches. By design the website carries no invented testimonials, customers or statistics.

Tables: `demo_requests`, `marketing_enquiries`, `marketing_enquiry_events`, `marketing_faqs`, `marketing_media`, `marketing_pages`, `marketing_plans`, `marketing_products`, `marketing_settings`, `patient_accounts`, `api_tokens`.

---

## 13. Rules that apply everywhere

These rules are enforced by the application itself, in shared code, rather than by each screen.

| Rule | How it is enforced |
| --- | --- |
| **Clinic isolation** | Global query scope on every clinic-owned model (`BelongsToOrganization`); route model binding goes through it; another clinic's record answers "not found" |
| **Branch isolation** | A second scope on branch-owned models (`BelongsToBranch`); catalogues are clinic-wide, stock and records are per branch |
| **Permissions** | One permission list per role plus the clinic's own adjustments; every menu item, button, route and policy ends in `User::hasPermissionTo` |
| **Gap-free numbers** | `NumberGenerator` locks a sequence row (per type and year) inside a transaction: UHID, invoice and receipt numbers are never duplicated or skipped; platform payments use their own `SUB-` series |
| **Money** | Integer paise in calculations; `decimal(12,2)` columns; rounded half up; every money action runs in a transaction with the row locked |
| **Stock** | Changed only through `InventoryStockService`: appended ledger rows, locked balance rows, no floats, no negative balance for dispensing |
| **Billing is separate** | Prescribing, requesting tests, proposing plans and dispensing never create a bill; each bill is an explicit, recorded step with a unique key per billed line |
| **Immutability** | Final prescriptions, dispensing records and care-plan billed lines cannot be edited; corrections create a new linked version and keep the old one; a final consultation is locked until reopened by the admin or its finalizer |
| **No hard deletes of clinical or financial records** | Patients, prescriptions, documents and similar records are soft-deleted or cancelled, never destroyed |
| **Audit** | `ActivityLog`: who, what, when, from which address, old and new values, and who was impersonating; clinical free text and results are masked to "changed"; admins read it on the Audit log screen |
| **Idempotency** | Double clicks and retries are harmless: dispensing carries a one-time key, website enquiries are saved once, recurring expenses have a unique key per date, receiving a purchase is exactly once |
| **Concurrency** | Locks in a fixed order (prescription row, then stock rows by item) so two people cannot corrupt a balance or deadlock |
| **Files** | Reports, photos and attachments sit on a **private** disk, never in a public folder, and open only through a checked route that logs each opening; uploads are limited by type (PDF, JPG, PNG, WebP, content-sniffed), size, and rate |
| **Time** | The clinic's own time zone throughout; nothing converts between time zones |
| **Surfaces** | Website, clinic application and platform admin run on separate addresses with separate cookies |
| **Subscription** | Applied to every clinic screen: reminder while overdue, read-only after the grace days |
| **Additive changes** | Database changes add columns and tables and never rewrite existing records; each is tried on a copy of real data and backed up first |

### Naming of records and statuses

| Record | Statuses |
| --- | --- |
| Appointment | Scheduled, Confirmed, Checked in, In consultation, Completed, Cancelled, No-show |
| Consultation | Draft, Final |
| Prescription | Draft, Final, Superseded |
| Investigation | Requested, In progress, Resulted, Cancelled |
| Care plan | Proposed, Accepted, In progress, Completed, Cancelled (lines: Planned, Done, Cancelled) |
| Dental plan item | Pending, Planned, In progress, Completed, Cancelled |
| Invoice | Unpaid, Partially paid, Paid, Cancelled |
| EMI plan / instalment | Active, Completed, Defaulted, Cancelled / Pending, Partially paid, Paid, Overdue |
| Follow-up | Scheduled, Completed, Missed, Cancelled, Rescheduled |
| Enquiry | New, Contacted, Booked, Closed |
| Purchase | Ordered, Received, Cancelled |
| Expense | Draft, Submitted, Approved, Rejected |
| Payroll | Draft, Reviewed, Approved, Paid, Reversed |
| Attendance | Present, Absent, Half day, Leave |
| Therapy plan | Active, Completed, Cancelled |

---

### Visual styles (appearance)

Every staff user, and the patient portal and sign-in pages on a device, can choose one of six looks. A **style** (Classic Teal, Apple Clean, Midnight Indigo, Warm Minimal, Modern Ocean, Liquid Glass) is separate from **Light or Dark**, and every style has both.

| Part | How it works |
| --- | --- |
| Where it is set | The palette button in the top bar (quick preview) and **My Profile, Visual style** (preview and apply, with live light and dark miniatures) |
| Preview | Choosing a style only **previews** it in this tab. A bar offers **Apply** or **Back to my style**. Nothing is saved until Apply |
| Saved | Applying saves it on the user (`users.ui_style`) and on the device (so the sign-in page matches). Light or Dark stays a device setting. The portal remembers the choice on the device only |
| Default | Nobody is moved to a new style. Users who have not chosen see the original **Classic Teal** design |
| Files | `public/css/themes.css` (all style tokens, light and dark), `config/ui_styles.php` (the list), `public/js/theme.js` (preview, apply, persist), `partials/style-picker`, `profile/edit` |
| Rules | Components read design tokens only; a style never changes layout logic or business rules. Success, warning, danger and pending colours are not set by any style, so they mean the same everywhere. Liquid Glass blurs only navigation, menus, modals and a few dashboard tiles; tables, forms, prescriptions and bills stay on opaque surfaces, and it falls back to solid surfaces where blur is unavailable or reduced transparency or motion is requested |
| Print | Printed and PDF documents (prescriptions, bills, receipts, payslips, reports) do not use styles and print the same in every style |

---

## 14. A day in a clinic, end to end

One patient, one morning, following every record that gets created. Names and numbers are illustrative.

### 08:30, the day opens

The receptionist signs in. The dashboard shows today's appointments, follow-ups due, overdue instalments and stock alerts. The pharmacy and test list were set up earlier from the setup checklist.

### 09:10, booking

Priya Sharma phones for a check-up. If she has no record, the receptionist registers her: the application issues a UHID such as `PAT-2026-00003` and records her allergies as *not recorded*. The receptionist books a 15-minute appointment with Dr. Rao for 10:00. The application checks Dr. Rao's hours and leave and that he is free; the appointment is **Scheduled**. A call or message later marks it **Confirmed**.

### 09:55, arrival

Priya arrives. **Check in** opens today's visit linked to the appointment and puts her in the waiting queue (**Checked in**), showing her waiting time.

### 10:05, consultation

Dr. Rao starts her from the queue: the appointment becomes **In consultation** and the form opens (the application picked it from his specialty). The red banner reminds him her allergies are not recorded. He taps *Fever* and *Cough* for the complaint, records blood pressure 134/86, pulse 82 and weight 78 kg, and writes the diagnosis. The draft saves itself every 45 seconds.

### 10:12, the three things that come out of a consultation

1. **Prescription.** He writes Amoxicillin and Paracetamol (picked from the catalogue) and saves a template "Bronchitis (adult)". He finalizes: it is now locked and printable. **Nothing was taken from stock and nothing was billed.**
2. **Test.** He requests a complete blood count (**Requested**, price copied from the service list, no charge yet).
3. **Care plan.** For a minor procedure series he proposes a plan with an estimate (**Proposed**).

He finalizes the consultation: it locks, the visit gets the complaint, diagnosis and plan, the appointment becomes **Completed**, and his follow-up date creates a follow-up for five days later.

### 10:30, front desk

Rita bills the **consultation**: Dr. Rao's fee with GST, Priya pays part in cash, the rest later. Invoice `INV-2026-00021` is **Partially paid** and a receipt `RCP-2026-...` is issued. She also bills the **blood count** on its own invoice marked *investigation* and takes a UPI payment with its reference.

### 10:45, laboratory

Tara, the lab technician, sees the blood count in the work list, marks it in progress and later enters the result and attaches the report PDF. The test shows **Resulted** and the finding is on Priya's record; opening the file is logged.

### 11:00, pharmacy

Pia, the pharmacist, opens the finalized prescription. She dispenses 10 Paracetamol tablets from the earliest-expiry batch; the application converts tablets to strips by the pack size, checks stock and records the batch and expiry. Priya will return for the rest, so this is a **partial dispensing** with 5 tablets still outstanding. Asking for more than the 5 left is refused. Pia then **bills the medicines**: a pharmacy invoice for those 10 tablets, with a cash payment. The prescription can no longer be corrected.

### Afternoon

Priya's balance for the consultation bill is paid from her patient page: one amount is applied to her oldest unpaid bills first, each with its own receipt and one combined slip. The doctor marks a care-plan procedure done; the plan becomes **In progress**.

### Five days later

The follow-up appears in the day's list; the receptionist rings her with the prepared WhatsApp link and books the appointment from it, so the follow-up is **Completed**. The new consultation offers *Copy from the previous visit*, and her **Trends** tab now shows two blood-pressure readings and the change.

### At close

The admin's reports show the day's collection by payment mode, doctor revenue and outstanding dues. Every step above is in the audit log with who did it and when. Overnight the scheduler flags overdue instalments, marks unactioned follow-ups as missed, and creates any recurring expenses that fell due.

---

## 15. Data model

About 98 tables. This page shows how the main ones relate and where each workflow keeps its data. Every clinic-owned table carries `organization_id`; branch-owned tables also carry `branch_id`.

### Patient, visit and clinical records

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ BRANCHES : has
    ORGANIZATIONS ||--o{ DOCTORS : employs
    PATIENTS ||--o{ APPOINTMENTS : books
    PATIENTS ||--o{ VISITS : attends
    APPOINTMENTS |o--o| VISITS : "check-in opens"
    DOCTORS ||--o{ VISITS : sees
    VISITS ||--o{ VISIT_CONSULTATIONS : "one per specialty"
    VISIT_CONSULTATIONS ||--o{ CONSULTATION_DIAGNOSES : lists
    PATIENTS ||--o{ PATIENT_PRESCRIPTIONS : receives
    PATIENT_PRESCRIPTIONS ||--o{ PATIENT_PRESCRIPTION_ITEMS : contains
    PATIENT_PRESCRIPTIONS |o--o| PATIENT_PRESCRIPTIONS : "supersedes"
    MEDICINES ||--o{ PATIENT_PRESCRIPTION_ITEMS : "picked from"
    PATIENTS ||--o{ INVESTIGATION_REQUESTS : has
    INVESTIGATION_REQUESTS ||--o{ INVESTIGATION_ITEMS : lists
    INVESTIGATIONS ||--o{ INVESTIGATION_ITEMS : "catalogue entry"
    PATIENTS ||--o{ CARE_PLANS : has
    CARE_PLANS ||--o{ CARE_PLAN_ITEMS : lists
    PATIENTS ||--o{ PATIENT_DOCUMENTS : keeps
    INVESTIGATION_ITEMS ||--o{ PATIENT_DOCUMENTS : "result file"
```

### Money

```mermaid
erDiagram
    PATIENTS ||--o{ INVOICES : billed
    INVOICES ||--o{ INVOICE_ITEMS : lines
    SERVICES |o--o{ INVOICE_ITEMS : "price list"
    INVOICES ||--o{ PAYMENTS : "paid by"
    PAYMENTS }o--o| EMI_PLANS : "or paid through"
    EMI_PLANS ||--o{ EMI_INSTALLMENTS : schedule
    EMI_PAYMENT_ALLOCATIONS }o--|| PAYMENTS : "splits"
    EMI_PAYMENT_ALLOCATIONS }o--|| EMI_INSTALLMENTS : "pays"
    DISPENSING_LINES |o--o| INVOICE_ITEMS : "billed once"
    INVESTIGATION_ITEMS |o--o| INVOICE_ITEMS : "billed once"
    CARE_PLAN_ITEMS |o--o| INVOICE_ITEMS : "billed once"
```

`invoice_items` has three unique, nullable keys (`dispensing_line_id`, `investigation_item_id`, `care_plan_item_id`), which is how the database guarantees a recorded line is billed at most once. `invoices.source` says where a bill came from (none, `pharmacy`, `investigation`, `care_plan`).

### Stock and pharmacy

```mermaid
erDiagram
    INVENTORY_ITEMS ||--o{ INVENTORY_STOCKS : "per branch"
    INVENTORY_ITEMS ||--o{ INVENTORY_BATCHES : lots
    INVENTORY_STOCKS ||--o{ INVENTORY_MOVEMENTS : ledger
    INVENTORY_BATCHES ||--o{ INVENTORY_MOVEMENTS : "lot movement"
    MEDICINES |o--o| INVENTORY_ITEMS : "optional link"
    PATIENT_PRESCRIPTIONS ||--o{ DISPENSINGS : "dispensed in"
    DISPENSINGS ||--o{ DISPENSING_LINES : lines
    DISPENSING_LINES ||--o{ DISPENSING_BATCHES : "batch and expiry"
    DISPENSING_BATCHES }o--|| INVENTORY_MOVEMENTS : "stock out"
    INVENTORY_PURCHASES ||--o{ INVENTORY_PURCHASE_ITEMS : lines
    INVENTORY_PURCHASES ||--o{ INVENTORY_PURCHASE_RETURNS : "returned"
    INVENTORY_TRANSFERS ||--o{ INVENTORY_TRANSFER_ITEMS : lines
```

### Where each area keeps its data

| Area | Tables |
| --- | --- |
| Platform and tenancy | `organizations`, `branches`, `branch_user`, `users`, `settings`, `organization_specialties`, `organization_role_permissions`, `organization_payments`, `subscription_orders`, `platform_activity`, `platform_sequences` |
| Access | `roles`, `permissions`, `role_has_permissions`, `model_has_roles`, `model_has_permissions`, `api_tokens`, `patient_accounts` |
| Doctors | `doctors`, `doctor_schedules`, `doctor_time_offs`, `doctor_specialties`, `departments` |
| Front desk | `patients`, `patient_medical_profiles`, `patient_conditions`, `patient_medications`, `patient_clinical_notes`, `enquiries`, `appointments`, `visits`, `follow_ups` |
| Consultation | `visit_consultations`, `consultation_diagnoses`, `therapy_plans`, `therapy_sessions` |
| Dental | `dental_findings`, `dental_plans`, `dental_plan_items`, `dental_notes`, `dental_attachments` |
| Prescribing | `medicines`, `patient_prescriptions`, `patient_prescription_items`, `prescription_templates` |
| Tests and plans | `investigations`, `investigation_requests`, `investigation_items`, `care_plans`, `care_plan_items`, `patient_documents` |
| Pharmacy and stock | `inventory_*` tables, `dispensings`, `dispensing_lines`, `dispensing_batches` |
| Billing | `services`, `invoices`, `invoice_items`, `payments`, `emi_plans`, `emi_installments`, `emi_payment_allocations`, `emi_reschedules`, `number_sequences` |
| Back office | `expense_categories`, `expenses`, `expense_recurrings`, `employees`, `attendances`, `payroll_structures`, `payroll_structure_lines`, `payroll_runs`, `payroll_entries`, `payroll_entry_lines`, `salary_payments` |
| Audit | `activity_logs` |
| Website | `demo_requests`, `marketing_enquiries`, `marketing_enquiry_events`, `marketing_faqs`, `marketing_media`, `marketing_pages`, `marketing_plans`, `marketing_products`, `marketing_settings` |
| Framework | `migrations`, `cache`, `cache_locks`, `sessions`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens` |

### Notes

- **Soft deletes**: patients, doctors, users, documents and other records carry `deleted_at`; history is kept.
- **Snapshots**: prices, names and batch data are copied onto test lines, plan lines, dispensing lines and invoice lines when created, so later catalogue changes never alter history.
- **Foreign keys**: used throughout, with `restrict` for clinical and financial history and `set null` only for optional links.

---

## 16. Future architecture: organization-wide patient identity

> **Status: designed, not built.** Nothing in this chapter exists in the application. It records the agreed decision to defer cross-branch patient identity and the safest way to build it later. Today a patient is one record in one branch (chapter 4 and chapter 15).

Audience: the clinic owner and the engineers who will build it.

### 1. Where we are today (facts from the current system)

- A patient is one row in `patients`, stamped with `organization_id` and `branch_id`. Every query is limited to the signed-in organization (global scope `organization`) and to the branch the user is working in (global scope `branch`).
- The patient number (UHID) is unique **per organization** (`patients_organization_id_uhid_unique`). Phone numbers are indexed but **not unique**.
- 24 tables carry a `patient_id` (visits, invoices, payments, prescriptions, dispensings, records, appointments, documents, EMI plans and others). All of them point at that one branch-bound `patients` row.
- Result: if the same person visits two branches of one organization, they are two unrelated patient rows with two histories. Nothing links them, and nothing is ever merged automatically.

This is safe but incomplete. The goal of the future work is a single identity across branches **without** weakening the isolation that exists today.

### 2. Core idea: separate "who the person is" from "what happened at a branch"

Introduce a new layer above `patients`; do not change what a `patients` row means.

| Layer | Holds | Scope |
|---|---|---|
| **Person (identity)** — new table, working name `patient_identities` | Stable organization-wide ID, legal name, date of birth, sex, verified phone(s), optional national ID reference, identity status | One organization. Never crosses organizations. |
| **Patient record** — the existing `patients` row | Branch registration: branch UHID, local contact details, notes, and the branch's own visits, bills, prescriptions, dispensings, documents | One branch (as today) |

Each patient record gets a nullable `identity_id`. A person with records at three branches has one identity and three patient records. Existing tables keep pointing at `patients.id`, so no existing foreign key changes.

**Identity is shared; clinical and financial records are not.** Linking two records does not copy or move anything. It only says "these records are the same person".

### 3. Recognizing one patient across branches

1. **Link, never overwrite.** When staff at Branch B search for a patient, the search also looks at identities in the same organization. A match shows "Known at Branch A" with a minimal summary (name, age, sex, masked phone). It does not reveal diagnoses, bills or documents.
2. **Matching signals, strongest first:** verified phone number plus date of birth; national or insurance ID where the clinic records one; exact name plus date of birth plus phone. Name alone is never enough.
3. **A person confirms the link, not the system.** A front-desk user chooses "this is the same person" and the link is created with an audit entry (who, when, which signals). Weak matches are only suggestions.
4. **Registering at a new branch** creates a new patient record at that branch and attaches it to the existing identity when linked. The branch gets its own UHID, so existing IDs and printed documents are unaffected.

### 4. What is shared across branches, and what is not

Decided per data type, as organization settings, **off by default**:

- **Always shared inside the organization (identity layer only):** name, date of birth, sex, phone, identity status.
- **Safety-critical, shared by default once linked:** allergies and the allergy state (recorded / none known / not recorded), because a missed allergy at another branch is a patient-safety risk. This respects the existing three-state allergy model; "unknown" must never be merged into "none".
- **Shared only when the organization enables it and the user's role permits it:** a read-only timeline of diagnoses, finalized prescriptions and dispensing summaries from other branches. Marked clearly as "from Branch A", never editable from Branch B.
- **Never shared:** billing, payments, EMI plans, documents, internal notes, other branches' stock or pharmacy detail.

Prescriptions stay immutable and versioned inside the branch that wrote them. A dispensing always belongs to the branch whose stock was used. A prescription written at one branch could only ever be dispensed at another through an explicit, separate feature, not by identity linking.

### 5. Preventing cross-organization data leakage

The identity layer must be at least as strict as today's isolation.

1. **`organization_id` on `patient_identities`, set from the signed-in user, never from request input.** A global scope identical to `BelongsToOrganization` applies to every identity query, including route-model binding.
2. **Composite integrity in the database.** Link and merge tables use composite foreign keys (`identity_id`, `organization_id`) so a record from organization A cannot be linked to an identity of organization B even through a bug.
3. **Matching is always organization-bounded.** Phone and date-of-birth lookups include `organization_id` in the query. There is no platform-wide patient search, and no cross-organization duplicate detection. Two organizations can hold the same real person with no link between them.
4. **Support and platform staff.** Platform administrators work on the separate admin host with their own session; they get counts and health data, not patient identities, unless an audited support action is explicitly used.
5. **Tests that must exist before release:** an organization-A user cannot read, link, merge, or even discover (via timing or error messages) any identity of organization B; the same phone number in two organizations never produces a suggestion; the same checks on the API and on exports.
6. **Patient portal.** Portal accounts attach to one patient record today. A future portal that spans branches must authenticate against the identity and only list records inside that identity's organization.

### 6. Finding and safely merging duplicates

Duplicates will exist (same person registered twice at one branch, or at two branches before linking).

**Detection (read-only, on a schedule or on demand):**
- Candidate pairs within one organization using phone + date of birth, exact normalized name + date of birth, and similarity on name + phone.
- Each pair gets a score and a reason list, stored as a **suggestion**. Suggestions change nothing.

**Review:** a user with a dedicated permission (for example `patients.merge`) sees both records side by side: demographics, visit counts, last visit, allergies, open balances, open prescriptions. They choose "same person", "different people" (remembered so it is not suggested again), or "decide later".

**Two levels of action, in this order:**
1. **Link** (section 3): both records stay, both keep their UHIDs and histories, they share one identity. This is reversible and is the default outcome.
2. **Merge into one record** (rare, same branch only): moves child rows (visits, invoices, prescriptions and so on) from the duplicate to the survivor. This is irreversible in practice, so it needs:
   - a second approver for any record that has invoices, payments or prescriptions;
   - a full snapshot of the duplicate row and a per-table list of moved child row ids, stored in a `patient_merges` table, so the merge can be reversed;
   - the duplicate is **soft-retired**, not deleted: it keeps its UHID, and old UHIDs resolve to the survivor (an alias table), so printed bills and prescriptions still look up correctly;
   - blocking rules: never merge records whose finalized prescriptions or dispensings would become inconsistent (immutable rows are re-pointed only through a controlled, audited path, never by a bulk update); never merge across organizations; never merge when allergy states conflict without a person resolving them explicitly.

Merges across branches are **not** performed; cross-branch duplicates are linked, not merged, so branch-level financial and stock records stay where they were created.

### 7. Preserving existing IDs and records

- **No existing id changes.** `patients.id`, UHIDs, invoice numbers, prescription ids and every `patient_id` foreign key stay exactly as they are.
- **Additive schema only:** a new `patient_identities` table, a nullable `patients.identity_id`, and new link, suggestion, alias and merge tables. No column is dropped or retyped.
- **Backfill creates, never overwrites:** every existing patient initially gets no identity (`identity_id` null) and keeps working exactly as today. Identities are created only when staff confirm a link, or through an explicit, reviewable bulk step (section 8).
- **UHID stays per branch registration.** If the organization later wants one organization-wide number, it is introduced as a **new** field shown beside the old UHID, never as a replacement.
- **Immutable records stay immutable.** Prescription and dispensing history is referenced, not rewritten.

### 8. Safe migration and implementation strategy

Phased, each phase shippable on its own, each reversible until the next starts.

0. **Prerequisites and measurement (read-only).** Run a report on a copy of production: how many patients share a phone within an organization, how many look like cross-branch duplicates, how many lack a date of birth or a usable phone. This decides how much manual review the project needs. Fix data quality (phone and date-of-birth capture) before matching relies on them.
1. **Schema (additive).** Create the new tables and the nullable `identity_id`. Test the migration on a throwaway copy with real-shaped data first, with row-count and sum checks before and after, as is done for every migration in this project. No behaviour changes.
2. **Isolation first.** Add the identity model with its organization scope, composite keys and the cross-organization tests of section 5. Ship with the feature switched off.
3. **Suggestions only.** Turn on duplicate detection that writes suggestions and nothing else. Staff review a queue. Measure false-positive rate.
4. **Manual linking.** Enable link/unlink at the front desk, with audit entries and the minimal "known at another branch" card. Safety-critical sharing (allergies) is enabled here, per organization.
5. **Optional bulk linking** of high-confidence matches (for example verified phone plus date of birth plus exact name), run as a reviewable batch with a preview, a dry-run report, and an undo list. Never automatic and silent.
6. **Optional shared clinical timeline** (section 4), behind a setting and a permission, read-only.
7. **Optional same-branch merge** (section 6), last, only if duplicates in practice justify it.

**Operational safeguards for every phase:** a database backup immediately before each migration; feature flags per organization so one clinic can lag behind; the full SQLite and MySQL suites plus the new isolation tests green before release; no destructive migration; a documented rollback that unlinks identities without touching patient records, because linking never moved data.

### 9. Open decisions for the clinic owner (before phase 2)

1. Which data types are shared across branches by default, and which only on request (section 4)?
2. Which roles may link records, and which may approve merges?
3. Is a national or insurance ID collected, and is it legal to store and match on it?
4. Should the patient portal span branches?
5. Is one organization-wide patient number wanted in addition to branch UHIDs?

### 10. What this document deliberately does not do

It does not change the schema, the code, or any existing record. Cross-branch identity remains deferred until these decisions are made.
