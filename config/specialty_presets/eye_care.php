<?php

// Eye care: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Comprehensive Ophthalmology', 'description' => 'Eye examinations and common eye conditions'],
        ['name' => 'Optometry and Refraction', 'description' => 'Vision testing and spectacle prescriptions'],
        ['name' => 'Cataract and Retina', 'description' => 'Cataract assessment and retinal care'],
    ],
    'services' => [
        ['name' => 'Eye consultation', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 200],
        ['name' => 'Refraction and spectacle prescription', 'category' => 'procedure', 'fee' => 300],
        ['name' => 'Intraocular pressure (IOP) check', 'category' => 'procedure', 'fee' => 200],
        ['name' => 'Dilated fundus examination', 'category' => 'procedure', 'fee' => 400],
        ['name' => 'Contact lens fitting', 'category' => 'procedure', 'fee' => 600],
        ['name' => 'Visual field test', 'category' => 'lab', 'fee' => 800],
        ['name' => 'OCT scan', 'category' => 'lab', 'fee' => 1500],
    ],
    'inventory_categories' => ['Eye drops and ointments', 'Contact lens trial sets', 'Spectacle frames and lenses', 'Diagnostic consumables', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Optical lab charges'],
    'website' => [
        'schema_type' => 'Optician',
        'terms' => [
            'clinic' => 'eye clinic', 'care' => 'eye care', 'practitioner' => 'eye doctor', 'practitioners' => 'eye doctors', 'examine' => 'your eyes',
            'body' => 'your eyes', 'badge' => 'Eye care for the whole family', 'blog' => 'Eye health', 'blog_topics' => 'vision problems, spectacles, cataract and keeping your eyes healthy',
            'seo_noun' => 'Eye Clinic', 'visit_note' => 'Bring your current spectacles or contact lenses and any previous eye reports.',
            'urgent_title' => 'Sudden loss of vision, eye injury or severe pain?', 'urgent_text' => 'These need urgent attention. Please call us now or go to the nearest emergency department.',
            'urgent_strip' => 'Call us for an eye injury or sudden vision loss', 'message_hint' => 'e.g. blurred vision for two weeks, or a spectacle check',
            'whatsapp_hello' => 'Hello, I would like to book an eye check-up.', 'results_title' => 'Patient stories',
            'cta_lead' => 'Clear vision starts with', 'cta_title' => 'one eye test.',
            'pay_title' => 'A clear estimate first', 'pay_text' => 'Tests, lenses and procedures explained before you decide',
            'cost_lead' => 'The cost depends on the tests and treatment your eye doctor recommends.',
            'resources_first' => 'Your eye doctor will ask about your vision and health, test your sight, examine your eyes, and may put in drops to dilate the pupils. They will explain what they find, the options and the cost.',
            'resources_bring' => 'Bring your current spectacles or contact lenses and any previous eye reports.', 'resources_extra' => 'If your eyes may be dilated, arrange for someone to travel with you, as vision stays blurred for a few hours.',
            'resources_after' => 'Your eye doctor will explain aftercare and any drops. If you have sudden pain, redness that is getting worse or a loss of vision, please call the clinic straight away.',
            'article_pill' => 'Eye Health', 'article_ask' => 'Have a question about your eyes or vision?', 'article_ask_text' => 'Book an eye examination and we will take the time to answer it.',
            'location_services' => 'Eye examinations, spectacle prescriptions, cataract assessment and more. Book online.',
        ],
        'tagline' => 'See clearly. Care for your eyes.',
        'intro' => 'Careful eye examinations for children and adults: vision testing, spectacle and contact lens prescriptions, and assessment of common eye conditions.',
        'about' => "We believe good eye care starts with a thorough examination. We take the time to test your sight, look carefully at the health of your eyes, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nFrom a first spectacle prescription to the monitoring of glaucoma or diabetes-related eye changes, our aim is clear: protect and improve your vision.",
        'treatments' => [
            [
                'title' => 'Comprehensive eye examination', 'category' => 'Examination', 'icon' => 'bi-eye', 'tag' => 'Start here',
                'text' => 'Vision test, eye pressure and a careful look at the health of the front and back of your eyes.',
                'body' => "A full examination checks your sight, how your eyes work together, the pressure inside the eye and the health of the retina and optic nerve. Drops may be used to widen the pupils.\n\nWe explain every finding and what, if anything, to do next.",
                'benefits' => ['Vision and eye pressure measured', 'The back of the eye examined', 'Findings explained in plain language', 'A clear plan and follow-up'],
                'faqs' => [
                    ['q' => 'How long does it take?', 'a' => 'Allow about an hour, longer if drops are used to dilate the pupils.'],
                    ['q' => 'Can I drive afterwards?', 'a' => 'Not if your eyes are dilated. Please bring someone with you.'],
                ],
            ],
            [
                'title' => 'Spectacles and contact lenses', 'category' => 'Vision correction', 'icon' => 'bi-eyeglasses', 'tag' => null,
                'text' => 'An accurate prescription for distance, near and in-between vision, with advice on spectacles or contact lenses.',
                'body' => "We measure your prescription carefully and check that your spectacles or lenses suit the way you use your eyes: at a screen, on the road or reading.\n\nIf contact lenses suit you we fit them, teach you to handle them and review how they sit.",
                'benefits' => ['An accurate, written prescription', 'Advice matched to your daily use', 'Contact lens fitting and teaching', 'Reviews as your eyes change'],
                'faqs' => [
                    ['q' => 'How often should I test my eyes?', 'a' => 'Children and adults with changing vision may need a test every year. We suggest a schedule.'],
                ],
            ],
            [
                'title' => 'Cataract assessment', 'category' => 'Eye conditions', 'icon' => 'bi-binoculars', 'tag' => null,
                'text' => 'An honest assessment of whether a cataract is affecting your vision and when surgery is worth considering.',
                'body' => "A cataract is a clouding of the lens that develops slowly. We examine the lens, measure how much it affects your sight and explain the options, including when to wait and when to consider surgery.\n\nIf surgery is advised, we explain the process and the cost before you decide.",
                'benefits' => ['A clear assessment of the effect on vision', 'No pressure to operate before it is needed', 'The options and costs explained', 'Pre- and post-operative follow-up'],
                'faqs' => [
                    ['q' => 'Does every cataract need surgery?', 'a' => 'No. Surgery is advised when the cataract affects daily life or other eye care.'],
                ],
            ],
            [
                'title' => 'Diabetic and glaucoma eye care', 'category' => 'Eye conditions', 'icon' => 'bi-activity', 'tag' => null,
                'text' => 'Regular checks of the retina and eye pressure for people at risk of sight-threatening conditions.',
                'body' => "Diabetes and glaucoma can damage the eye without any early symptoms. Regular examinations catch changes early, when treatment works best.\n\nWe keep a record of your readings and tell you when your next check is due.",
                'benefits' => ['Retina and eye pressure monitored', 'Records kept from visit to visit', 'Early detection of change', 'Clear advice on drops and follow-up'],
                'faqs' => [
                    ['q' => 'I have diabetes. How often should my eyes be checked?', 'a' => 'At least once a year, or more often if your eye doctor advises.'],
                ],
            ],
        ],
        'more_treatments' => ['Children’s eye tests', 'Dry eye care', 'Red eye and infections', 'Eye pressure check', 'Computer eye strain'],
        'why' => [
            ['icon' => 'bi-eye', 'title' => 'A thorough examination', 'text' => 'We look at the health of the eye, not only the sight.'],
            ['icon' => 'bi-chat-heart', 'title' => 'Explained before we start', 'text' => 'You know what was found, the options and the cost.'],
            ['icon' => 'bi-eyeglasses', 'title' => 'A prescription you can use', 'text' => 'A clear written prescription you can take anywhere.'],
            ['icon' => 'bi-calendar2-check', 'title' => 'Reminders for follow-up', 'text' => 'We tell you when your next check is due.'],
        ],
        'steps' => [
            ['title' => 'Tell us what you need', 'text' => 'Send an enquiry online, or call or WhatsApp us. We ring you back to find a time that suits you.'],
            ['title' => 'Vision test and eye examination', 'text' => 'We test your sight, examine your eyes and explain the findings and the options.'],
            ['title' => 'Prescription and follow-up', 'text' => 'You leave with your prescription or plan, and a date for your next check if one is needed.'],
        ],
        'faqs' => [
            ['q' => 'Do I need an appointment?', 'a' => 'An appointment avoids waiting, so we recommend one. Send an enquiry here or call us.'],
            ['q' => 'Will my eyes be dilated?', 'a' => 'Sometimes. It is needed to see the back of the eye. Vision stays blurred for a few hours, so do not plan to drive.'],
            ['q' => 'Can children be tested?', 'a' => 'Yes. Tell us the child’s age when you book.'],
            ['q' => 'What should I bring?', 'a' => 'Your current spectacles or lenses, any previous eye reports and a list of your medicines.'],
        ],
    ],
];
