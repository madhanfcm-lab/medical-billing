<?php

/*
|--------------------------------------------------------------------------
| Public website: neutral, specialty-free starter wording
|--------------------------------------------------------------------------
| What the clinic enters in the system (Website, Branches, Doctors) always wins. Everything specific to a medical specialty
| (hero text, treatments, FAQs, schema.org type) lives in config/specialty_presets/<specialty>.php and is chosen from the
| clinic's primary specialty by App\Services\WebsiteContent. This file only holds the wording that is true for any clinic,
| the lists the enquiry form offers and the fall-backs a specialty preset may leave out. It contains nothing about a
| particular clinic or town (no names, phone numbers, hours, ratings, years or reviews), so nothing invented is ever shown.
*/

return [
    'defaults' => [
        'location' => '',
        'tagline' => 'Care that starts with listening.',
        'intro' => 'Honest, caring healthcare for the whole family. Book an appointment online or call us, and we will arrange a time that suits you.',
        'about' => "We believe good care starts with listening. We take the time to understand what is bothering you, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nOur aim is simple: care that is comfortable, clearly explained and built around you.",
    ],

    // The time windows offered in the enquiry form, and the time each one is saved as.
    'time_slots' => [
        'Morning (10:00 AM - 01:00 PM)' => '10:00',
        'Afternoon (02:00 PM - 05:00 PM)' => '14:00',
        'Evening (05:00 PM - 09:00 PM)' => '17:30',
    ],

    // schema.org type used in the JSON-LD when a specialty preset does not name one.
    'schema_type' => 'MedicalClinic',

    /*
    | Wording that changes with the specialty (a preset overrides any of these in its 'website.terms'). Views read them through
    | WebsiteContent::term(), so a physiotherapy clinic never sees "dentist" and a dental clinic never sees "doctor".
    */
    'terms' => [
        'clinic' => 'clinic',                       // "Dental clinic in ..." (capitalised where it starts a heading)
        'care' => 'healthcare',                     // "Complete healthcare, under one roof"
        'practitioner' => 'doctor',
        'practitioners' => 'doctors',
        'examine' => 'you',                         // "will examine you"
        'body' => 'your health',                    // "understanding your health"
        'badge' => 'Caring for the whole family',   // small badge above the home page heading
        'blog' => 'Health',                         // "Health blog", "Health articles"
        'blog_topics' => 'common health questions', // blog description
        'visit_note' => 'Bring any previous reports or prescriptions, and a list of the medicines you take.',
        'urgent_title' => 'Urgent problem?',
        'urgent_text' => 'Please call us instead for the quickest help.',
        'urgent_strip' => 'Call us if something cannot wait',
        'message_hint' => 'e.g. what is troubling you, and since when',
        'whatsapp_hello' => 'Hello, I would like to book an appointment.',
        'results_title' => 'Patient results',       // the before/after section on the home page
        'cta_title' => 'one visit.',                // "Your health starts with one visit."
        'cta_lead' => 'Your health starts with',
        'pay_title' => 'Instalments for bigger work',
        'pay_text' => 'Ask the front desk if the cost of a longer treatment can be split',
        'cost_lead' => 'The cost depends on your situation and the plan your doctor recommends.',
        'about_title' => 'Care that starts with',
        'about_word' => 'listening',
        'tech_note' => 'Technology supports your doctor\'s judgement; it does not guarantee a result.',
        'seo_noun' => 'Clinic',                     // "Clinic in Anna Nagar | Name"
        'resources_first' => 'Your doctor will listen to your concern, examine you and may recommend tests. They will explain what they find, the options and the cost before any treatment begins.',
        'resources_bring' => 'Bring any previous reports, scans or prescriptions.',
        'resources_extra' => '',
        'resources_after' => 'Your doctor will explain aftercare. If you have severe pain, swelling or bleeding that does not stop, please call the clinic straight away.',
        'article_note' => 'This article is written for general patient education. It is not a substitute for an in-person examination or diagnosis. If you are unwell, please',
        'article_cta' => 'with our doctors.',
        'article_pill' => 'Health',
        'article_ask' => 'Have a question about your health?',
        'article_ask_text' => 'Book a consultation and we will take the time to answer it.',
        'location_services' => 'Consultations, treatment and follow-up care. Book online.',
    ],

    // Fall-backs used when the specialty preset has no list of its own.
    'treatments' => [],
    'more_treatments' => [],

    // Reasons to choose the clinic. Edit to match what is true for you.
    'why' => [
        ['icon' => 'bi-chat-heart', 'title' => 'Explained before we start', 'text' => 'We tell you what is wrong, the options and the cost before any treatment begins.'],
        ['icon' => 'bi-shield-check', 'title' => 'Careful hygiene', 'text' => 'Rooms and equipment are cleaned and prepared between every patient.'],
        ['icon' => 'bi-receipt', 'title' => 'A clear estimate first', 'text' => 'You know the likely cost before you decide.'],
        ['icon' => 'bi-calendar2-check', 'title' => 'Appointments that run to time', 'text' => 'Book online or call, and we will find a time that suits you.'],
    ],

    'steps' => [
        ['title' => 'Tell us what you need', 'text' => 'Send an enquiry online, or call or WhatsApp us. We ring you back to find a time that suits you.'],
        ['title' => 'Examination and a clear plan', 'text' => 'The doctor examines you, arranges any tests needed, and explains the options and the cost.'],
        ['title' => 'Treatment and follow-up', 'text' => 'Treatment is done carefully, with aftercare advice and a reminder for your next visit.'],
    ],

    'faqs' => [
        ['q' => 'Do I need an appointment?', 'a' => 'An appointment avoids waiting, so we recommend one. Send an enquiry here or call us and we will find a time.'],
        ['q' => 'What should I bring on my first visit?', 'a' => 'Just yourself. If you have old reports, prescriptions or a list of medicines you take, bring them. Please tell us about any allergies.'],
        ['q' => 'Is my enquiry a confirmed booking?', 'a' => 'No. An online enquiry is a request. We call you to agree a time, and the appointment is confirmed only then.'],
    ],
];
