<?php

// Physiotherapy: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Musculoskeletal Physiotherapy', 'description' => 'Back, neck, joint and muscle problems'],
        ['name' => 'Neurological Rehabilitation', 'description' => 'Stroke and nerve-related rehabilitation'],
        ['name' => 'Sports and Post-operative Rehabilitation', 'description' => 'Return to activity after injury or surgery'],
    ],
    'services' => [
        ['name' => 'Physiotherapy assessment', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up assessment', 'category' => 'consultation', 'fee' => 300],
        ['name' => 'Physiotherapy session', 'category' => 'procedure', 'fee' => 600],
        ['name' => 'Electrotherapy session (TENS / ultrasound)', 'category' => 'procedure', 'fee' => 300],
        ['name' => 'Manual therapy session', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Exercise therapy session', 'category' => 'procedure', 'fee' => 500],
        ['name' => 'Home visit session', 'category' => 'procedure', 'fee' => 1000],
        ['name' => 'Session package (10 sessions)', 'category' => 'other', 'fee' => 5000],
    ],
    'inventory_categories' => ['Taping and bandages', 'Electrode pads and gels', 'Exercise bands and balls', 'Hot and cold packs', 'Disposables and linen'],
    'expense_categories' => ['Equipment servicing and calibration', 'Linen and laundry'],
    'website' => [
        'schema_type' => 'Physiotherapy',
        'terms' => [
            'clinic' => 'physiotherapy clinic', 'care' => 'physiotherapy', 'practitioner' => 'physiotherapist', 'practitioners' => 'physiotherapists', 'examine' => 'how you move and where it hurts',
            'body' => 'your movement and pain', 'badge' => 'Physiotherapy and rehabilitation', 'blog' => 'Physiotherapy', 'blog_topics' => 'back pain, neck pain, joint problems and recovery after injury or surgery',
            'seo_noun' => 'Physiotherapy Clinic', 'visit_note' => 'Wear loose, comfortable clothing and bring any scans, reports or surgery notes.',
            'urgent_title' => 'Sudden severe pain or weakness?', 'urgent_text' => 'Sudden weakness, loss of bladder control or severe injury needs urgent medical care. Please call us or go to an emergency department.',
            'urgent_strip' => 'Call us if pain is getting worse', 'message_hint' => 'e.g. lower back pain for two weeks, worse when sitting',
            'whatsapp_hello' => 'Hello, I would like to book a physiotherapy appointment.', 'results_title' => 'Recovery stories',
            'cta_lead' => 'Moving better starts with', 'cta_title' => 'one assessment.',
            'pay_title' => 'Session packages', 'pay_text' => 'Ask about packages for a planned course of sessions',
            'cost_lead' => 'The cost depends on how many sessions your physiotherapist plans for you.',
            'resources_first' => 'Your physiotherapist will ask about your pain, work and activities, examine how you move, and explain what they find, a treatment plan, the likely number of sessions and the cost.',
            'resources_bring' => 'Bring any scans, reports or surgery notes.', 'resources_extra' => 'Wear loose, comfortable clothing you can move in.',
            'resources_after' => 'Your physiotherapist will give you exercises and advice for between sessions. If your pain suddenly worsens or you develop new weakness or numbness, please call the clinic straight away.',
            'article_pill' => 'Physiotherapy', 'article_ask' => 'Have a question about pain or movement?', 'article_ask_text' => 'Book an assessment and we will build a plan around you.',
            'location_services' => 'Physiotherapy for back and neck pain, joint problems, sports injuries and rehabilitation. Book online.',
        ],
        'tagline' => 'Move well. Live well.',
        'intro' => 'Physiotherapy built around your goals: a careful assessment, a clear plan, hands-on treatment and exercises you can keep doing at home.',
        'about' => "We believe good physiotherapy starts with a proper assessment. We take the time to understand your pain and what you need to get back to, explain what we find in plain language, and agree a plan, the number of sessions and the cost with you before we begin.\n\nTreatment combines hands-on techniques, exercise and advice, and we measure your progress so you can see it.",
        'treatments' => [
            [
                'title' => 'Back and neck pain', 'category' => 'Musculoskeletal', 'icon' => 'bi-person-standing', 'tag' => 'Start here',
                'text' => 'Assessment and treatment of spinal pain, stiffness and radiating symptoms.',
                'body' => "We look at how you sit, stand and move to find what is driving the pain, then treat it with manual techniques, exercise and advice on posture and daily activity.\n\nYou will know what to do between sessions and what to avoid.",
                'benefits' => ['A full movement assessment', 'Hands-on treatment and guided exercise', 'Posture and workstation advice', 'Pain scores tracked from session to session'],
                'faqs' => [
                    ['q' => 'How many sessions will I need?', 'a' => 'It depends on the problem and how long you have had it. We estimate after the assessment and review it as you progress.'],
                    ['q' => 'Do I need a scan first?', 'a' => 'Usually not. If a scan is needed we will explain why.'],
                ],
            ],
            [
                'title' => 'Joint pain and arthritis', 'category' => 'Musculoskeletal', 'icon' => 'bi-bandaid', 'tag' => null,
                'text' => 'Strengthening, mobility work and pain relief for knees, shoulders, hips and other joints.',
                'body' => "Stiff or painful joints often improve with the right mix of strengthening, mobility exercises and pacing of activity. We design a programme for your joint and your daily life.\n\nWe also advise on aids and on what to avoid.",
                'benefits' => ['A programme matched to your joint', 'Pain relief techniques', 'Advice on pacing and daily activity', 'Exercises you can do at home'],
                'faqs' => [
                    ['q' => 'Is exercise safe with arthritis?', 'a' => 'Yes, when it is the right exercise at the right level. We guide you.'],
                ],
            ],
            [
                'title' => 'Sports injury and post-operative rehabilitation', 'category' => 'Rehabilitation', 'icon' => 'bi-bicycle', 'tag' => null,
                'text' => 'A structured return to movement after a sprain, fracture, ligament injury or surgery.',
                'body' => "Recovery after injury or surgery goes in stages. We follow your surgeon's guidance, restore movement and strength step by step, and agree the milestones with you.\n\nWe tell you what you can safely do now and what is coming next.",
                'benefits' => ['Staged, goal-based rehabilitation', 'Works alongside your surgeon or doctor', 'Strength and movement measured', 'A safe return to activity'],
                'faqs' => [
                    ['q' => 'When can I start after surgery?', 'a' => 'It depends on the operation. Bring your surgeon\'s notes and we will plan from there.'],
                ],
            ],
            [
                'title' => 'Neurological rehabilitation', 'category' => 'Rehabilitation', 'icon' => 'bi-activity', 'tag' => null,
                'text' => 'Rehabilitation for weakness, balance and walking problems after stroke or nerve injury.',
                'body' => "After a stroke or nerve injury we work on strength, balance, walking and everyday tasks, with a plan set around your goals and your family's role.\n\nProgress is reviewed regularly and the plan changes as you improve.",
                'benefits' => ['Goal-based plans', 'Balance and walking training', 'Guidance for family and carers', 'Home exercise programmes'],
                'faqs' => [
                    ['q' => 'Can sessions be at home?', 'a' => 'Home visits may be possible. Ask when you enquire.'],
                ],
            ],
        ],
        'more_treatments' => ['Manual therapy', 'Electrotherapy', 'Exercise therapy', 'Posture correction', 'Home exercise plans'],
        'why' => [
            ['icon' => 'bi-clipboard2-pulse', 'title' => 'A proper assessment first', 'text' => 'We find the cause before we treat the symptom.'],
            ['icon' => 'bi-graph-up-arrow', 'title' => 'Progress you can see', 'text' => 'Pain and movement are measured so you can see the change.'],
            ['icon' => 'bi-chat-heart', 'title' => 'Explained before we start', 'text' => 'You know the plan, the likely sessions and the cost.'],
            ['icon' => 'bi-house-heart', 'title' => 'Exercises for home', 'text' => 'Simple routines that keep the gains between visits.'],
        ],
        'steps' => [
            ['title' => 'Tell us what hurts', 'text' => 'Send an enquiry online, or call or WhatsApp us. We ring you back to find a time that suits you.'],
            ['title' => 'Assessment and a clear plan', 'text' => 'The physiotherapist examines how you move, explains what they find, and agrees the plan, sessions and cost.'],
            ['title' => 'Treatment and progress checks', 'text' => 'Sessions combine hands-on care and exercise, with your progress reviewed along the way.'],
        ],
        'faqs' => [
            ['q' => 'Do I need a doctor\'s referral?', 'a' => 'Not usually. If you have had surgery or a major injury, bring your doctor\'s notes.'],
            ['q' => 'What should I wear?', 'a' => 'Loose, comfortable clothing that lets us see and move the area being treated.'],
            ['q' => 'Will treatment hurt?', 'a' => 'Some techniques can be uncomfortable but we work within what you can tolerate and tell you what to expect.'],
            ['q' => 'Do I need an appointment?', 'a' => 'Yes, so that you have your full session. Send an enquiry or call and we will find a time.'],
        ],
    ],
];
