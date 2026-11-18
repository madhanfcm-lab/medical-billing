<?php

// Gynaecology: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Gynaecology', 'description' => 'Women’s health and menstrual problems'],
        ['name' => 'Antenatal Care', 'description' => 'Care during pregnancy'],
        ['name' => 'Family Planning', 'description' => 'Contraception and fertility advice'],
    ],
    'services' => [
        ['name' => 'Gynaecology consultation', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 250],
        ['name' => 'Antenatal visit', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Pap smear', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Contraceptive counselling and insertion', 'category' => 'procedure', 'fee' => 1000],
        ['name' => 'Pelvic ultrasound', 'category' => 'lab', 'fee' => 1000],
        ['name' => 'Obstetric ultrasound', 'category' => 'lab', 'fee' => 1200],
        ['name' => 'Urine pregnancy test', 'category' => 'lab', 'fee' => 100],
    ],
    'inventory_categories' => ['Medicines and supplements', 'Contraceptives', 'Screening consumables', 'Ultrasound consumables', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
    'website' => [
        'schema_type' => 'MedicalClinic',
        'terms' => [
            'clinic' => 'women’s health clinic', 'care' => 'women’s healthcare', 'practitioner' => 'gynaecologist', 'practitioners' => 'gynaecologists', 'examine' => 'you',
            'body' => 'your health', 'badge' => 'Women’s health and pregnancy care', 'blog' => 'Women’s health', 'blog_topics' => 'periods, pregnancy, contraception and menopause',
            'seo_noun' => 'Women’s Health Clinic', 'visit_note' => 'Bring previous reports, scans and any pregnancy records, and note the date of your last period.',
            'urgent_title' => 'Heavy bleeding, severe pain or pregnancy emergency?', 'urgent_text' => 'Heavy bleeding, severe abdominal pain or reduced baby movements need urgent care. Please call us or go to an emergency department.',
            'urgent_strip' => 'Call us for heavy bleeding or severe pain', 'message_hint' => 'e.g. irregular periods, or a first antenatal visit',
            'whatsapp_hello' => 'Hello, I would like to book a consultation.', 'cta_lead' => 'Feeling confident about your health starts with', 'cta_title' => 'one conversation.',
            'pay_title' => 'A clear estimate first', 'pay_text' => 'Scans, tests and procedures explained before you decide',
            'cost_lead' => 'The cost depends on the tests and treatment your gynaecologist recommends.',
            'resources_first' => 'Your gynaecologist will listen to your concerns in private, ask about your periods and health history, and examine you only with your consent. They will explain what they find, the options and the cost.',
            'resources_bring' => 'Bring previous reports, scans and pregnancy records, and note the date of your last period.',
            'article_pill' => 'Women’s Health', 'article_ask' => 'Have a question about your health?', 'article_ask_text' => 'Book a private consultation and we will take the time to answer it.',
            'location_services' => 'Gynaecology consultations, antenatal care and family planning. Book online.',
        ],
        'tagline' => 'Respectful care for every stage of life.',
        'intro' => 'Private, respectful care for women: periods and hormonal problems, pregnancy and antenatal care, contraception and menopause.',
        'about' => "We believe good women’s healthcare starts with privacy and respect. We take the time to listen, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nWhether it is a routine check, a first pregnancy or a long-standing problem, you decide what happens at every step.",
        'treatments' => [
            [
                'title' => 'Periods and hormonal problems', 'category' => 'Gynaecology', 'icon' => 'bi-calendar2-heart', 'tag' => 'Start here',
                'text' => 'Painful, heavy or irregular periods, PCOS and other hormonal concerns.',
                'body' => "We ask about your cycle, examine you with your consent and arrange only the tests that will help, such as blood tests or an ultrasound.\n\nWe explain the cause and the treatment options, from medicines to lifestyle, and what to expect.",
                'benefits' => ['A private, unhurried consultation', 'Tests only where they help', 'Treatment options explained', 'Follow-up to review progress'],
                'faqs' => [['q' => 'Are irregular periods a problem?', 'a' => 'Not always. We check for common causes and explain whether treatment is needed.']],
            ],
            [
                'title' => 'Pregnancy and antenatal care', 'category' => 'Pregnancy', 'icon' => 'bi-heart-pulse', 'tag' => null,
                'text' => 'Regular check-ups, scans and advice from early pregnancy to delivery planning.',
                'body' => "We follow your pregnancy with regular visits, the recommended tests and scans, and advice on diet, activity and warning signs.\n\nWe talk with you about delivery options and plan where and how you will deliver.",
                'benefits' => ['Regular check-ups and scans', 'Advice for each stage', 'Warning signs explained', 'Delivery planning'],
                'faqs' => [['q' => 'When should I make my first visit?', 'a' => 'As soon as you know you are pregnant, ideally in the first trimester.']],
            ],
            [
                'title' => 'Contraception and family planning', 'category' => 'Family planning', 'icon' => 'bi-shield-check', 'tag' => null,
                'text' => 'Honest advice on contraception and planning a family.',
                'body' => "We explain the options, how well each works and its side effects, and help you choose what suits you. We also advise on planning a pregnancy.\n\nThe choice is always yours.",
                'benefits' => ['All options explained', 'Side effects discussed', 'Insertion and follow-up when needed', 'Preconception advice'],
                'faqs' => [['q' => 'Can I change my method later?', 'a' => 'Yes. We can review it whenever you wish.']],
            ],
        ],
        'more_treatments' => ['Menopause care', 'Pap smear screening', 'Vaginal infections', 'Fertility advice', 'Postnatal check-ups'],
    ],
];
