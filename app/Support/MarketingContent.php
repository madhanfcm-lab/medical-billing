<?php

namespace App\Support;

/**
 * What the marketing website says. Every statement here describes something the application actually does; there are no
 * customer counts, testimonials, awards, certifications or integrations that are not built.
 */
class MarketingContent
{
    /** @return list<array{icon: string, title: string, text: string}> */
    public static function features(): array
    {
        return [
            ['icon' => 'calendar', 'title' => 'Appointments and calendar', 'text' => 'Book, reschedule and track appointments on a day and week calendar, with doctor schedules and availability so the front desk sees what is free.'],
            ['icon' => 'receipt', 'title' => 'Billing and invoices', 'text' => 'Itemised bills for services and treatments, with discounts, printable invoices and a clear balance for every patient.'],
            ['icon' => 'wallet', 'title' => 'Payments and EMI', 'text' => 'Record receipts in full or in part, and set up instalment (EMI) plans with a schedule, dues list and payment history.'],
            ['icon' => 'percent', 'title' => 'GST', 'text' => 'Bills carry a GST breakdown and a GST report is available by period, so month-end is not a spreadsheet exercise.'],
            ['icon' => 'box', 'title' => 'Inventory and purchasing', 'text' => 'Stock, purchases, purchase returns and branch-to-branch transfers, valued by moving average, with low-stock alerts.'],
            ['icon' => 'chart', 'title' => 'Expenses and profit and loss', 'text' => 'Categorised and recurring expenses, with income, expense and profit and loss views for each branch or the whole clinic.'],
            ['icon' => 'people', 'title' => 'Payroll and attendance', 'text' => 'Employee records, daily attendance and salary payments in one place.'],
            ['icon' => 'bars', 'title' => 'Reports', 'text' => 'Collections, outstanding balances, appointments and more, filterable by date and branch and exportable.'],
            ['icon' => 'shield', 'title' => 'Audit log', 'text' => 'Important changes are recorded with who made them and when, so you can answer "who changed this?".'],
            ['icon' => 'user', 'title' => 'Patient portal', 'text' => 'Patients sign in separately to see their own visits, treatment, bills and payments. Staff can create or disable a portal login from the patient page.'],
            ['icon' => 'building', 'title' => 'Multi-branch and multi-clinic', 'text' => 'Run several branches under one clinic, and keep each clinic completely separate from every other clinic on the platform.'],
            ['icon' => 'key', 'title' => 'Roles and permissions', 'text' => 'Admin, receptionist, doctor and custom permission sets decide who can see and do what, per branch.'],
            ['icon' => 'plug', 'title' => 'REST API', 'text' => 'A token-authenticated REST API lets your own tools read and write clinic data under the same permission rules.'],
            ['icon' => 'card', 'title' => 'Subscriptions with Razorpay', 'text' => 'Clinics can pay their subscription online through Razorpay, or pay you directly and have it recorded.'],
            ['icon' => 'note', 'title' => 'Specialty consultation templates', 'text' => 'Structured consultation notes that fit the specialty, from a full dental module to basic templates you can extend.'],
        ];
    }

    /** @return list<array{key: string, label: string, level: string}> */
    public static function specialties(): array
    {
        $rows = [];
        foreach ((array) config('specialties.registry') as $key => $row) {
            $rows[] = ['key' => (string) $key, 'label' => (string) $row['label'], 'level' => (string) $row['level']];
        }

        return $rows;
    }

    /** @return array<string, string> */
    public static function levelExplanations(): array
    {
        return [
            'Full module' => 'A dedicated module with specialty-specific charting, treatment planning and billing.',
            'Structured template + tracker' => 'A structured consultation template plus a tracker for repeated sessions.',
            'Structured template' => 'A structured consultation template with the fields that specialty usually records.',
            'Basic template (extensible)' => 'A basic template that works today and can be extended with more fields.',
        ];
    }

