<?php

// Dermatology: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Medical Dermatology', 'description' => 'Skin, hair and nail conditions'],
        ['name' => 'Cosmetic Dermatology', 'description' => 'Skin and hair procedures'],
        ['name' => 'Dermatosurgery', 'description' => 'Minor skin procedures'],
    ],
    'services' => [
        ['name' => 'Dermatology consultation', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 250],
        ['name' => 'Skin biopsy', 'category' => 'procedure', 'fee' => 2500],
        ['name' => 'Wart or mole removal (per lesion)', 'category' => 'procedure', 'fee' => 1500],
        ['name' => 'Chemical peel', 'category' => 'procedure', 'fee' => 2500],
        ['name' => 'Laser hair reduction (per session)', 'category' => 'procedure', 'fee' => 3000],
        ['name' => 'Acne scar treatment session', 'category' => 'procedure', 'fee' => 4000],
        ['name' => 'Skin allergy patch test', 'category' => 'lab', 'fee' => 3000],
    ],
    'inventory_categories' => ['Topical medicines and creams', 'Peel and procedure solutions', 'Anaesthetics', 'Sutures and dressings', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
    'website' => [
        'schema_type' => 'Dermatology',
        'terms' => [
            'clinic' => 'skin clinic', 'care' => 'skin care', 'practitioner' => 'dermatologist', 'practitioners' => 'dermatologists', 'examine' => 'your skin, hair and nails',
            'body' => 'your skin', 'badge' => 'Skin, hair and nail care', 'blog' => 'Skin health', 'blog_topics' => 'acne, pigmentation, hair fall and everyday skin care',
            'seo_noun' => 'Skin Clinic', 'visit_note' => 'Come without make-up and bring the creams and medicines you are using.',
            'urgent_title' => 'Sudden rash with fever, swelling or blisters?', 'urgent_text' => 'A rapidly spreading rash, facial swelling or breathing difficulty needs urgent care. Please go to an emergency department.',
            'urgent_strip' => 'Call us if a rash is spreading fast', 'message_hint' => 'e.g. itchy rash on the arms for three weeks',
            'whatsapp_hello' => 'Hello, I would like to book a skin consultation.', 'results_title' => 'Patient results',
            'cta_lead' => 'Healthier skin starts with', 'cta_title' => 'one consultation.',
            'pay_title' => 'A clear estimate first', 'pay_text' => 'Procedure costs and the number of sessions explained before you decide',
            'cost_lead' => 'The cost depends on your skin condition and the number of sessions your dermatologist plans.',
            'resources_first' => 'Your dermatologist will ask about your skin, history and the products you use, examine the affected area, and explain what they find, the options and the cost before any treatment begins.',
            'resources_bring' => 'Bring the creams, medicines and cosmetic products you are using.', 'resources_extra' => 'Come without make-up and avoid applying new products on the affected area beforehand.',
            'resources_after' => 'Your dermatologist will explain how to use your treatment and what to expect. If you have severe pain, swelling, blistering or signs of infection, please call the clinic straight away.',
            'article_pill' => 'Skin Health', 'article_ask' => 'Have a question about your skin or hair?', 'article_ask_text' => 'Book a consultation and we will take the time to answer it.',
            'location_services' => 'Skin, hair and nail consultations, acne and pigmentation care and minor skin procedures. Book online.',
        ],
        'tagline' => 'Healthy skin, explained clearly.',
        'intro' => 'Skin, hair and nail care with an accurate diagnosis first: acne, eczema, pigmentation, hair fall, infections and minor skin procedures.',
        'about' => "We believe good skin care starts with an accurate diagnosis. We take the time to examine your skin, explain what we find in plain language, and agree a treatment plan, the likely time it takes and the cost with you before we begin.\n\nSkin conditions often need patience. We set realistic expectations and review your progress so you know what is working.",
        'treatments' => [
            [
                'title' => 'Acne and acne scars', 'category' => 'Medical', 'icon' => 'bi-emoji-neutral', 'tag' => 'Start here',
                'text' => 'Treatment plans for active acne and the marks and scars it can leave.',
                'body' => "Acne responds best to a plan matched to its type and severity. We decide on creams, tablets or procedures, explain how long each takes to work and review progress regularly.\n\nFor scars we explain the options honestly, including what can and cannot be improved.",
                'benefits' => ['A plan matched to your skin', 'Realistic timelines', 'Regular reviews', 'Honest advice on scar treatment'],
                'faqs' => [
                    ['q' => 'How long until I see a difference?', 'a' => 'Most treatments take weeks to show their effect. We tell you what to expect for yours.'],
                ],
            ],
            [
                'title' => 'Eczema, allergy and itchy skin', 'category' => 'Medical', 'icon' => 'bi-droplet-half', 'tag' => null,
                'text' => 'Finding triggers and controlling dry, itchy and inflamed skin.',
                'body' => "Eczema and skin allergies often flare and settle. We look for triggers, build a skincare routine and prescribe treatment for flares.\n\nWe explain how to use each product so you can manage it between visits.",
                'benefits' => ['Triggers looked for', 'A simple daily routine', 'Treatment for flares explained', 'Patch testing when it helps'],
                'faqs' => [
                    ['q' => 'Is eczema curable?', 'a' => 'It is usually a long-term condition that can be well controlled. We explain how.'],
                ],
            ],
            [
                'title' => 'Hair and scalp care', 'category' => 'Medical', 'icon' => 'bi-scissors', 'tag' => null,
                'text' => 'Assessment of hair fall, dandruff and scalp conditions with a treatment plan.',
                'body' => "Hair fall has many causes. We examine your scalp and hair, ask about health, diet and medicines, and suggest tests only when they will help.\n\nWe explain the treatment, how long it takes to work and what results are realistic.",
                'benefits' => ['Scalp and hair examined', 'Tests only where they help', 'Realistic expectations', 'Follow-up to track change'],
                'faqs' => [
                    ['q' => 'Will my hair grow back?', 'a' => 'It depends on the cause. We tell you honestly after examining you.'],
                ],
            ],
            [
                'title' => 'Pigmentation and cosmetic procedures', 'category' => 'Cosmetic', 'icon' => 'bi-stars', 'tag' => null,
                'text' => 'Peels, lasers and other procedures, offered after a medical assessment of your skin.',
                'body' => "Cosmetic procedures are planned after we assess your skin type and condition. We explain the likely benefit, the number of sessions, the downtime and the cost.\n\nResults differ from person to person and we do not promise a particular outcome.",
                'benefits' => ['Assessment before any procedure', 'Sessions and downtime explained', 'Costs agreed up front', 'Results discussed honestly'],
                'faqs' => [
                    ['q' => 'Is there downtime?', 'a' => 'It depends on the procedure. We explain it before you decide.'],
                ],
            ],
        ],
        'more_treatments' => ['Fungal and bacterial infections', 'Warts and moles', 'Psoriasis', 'Nail problems', 'Vitiligo care'],
        'why' => [
            ['icon' => 'bi-search-heart', 'title' => 'Diagnosis first', 'text' => 'We find out what the condition is before we treat it.'],
            ['icon' => 'bi-chat-heart', 'title' => 'Realistic expectations', 'text' => 'We tell you how long treatment takes and what it can achieve.'],
            ['icon' => 'bi-receipt', 'title' => 'Costs agreed up front', 'text' => 'Procedure fees and sessions explained before you decide.'],
            ['icon' => 'bi-calendar2-check', 'title' => 'Follow-up that tracks progress', 'text' => 'Reviews so you can see what is working.'],
        ],
        'steps' => [
            ['title' => 'Tell us what you need', 'text' => 'Send an enquiry online, or call or WhatsApp us. We ring you back to find a time that suits you.'],
            ['title' => 'Examination and diagnosis', 'text' => 'The dermatologist examines your skin, explains the diagnosis and the options.'],
            ['title' => 'Treatment and review', 'text' => 'You start treatment with clear instructions, and we review your progress.'],
        ],
        'faqs' => [
            ['q' => 'Do I need an appointment?', 'a' => 'An appointment avoids waiting, so we recommend one. Send an enquiry here or call us.'],
            ['q' => 'What should I bring?', 'a' => 'The creams and medicines you are using, and any previous skin reports.'],
            ['q' => 'Can I take photos of my skin?', 'a' => 'Photos help us follow your progress. They are taken only with your consent and kept private.'],
            ['q' => 'Do you guarantee results?', 'a' => 'No honest clinic can. We explain what is likely and review progress with you.'],
        ],
    ],
];
