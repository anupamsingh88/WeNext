<?php
/**
 * Central editable site configuration (single source of truth).
 * Used by index.php and enroll.php.
 */
/*
$academyLogoPath = 'assets/image/wenext-tech-academy-blue.png';
*/
/*
$academyLogoPath = 'assets/image/wenext-tech-academy-transparent.png';
*/
/*
$academyLogoPath = 'assets/image/wenext-tech-academy.svg';
*/
$academyLogoPath = 'assets/image/logo.svg';

return [
    /*
    'logo'        => 'assets/image/wenextlogo.png',
    'logo_width'  => 2172,
    'logo_height' => 724,
    */
    /*
    'home_wordmark' => 'assets/image/wenext-academy-wordmark.png',
    */
    'logo' => $academyLogoPath,
    'logo_src' => $academyLogoPath . '?v=' . (@filemtime(__DIR__ . '/' . $academyLogoPath) ?: 1),
    /*
    'logo_width'  => 2162,
    'logo_height' => 727,
    */
    'logo_width' => 1516,
    'logo_height' => 425,
    'logo_alt' => 'WeNext Tech Academy',

    'hero_heading' => 'Empowering Talent. Building Careers.',
    'hero_flip' => ['Shaping Futures.', 'Building Real Projects.', 'Launching Careers.'],
    'hero_sub' => 'Your next step towards a successful career begins here. Practical, mentor-led training designed to turn learners into industry-ready professionals.',
    'hero_image' => 'assets/image/hero-students.jpg',
    'studio_media' => [
        ['label' => 'Students', 'src' => 'assets/image/hero-students.jpg', 'alt' => 'Students collaborating together on a laptop project'],
        ['label' => 'Code Lab', 'src' => 'assets/image/track-code.jpg', 'alt' => 'Modern software development workspace with laptop code editor'],
        ['label' => 'Design Studio', 'src' => 'assets/image/track-design.jpg', 'alt' => 'Graphic design studio desk with geometric brand grid and stylus tablet'],
    ],

    'contact' => [
        'email' => 'training@weknowtech.in',
        'phones' => [
            ['tel' => '+919554969622', 'label' => '+91 95549 69622'],
            ['tel' => '+919554969780', 'label' => '+91 95549 69780'],
        ],
        'address' => ['Vidhan Sabha Marg, Hazratganj', 'Lucknow, Uttar Pradesh 226001'],
    ],

    'smtp' => [
        'host' => 'weknowtech.in',
        'port' => 465,
        'secure' => 'ssl',
        'username' => 'ritesh@weknowtech.in',
    ],

    // [name, initials, type, logoPath, optional website URL]
    'partners' => [
        ['WeKnow Technologies', 'WK', 'Technology partner', 'assets/image/weknow-technologies-logo.png', 'https://www.weknowtech.in/'],
        ['WebPro Technologies', 'WP', 'Technology partner', 'assets/image/webpro-technologies-logo.png', 'http://webprotechnologies.com/'],
    ],

    'benefits' => [
        'Real client projects',
        'Mentor sessions',
        'Industry tools and workflows',
        'Portfolio reviews',
        'Career guidance',
        'Hands-on workshops',
    ],

    // Shared validation lists used by both index.php and enroll.php
    'qualifications' => ['BBA', 'BA', 'BCA', 'MCA', 'B.TECH', 'M.TECH', 'B.COM', 'M.COM', 'B.SC', 'M.SC', 'Other'],
    'statuses' => ['Student', 'Graduate', 'Working professional', 'Career switcher', 'Other'],

    'categories' => [
        'technical' => [
            'label' => 'Technical',
            'heading' => 'Development',
            'description' => 'Build real-world applications and technical skills with popular programming languages.',
        ],
        'non-technical' => [
            'label' => 'Non-technical',
            'heading' => 'Computer Operator',
            'description' => 'Build essential computer, office and productivity skills.',
        ],
        'graphics' => [
            'label' => 'Graphics',
            'heading' => 'Graphic Designing',
            'description' => 'Learn design tools, branding and creative communication through practical projects.',
        ],
    ],
];