    /** @return list<array{title: string, text: string}> */
    public static function steps(): array
    {
        $first = config('clinic.allow_signup')
            ? ['title' => 'Sign up or request a demo', 'text' => 'Create your clinic account yourself, or ask for a demo and we will walk you through the product first.']
            : ['title' => 'Request a demo', 'text' => 'Ask for a demo and we will walk you through the product and set up your clinic account.'];

        return [
            $first,
            ['title' => 'Set up your clinic', 'text' => 'Add your clinic details, branches, doctors, services and prices, and your billing settings such as GST.'],
            ['title' => 'Choose your specialty', 'text' => 'Pick the specialty so you start with matching consultation templates, departments and services.'],
            ['title' => 'Invite your staff', 'text' => 'Create logins for your receptionists, doctors and other staff and give each the access their role needs.'],
        ];
    }

    /** @return list<array{q: string, a: string}> */
    public static function faq(): array
    {
        $faq = [
            ['q' => 'Is this a hospital management system?', 'a' => 'No. It is built for clinics: appointments, billing, payments, inventory, expenses, payroll and consultation records. It does not cover in-patient wards, bed management, laboratory or radiology workflows.'],
            ['q' => 'Which specialties are supported?', 'a' => 'General medicine, dental, physiotherapy, eye care, dermatology, ENT, orthopaedics, paediatrics, gynaecology and a custom option. They are not all equally deep: dental is a full module, some have a structured template, and some a basic template you can extend. The Specialties page lists the level of each.'],
            ['q' => 'Can I run more than one branch?', 'a' => 'Yes. A clinic can have several branches, with staff assigned to the branches they work in and reports for one branch or all of them.'],
            ['q' => 'Is my clinic\'s data separate from other clinics?', 'a' => 'Yes. Every clinic on the platform is a separate tenant and its records are never shown to another clinic.'],
            ['q' => 'Can patients see their own records?', 'a' => 'Patients can sign in to a separate portal to see their own visits, treatment, bills and payments. Staff control who has a portal login.'],
            ['q' => 'Does it handle GST?', 'a' => 'Bills carry a GST breakdown and there is a GST report by period. Please check your own filing requirements with your accountant.'],
            ['q' => 'Can I accept instalments?', 'a' => 'Yes. You can create EMI plans with a payment schedule, record each instalment as it is paid, and see what is due.'],
            ['q' => 'Is there an API?', 'a' => 'Yes. There is a token-authenticated REST API that follows the same permissions as the application.'],
            ['q' => 'How do I pay for the subscription?', 'a' => 'Online through Razorpay when it is enabled, or directly to us by the method we agree, which we then record against your account.'],
            ['q' => 'Can I see it before I decide?', 'a' => 'Yes. Use Book a Demo and tell us about your clinic.'],
        ];

        return $faq;
    }

    public static function money(float $rupees): string
    {
        return '₹'.number_format($rupees, floor($rupees) === $rupees ? 0 : 2);
    }

    /** What Pricing shows, only from configuration. @return array{price: ?string, per: ?string, trial: ?string, addon: ?string} */
    public static function pricing(): array
    {
        $text = trim((string) config('product.price_text'));
        $perBranch = (float) config('clinic.price_per_branch');
        $price = null;
        $per = null;
        if ($text !== '') {
            $price = $text;
        } elseif ($perBranch > 0) {
            $price = self::money($perBranch);
            $per = 'per branch, per month';
        }

        $trialDays = (int) config('clinic.trial_days');
        $addon = trim((string) config('product.website_addon_price_text'));

        return [
            'price' => $price,
            'per' => $per,
            'trial' => ($trialDays > 0 && config('clinic.allow_signup')) ? $trialDays.'-day free trial when you sign up' : null,
            'addon' => $addon !== '' ? $addon : null,
        ];
    }

    /** The configured contact details, blanks removed. @return array<string, string> */
    public static function contact(): array
    {
        $out = [];
        foreach (['contact_email' => 'Email', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'address' => 'Address', 'support_hours' => 'Support hours'] as $key => $label) {
            $value = trim((string) config('product.'.$key));
            if ($value !== '') {
                $out[$label] = $value;
            }
        }

        return $out;
    }

    /** @return array<string, string> label => url, http(s) links only */
    public static function social(): array
    {
        return array_filter(
            array_map(fn ($u) => trim((string) $u), (array) config('product.social')),
            fn ($u) => preg_match('#^https?://#i', $u) === 1,
        );
    }

    /** A brand colour that is a plain hex value, else the default. */
    public static function brandColor(): string
    {
        $c = trim((string) config('product.brand_color'));

        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#0f766e';
    }
}
