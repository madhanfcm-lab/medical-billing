<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\WebsitePhoto;
use App\Models\WebsiteTreatment;
use Illuminate\Database\Seeder;

/**
 * Harya Dental Care's authentic details, doctors, real clinic photography, branches,
 * operatory facilities, smile designing case studies, and visiting details.
 *
 * php artisan db:seed --class=HaryaTeamSeeder
 */
class HaryaTeamSeeder extends Seeder
{
    public function run(): void
    {
        $orgId = (int) Organization::query()->orderBy('id')->value('id');

        $department = Department::query()->withoutGlobalScope('organization')->where('organization_id', $orgId)->orderBy('id')->first()
            ?? Department::create(['name' => 'Dental', 'is_active' => true, 'organization_id' => $orgId]);

        // 1. Specialised Doctors: Dr. Surya and Dr. Harini
        $doctors = [
            [
                'name' => 'Dr. Surya',
                'specialization' => 'Oral & Maxillofacial Surgeon',
                'qualifications' => 'MDS, FAM, MCHT', 'languages' => 'Tamil, English',
                'photo_path' => 'images/haryadental/dr-surya.jpg',
                'phone' => '7708234312',
                'experience_years' => 8,
                'website_order' => 1,
                'bio' => "Dr. Surya is the Oral & Maxillofacial Surgeon and Implantologist at Harya Dental Care. Holding advanced postgraduate credentials and specialized surgical fellowships (MDS, FAM, MCHT), he specializes in painless surgical tooth extractions, wisdom tooth surgery, dental implants, facial trauma, and full mouth rehabilitation.\n\nHe is dedicated to delivering gentle, precise surgical care utilizing high-tech operatory equipment and state-of-the-art sterilization.",
            ],
            [
                'name' => 'Dr. Harini',
                'specialization' => 'Orthodontist & Invisalign Provider',
                'qualifications' => 'MDS', 'languages' => 'Tamil, English',
                'photo_path' => 'images/haryadental/dr-harini.jpg',
                'phone' => '7010544791',
                'experience_years' => 7,
                'website_order' => 2,
                'bio' => "Dr. Harini is the Orthodontist at Harya Dental Care and a certified Invisalign provider (MDS). She specializes in metal and ceramic braces, invisible clear aligners, adolescent and adult bite correction, and aesthetic smile designing.\n\nDr. Harini is passionate about crafting healthy, confident smiles with individualized alignment plans tailored to each patient's lifestyle and comfort.",
            ],
        ];

        foreach ($doctors as $d) {
            Doctor::query()->withoutGlobalScope('organization')->updateOrCreate(
                ['name' => $d['name'], 'organization_id' => $orgId],
                $d + [
                    'organization_id' => $orgId,
                    'department_id' => $department->id,
                    'consultation_fee' => 0,
                    'is_active' => true,
                    'show_on_website' => true,
                ]
            );
        }

        // 2. Authentic Branches in Kundrathur
        $branches = [
            [
                'code' => 'MAN',
                'name' => 'Kundrathur Main Branch (Manancherry)',
                'address' => 'No. 51A, Pallavaram - Kundrathur Main Road, Guruvayurappan Nagar, Manancherry, Kundrathur, Chennai - 600069',
                'landmark' => 'Near Church & Metroplus',
                'phone' => '+91 77082 34312',
                'email' => 'kundrathur@haryadental.com',
                'photo_path' => 'images/haryadental/operatory-dr-surya-procedure.webp',
                'about' => 'Harya Dental Care flagship dental centre in Manancherry, Kundrathur.',
                'areas' => 'Kundrathur, Pallavaram, Manancherry',
                'hours' => [
                    ['days' => 'Monday – Saturday', 'time' => '10:00 AM – 9:00 PM'],
                    ['days' => 'Sunday', 'time' => '10:00 AM – 1:00 PM'],
                ],
                'facilities' => [
                    'Digital X-Ray (RVG)',
                    'Air-Conditioned Surgical Operatory',
                    'Autoclave Sterilization Hub',
                    'Emergency Dental Care',
                ],
            ],
            [
                'code' => 'SIK',
                'name' => 'Sikkarayapuram Branch',
                'address' => 'No. 310/8, Opposite Bharat Petroleum, Sivanthangal, Sikkarayapuram, Kundrathur Road, Chennai - 600069',
                'landmark' => 'Opposite Bharat Petroleum',
                'phone' => '+91 77082 38517',
                'email' => 'sikkarayapuram@haryadental.com',
                'photo_path' => 'images/haryadental/operatory-dr-harini-xray.jpg',
                'about' => 'Harya Dental Hospital, Sikkarayapuram, Kundrathur Road.',
                'areas' => 'Kundrathur, Sikkarayapuram, Sivanthangal',
                'hours' => [
                    ['days' => 'Monday – Saturday', 'time' => '10:00 AM – 9:00 PM'],
                    ['days' => 'Sunday', 'time' => '10:00 AM – 1:00 PM'],
                ],
                'facilities' => [
                    'Modern Dental Chair Unit',
                    'Ultrasonic Scaling & Polishing',
                    'Orthodontic Consultation',
                    'Digital Dental Imaging',
                ],
            ],
            [
                'code' => 'MEH',
                'name' => 'Harshu Multi-speciality Dental (Mehta Nagar)',
                'address' => 'Mehta Nagar, Kundrathur, Chennai - 600069',
                'landmark' => 'Mehta Nagar Main Junction',
                'phone' => '+91 70105 44791',
                'email' => 'mehtanagar@haryadental.com',
                'photo_path' => 'images/haryadental/harya-lounge-panorama.png',
                'about' => 'Harshu Multi-speciality Dental and Cosmetic Clinic, Mehta Nagar, Kundrathur.',
                'areas' => 'Kundrathur, Mehta Nagar, Anakaputhur',
                'hours' => [
                    ['days' => 'Monday – Saturday', 'time' => '10:00 AM – 9:00 PM'],
                    ['days' => 'Sunday', 'time' => '10:00 AM – 1:00 PM'],
                ],
                'facilities' => [
                    'Smile Designing Suite',
                    'Pediatric Dental Lounge',
                    'Cosmetic Dentistry',
                    'Implant & Surgery Consultation',
                ],
            ],
        ];

        foreach ($branches as $b) {
            Branch::query()->withoutGlobalScope('organization')->updateOrCreate(
                ['code' => $b['code'], 'organization_id' => $orgId],
                $b + [
                    'organization_id' => $orgId,
                    'is_active' => true,
                    'show_on_website' => true,
                ]
            );
        }

        // 3. Gallery with Real Clinic Photography
        $photos = [
            ['path' => 'images/haryadental/harya-clinic-sign-doctors.webp', 'caption' => 'Harya Dental Clinics - Founded by Dr. Surya, MDS & Dr. Harini, MDS', 'category' => 'clinic', 'sort_order' => 1],
            ['path' => 'images/haryadental/harya-reception-gold.jpg', 'caption' => 'Harya Dental Hospital - Luxury Reception and Illuminated Emblem Wall', 'category' => 'clinic', 'sort_order' => 2],
            ['path' => 'images/haryadental/harya-lounge-panorama.png', 'caption' => 'Air-conditioned patient waiting lounge with aquarium and reception desk', 'category' => 'clinic', 'sort_order' => 3],
            ['path' => 'images/haryadental/dr-surya-harini-pair.webp', 'caption' => 'Dr. Surya, MDS (Oral Surgeon) & Dr. Harini, MDS (Orthodontist)', 'category' => 'team', 'sort_order' => 4],
            ['path' => 'images/haryadental/operatory-dr-surya-procedure.webp', 'caption' => 'Modern operatory chair and surgical procedure by Dr. Surya', 'category' => 'clinic', 'sort_order' => 5],
            ['path' => 'images/haryadental/operatory-dr-harini-xray.jpg', 'caption' => 'Digital operatory suite with in-clinic digital X-ray imaging', 'category' => 'clinic', 'sort_order' => 6],
            ['path' => 'images/haryadental/smile-design-zirconia-crowns.webp', 'caption' => 'Smile Designing with Zirconia Crowns - Clinical case before & after transformation', 'category' => 'treatment', 'sort_order' => 7],
            ['path' => 'images/haryadental/dr-harini-patient-orthodontics.jpg', 'caption' => 'Orthodontic smile consultation with Dr. Harini', 'category' => 'team', 'sort_order' => 8],
            ['path' => 'images/haryadental/happy-client-happy-doctor.jpg', 'caption' => 'Happy Client, Happy Doctor - Caring for radiant smiles at Harya Dental Care', 'category' => 'smile', 'sort_order' => 9],
            ['path' => 'images/haryadental/clinic-inauguration-first-patient.jpg', 'caption' => 'Inauguration day - our first consultation and dental check-up', 'category' => 'clinic', 'sort_order' => 10],
            ['path' => 'images/haryadental/clinic-inauguration-celebration.jpg', 'caption' => 'Clinic opening ceremony with our founding dental team and family', 'category' => 'team', 'sort_order' => 11],
            ['path' => 'images/haryadental/clinic-inauguration-setup.jpg', 'caption' => 'Clinic blessing and modern dental operatory setup in Kundrathur', 'category' => 'clinic', 'sort_order' => 12],
        ];

        foreach ($photos as $p) {
            WebsitePhoto::query()->withoutGlobalScope('organization')->updateOrCreate(
                ['path' => $p['path'], 'organization_id' => $orgId],
                $p + ['organization_id' => $orgId, 'is_active' => true]
            );
        }

        // 4. Website Treatments with Real Clinic Assets
        $treatments = [
            [
                'slug' => 'whitening-smile-design',
                'title' => 'Whitening & smile design',
                'icon' => 'bi-stars',
                'tag' => 'Cosmetic',
                'image_path' => 'images/haryadental/smile-design-zirconia-crowns.webp',
                'summary' => 'Smile Designing with Zirconia Crowns, veneers, and aesthetic whitening for a natural, dazzling smile.',
                'body' => "Over the years teeth can develop deep stains, chips, gaps, or uneven alignment. At Harya Multi-speciality Dental Clinic, our smile makeover procedures—including full Smile Designing with high-strength Zirconia Crowns, porcelain veneers, and professional laser whitening—restore both flawless aesthetics and robust chewing function.\n\nEvery smile design is custom planned by our specialists to match your facial symmetry and natural tooth shade.",
                'benefits' => [
                    'Smile designing with high-strength aesthetic Zirconia crowns',
                    'Professional teeth whitening and stain removal',
                    'Natural-looking porcelain veneers and cosmetic bonding',
                    'Custom planned by Dr. Surya & Dr. Harini for facial harmony',
                ],
                'sort_order' => 1,
            ],
            [
                'slug' => 'braces-clear-aligners',
                'title' => 'Braces & clear aligners',
                'icon' => 'bi-emoji-smile',
                'tag' => 'Invisalign & Braces',
                'image_path' => 'images/haryadental/dr-harini-patient-orthodontics.jpg',
                'summary' => 'Expert orthodontic care with metal, ceramic braces, and certified Invisalign clear aligners by Dr. Harini, MDS.',
                'body' => "Straight teeth are easier to clean and bite comfortably, and many people simply like how they look. Led by Dr. Harini, MDS (Orthodontist & certified Invisalign provider), we offer metal braces, ceramic braces, and invisible clear aligners tailored to your age, lifestyle and budget.\n\nThe cost can be spread into flexible monthly instalments.",
                'benefits' => [
                    'Certified Invisalign provider and discreet clear aligners',
                    'Aesthetic ceramic and traditional metal braces',
                    'Specialist bite correction for teenagers and adults',
                    'Comfortable appointments and flexible instalment plans',
                ],
                'sort_order' => 2,
            ],
            [
                'slug' => 'dental-implants',
                'title' => 'Dental implants',
                'icon' => 'bi-shield-plus',
                'tag' => 'Permanent teeth',
                'image_path' => 'images/haryadental/operatory-dr-surya-procedure.webp',
                'summary' => 'Fixed, permanent tooth replacement and oral surgical procedures by Oral & Maxillofacial Surgeon Dr. Surya, MDS.',
                'body' => "An implant is a small biocompatible titanium post placed in the jawbone to hold a replacement tooth. Performed by Oral & Maxillofacial Surgeon Dr. Surya, MDS in our sterile surgical operatory, implants look, feel and function just like natural teeth.\n\nWe assess your bone and gums with digital imaging, explain the options and cost, and plan every step comfortably with you.",
                'benefits' => [
                    'Permanent, fixed tooth replacement that looks completely natural',
                    'Preserves jawbone density and protects adjacent healthy teeth',
                    'Single tooth, multiple teeth, or full arch restoration',
                    'Painless procedure with local anaesthesia in a sterile surgical suite',
                ],
                'sort_order' => 3,
            ],
            [
                'slug' => 'check-ups-cleaning',
                'title' => 'Check-ups & cleaning',
                'icon' => 'bi-search-heart',
                'tag' => 'Preventive care',
                'image_path' => 'images/haryadental/happy-client-happy-doctor.jpg',
                'summary' => 'Thorough dental check-ups, ultrasonic scaling, polishing, and preventive care for healthy teeth and happy smiles.',
                'body' => "A regular check-up is the simplest way to keep your teeth for life. We examine your teeth, gums and bite, take digital X-rays only when needed, and clean away the plaque and tartar that regular brushing cannot reach.\n\nYou leave knowing exactly where you stand, what (if anything) needs treatment, and what it will cost.",
                'benefits' => [
                    'Problems found early, when they are small and simpler to treat',
                    'Professional ultrasonic scaling and gentle polishing',
                    'Honest advice on brushing, diet and habits',
                    'A clear plan and cost before any treatment',
                ],
                'sort_order' => 4,
            ],
        ];

        foreach ($treatments as $t) {
            WebsiteTreatment::query()->withoutGlobalScope('organization')->updateOrCreate(
                ['slug' => $t['slug'], 'organization_id' => $orgId],
                $t + ['organization_id' => $orgId, 'is_active' => true]
            );
        }

        // 5. Clinic Branding & Contact Settings
        Setting::setMany([
            'hospital_name' => 'Harya Dental Care',
            'site_name' => 'Harya Dental Care',
            'hospital_phone' => '+91 77082 34312',
            'site_phone' => '+91 77082 34312',
            'site_public_phone' => '+91 70105 44791',
            'hospital_email' => 'hello@haryadental.com',
            'site_email' => 'hello@haryadental.com',
            'hospital_address' => 'No. 51A, Pallavaram - Kundrathur Main Road, Guruvayurappan Nagar, Manancherry, Kundrathur, Chennai - 600069',
            'site_address' => 'No. 51A, Pallavaram - Kundrathur Main Road, Guruvayurappan Nagar, Manancherry, Kundrathur, Chennai - 600069',
            'site_location' => 'Kundrathur, Chennai',
            'site_tagline' => 'Healthy Smile, Happy Life',
            'site_hero_image' => 'images/haryadental/harya-reception-gold.jpg',
            'site_about_image' => 'images/haryadental/harya-clinic-sign-doctors.webp',
            'site_established' => '2023',
        ], $orgId);
    }
}
