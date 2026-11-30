# Organization-wide Patient Identity — Future Architecture

Status: **proposal only. Nothing in this document is implemented.** It records the agreed decision to defer organization-wide patient identity, and the safest way to build it later.

Audience: the clinic owner and the engineers who will build it.

## 1. Where we are today (facts from the current system)

- A patient is one row in `patients`, stamped with `organization_id` and `branch_id`. Every query is limited to the signed-in organization (global scope `organization`) and to the branch the user is working in (global scope `branch`).
- The patient number (UHID) is unique **per organization** (`patients_organization_id_uhid_unique`). Phone numbers are indexed but **not unique**.
- 24 tables carry a `patient_id` (visits, invoices, payments, prescriptions, dispensings, records, appointments, documents, EMI plans and others). All of them point at that one branch-bound `patients` row.
- Result: if the same person visits two branches of one organization, they are two unrelated patient rows with two histories. Nothing links them, and nothing is ever merged automatically.

This is safe but incomplete. The goal of the future work is a single identity across branches **without** weakening the isolation that exists today.

## 2. Core idea: separate "who the person is" from "what happened at a branch"

Introduce a new layer above `patients`; do not change what a `patients` row means.

| Layer | Holds | Scope |
|---|---|---|
| **Person (identity)** — new table, working name `patient_identities` | Stable organization-wide ID, legal name, date of birth, sex, verified phone(s), optional national ID reference, identity status | One organization. Never crosses organizations. |
| **Patient record** — the existing `patients` row | Branch registration: branch UHID, local contact details, notes, and the branch's own visits, bills, prescriptions, dispensings, documents | One branch (as today) |

Each patient record gets a nullable `identity_id`. A person with records at three branches has one identity and three patient records. Existing tables keep pointing at `patients.id`, so no existing foreign key changes.

**Identity is shared; clinical and financial records are not.** Linking two records does not copy or move anything. It only says "these records are the same person".

## 3. Recognizing one patient across branches

1. **Link, never overwrite.** When staff at Branch B search for a patient, the search also looks at identities in the same organization. A match shows "Known at Branch A" with a minimal summary (name, age, sex, masked phone). It does not reveal diagnoses, bills or documents.
2. **Matching signals, strongest first:** verified phone number plus date of birth; national or insurance ID where the clinic records one; exact name plus date of birth plus phone. Name alone is never enough.
3. **A person confirms the link, not the system.** A front-desk user chooses "this is the same person" and the link is created with an audit entry (who, when, which signals). Weak matches are only suggestions.
4. **Registering at a new branch** creates a new patient record at that branch and attaches it to the existing identity when linked. The branch gets its own UHID, so existing IDs and printed documents are unaffected.

## 4. What is shared across branches, and what is not

Decided per data type, as organization settings, **off by default**:

- **Always shared inside the organization (identity layer only):** name, date of birth, sex, phone, identity status.
- **Safety-critical, shared by default once linked:** allergies and the allergy state (recorded / none known / not recorded), because a missed allergy at another branch is a patient-safety risk. This respects the existing three-state allergy model; "unknown" must never be merged into "none".
- **Shared only when the organization enables it and the user's role permits it:** a read-only timeline of diagnoses, finalized prescriptions and dispensing summaries from other branches. Marked clearly as "from Branch A", never editable from Branch B.
- **Never shared:** billing, payments, EMI plans, documents, internal notes, other branches' stock or pharmacy detail.

Prescriptions stay immutable and versioned inside the branch that wrote them. A dispensing always belongs to the branch whose stock was used. A prescription written at one branch could only ever be dispensed at another through an explicit, separate feature, not by identity linking.

## 5. Preventing cross-organization data leakage

The identity layer must be at least as strict as today's isolation.

1. **`organization_id` on `patient_identities`, set from the signed-in user, never from request input.** A global scope identical to `BelongsToOrganization` applies to every identity query, including route-model binding.
2. **Composite integrity in the database.** Link and merge tables use composite foreign keys (`identity_id`, `organization_id`) so a record from organization A cannot be linked to an identity of organization B even through a bug.
3. **Matching is always organization-bounded.** Phone and date-of-birth lookups include `organization_id` in the query. There is no platform-wide patient search, and no cross-organization duplicate detection. Two organizations can hold the same real person with no link between them.
4. **Support and platform staff.** Platform administrators work on the separate admin host with their own session; they get counts and health data, not patient identities, unless an audited support action is explicitly used.
5. **Tests that must exist before release:** an organization-A user cannot read, link, merge, or even discover (via timing or error messages) any identity of organization B; the same phone number in two organizations never produces a suggestion; the same checks on the API and on exports.
6. **Patient portal.** Portal accounts attach to one patient record today. A future portal that spans branches must authenticate against the identity and only list records inside that identity's organization.

## 6. Finding and safely merging duplicates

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

## 7. Preserving existing IDs and records

- **No existing id changes.** `patients.id`, UHIDs, invoice numbers, prescription ids and every `patient_id` foreign key stay exactly as they are.
- **Additive schema only:** a new `patient_identities` table, a nullable `patients.identity_id`, and new link, suggestion, alias and merge tables. No column is dropped or retyped.
- **Backfill creates, never overwrites:** every existing patient initially gets no identity (`identity_id` null) and keeps working exactly as today. Identities are created only when staff confirm a link, or through an explicit, reviewable bulk step (section 8).
- **UHID stays per branch registration.** If the organization later wants one organization-wide number, it is introduced as a **new** field shown beside the old UHID, never as a replacement.
- **Immutable records stay immutable.** Prescription and dispensing history is referenced, not rewritten.

## 8. Safe migration and implementation strategy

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

## 9. Open decisions for the clinic owner (before phase 2)

1. Which data types are shared across branches by default, and which only on request (section 4)?
2. Which roles may link records, and which may approve merges?
3. Is a national or insurance ID collected, and is it legal to store and match on it?
4. Should the patient portal span branches?
5. Is one organization-wide patient number wanted in addition to branch UHIDs?

## 10. What this document deliberately does not do

It does not change the schema, the code, or any existing record. Cross-branch identity remains deferred until these decisions are made.
