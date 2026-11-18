<?php

// Orthopaedics: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Joint Care', 'description' => 'Knee, hip and shoulder conditions'],
        ['name' => 'Spine Care', 'description' => 'Back and neck conditions'],
        ['name' => 'Fracture and Trauma Care', 'description' => 'Injuries and fractures'],
    ],
    'services' => [
        ['name' => 'Orthopaedic consultation', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 250],
        ['name' => 'Plaster cast application', 'category' => 'procedure', 'fee' => 1200],
        ['name' => 'Splint or brace fitting', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Joint injection', 'category' => 'procedure', 'fee' => 1500],
        ['name' => 'Dressing and suture removal', 'category' => 'procedure', 'fee' => 250],
        ['name' => 'X-ray (per view)', 'category' => 'lab', 'fee' => 300],
    ],
    'inventory_categories' => ['Plaster and cast materials', 'Splints, braces and supports', 'Injectables', 'Dressings and sutures', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
    'website' => [
        'schema_type' => 'MedicalClinic',
        'terms' => [
            'clinic' => 'orthopaedic clinic', 'care' => 'bone and joint care', 'practitioner' => 'orthopaedic doctor', 'practitioners' => 'orthopaedic doctors', 'examine' => 'your bones and joints',
            'body' => 'your bones and joints', 'badge' => 'Bone, joint and spine care', 'blog' => 'Bone and joint health', 'blog_topics' => 'joint pain, back pain, fractures and recovery',
            'seo_noun' => 'Orthopaedic Clinic', 'visit_note' => 'Bring any X-rays, scans and reports, and wear clothing that lets us examine the affected area.',
            'urgent_title' => 'Injury, deformity or unable to bear weight?', 'urgent_text' => 'A suspected fracture, a deformed limb or an open wound needs urgent care. Please call us or go to an emergency department.',
            'urgent_strip' => 'Call us for an injury or suspected fracture', 'message_hint' => 'e.g. knee pain for a month, worse on stairs',
            'whatsapp_hello' => 'Hello, I would like to book an orthopaedic consultation.', 'cta_lead' => 'Moving without pain starts with', 'cta_title' => 'one consultation.',
            'pay_title' => 'A clear estimate first', 'pay_text' => 'Tests, casts and procedures explained before you decide',
            'cost_lead' => 'The cost depends on the tests and treatment your orthopaedic doctor recommends.',
            'resources_first' => 'Your orthopaedic doctor will ask how the problem began, examine the area and how you move, and may advise an X-ray or scan. They will explain what they find, the options and the cost.',
            'resources_bring' => 'Bring any previous X-rays, scans and reports.',
            'article_pill' => 'Bone and Joint Health', 'article_ask' => 'Have a question about pain or an injury?', 'article_ask_text' => 'Book a consultation and we will take the time to answer it.',
            'location_services' => 'Bone, joint and spine consultations, fracture care and injections. Book online.',
        ],
        'tagline' => 'Strong bones. Moving joints.',
        'intro' => 'Orthopaedic care for injuries and long-standing joint and spine problems, with a clear diagnosis and honest advice on surgery and alternatives.',
        'about' => "We believe good orthopaedic care starts with a clear diagnosis. We examine you, look at any X-rays or scans, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nMost bone and joint problems do not need surgery. When it is advised, we explain why and what the alternatives are.",
        'treatments' => [
            [
                'title' => 'Joint pain and arthritis', 'category' => 'Joints', 'icon' => 'bi-bandaid', 'tag' => 'Start here',
                'text' => 'Assessment of knee, hip, shoulder and other joint pain, with treatment options explained.',
                'body' => "We examine the joint, review X-rays and explain the cause. Treatment starts with medicines, exercise and lifestyle measures, with injections or surgery discussed only where they are justified.\n\nWe agree the plan and the likely cost with you.",
                'benefits' => ['Joint examined and scans reviewed', 'Non-surgical options first', 'Honest advice on surgery', 'Costs explained up front'],
                'faqs' => [['q' => 'Do I need a joint replacement?', 'a' => 'Only a small number of people do. We assess how much the joint limits your life and what else has been tried.']],
            ],
            [
                'title' => 'Fractures and injuries', 'category' => 'Trauma', 'icon' => 'bi-activity', 'tag' => null,
                'text' => 'Assessment, casting and follow-up of fractures, sprains and sports injuries.',
                'body' => "We assess the injury, arrange an X-ray if needed and treat with a cast, splint or other measures. Where surgery is needed we explain it clearly and arrange it.\n\nWe plan your follow-up and rehabilitation so you recover fully.",
                'benefits' => ['Prompt assessment', 'Casts and splints fitted here', 'Clear follow-up plan', 'Rehabilitation advice'],
                'faqs' => [['q' => 'How long will the cast stay?', 'a' => 'It depends on the bone and your age. We tell you at your visit.']],
            ],
            [
                'title' => 'Back and neck pain', 'category' => 'Spine', 'icon' => 'bi-person-standing', 'tag' => null,
                'text' => 'Examination and treatment planning for spinal pain and nerve symptoms.',
                'body' => "We find out whether the pain comes from muscles, joints or nerves, and decide whether scans are needed. Most back pain improves with the right medicines, movement and posture advice.\n\nWe tell you which symptoms need urgent attention.",
                'benefits' => ['A careful examination', 'Scans only when they help', 'Movement and posture advice', 'Warning signs explained'],
                'faqs' => [['q' => 'Do I need an MRI?', 'a' => 'Not for most back pain. We advise one if the findings suggest it will change treatment.']],
            ],
        ],
        'more_treatments' => ['Sports injuries', 'Osteoporosis and bone health', 'Shoulder and frozen shoulder', 'Foot and heel pain', 'Children’s bone and posture problems'],
    ],
];
