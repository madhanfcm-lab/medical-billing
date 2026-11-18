<?php

// General Medicine: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'General Medicine', 'description' => 'Consultations for adults'],
        ['name' => 'Family Medicine', 'description' => 'Care for the whole family'],
        ['name' => 'Diabetes and Lifestyle', 'description' => 'Diabetes, blood pressure and weight care'],
    ],
    'services' => [
        ['name' => 'General consultation', 'category' => 'consultation', 'fee' => 300],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 150],
        ['name' => 'ECG', 'category' => 'procedure', 'fee' => 300],
        ['name' => 'Nebulisation', 'category' => 'procedure', 'fee' => 150],
        ['name' => 'Dressing and minor wound care', 'category' => 'procedure', 'fee' => 200],
        ['name' => 'Injection and drip administration', 'category' => 'procedure', 'fee' => 150],
        ['name' => 'Blood sugar test', 'category' => 'lab', 'fee' => 80],
        ['name' => 'Health check-up package', 'category' => 'other', 'fee' => 1500],
    ],
    'inventory_categories' => ['Medicines and injectables', 'Dressings and consumables', 'Disposables and PPE', 'Diagnostic strips and reagents', 'IV fluids'],
    'expense_categories' => ['Biomedical waste disposal', 'Laboratory send-out charges'],
    'website' => [
        'schema_type' => 'MedicalClinic',
        'terms' => [
            'clinic' => 'family clinic', 'care' => 'family healthcare', 'practitioner' => 'doctor', 'practitioners' => 'doctors', 'examine' => 'you',
            'body' => 'your health', 'badge' => 'Family healthcare', 'blog' => 'Health', 'blog_topics' => 'fever, diabetes, blood pressure and staying well',
            'seo_noun' => 'Family Clinic', 'message_hint' => 'e.g. fever for three days, or a routine check-up',
            'urgent_title' => 'Feeling very unwell?', 'urgent_text' => 'For chest pain, breathlessness or severe bleeding go to the nearest emergency department or call an ambulance.',
            'urgent_strip' => 'Call us if something cannot wait', 'whatsapp_hello' => 'Hello, I would like to book a consultation.',
            'cta_lead' => 'Feeling better starts with', 'cta_title' => 'one visit.',
            'pay_title' => 'A clear estimate first', 'pay_text' => 'Fees for tests and procedures explained before you decide',
            'resources_bring' => 'Bring previous reports, prescriptions and a list of the medicines you take.',
            'article_pill' => 'Health', 'article_ask' => 'Have a question about your health?',
            'location_services' => 'General consultations, health check-ups, diabetes and blood pressure care. Book online.',
        ],
        'tagline' => 'Caring for you and your family, one visit at a time.',
        'intro' => 'Family healthcare with time to listen: consultations for everyday illness, long-term conditions such as diabetes and blood pressure, and routine health check-ups.',
        'about' => "We believe good medicine starts with listening. We take the time to understand what is troubling you, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nFrom a fever that will not settle to the long-term care of diabetes or blood pressure, our aim is the same: clear advice, sensible tests, and care you can follow.",
        'treatments' => [
            [
                'title' => 'General consultation', 'category' => 'Consultation', 'icon' => 'bi-heart-pulse', 'tag' => 'Start here',
                'text' => 'Time to explain what is troubling you, an unhurried examination and a clear plan.',
                'body' => "A consultation covers your history, a physical examination and, where needed, simple tests. We explain the likely cause, the options and what to expect.\n\nYou leave with a written plan and know when to come back.",
                'benefits' => ['An unhurried examination', 'Sensible tests only where they help', 'Advice in plain language', 'A clear plan and follow-up'],
                'faqs' => [
                    ['q' => 'What should I bring?', 'a' => 'Any previous reports and prescriptions, and a list of the medicines you take. Tell us about any allergies.'],
                    ['q' => 'Will I need tests?', 'a' => 'Only if they will change the advice. We explain why each test is suggested and what it costs.'],
                ],
            ],
            [
                'title' => 'Diabetes and blood pressure care', 'category' => 'Long-term care', 'icon' => 'bi-activity', 'tag' => null,
                'text' => 'Regular reviews, home-monitoring advice and medicines adjusted to your readings.',
                'body' => "Long-term conditions are managed best with regular, predictable reviews. We check your readings, review your medicines and talk through diet, activity and warning signs.\n\nWe agree the targets with you and keep a record so you can see progress over time.",
                'benefits' => ['Regular reviews and a record of your readings', 'Medicines reviewed with you', 'Practical diet and activity advice', 'Early warning signs explained'],
                'faqs' => [
                    ['q' => 'How often should I come?', 'a' => 'It depends on how well controlled your condition is. We suggest a schedule at your first review.'],
                    ['q' => 'Can I get my tests done here?', 'a' => 'Simple tests such as blood sugar may be done at the clinic. Others are arranged with a laboratory and explained first.'],
                ],
            ],
            [
                'title' => 'Fever, cough and everyday illness', 'category' => 'Consultation', 'icon' => 'bi-thermometer-half', 'tag' => null,
                'text' => 'Same-visit assessment of fever, infections, stomach upsets and common complaints.',
                'body' => "Most everyday illnesses can be assessed and treated in one visit. We examine you, decide whether any test is needed, and explain how long recovery should take and when to come back.\n\nIf you need a hospital or a specialist, we tell you so and why.",
                'benefits' => ['Assessment in one visit', 'Clear advice on recovery', 'Honest advice when you need a specialist', 'Follow-up if you are not improving'],
                'faqs' => [
                    ['q' => 'When should I worry about a fever?', 'a' => 'A high fever that does not settle, or one with a stiff neck, rash, confusion or breathing difficulty, needs urgent attention. Call us or go to an emergency department.'],
                ],
            ],
            [
                'title' => 'Health check-ups', 'category' => 'Prevention', 'icon' => 'bi-clipboard2-pulse', 'tag' => null,
                'text' => 'A planned check of the basics: examination, blood pressure, sugar and the tests that suit your age.',
                'body' => "A check-up is a chance to find problems early. We choose the checks that suit your age, family history and lifestyle rather than selling a fixed package.\n\nWe go through the results with you and tell you what, if anything, needs action.",
                'benefits' => ['Checks chosen to suit you', 'Results explained in person', 'Advice on prevention', 'A plan for any follow-up'],
                'faqs' => [
                    ['q' => 'Do I need to fast?', 'a' => 'For some blood tests, yes. We tell you when you book.'],
                ],
            ],
        ],
        'more_treatments' => ['Vaccination advice', 'Minor wound care', 'ECG', 'Nebulisation', 'Medical certificates'],
        'faqs' => [
            ['q' => 'Do I need an appointment?', 'a' => 'An appointment avoids waiting, so we recommend one. Send an enquiry here or call us and we will find a time.'],
            ['q' => 'Can I see the same doctor each time?', 'a' => 'Usually yes. Tell us who you prefer when you book and we will try to arrange it.'],
            ['q' => 'What if I feel worse after my visit?', 'a' => 'Call the clinic. If it is an emergency go to the nearest emergency department.'],
            ['q' => 'Is my enquiry a confirmed booking?', 'a' => 'No. An online enquiry is a request. We call you to agree a time, and the appointment is confirmed only then.'],
        ],
    ],
];
