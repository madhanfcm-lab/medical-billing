<?php

namespace App\Marketing;

/**
 * What each public page lets the platform owner edit, and the starting wording. Every statement describes something the
 * application does today (checked against docs/PROJECT-FLOW.md and the code); nothing here claims inpatient care, insurance or
 * government integrations, AI, or automatic messaging, because none of that exists.
 *
 * Field types: text (one line), textarea, list (one item per line, parts separated by " | "), media (a picture from the image library).
 * In text fields, *words in asterisks* are shown emphasised on the page.
 */
class PageSchema
{
    /** @return list<array{slug: string, title: string, nav?: string, route: string, fields: array<string, array<string, mixed>>}> */
    public static function systemPages(): array
    {
        return [
            [
                'slug' => 'home', 'title' => 'Home', 'route' => 'marketing.home',
                'fields' => [
                    'hero.image' => ['', 'media', 'Optional picture to show instead of the application screenshots. Upload it under Images first.'],
                    'hero.eyebrow' => ['Clinic management software', 'text', 'Small label above the main heading'],
                    'hero.heading' => ['Check-in to checkout, *without the paperwork.*', 'text', 'Main heading. Put *asterisks* around words to emphasise them.'],
                    'hero.lead' => ['Appointments, consultations, prescriptions, pharmacy, tests and billing share one patient record. Your team stops re-typing, and your numbers finally match.', 'textarea'],
                    'hero.primary' => ['Request a Demo', 'text', 'Main button text'],
                    'hero.secondary' => ['See it in action', 'text', 'Second button text'],
                    'hero.facts' => ["One clinic or many branches\nA login and screen for every role\nPatient portal included\nBuilt for outpatient clinics", 'list', 'Short points under the buttons, one per line'],
                    'problem.heading' => ['Most clinics run on five tools that never talk to each other', 'text'],
                    'problem.before' => ["Appointments in a diary, history in folders\nPrescriptions on a pad nobody can read later\nPharmacy stock counted by hand, expiry found too late\nBills that do not match what was collected\nMonth-end lost to chasing spreadsheets", 'list', 'The "without it" column, one point per line'],
                    'problem.after' => ["One calendar, one queue, one patient record\nStructured prescriptions the pharmacy can act on\nStock deducted by batch, earliest expiry first\nEvery bill, receipt and balance tied to the visit\nReports by date and branch in a click", 'list', 'The "with it" column, one point per line'],
                    'bento.heading' => ['Everything the clinic does, connected', 'text'],
                    'bento.intro' => ['Each part works on its own and shares the same patient, so nothing is entered twice.', 'textarea'],
                    'tour.heading' => ['See the screens your team will use', 'text'],
                    'tour.intro' => ['Real screens from the running application, shown with demonstration data.', 'textarea'],
                    'journey.heading' => ['One visit, seven steps, one record', 'text'],
                    'journey.intro' => ['This is the path every patient takes through your clinic, and every step is already connected to the next.', 'textarea'],
                    'journey.steps' => ["Register | Create the patient once, with allergies and contact details.\nBook or walk in | Book a doctor and a time, or check a walk-in into the queue.\nConsult | Vitals, findings and diagnoses on a form that fits the specialty.\nPrescribe | Dose, frequency and duration, finalised and printed.\nDispense and test | Medicines leave stock by batch. Tests are requested and resulted.\nBill and collect | Itemised bills, with full, part or instalment payments.\nFollow up | Follow-up dates tracked, with ready-written WhatsApp messages.", 'list'],
                    'roles.heading' => ['A focused screen for everyone on the team', 'text'],
                    'roles.intro' => ['People see what they need to do their job and nothing else. What each role may do can be adjusted clinic by clinic.', 'textarea'],
                    'roles.items' => ["Receptionist | Books, checks patients in, manages the queue and walk-ins, bills and takes payments.\nDoctor | Opens the next patient from their own queue, consults, prescribes, requests tests and sets the follow-up.\nPharmacist | Works from one list of prescriptions to dispense, with stock, batches and expiry handled.\nLab staff | Sees the requested tests, records results and attaches report files.\nAdministrator | Sets up branches, prices, staff and permissions, and reads the reports.", 'list'],
                    'branch.heading' => ['One clinic, or a group of them', 'text'],
                    'branch.text' => ['Branches sit under one clinic account. Each runs its own patients, stock and daily work. The owner can read the numbers for one branch or all of them together.', 'textarea'],
                    'branch.points' => ["Branch-wise patients, stock and staff\nReports for one branch or all of them\nStock transfers between branches\nStaff assigned only to the branches they work in", 'list'],
                    'security.heading' => ['Built to be trusted with patient records', 'text'],
                    'security.intro' => ['Clinic data is sensitive. The platform is designed so that access is limited, changes are recorded and signed-off records stay signed off.', 'textarea'],
                    'security.items' => ["Every clinic is separate | One clinic can never see another clinic's records.\nAccess by role | Receptionist, doctor, pharmacist, lab and administrator roles, adjustable clinic by clinic.\nA record of every change | Important changes are logged with who and when. Clinical text is logged as changed, not copied.\nSigned-off means signed off | A finalised prescription cannot be edited. It can only be replaced by a new version that keeps the old one.", 'list'],
                    'pricing.heading' => ['Pricing that fits the size of your clinic', 'text'],
                    'pricing.text' => ['Plans differ by branches, staff users and support. Every plan includes the whole platform. Final terms come in a written quotation.', 'textarea'],
                    'cta.heading' => ['Ready to see it with your own clinic in mind?', 'text'],
                    'cta.text' => ['Tell us about your clinic. We will walk you through the screens your team would use.', 'textarea'],
                ],
            ],
            [
                'slug' => 'features', 'title' => 'Features', 'nav' => 'Features', 'route' => 'marketing.features',
                'fields' => [
                    'intro.heading' => ['Everything a clinic does in a day, in one place', 'text'],
                    'intro.text' => ['These are the parts of the platform as they work today. Each one shares the same patient record, so nothing is typed twice.', 'textarea'],
                    'groups' => [self::featureGroups(), 'list', 'One feature per line: Title | What it does | The problem it solves | How the clinic uses it | The benefit'],
                    'limits.text' => ['The platform is built for outpatient clinics. It does not cover in-patient admissions, wards, beds or nursing, and it has no insurance or government-scheme integrations.', 'textarea'],
                ],
            ],
            [
                'slug' => 'solutions', 'title' => 'Solutions', 'nav' => 'Solutions', 'route' => 'marketing.solutions',
                'fields' => [
                    'intro.heading' => ['The same platform, sized to your clinic', 'text'],
                    'intro.text' => ['Whether one doctor runs the clinic or a group runs several branches, the core is the same. What changes is how many people use it and how many places it covers.', 'textarea'],
                    'items' => ["Single-doctor clinic | One doctor who also manages the desk. Book patients, see them, prescribe, bill and follow up without switching tools. | Appointments and walk-ins; consultation and prescription in minutes; simple billing with part payments; follow-up reminders\nMulti-doctor clinic | Several doctors, a front desk and often a small pharmacy. Everyone works from their own queue and screen. | Doctor-wise queues and schedules; role-based access; pharmacy dispensing from stock; doctor-wise revenue reports\nGrowing clinic | A clinic adding staff, services and a pharmacy and needing control over money and stock. | Stock with batches and expiry; expenses and profit and loss; attendance and payroll; GST reports\nMulti-branch organisation | A group of clinics that wants each branch to run itself and the owner to see everything. | Branches under one account; branch-wise patients, stock and staff; branch comparison reports; stock transfers between branches", 'list', 'Title | Description | Points separated by semicolons'],
                    'specialty.heading' => ['General practice and specialty clinics', 'text'],
                    'specialty.text' => ['General medicine, eye care, dermatology and physiotherapy have consultation forms that fit the specialty, and dental has a full dedicated module. ENT, orthopaedics, paediatrics and gynaecology use a shared basic consultation form today, which can be extended. We say plainly how deep each specialty goes, and a clinic only sees the specialties it switches on.', 'textarea'],
                ],
            ],
            [
                'slug' => 'about', 'title' => 'About', 'nav' => 'About', 'route' => 'marketing.about',
                'fields' => [
                    'image' => ['', 'media', 'Optional picture shown beside the introduction'],
                    'heading' => ['Software built around how clinics actually work', 'text'],
                    'intro' => ['We build clinic management software for outpatient clinics. Our aim is simple: less time on paperwork and reconciliation, more time for patients, and records that stay accurate from the first visit to the last payment.', 'textarea'],
                    'vision' => ['To give every clinic, however small, software that is as dependable and considered as the tools used by the largest ones.', 'textarea'],
                    'mission' => ['To build focused, secure clinic software that removes repetitive work, keeps records accurate and lets doctors and staff spend their time on the people they serve.', 'textarea'],
                    'principles' => ["Built for the work | We design around the receptionist, the doctor and the pharmacist at the moment they are busiest, with few clicks and plain words.\nHonest about scope | We describe what the software does today and say clearly what it does not.\nSafe by default | Access is limited by role, important changes are recorded, and signed-off records are protected from silent edits.\nSupport that listens | New clinics are set up with guidance, and what we learn from real use shapes what we improve next.", 'list'],
                ],
            ],
            [
                'slug' => 'pricing', 'title' => 'Pricing', 'nav' => 'Pricing', 'route' => 'marketing.pricing',
                'fields' => [
                    'heading' => ['Plans for one clinic or many', 'text'],
                    'intro' => ['Every plan includes the full platform. Plans differ by the number of branches, the number of staff users and the level of support. The figures below describe the structure; your written quotation confirms the final terms.', 'textarea'],
                    'note' => ['Online payment is not available on this website. To go ahead, request a demo or a quotation and our team will contact you.', 'textarea'],
                ],
            ],
            [
                'slug' => 'contact', 'title' => 'Contact', 'route' => 'marketing.contact',
                'fields' => [
                    'heading' => ['Talk to us', 'text'],
                    'intro' => ['Ask a question, discuss pricing or tell us what your clinic needs. Every message is saved and read by our team.', 'textarea'],
                ],
            ],
            [
                'slug' => 'demo', 'title' => 'Request a demo', 'route' => 'marketing.demo',
                'fields' => [
                    'heading' => ['See the platform with your clinic in mind', 'text'],
                    'intro' => ['Tell us a little about your clinic. We will arrange a walkthrough focused on the screens your team would use.', 'textarea'],
                    'expect' => ["A short call to understand how your clinic works today\nA walkthrough of the booking, consultation, pharmacy and billing screens\nAnswers to your questions about branches, staff and pricing\nNo obligation and no payment", 'list', 'What happens next, one point per line'],
                ],
            ],
            [
                'slug' => 'faq', 'title' => 'FAQ', 'nav' => 'FAQ', 'route' => 'marketing.faq',
                'fields' => [
                    'heading' => ['Frequently asked questions', 'text'],
                    'intro' => ['Straight answers about what the platform does, how to get started and what to expect. The questions themselves are edited under FAQ.', 'textarea'],
                ],
            ],
            [
                'slug' => 'privacy', 'title' => 'Privacy Policy', 'route' => 'marketing.privacy',
                'fields' => ['body' => [Defaults::settings()['legal.privacy'], 'textarea', 'Use "## Heading" for headings and a blank line between paragraphs. Draft text: have it reviewed before launch.']],
            ],
            [
                'slug' => 'terms', 'title' => 'Terms and Conditions', 'route' => 'marketing.terms',
                'fields' => ['body' => [Defaults::settings()['legal.terms'], 'textarea', 'Use "## Heading" for headings and a blank line between paragraphs. Draft text: have it reviewed before launch.']],
            ],
        ];
    }

