<?php

// Dental: starting configuration and public-website wording. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'General Dentistry',
      'description' => 'Check-ups, cleaning and fillings',
    ),
    1 => 
    array (
      'name' => 'Endodontics',
      'description' => 'Root canal treatment',
    ),
    2 => 
    array (
      'name' => 'Orthodontics',
      'description' => 'Braces and aligners',
    ),
    3 => 
    array (
      'name' => 'Oral Surgery',
      'description' => 'Extractions and implants',
    ),
    4 => 
    array (
      'name' => 'Paediatric Dentistry',
      'description' => 'Dental care for children',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Dental consultation',
      'category' => 'consultation',
      'fee' => 300,
    ),
    1 => 
    array (
      'name' => 'Scaling and polishing',
      'category' => 'procedure',
      'fee' => 1200,
    ),
    2 => 
    array (
      'name' => 'Tooth filling',
      'category' => 'procedure',
      'fee' => 1000,
    ),
    3 => 
    array (
      'name' => 'Root canal treatment',
      'category' => 'procedure',
      'fee' => 5000,
    ),
    4 => 
    array (
      'name' => 'Tooth extraction',
      'category' => 'procedure',
      'fee' => 800,
    ),
    5 => 
    array (
      'name' => 'Dental crown',
      'category' => 'procedure',
      'fee' => 6000,
    ),
    6 => 
    array (
      'name' => 'Dental implant',
      'category' => 'procedure',
      'fee' => 30000,
    ),
    7 => 
    array (
      'name' => 'Teeth whitening',
      'category' => 'procedure',
      'fee' => 6000,
    ),
    8 => 
    array (
      'name' => 'Dental X-ray (IOPA)',
      'category' => 'lab',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Restorative materials',
    1 => 'Endodontic supplies',
    2 => 'Anaesthetics',
    3 => 'Disposables and PPE',
    4 => 'Impression and lab materials',
    5 => 'Orthodontic supplies',
  ),
  'expense_categories' => 
  array (
    0 => 'Dental lab charges',
    1 => 'Biomedical waste disposal',
  ),
  'website' => 
  array (
    'schema_type' => 'Dentist',
    'terms' => 
    array (
      'clinic' => 'dental clinic',
      'care' => 'dental care',
      'practitioner' => 'dentist',
      'practitioners' => 'dentists',
      'examine' => 'your teeth and gums',
      'body' => 'your teeth',
      'badge' => 'Dental care for the whole family',
      'blog' => 'Dental health',
      'blog_topics' => 'toothache, braces, implants and keeping your family\'s teeth healthy',
      'visit_note' => 'Bring any previous dental X-rays or treatment records.',
      'urgent_title' => 'Toothache or emergency?',
      'urgent_text' => 'Please call us instead for the quickest help.',
      'urgent_strip' => 'Call us for a toothache or broken tooth',
      'message_hint' => 'e.g. pain in the upper right tooth, sensitivity to cold…',
      'whatsapp_hello' => 'Hello, I would like to book a dental appointment.',
      'results_title' => 'Smile transformations',
      'cta_lead' => 'Your best smile starts with',
      'cta_title' => 'one visit.',
      'pay_title' => 'EMI for bigger treatments',
      'pay_text' => 'Braces, aligners and implants in monthly payments',
      'cost_lead' => 'The cost depends on your teeth and the plan your dentist recommends.',
      'about_title' => 'Dentistry that starts with',
      'about_word' => 'listening',
      'tech_note' => 'Technology supports your dentist\'s judgement; it does not guarantee a result.',
      'seo_noun' => 'Dental Clinic',
      'resources_first' => 'Your dentist will listen to your concern, examine your teeth and gums, and may recommend an X-ray. They will explain what they find, the options and the cost before any treatment begins.',
      'resources_bring' => 'Bring any previous dental X-rays or treatment records.',
      'resources_extra' => 'Brush your teeth before you come.',
      'resources_after' => 'Your dentist will explain aftercare for your treatment. If you have severe pain, swelling or bleeding that does not stop, please call the clinic straight away.',
      'article_note' => 'This article is written for general patient education. It is not a substitute for an in-person examination, radiographic assessment, or clinical diagnosis. If you are experiencing pain, sensitivity, or dental trauma, please',
      'article_cta' => 'with our dental specialists.',
      'article_pill' => 'Dental Health',
      'article_ask' => 'Have questions about your teeth or gums?',
      'article_ask_text' => 'Schedule a comprehensive check-up and we will take the time to answer them.',
      'location_services' => 'General dentistry, root canals, implants, braces and more. Book online.',
    ),
    'tagline' => 'Healthy teeth. A smile you’ll love to share.',
    'intro' => 'Gentle, honest dental care for the whole family: from check-ups and root canals to implants, braces and smile makeovers.',
    'about' => 'We believe good dentistry starts with listening. We take the time to understand what is bothering you, explain what we find in plain language, and agree a plan and a cost with you before we begin.

From a routine check-up to a full smile makeover, our aim is simple: treatment that is comfortable, clearly explained and built to last.',
    'treatments' => 
    array (
      0 => 
      array (
        'title' => 'Check-ups & cleaning',
        'category' => 'General',
        'icon' => 'bi-search-heart',
        'tag' => 'Start here',
        'text' => 'A thorough examination, scaling and polishing, and honest advice on what your teeth actually need.',
        'body' => 'A regular check-up is the simplest way to keep your teeth for life. We examine your teeth, gums and bite, take X-rays only when they are needed, and clean away the plaque and tartar that brushing cannot reach.

You leave knowing exactly where you stand, what (if anything) needs treatment, and what it will cost.',
        'benefits' => 
        array (
          0 => 'Problems found early, when they are small and simpler to treat',
          1 => 'Professional scaling and polishing',
          2 => 'Honest advice on brushing, diet and habits',
          3 => 'A clear plan and cost before any treatment',
        ),
        'faqs' => 
        array (
          0 => 
          array (
            'q' => 'How often should I have a check-up?',
            'a' => 'Most people benefit from a check-up and clean every six months. We will suggest a schedule that suits your mouth.',
          ),
          1 => 
          array (
            'q' => 'Does scaling damage my teeth?',
            'a' => 'No. Scaling removes plaque and tartar and does not harm the enamel. Mild sensitivity afterwards is common and temporary.',
          ),
        ),
      ),
      1 => 
      array (
        'title' => 'Root canal treatment',
        'category' => 'Restorative',
        'icon' => 'bi-heart-pulse',
        'tag' => 'Pain relief',
        'text' => 'Save a painful tooth instead of losing it, with careful anaesthesia and modern instruments.',
        'body' => 'When the nerve inside a tooth is infected or damaged, a root canal removes the infection, cleans and seals the inside of the tooth, and saves it from extraction.

With modern anaesthesia and instruments it is usually no more uncomfortable than having a filling. Most root-treated teeth are then protected with a crown.',
        'benefits' => 
        array (
          0 => 'Relieves the toothache',
          1 => 'Saves your natural tooth',
          2 => 'Stops infection spreading',
          3 => 'Comfortable, with local anaesthesia',
        ),
        'faqs' => 
        array (
          0 => 
          array (
            'q' => 'Is a root canal painful?',
            'a' => 'The tooth is numbed first, so you should feel pressure but not pain. Some soreness for a few days afterwards is normal and settles with simple medicines.',
          ),
          1 => 
          array (
            'q' => 'Will I need a crown afterwards?',
            'a' => 'Often yes, because a root-treated tooth can be more brittle. We will tell you if yours needs one.',
          ),
        ),
      ),
      2 => 
      array (
        'title' => 'Dental implants',
        'category' => 'Restorative',
        'icon' => 'bi-shield-plus',
        'tag' => 'Instalments available',
        'text' => 'A fixed, natural-looking replacement for missing teeth, planned and explained step by step.',
        'body' => 'An implant is a small titanium post placed in the jawbone to hold a replacement tooth. It looks and feels like a natural tooth and does not rely on the teeth beside it.

We assess your bone and gums with an examination and X-rays, explain the options and the cost, and plan each step with you.',
        'benefits' => 
        array (
          0 => 'A fixed, natural-looking replacement',
          1 => 'Protects the neighbouring teeth',
          2 => 'Helps keep the jawbone healthy',
          3 => 'Can replace one tooth or several',
        ),
        'faqs' => 
        array (
          0 => 
          array (
            'q' => 'Am I suitable for an implant?',
            'a' => 'Most adults with healthy gums and enough bone are. We check with an examination and X-rays first.',
          ),
          1 => 
          array (
            'q' => 'How long does it take?',
            'a' => 'Often a few months from placement to the final tooth, because the implant needs time to fuse with the bone. We will give you a timeline.',
          ),
        ),
      ),
      3 => 
      array (
        'title' => 'Braces & clear aligners',
        'category' => 'Orthodontics',
        'icon' => 'bi-emoji-smile',
        'tag' => 'Instalments available',
        'text' => 'Straighter teeth with metal, ceramic or clear aligners, chosen to suit your age, budget and lifestyle.',
        'body' => 'Straight teeth are easier to clean and bite comfortably, and many people simply like how they look. We offer metal and ceramic braces and clear aligners, and will recommend what suits your teeth, age, lifestyle and budget.

The cost can be spread into monthly instalments.',
        'benefits' => 
        array (
          0 => 'Straighter teeth and a better bite',
          1 => 'A choice of braces or discreet clear aligners',
          2 => 'Suitable for teenagers and adults',
          3 => 'Instalment plans available',
        ),
        'faqs' => 
        array (
          0 => 
          array (
            'q' => 'How long does treatment take?',
            'a' => 'From several months to a couple of years, depending on how much movement is needed. We will estimate after examining you.',
          ),
          1 => 
          array (
            'q' => 'Will I need a retainer afterwards?',
            'a' => 'Yes. Retainers keep your teeth in their new position.',
          ),
        ),
      ),
      4 => 
      array (
        'title' => 'Whitening & smile design',
        'category' => 'Cosmetic',
        'icon' => 'bi-stars',
        'tag' => 'Cosmetic',
        'text' => 'Brighter, more even teeth with whitening, bonding and zirconia smile designing.',
        'body' => 'Over the years teeth pick up stains from tea, coffee and tobacco, and can become chipped or misaligned. Our smile makeover options include whitening, bonding, veneers and full smile designing with high-strength zirconia crowns.

We plan the result with you, show you the options, and explain the cost and the number of visits before anything begins.',
        'benefits' => 
        array (
          0 => 'Smile designing with aesthetic zirconia crowns',
          1 => 'Professional whitening and stain removal',
          2 => 'Natural-looking bonding and veneers',
          3 => 'A plan made with you before we start',
        ),
        'faqs' => 
        array (
          0 => 
          array (
            'q' => 'What is smile designing with zirconia crowns?',
            'a' => 'It is a personalized cosmetic restoration that replaces worn, chipped or stained teeth with durable, tooth-colored zirconia crowns to give you a radiant, symmetrical smile.',
          ),
          1 => 
          array (
            'q' => 'Will whitening make my teeth sensitive?',
            'a' => 'Some people notice temporary sensitivity. We protect your gums with barriers and use gentle clinical products so you stay comfortable.',
          ),
        ),
      ),
      5 => 
      array (
        'title' => 'Kids dentistry',
        'category' => 'Kids',
        'icon' => 'bi-balloon-heart',
        'tag' => 'For children',
        'text' => 'Gentle, patient care for children: prevention, fluoride, and a first visit that is not scary.',
        'body' => 'Healthy baby teeth set the foundation for a lifetime of healthy teeth. We take time to make a child\'s first visits relaxed, explain things simply, and focus on prevention: cleaning, fluoride, sealants and advice for parents.',
        'benefits' => 
        array (
          0 => 'A gentle, patient approach',
          1 => 'Prevention: fluoride and sealants',
          2 => 'Advice on brushing, diet and habits such as thumb-sucking',
          3 => 'Early checks for crowding',
        ),
        'faqs' => 
        array (
          0 => 
          array (
            'q' => 'When should my child first see a dentist?',
            'a' => 'Ideally when the first teeth appear, or by their first birthday.',
          ),
          1 => 
          array (
            'q' => 'Are baby teeth worth treating?',
            'a' => 'Yes. They hold space for the adult teeth, and decay in them can cause pain and infection.',
          ),
        ),
      ),
    ),
    'more_treatments' => 
    array (
      0 => 'Wisdom tooth removal',
      1 => 'Crowns & bridges',
      2 => 'Dentures',
      3 => 'Gum care',
      4 => 'Emergency toothache care',
    ),
    'why' => 
    array (
      0 => 
      array (
        'icon' => 'bi-chat-heart',
        'title' => 'Explained before we start',
        'text' => 'We tell you what is wrong, the options and the cost before any treatment begins.',
      ),
      1 => 
      array (
        'icon' => 'bi-droplet-half',
        'title' => 'Careful sterilisation',
        'text' => 'Instruments are sterilised and kept sealed, then opened in front of you.',
      ),
      2 => 
      array (
        'icon' => 'bi-credit-card-2-front',
        'title' => 'Instalments for bigger work',
        'text' => 'Braces, aligners and implants can be split into monthly payments.',
      ),
      3 => 
      array (
        'icon' => 'bi-heart-pulse',
        'title' => 'Urgent pain, same day',
        'text' => 'Call us for a toothache, a broken tooth or bleeding gums and we will fit you in.',
      ),
    ),
    'steps' => 
    array (
      0 => 
      array (
        'title' => 'Tell us what you need',
        'text' => 'Send an enquiry online, or call or WhatsApp us. We ring you back to find a time that suits you.',
      ),
      1 => 
      array (
        'title' => 'Examination and a clear plan',
        'text' => 'The dentist examines you, takes any X-rays needed, and explains the options and the cost.',
      ),
      2 => 
      array (
        'title' => 'Comfortable treatment',
        'text' => 'Treatment is done gently, with aftercare advice and a reminder for your next visit.',
      ),
    ),
    'faqs' => 
    array (
      0 => 
      array (
        'q' => 'Will treatment hurt?',
        'a' => 'We use local anaesthesia and modern instruments to keep treatment comfortable. Tell us if you are anxious and we will go at your pace.',
      ),
      1 => 
      array (
        'q' => 'Can I pay for braces or implants in instalments?',
        'a' => 'Yes. We can split the cost of braces, clear aligners and implants into monthly instalments. Ask at the desk for a plan that suits you.',
      ),
      2 => 
      array (
        'q' => 'What should I bring on my first visit?',
        'a' => 'Just yourself. If you have old dental X-rays, prescriptions or a list of medicines you take, bring them. Please tell us about any allergies.',
      ),
      3 => 
      array (
        'q' => 'What if I have a sudden toothache?',
        'a' => 'Call or WhatsApp the nearest branch. We keep time for urgent pain, broken teeth and bleeding gums.',
      ),
      4 => 
      array (
        'q' => 'Do I need an appointment?',
        'a' => 'An appointment avoids waiting, so we recommend one. Send an enquiry here or call us and we will find a time.',
      ),
    ),
  ),
);
