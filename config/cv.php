<?php

return [
    // Sign out a person who does nothing for this long. 0 turns it off. "Keep me signed in" also skips it.
    'idle_minutes' => (int) env('IDLE_MINUTES', 30),

    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'binaries' => [
        'pdftotext' => env('PDFTOTEXT_PATH', 'pdftotext'),
        'pdftoppm' => env('PDFTOPPM_PATH', 'pdftoppm'),
        'tesseract' => env('TESSERACT_PATH', 'tesseract'),
        'tesseract_lang' => env('TESSERACT_LANG', 'eng'),
        'libreoffice' => env('LIBREOFFICE_PATH', 'soffice'),
    ],

    'ai' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model_extraction' => env('AI_MODEL_EXTRACTION', 'claude-opus-5-6'),
        'model_query' => env('AI_MODEL_QUERY', 'claude-opus-5-6'),
        // Offered in Settings. The price is compared with the first one.
        'models' => [
            'claude-opus-5-6' => 'Claude Opus 5.6: best quality',
            'claude-sonnet-5-6' => 'Claude Sonnet 5.6: about half the price',
            'claude-haiku-5-5' => 'Claude Haiku 5.5: about 40 times cheaper, check its results more carefully',
        ],
        'timeout' => (int) env('AI_TIMEOUT', 120),
        'per_minute' => (int) env('AI_REQUESTS_PER_MINUTE', 40),
    ],

    // Defaults. Admin can change these on the Settings page.
    'defaults' => [
        'limits' => [
            'max_cv_mb' => 10,
            'max_files' => 200,
            'max_zip_mb' => 500,
            'max_zip_files' => 2000,
            'max_extracted_mb' => 2048,
        ],
        'weights' => [
            'functions' => 50,
            'years' => 20,
            'required_skills' => 15,
            'preferred_skills' => 5,
            'education' => 5,
            'city' => 5,
        ],
        'ai_enabled' => true,
        'ai_model' => '',
        'ai_key' => null,
        'retention_months' => 0,
    ],

    'chunk_bytes' => 4 * 1024 * 1024,
    'min_text_length' => 120,
    'max_text_length' => 200000,
    'ocr_max_pages' => 6,
    'zip_expiry_hours' => 24,
    'zip_sync_limit' => 20,

    'software' => [
        'QuickBooks', 'Xero', 'Tally', 'Peachtree', 'Sage', 'SAP', 'Oracle', 'Odoo', 'Microsoft Dynamics', 'NetSuite', 'Zoho',
        'Microsoft Excel', 'MS Excel', 'Excel', 'Advanced Excel', 'MS Word', 'Microsoft Word', 'PowerPoint', 'MS Office', 'Microsoft Office', 'Power BI', 'Tableau',
        'WordPress', 'Canva', 'Photoshop', 'Google Analytics', 'SEMrush', 'Ahrefs', 'SEO', 'HubSpot', 'Salesforce', 'BambooHR', 'Workday',
        'LinkedIn Recruiter', 'VLOOKUP', 'Pivot Tables', 'ERP', 'CRM', 'HRMS', 'HRIS', 'VAT', 'FBR', 'PHP', 'Laravel', 'JavaScript', 'Python', 'MySQL', 'SQL',
    ],

    'cities' => [
        'Karachi', 'Lahore', 'Islamabad', 'Rawalpindi', 'Faisalabad', 'Multan', 'Peshawar', 'Quetta', 'Sialkot', 'Gujranwala', 'Hyderabad', 'Bahawalpur',
        'Sargodha', 'Abbottabad', 'Sukkur', 'Mardan', 'Gujrat', 'Sahiwal', 'Jhelum', 'Okara', 'Rahim Yar Khan', 'Sheikhupura', 'Wah Cantt', 'Mirpur',
        'London', 'Birmingham', 'Manchester', 'Leeds', 'Glasgow', 'Bradford', 'Sheffield', 'Liverpool', 'Bristol', 'Edinburgh', 'Leicester', 'Luton', 'Slough',
        'Dubai', 'Abu Dhabi', 'Sharjah', 'Riyadh', 'Jeddah', 'Doha',
    ],
];
