# Specialty Modules: Vision and Plan

Status: **plan only, nothing in this document is built yet.** Written for the clinic owner to review and approve.

## 1. The vision in one paragraph

A doctor opens a patient, sees the right consultation for their specialty, finishes it in a few minutes on a tablet or phone, and prints something the patient is happy to take home. The receptionist bills without thinking. The owner sets the clinic up in about ten minutes and never needs support to change a price or a permission. A clinic that treats only eyes sees only eye screens. A polyclinic sees every specialty it has switched on. Nothing irrelevant is ever shown.

## 2. Who uses it, and what each person needs

| Person | What they care about | What "easy" means for them |
|---|---|---|
| **Doctor** | Time. A consultation is 5 to 10 minutes. | Few fields to type, "same as last time" in one tap, favourite prescriptions, works on a tablet. |
| **Receptionist** | Speed and no mistakes at the counter. | Book, check in, bill and take payment without hunting through menus. |
| **Pharmacist / lab technician** | A clear list of what to do now. | One queue, one button per action, no access to anything else. |
| **Owner / admin** | Set up once, trust the numbers. | A guided checklist, plain-words permissions, one place for reports. |
| **Patient** | A clear printout and honest bills. | Prints in plain language, ideally their own language. |

## 3. Ease-of-use rules every screen must pass

These are acceptance rules, not wishes. A module is not "done" until it meets them.

1. **Few clicks.** The common tasks take at most three clicks from the waiting queue: open consultation, write prescription, request test, bill.
2. **Never type twice.** Copy the previous visit forward. Favourite prescriptions per doctor. Quick-pick buttons for common complaints and diagnoses of that specialty.
3. **Only what is needed.** Optional fields are collapsed. Only the few truly required fields block saving. Specialties a clinic does not have are invisible.
4. **Never lose work.** Drafts save by themselves. Leaving a half-finished form warns first. Errors say what to fix in plain words, next to the field.
5. **Same layout everywhere.** All specialties use the same screen structure, so a doctor who covers two specialties learns it once.
6. **Tablet and phone first for doctors.** Large tap targets, no horizontal scrolling, works on a slow connection.
7. **Plain words.** No technical terms on screens. Every permission and setting is explained in one sentence.
8. **Safe by default.** Allergy banner always visible, confirmations before anything irreversible, everything audited.
9. **Language ready.** English first, with the screens prepared for Hindi and one regional language, and bilingual patient prints.

## 4. Where the application stands today (checked in the code)

- **Already good:** clinics choose their specialties and screens follow; starter services per specialty; roles and permissions with a plain screen; doctor logins; prescriptions, pharmacy, investigations, billing and payments; responsive screens; WhatsApp reminders helper.
- **Gaps against the rules above:**
  - The interface is English only (there is no translation set beyond English).
  - There are no prescription favourites, templates or "repeat last prescription".
  - The consultation form has 27 fields with no "copy last visit".
  - There is no guided setup checklist for a new clinic. For example the pharmacy switch is hidden under Stock settings.
  - A doctor's specialty is free text and is not linked to the consultations they should open.
  - Only dental has a full specialty module. Physiotherapy is partial. Eye care, dermatology and general medicine have forms only. ENT, orthopaedics, paediatrics and gynaecology have nothing of their own.

## 5. What gets built

### Phase 0: the "ease layer" and shared kit (everything depends on this)

1. **"Get your clinic ready" checklist** on the admin dashboard with a progress bar: choose specialties, add doctors and logins, confirm services and prices, add medicines, add tests, choose pharmacy on or off, set staff access. Each item opens the right screen and ticks itself when done.
2. **Prescription speed tools:** favourites, named templates per doctor and specialty (for example "Viral fever"), repeat last prescription, with every medicine still reviewed by the doctor.
3. **Consultation speed tools:** copy previous visit, quick-pick chips per specialty, collapsed optional sections, automatic draft saving.
4. **Doctor and specialty link**, so each doctor opens the right consultation and a multi-specialty clinic is asked only when a doctor has several.
5. **Shared kit used by the specialty modules:**
   - a generic care plan (procedures with prices and status, billed through the existing invoices, instalments through the existing EMI);
   - a measurement history (values per visit with a table and trend);
   - specialty document categories for photos and reports.
   Dental and physiotherapy keep their own plans and are not touched.