    /** @return array{slug: string, title: string, route: string, fields: array<string, array<string, mixed>>}|null */
    public static function page(string $slug): ?array
    {
        foreach (self::systemPages() as $p) {
            if ($p['slug'] === $slug) {
                return $p;
            }
        }

        return null;
    }

    /** @return array<string, string> the starting wording of one page, key => text */
    public static function defaults(string $slug): array
    {
        $out = [];
        foreach ((self::page($slug)['fields'] ?? []) as $key => $f) {
            $out[$key] = (string) $f[0];
        }

        return $out;
    }

    private static function featureGroups(): string
    {
        return implode("\n", [
            'Patient management | One record per patient with contact details, allergies, documents, visit history and balances, searchable by name, number or phone. | Scattered files and repeat questions at every visit. | The front desk registers once; the doctor sees allergies and history on the consultation screen. | Faster check-in and fewer safety gaps.',
            'Appointments and queue | A day and week calendar, doctor schedules, check-in, walk-ins and a live waiting queue. | Double bookings, long waits and patients who cannot be found. | Staff book and move appointments, check patients in, and each doctor sees their own queue. | A calmer front desk and shorter waits.',
            'Doctor consultation | Consultation forms that fit the specialty, vitals, multiple diagnoses, drafts that save, copy of the previous visit and trend charts. | Long notes typed from scratch at every visit. | The doctor opens the patient from the queue, fills the form and finalises it. | Consultations finished in minutes with a complete clinical record.',
            'Digital prescriptions | Structured prescriptions with dose, frequency, duration and instructions, favourite templates, repeat last prescription, and printing. Finalised prescriptions are protected. | Illegible or incomplete prescriptions and no record of what was changed. | The doctor writes or reuses a prescription, finalises it, and the pharmacy sees it. | Clear prescriptions and a trustworthy history.',
            'Pharmacy and inventory | Pharmacy dispensing from stock by earliest expiry, batches and expiry dates, purchases, transfers between branches, low-stock and expiry alerts and a stock reconciliation report. | Stock that does not match the shelf, and expired medicines. | The pharmacist dispenses a prescription; stock moves automatically and the bill follows. | Accurate stock and less wastage.',
            'Investigations | A test catalogue, test requests from the consultation, a work list for the lab, results entered as text or an attached report file, and billing of tests. | Requests on paper and reports that go missing. | The doctor requests tests; staff record results; the receptionist bills them. | Results kept with the patient.',
            'Billing and payments | Itemised invoices for services, medicines and tests with GST breakdown, receipts, part payments and instalment (EMI) plans. | Bills that do not match collections and unclear dues. | The receptionist bills from the visit and records the payment in any mode. | Every rupee accounted for and dues always visible.',
            'Follow-ups | Follow-up dates from the consultation, a list of today, upcoming and missed follow-ups, and ready-written WhatsApp messages that staff send from their own WhatsApp. | Patients who never return for the follow-up. | Staff work down the list and book or contact each patient. | Better continuity of care.',
            'HR and employees | Employee records, daily attendance and payroll runs with salary payments. | Month-end payroll by spreadsheet. | The administrator marks attendance and runs payroll. | Payroll that is quick to prepare and easy to check.',
            'Reports and analytics | 25 built-in reports across money, patients, staff, expenses and stock, with dashboards and export to Excel and PDF. | Not knowing the clinic numbers until someone builds a spreadsheet. | The owner filters by date and branch. | Decisions based on current figures.',
            'Branches and administration | Several branches under one clinic account, roles and permissions that can be adjusted per clinic, doctor logins, services and price lists, and an audit log. | Different rules and prices at each location and no control over who can do what. | The administrator sets up branches and decides what each role may do. | One clinic, controlled centrally.',
        ]);
    }

