<?php

/*
|--------------------------------------------------------------------------
| Public website: starter text
|--------------------------------------------------------------------------
| What the clinic enters in the system (Website, Branches, Doctors) always wins. This file only holds general wording
| that is used until the clinic writes its own, and the lists the enquiry form offers. It contains nothing about the
| clinic itself (no phone numbers, hours, ratings, years or reviews): those come from the clinic, so nothing invented is
| ever shown.
*/

return [
    'defaults' => [
        'location' => 'Kundrathur, Chennai',
        'tagline' => 'Healthy teeth. A smile you’ll love to share.',
        'intro' => 'Gentle, honest dental care for the whole family: from check-ups and root canals to implants, braces and smile makeovers.',
        'about' => "We believe good dentistry starts with listening. We take the time to understand what is bothering you, explain what we find in plain language, and agree a plan and a cost with you before we begin.\n\nFrom a routine check-up to a full smile makeover, our aim is simple: treatment that is comfortable, clearly explained and built to last.",
    ],

    // The time windows offered in the enquiry form, and the time each one is saved as.
    'time_slots' => [
        'Morning (10:00 AM - 01:00 PM)' => '10:00',
        'Afternoon (02:00 PM - 05:00 PM)' => '14:00',
        'Evening (05:00 PM - 09:00 PM)' => '17:30',
    ],

    /*
    | Starter treatment pages, used until the clinic writes its own under Website → Treatments (there is a button that copies
    | these in to edit). Photos are added per treatment under Website → Treatments.
    */
    'treatments' => [
        [
            'title' => 'Check-ups & cleaning', 'category' => 'General', 'icon' => 'bi-search-heart', 'tag' => 'Start here',
            'text' => 'A thorough examination, scaling and polishing, and honest advice on what your teeth actually need.',
            'body' => "A regular check-up is the simplest way to keep your teeth for life. We examine your teeth, gums and bite, take X-rays only when they are needed, and clean away the plaque and tartar that brushing cannot reach.\n\nYou leave knowing exactly where you stand, what (if anything) needs treatment, and what it will cost.",
            'benefits' => ['Problems found early, when they are small and simpler to treat', 'Professional scaling and polishing', 'Honest advice on brushing, diet and habits', 'A clear plan and cost before any treatment'],
            'faqs' => [
                ['q' => 'How often should I have a check-up?', 'a' => 'Most people benefit from a check-up and clean every six months. We will suggest a schedule that suits your mouth.'],
                ['q' => 'Does scaling damage my teeth?', 'a' => 'No. Scaling removes plaque and tartar and does not harm the enamel. Mild sensitivity afterwards is common and temporary.'],
            ],
        ],
        [
            'title' => 'Root canal treatment', 'category' => 'Restorative', 'icon' => 'bi-heart-pulse', 'tag' => 'Pain relief',
            'text' => 'Save a painful tooth instead of losing it, with careful anaesthesia and modern instruments.',
            'body' => "When the nerve inside a tooth is infected or damaged, a root canal removes the infection, cleans and seals the inside of the tooth, and saves it from extraction.\n\nWith modern anaesthesia and instruments it is usually no more uncomfortable than having a filling. Most root-treated teeth are then protected with a crown.",
            'benefits' => ['Relieves the toothache', 'Saves your natural tooth', 'Stops infection spreading', 'Comfortable, with local anaesthesia'],
            'faqs' => [
                ['q' => 'Is a root canal painful?', 'a' => 'The tooth is numbed first, so you should feel pressure but not pain. Some soreness for a few days afterwards is normal and settles with simple medicines.'],
                ['q' => 'Will I need a crown afterwards?', 'a' => 'Often yes, because a root-treated tooth can be more brittle. We will tell you if yours needs one.'],
            ],
        ],
        [
            'title' => 'Dental implants', 'category' => 'Restorative', 'icon' => 'bi-shield-plus', 'tag' => 'Instalments available',
            'text' => 'A fixed, natural-looking replacement for missing teeth, planned and explained step by step.',
            'body' => "An implant is a small titanium post placed in the jawbone to hold a replacement tooth. It looks and feels like a natural tooth and does not rely on the teeth beside it.\n\nWe assess your bone and gums with an examination and X-rays, explain the options and the cost, and plan each step with you.",
            'benefits' => ['A fixed, natural-looking replacement', 'Protects the neighbouring teeth', 'Helps keep the jawbone healthy', 'Can replace one tooth or several'],
            'faqs' => [
                ['q' => 'Am I suitable for an implant?', 'a' => 'Most adults with healthy gums and enough bone are. We check with an examination and X-rays first.'],
                ['q' => 'How long does it take?', 'a' => 'Often a few months from placement to the final tooth, because the implant needs time to fuse with the bone. We will give you a timeline.'],
            ],
        ],
        [
            'title' => 'Braces & clear aligners', 'category' => 'Orthodontics', 'icon' => 'bi-emoji-smile', 'tag' => 'Instalments available',
            'text' => 'Straighter teeth with metal, ceramic or clear aligners, chosen to suit your age, budget and lifestyle.',
            'body' => "Straight teeth are easier to clean and bite comfortably, and many people simply like how they look. We offer metal and ceramic braces and clear aligners, and will recommend what suits your teeth, age, lifestyle and budget.\n\nThe cost can be spread into monthly instalments.",
            'benefits' => ['Straighter teeth and a better bite', 'A choice of braces or discreet clear aligners', 'Suitable for teenagers and adults', 'Instalment plans available'],
            'faqs' => [
                ['q' => 'How long does treatment take?', 'a' => 'From several months to a couple of years, depending on how much movement is needed. We will estimate after examining you.'],
                ['q' => 'Will I need a retainer afterwards?', 'a' => 'Yes. Retainers keep your teeth in their new position.'],
            ],
        ],
        [
            'title' => 'Whitening & smile design', 'category' => 'Cosmetic', 'icon' => 'bi-stars', 'tag' => 'Cosmetic',
            'text' => 'Brighter, more even teeth with whitening, bonding and zirconia smile designing.',
            'body' => "Over the years teeth pick up stains from tea, coffee, tobacco, chipping, or misalignment. At Harya Multi-speciality Dental Clinic, our smile makeover procedures—including full Smile Designing with high-strength Zirconia Crowns, porcelain veneers, and professional laser whitening—restore both dazzling aesthetics and natural chewing function.\n\nEvery smile design is custom planned by our specialists to match your facial symmetry and natural tooth shade.",
            'benefits' => ['Smile Designing with aesthetic Zirconia crowns', 'Professional whitening and stain removal', 'Natural-looking bonding and veneers', 'Custom planned by Dr. Surya & Dr. Harini'],
            'faqs' => [
                ['q' => 'What is smile designing with zirconia crowns?', 'a' => 'It is a personalized cosmetic restoration that replaces worn, chipped or stained teeth with durable, tooth-colored zirconia crowns to give you a radiant, symmetrical smile.'],
                ['q' => 'Will whitening make my teeth sensitive?', 'a' => 'Some people notice temporary sensitivity. We protect your gums with barriers and use gentle clinical products so you stay comfortable.'],
            ],
        ],
        [
            'title' => 'Kids dentistry', 'category' => 'Kids', 'icon' => 'bi-balloon-heart', 'tag' => 'For children',
            'text' => 'Gentle, patient care for children: prevention, fluoride, and a first visit that is not scary.',
            'body' => "Healthy baby teeth set the foundation for a lifetime of healthy teeth. We take time to make a child's first visits relaxed, explain things simply, and focus on prevention: cleaning, fluoride, sealants and advice for parents.",
            'benefits' => ['A gentle, patient approach', 'Prevention: fluoride and sealants', 'Advice on brushing, diet and habits such as thumb-sucking', 'Early checks for crowding'],
            'faqs' => [
                ['q' => 'When should my child first see a dentist?', 'a' => 'Ideally when the first teeth appear, or by their first birthday.'],
                ['q' => 'Are baby teeth worth treating?', 'a' => 'Yes. They hold space for the adult teeth, and decay in them can cause pain and infection.'],
            ],
        ],
    ],

    // Other treatments: shown as chips and offered in the enquiry form.
    'more_treatments' => ['Wisdom tooth removal', 'Crowns & bridges', 'Dentures', 'Gum care', 'Emergency toothache care'],

    // Reasons to choose the clinic. Edit to match what is true for you.
    'why' => [
        ['icon' => 'bi-chat-heart', 'title' => 'Explained before we start', 'text' => 'We tell you what is wrong, the options and the cost before any treatment begins.'],
        ['icon' => 'bi-droplet-half', 'title' => 'Careful sterilisation', 'text' => 'Instruments are sterilised and kept sealed, then opened in front of you.'],
        ['icon' => 'bi-credit-card-2-front', 'title' => 'Instalments for bigger work', 'text' => 'Braces, aligners and implants can be split into monthly payments.'],
        ['icon' => 'bi-heart-pulse', 'title' => 'Urgent pain, same day', 'text' => 'Call us for a toothache, a broken tooth or bleeding gums and we will fit you in.'],
    ],

    'steps' => [
        ['title' => 'Tell us what you need', 'text' => 'Send an enquiry online, or call or WhatsApp us. We ring you back to find a time that suits you.'],
        ['title' => 'Examination and a clear plan', 'text' => 'The dentist examines you, takes any X-rays needed, and explains the options and the cost.'],
        ['title' => 'Comfortable treatment', 'text' => 'Treatment is done gently, with aftercare advice and a reminder for your next visit.'],
    ],

    'faqs' => [
        ['q' => 'Will treatment hurt?', 'a' => 'We use local anaesthesia and modern instruments to keep treatment comfortable. Tell us if you are anxious and we will go at your pace.'],
        ['q' => 'Can I pay for braces or implants in instalments?', 'a' => 'Yes. We can split the cost of braces, clear aligners and implants into monthly instalments. Ask at the desk for a plan that suits you.'],
        ['q' => 'What should I bring on my first visit?', 'a' => 'Just yourself. If you have old dental X-rays, prescriptions or a list of medicines you take, bring them. Please tell us about any allergies.'],
        ['q' => 'What if I have a sudden toothache?', 'a' => 'Call or WhatsApp the nearest branch. We keep time for urgent pain, broken teeth and bleeding gums.'],
        ['q' => 'Do I need an appointment?', 'a' => 'An appointment avoids waiting, so we recommend one. Send an enquiry here or call us and we will find a time.'],
    ],
];