6. **Language framework:** all screen text moved into translation files, English complete, Hindi added once approved.

### Phase 1 onward: one specialty at a time

Each specialty is complete on its own, so a clinic with only that specialty gets the whole experience. For each: what the doctor does, what is stored, what trends show, what prints.

| Specialty | Doctor's flow in minutes | Stored and tracked | Prints |
|---|---|---|---|
| **General medicine** | Complaint chips, vitals, diagnosis, prescription favourite | Blood pressure, sugar and weight trends, diabetes and hypertension follow-up list, medication review | Prescription, certificate |
| **Eye care** | Vision and refraction per eye, eye pressure, plan | Refraction and pressure history with trend, versioned spectacle and contact-lens prescriptions, procedure plan with estimate, OCT and field-test files | Spectacle prescription, eye report |
| **Paediatrics** | Weight, height, head size, vaccines due today | Growth records and chart, vaccination record with due and overdue, weight-based dose helper (working shown) | Growth and vaccination card |
| **Gynaecology and obstetrics** | Antenatal visit entry, due date from last period | Antenatal visit history, ultrasound records, visit schedule, gynae procedure plans | Antenatal card |
| **Dermatology** | Mark lesions on a body map, photos | Lesion map per visit, before and after photos by date, session plans for peels and lasers with consent attached | Treatment plan, consent |
| **ENT** | Hearing test values, endoscopy findings | Audiometry per ear with graph, tympanometry, endoscopy images, procedure plans | Hearing report |
| **Orthopaedics** | Injury record, X-ray link, cast dates | Fracture records linked to imaging, cast and splint follow-up with removal reminder, range-of-motion trend, procedure and rehabilitation plans, physiotherapy referral | Cast advice, referral |
| **Physiotherapy** (finish) | Outcome measures per session | Pain, range of motion and strength trends, session packages billed through the plan | Home-exercise sheet |
| **Dental** | Already complete | Left untouched | |

## 6. Medical accuracy and reference data

- I will not invent medical numbers. Growth standards, vaccination schedules and antenatal schedules come from official published sources, with the source shown on screen, and the clinic can adjust them.
- I am not a clinician. A doctor of each specialty must review that specialty's fields, labels and prints before real patients rely on them.
- No diagnosis suggestions and no automatic dose decisions: values are shown for the doctor to confirm.

## 7. What "done, without issues" means

No software is free of every problem. The way to get as close as possible, for each phase:

- **Tests:** a clinic with only that specialty sees only its screens; a multi-specialty clinic sees each correctly; a full patient journey (record, plan, bill, print, history); clinic and branch isolation; every screen opens without error for every role.
- **Ease checks:** count the clicks and the typing for each common task, check phone and tablet layouts, and test that interrupted work is not lost.
- **Data safety:** every database change is additive, tried first on a copy of your real data, with a backup before it touches your local database.
- **Real-use trial:** after each specialty, one run on a copy of a real clinic's data exactly as staff would use it, with a written list of what was confusing.
- **Report to you** after each phase, before the next begins.

## 8. Order and why

1. Phase 0, ease layer and shared kit (it makes every later screen easier).
2. General medicine (the most common clinic type, and the biggest daily time saver for doctors).
3. Eye care.
4. Paediatrics.
5. Gynaecology and obstetrics.
6. Dermatology.
7. ENT.
8. Orthopaedics.
9. Physiotherapy completion.
10. Final regression across all specialties and a full trial.

This order assumes small outpatient clinics in India. It should change if your first customers are mostly one specialty.

## 9. Not included

Inpatient features, links to outside laboratories or devices, online patient booking, and anything that cannot be made genuinely working.

## 10. Decisions needed from the owner

1. Which specialties will your first customers use? (Default: the order above.)
2. Which vaccination schedule should the clinics follow, national or IAP? (Needed for paediatrics only.)
3. Which languages after English? (Default: Hindi first.)
