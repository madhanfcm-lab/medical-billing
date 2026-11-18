<?php

// ENT (ear, nose and throat): starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Otology', 'description' => 'Ear conditions and hearing'],
        ['name' => 'Rhinology', 'description' => 'Nose and sinus conditions'],
        ['name' => 'Laryngology', 'description' => 'Throat and voice conditions'],
    ],
    'services' => [
        ['name' => 'ENT consultation', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 200],
        ['name' => 'Nasal endoscopy', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Ear wax removal', 'category' => 'procedure', 'fee' => 400],
        ['name' => 'Ear microscopy and cleaning', 'category' => 'procedure', 'fee' => 600],
        ['name' => 'Throat and laryngeal endoscopy', 'category' => 'procedure', 'fee' => 1000],
        ['name' => 'Pure tone audiometry', 'category' => 'lab', 'fee' => 500],
        ['name' => 'Tympanometry', 'category' => 'lab', 'fee' => 400],
    ],
    'inventory_categories' => ['Ear and nasal drops and sprays', 'Endoscope consumables', 'Dressings and packing', 'Disposables and PPE', 'Audiology consumables'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
    'website' => [
        'schema_type' => 'MedicalClinic',
        'terms' => [
            'clinic' => 'ENT clinic', 'care' => 'ear, nose and throat care', 'practitioner' => 'ENT specialist', 'practitioners' => 'ENT specialists', 'examine' => 'your ears, nose and throat',
            'body' => 'your ears, nose and throat', 'badge' => 'Ear, nose and throat care', 'blog' => 'ENT health', 'blog_topics' => 'ear pain, hearing, sinus problems and sore throats',
            'seo_noun' => 'ENT Clinic', 'urgent_title' => 'Bleeding, breathing trouble or sudden hearing loss?', 'urgent_text' => 'These need urgent care. Please call us or go to the nearest emergency department.',
            'urgent_strip' => 'Call us for heavy nosebleeds or sudden hearing loss', 'message_hint' => 'e.g. ear pain for three days, or blocked nose for weeks',
            'whatsapp_hello' => 'Hello, I would like to book an ENT consultation.', 'cta_lead' => 'Breathing, hearing and speaking easier starts with', 'cta_title' => 'one visit.',
            'pay_title' => 'A clear estimate first', 'pay_text' => 'Tests and procedures explained before you decide',
            'cost_lead' => 'The cost depends on the tests and treatment your ENT specialist recommends.',
            'resources_first' => 'Your ENT specialist will ask about your symptoms, examine your ears, nose and throat, and may use a small camera to look inside. They will explain what they find, the options and the cost.',
            'resources_bring' => 'Bring previous hearing tests, scans and reports.',
            'article_pill' => 'ENT Health', 'article_ask' => 'Have a question about your ears, nose or throat?', 'article_ask_text' => 'Book a consultation and we will take the time to answer it.',
            'location_services' => 'Ear, nose and throat consultations, hearing tests and endoscopy. Book online.',
        ],
        'tagline' => 'Hear well. Breathe easy. Speak clearly.',
        'intro' => 'Careful ear, nose and throat care for children and adults: hearing, sinus and throat problems, with examination and tests explained as we go.',
        'about' => "We believe good ENT care starts with a careful examination. We look at your ears, nose and throat, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nMany ENT problems settle with simple treatment. When a test or procedure is needed, we tell you why.",
        'treatments' => [
            [
                'title' => 'Ear pain, wax and hearing problems', 'category' => 'Ear', 'icon' => 'bi-ear', 'tag' => 'Start here',
                'text' => 'Examination of the ear, safe wax removal and hearing tests.',
                'body' => "We examine the ear canal and eardrum, remove wax safely when it is the problem, and arrange a hearing test if your hearing needs checking.\n\nWe explain whether treatment, monitoring or a hearing aid is the right next step.",
                'benefits' => ['A careful look inside the ear', 'Safe wax removal', 'Hearing tests where needed', 'Clear advice on next steps'],
                'faqs' => [['q' => 'Can I clean my ears with buds?', 'a' => 'It is better not to. It can push wax in or hurt the canal. We can clean them safely.']],
            ],
            [
                'title' => 'Sinus and nose problems', 'category' => 'Nose', 'icon' => 'bi-wind', 'tag' => null,
                'text' => 'Blocked nose, sinus pain, allergies and nosebleeds assessed and treated.',
                'body' => "We examine the nose and, where needed, look inside with a small camera. Most sinus and allergy problems can be controlled with medicines and simple measures.\n\nIf a procedure would help, we explain the options, risks and costs first.",
                'benefits' => ['Examination with a small camera when needed', 'Medicines and simple measures first', 'Allergy advice', 'Honest advice on surgery'],
                'faqs' => [['q' => 'Will I need surgery?', 'a' => 'Most people do not. We only suggest it if medicines have not worked and the problem clearly justifies it.']],
            ],
            [
                'title' => 'Throat and voice problems', 'category' => 'Throat', 'icon' => 'bi-mic', 'tag' => null,
                'text' => 'Sore throats, tonsils, swallowing difficulty and voice changes.',
                'body' => "We examine the throat and voice box, look for the cause of persistent soreness, swallowing difficulty or hoarseness, and arrange tests when they will help.\n\nWe also advise on voice care for people who use their voice at work.",
                'benefits' => ['Throat and voice box examined', 'Causes of long-standing symptoms looked for', 'Voice care advice', 'Clear follow-up'],
                'faqs' => [['q' => 'When is hoarseness a concern?', 'a' => 'If it lasts more than three weeks, you should have it examined.']],
            ],
        ],
        'more_treatments' => ['Hearing tests', 'Tonsil and adenoid problems', 'Vertigo and dizziness', 'Snoring and sleep problems', 'Children’s ear infections'],
    ],
];