    /** @return list<array<string, mixed>> The four starting plans. Prices are left on request until the company approves them. */
    public static function starterPlans(): array
    {
        $all = json_encode(['Appointments, queue and walk-ins', 'Patient records and documents', 'Consultation and digital prescriptions', 'Pharmacy dispensing, stock, batches and expiry', 'Investigations: requests and results', 'Billing, receipts, part payments and EMI', 'Follow-ups and reminder messages', 'Employees, attendance and payroll', 'Reports, GST and audit log', 'Patient portal and roles and permissions']);

        return [
            ['slug' => 'starter', 'name' => 'Starter', 'price' => 'On request', 'period' => 'Confirmed in your quotation', 'description' => 'For a single-doctor clinic getting organised.', 'features' => $all, 'highlight' => false, 'branch_limit' => '1 branch', 'user_limit' => 'Up to 5 staff users', 'support' => 'Email support'],
            ['slug' => 'professional', 'name' => 'Professional', 'price' => 'On request', 'period' => 'Confirmed in your quotation', 'description' => 'For a clinic with several doctors and a pharmacy.', 'features' => $all, 'highlight' => true, 'branch_limit' => '1 branch', 'user_limit' => 'Up to 15 staff users', 'support' => 'Email and phone support, guided set-up'],
            ['slug' => 'growth', 'name' => 'Growth', 'price' => 'On request', 'period' => 'Confirmed in your quotation', 'description' => 'For a clinic opening more locations.', 'features' => $all, 'highlight' => false, 'branch_limit' => 'Up to 3 branches', 'user_limit' => 'Up to 40 staff users', 'support' => 'Priority support, guided set-up'],
            ['slug' => 'enterprise', 'name' => 'Enterprise / Multi-branch', 'price' => 'On request', 'period' => 'Tailored quotation', 'description' => 'For clinic groups running many branches.', 'features' => $all, 'highlight' => false, 'branch_limit' => 'More than 3 branches', 'user_limit' => 'As agreed', 'support' => 'Dedicated contact, onboarding plan'],
        ];
    }
}
