<?php

namespace App\Marketing;

/**
 * The starting content of the marketing website. It is written into the database once (by the migration) and from then on
 * edited in the platform panel under Website. Every statement describes something the application actually does.
 */
class Defaults
{
    /** @return array<string, string> */
    public static function settings(): array
    {
        return [
            'brand.name' => 'YOUR BRAND',
            'brand.tagline' => 'Clinic management software: appointments, records, billing and payments in one platform.',
            'brand.color' => '#0e7c66',
            'brand.accent' => '#0b3a4a',
            'brand.glyph' => 'hex',
            'contact.email' => '',
            'contact.phone' => '',
            'contact.whatsapp' => '',
            'contact.address' => '',
            'contact.hours' => '',
            'contact.notify_email' => '',
            'company.legal_name' => '',
            'brand.logo_media' => '',
            'brand.favicon_media' => '',
            'seo.allow_indexing' => '1',
            'footer.text' => '',
            'social.linkedin' => '',
            'social.x' => '',
            'social.facebook' => '',
            'social.instagram' => '',
            'social.youtube' => '',
            'about.vision' => 'To give every organisation, however small, software that is as dependable and considered as the tools used by the largest ones.',
            'about.mission' => 'To build focused, secure business software that removes repetitive work, keeps records accurate and lets people spend their time on the people they serve.',
            'legal.privacy' => "This Privacy Policy explains what information we collect through this website, why we collect it and how it is handled.\n\n## Information we collect\nWhen you send an enquiry we collect the details you type into the form: your name, email address, phone number, organisation, subject and message, and the product or plan you asked about.\n\n## How we use it\nWe use these details only to reply to your enquiry, to arrange a demo or quotation, and to keep a record of our conversation. Enquiries are visible only to authorised staff of our company.\n\n## Sharing\nWe do not sell your information. [Describe any service providers that process enquiries on our behalf.]\n\n## Retention and your rights\n[State how long enquiries are kept and how a person can ask to see, correct or delete their details.]\n\n## Cookies\nThis website uses only the cookies needed to keep forms secure and working. [Update this if analytics or marketing cookies are added.]\n\n## Contact\n[Add the name and email address of the person responsible for privacy questions.]",
            'legal.terms' => "These Terms govern your use of this website. By using it you agree to them.\n\n## Use of the website\nThe information on this website is provided for general information about our company and products. Please do not misuse the site, attempt to disrupt it, or submit information that is false or that belongs to someone else.\n\n## Products and pricing\nPricing shown on this website is indicative unless stated otherwise. A quotation or written agreement confirms the final price and scope.\n\n## Payments\nThis website does not take online payments. Any purchase is agreed in writing after a quotation.\n\n## Intellectual property\nThe content and branding of this website belong to us or our licensors and may not be copied without permission.\n\n## Liability\n[Describe limits of liability, as advised by your lawyer.]\n\n## Governing law\n[State the governing law and place of jurisdiction.]\n\n## Changes and contact\nWe may update these Terms from time to time. [Add the contact details for questions about these Terms.]",
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function products(): array
    {
        return [
            [
                'slug' => 'clinic-management', 'name' => 'Clinic Management & Billing Software', 'icon' => 'hex', 'status' => 'live', 'sort' => 1,
                'tagline' => 'Appointments, records, billing and payments for clinics of any size.',
                'summary' => 'One system for the front desk, the doctors and the accounts of a clinic or a group of clinics: appointments, patient records, billing, payments, inventory, staff and reports.',
                'audience' => 'Single clinics, polyclinics and multi-branch clinic groups. It is built for clinics, not for in-patient hospitals.',
                'features' => [
                    ['icon' => 'building', 'title' => 'Clinic administration', 'text' => 'Set up the clinic, its branches, services and prices, taxes and billing preferences, with roles and permissions for every user.'],
                    ['icon' => 'user', 'title' => 'Patient management', 'text' => 'One record per patient with contact details, visit history, treatment and balances, searchable from the front desk.'],
                    ['icon' => 'calendar', 'title' => 'Appointments', 'text' => 'A day and week calendar to book, reschedule and track appointments, with doctor availability visible at a glance.'],
                    ['icon' => 'people', 'title' => 'Doctors', 'text' => 'Doctor profiles, schedules and branch assignments so each appointment lands with the right person.'],
                    ['icon' => 'note', 'title' => 'Electronic clinical records', 'text' => 'Structured consultation notes by specialty, from a full dental module to basic templates that can be extended.'],
                    ['icon' => 'receipt', 'title' => 'Billing and invoicing', 'text' => 'Itemised bills for services and treatments with discounts, GST breakdown and printable invoices.'],
                    ['icon' => 'wallet', 'title' => 'Payments', 'text' => 'Record full or part payments, set up instalment (EMI) plans and see what is due, per patient or per branch.'],
                    ['icon' => 'box', 'title' => 'Inventory', 'text' => 'Stock, purchases, purchase returns and branch-to-branch transfers with low-stock alerts.'],
                    ['icon' => 'people', 'title' => 'Staff and HR', 'text' => 'Employee records, daily attendance and salary payments in one place.'],
                    ['icon' => 'chart', 'title' => 'Reports and analytics', 'text' => 'Collections, outstanding balances, appointments, GST, expenses and profit and loss, filterable by date and branch.'],
                    ['icon' => 'user', 'title' => 'Patient portal', 'text' => 'Patients sign in separately to see their own visits, treatment, bills and payments.'],
                    ['icon' => 'building', 'title' => 'Multi-branch', 'text' => 'Run several branches under one clinic with branch-wise staff, stock and reports, or see them all together.'],
                ],
                'modules' => ['Appointments & calendar', 'Patients & visits', 'Consultation records', 'Billing & GST', 'Payments & EMI', 'Inventory & purchasing', 'Expenses & P&L', 'Payroll & attendance', 'Reports', 'Patient portal', 'Roles & audit log', 'REST API'],
                'benefits' => ['Fewer missed appointments and double bookings', 'Every bill, payment and balance in one place', 'Accurate stock across branches', 'Month-end reports without spreadsheets', 'A clear trail of who changed what', 'Clinics kept completely separate from one another'],
                'workflow' => [
                    ['title' => 'Book', 'text' => 'The front desk books the appointment against a doctor and a branch.'],
                    ['title' => 'Consult', 'text' => 'The doctor records the consultation and any treatment in the patient\'s record.'],
                    ['title' => 'Bill', 'text' => 'Services and treatments become an itemised invoice with GST.'],
                    ['title' => 'Collect', 'text' => 'Payments are recorded in full, in part or through an instalment plan.'],
                    ['title' => 'Review', 'text' => 'Reports show collections, dues, stock and profit for each branch or the whole clinic.'],
                ],
                'multi_branch' => 'A clinic can run any number of branches under one account. Staff are assigned to the branches they work in, stock can be moved between branches, and reports can be viewed for one branch or all of them together.',
                'security' => 'Each clinic is a separate tenant and its records are never shown to another clinic. Access is controlled by roles and permissions, important changes are written to an audit log, and sign-in is protected against repeated guessing.',
            ],
        ];
    }

    /** @return list<array{q: string, a: string}> */
    public static function faqs(): array
    {
        return [
            ['q' => 'What does your company build?', 'a' => 'We build business management software. Our product is a Clinic Management Platform that brings appointments, patient records, billing, payments, inventory, staff and reports into one system.'],
            ['q' => 'Is it a hospital management system?', 'a' => 'No. It is built for clinics: appointments, patient records, billing, payments, inventory, staff and reports. It does not cover in-patient wards, bed management, laboratory or radiology workflows.'],
            ['q' => 'Which kinds of clinic can use it?', 'a' => 'It is a general clinic platform. Dental has a full dedicated module; other specialties use structured consultation templates, and some of those are basic templates that can be extended. The Solutions page lists the depth of each.'],
            ['q' => 'Can I run more than one branch?', 'a' => 'Yes. A clinic can have several branches, with staff assigned to the branches they work in and reports for one branch or all of them.'],
            ['q' => 'Is my clinic\'s data kept separate from other clinics?', 'a' => 'Yes. Every clinic is a separate tenant and its records are never shown to another clinic.'],
            ['q' => 'Can patients see their own records?', 'a' => 'Patients can sign in to a separate portal to see their own visits, treatment, bills and payments. Staff control who has a portal login.'],
            ['q' => 'Can I see the software before I decide?', 'a' => 'Yes. Request a demo, tell us about your clinic and we will arrange a walkthrough.'],
            ['q' => 'How is it priced?', 'a' => 'Pricing is confirmed by quotation for your clinic and number of branches. Use Request a Quotation and we will get back to you.'],
            ['q' => 'How do I contact you?', 'a' => 'Use the Contact page. Every message is saved and reviewed by our team.'],
        ];
    }

    /** No plans are seeded: pricing has not been approved, so the Pricing page asks visitors to request a quotation until plans are added under Website. @return list<array<string, mixed>> */
    public static function plans(): array
    {
        return [];
    }
}
