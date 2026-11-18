<?php

// Paediatrics: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'General Paediatrics', 'description' => 'Illness and growth in infants, children and teenagers'],
        ['name' => 'Immunisation', 'description' => 'Vaccination and well-baby visits'],
        ['name' => 'Child Development', 'description' => 'Growth, learning and behaviour'],
    ],
    'services' => [
        ['name' => 'Paediatric consultation', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 200],
        ['name' => 'Newborn and well-baby check', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Vaccine administration charge', 'category' => 'procedure', 'fee' => 100],
        ['name' => 'Nebulisation', 'category' => 'procedure', 'fee' => 150],
        ['name' => 'Growth and development assessment', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Blood sugar test', 'category' => 'lab', 'fee' => 80],
    ],
    'inventory_categories' => ['Vaccines (cold chain)', 'Medicines and syrups', 'Dressings and consumables', 'Disposables and PPE', 'Growth monitoring supplies'],
    'expense_categories' => ['Cold chain maintenance', 'Biomedical waste disposal'],
    'website' => [
        'schema_type' => 'MedicalClinic',
        'terms' => [
            'clinic' => 'children’s clinic', 'care' => 'child healthcare', 'practitioner' => 'paediatrician', 'practitioners' => 'paediatricians', 'examine' => 'your child',
            'body' => 'your child’s health', 'badge' => 'Healthcare for infants, children and teenagers', 'blog' => 'Child health', 'blog_topics' => 'fever, vaccination, feeding, growth and common childhood illness',
            'seo_noun' => 'Children’s Clinic', 'visit_note' => 'Bring your child’s vaccination card and any previous reports.',
            'urgent_title' => 'Child very unwell, breathing fast or not feeding?', 'urgent_text' => 'A baby or child who is breathless, drowsy, having a fit or not drinking needs urgent care. Please go to an emergency department.',
            'urgent_strip' => 'Call us if your child is very unwell', 'message_hint' => 'e.g. child’s age and what is worrying you',
            'whatsapp_hello' => 'Hello, I would like to book an appointment for my child.', 'cta_lead' => 'A healthy child starts with', 'cta_title' => 'one visit.',
            'pay_title' => 'A clear estimate first', 'pay_text' => 'Vaccines and tests explained before you decide',
            'cost_lead' => 'The cost depends on the tests, vaccines and treatment your paediatrician recommends.',
            'resources_first' => 'Your paediatrician will listen to your concerns, weigh and measure your child, examine them gently, and explain what they find, the options and the cost.',
            'resources_bring' => 'Bring your child’s vaccination card, growth records and any previous reports.', 'resources_extra' => 'Bring a feed or snack and a favourite toy to keep your child comfortable.',
            'article_pill' => 'Child Health', 'article_ask' => 'Have a question about your child’s health?', 'article_ask_text' => 'Book a consultation and we will take the time to answer it.',
            'location_services' => 'Child health consultations, vaccination and growth checks. Book online.',
        ],
        'tagline' => 'Caring for children as they grow.',
        'intro' => 'Gentle healthcare for babies, children and teenagers: illness, vaccination, growth and development, with time to answer parents’ questions.',
        'about' => "We believe good child healthcare starts with listening to parents. We take the time to understand what is worrying you, examine your child gently, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nFrom a first newborn check to the teenage years, our aim is to keep your child healthy and your family confident.",
        'treatments' => [
            [
                'title' => 'Child illness and fever', 'category' => 'Consultation', 'icon' => 'bi-thermometer-half', 'tag' => 'Start here',
                'text' => 'Assessment and treatment of fever, coughs, stomach upsets and everyday childhood illness.',
                'body' => "We examine your child, explain the likely cause and decide whether tests are needed. Most childhood illnesses settle with simple care, and we tell you what to watch for and when to return.\n\nIf your child needs hospital care, we tell you so and why.",
                'benefits' => ['A gentle examination', 'Clear advice on home care', 'Warning signs explained', 'Follow-up when needed'],
                'faqs' => [['q' => 'When should I bring my child in with a fever?', 'a' => 'For a baby under three months, straight away. For older children, if the fever lasts more than a few days or your child is drowsy, breathing fast or not drinking.']],
            ],
            [
                'title' => 'Vaccination', 'category' => 'Prevention', 'icon' => 'bi-shield-plus', 'tag' => null,
                'text' => 'Immunisation as per the recommended schedule, with a record kept for you.',
                'body' => "We review your child’s vaccination card, explain which vaccines are due and what to expect afterwards, and record each dose.\n\nIf a vaccine has been missed we explain how to catch up.",
                'benefits' => ['Schedule explained', 'Aftercare advice', 'Records kept', 'Catch-up plans for missed doses'],
                'faqs' => [['q' => 'Can my child be vaccinated when slightly unwell?', 'a' => 'Often yes for a mild illness. The doctor decides at the visit.']],
            ],
            [
                'title' => 'Growth, feeding and development', 'category' => 'Development', 'icon' => 'bi-graph-up-arrow', 'tag' => null,
                'text' => 'Growth checks, feeding advice and attention to milestones and behaviour.',
                'body' => "We measure and plot your child’s growth, talk through feeding and sleep, and look at milestones such as walking, talking and learning.\n\nIf something needs a closer look we explain the next steps gently and clearly.",
                'benefits' => ['Growth plotted over time', 'Practical feeding and sleep advice', 'Milestones reviewed', 'Early referral if needed'],
                'faqs' => [['q' => 'My child is a fussy eater. Should I worry?', 'a' => 'Often not. We check growth and give practical advice.']],
            ],
        ],
        'more_treatments' => ['Newborn check-ups', 'Asthma and allergy', 'Adolescent health', 'Nutrition advice', 'Worm and stomach problems'],
    ],
];
