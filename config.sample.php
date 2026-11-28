<?php
// Copy this file to config.php and fill in your values.
// Never share config.php: it holds your database password and API keys.

return [
    // Full address of the app, no trailing slash.
    'app_url'  => 'https://app.thedifferencedigital.com',
    'app_name' => 'Difference Workflow',
    'agency'   => 'The Difference Digital',
    'timezone' => 'Asia/Colombo',
    // Jobs are due at this time on their due date (used for the countdown bars).
    'due_time' => '18:00',

    // MySQL database (create it in cPanel > MySQL Databases).
    'db_host' => 'localhost',
    'db_name' => 'your_db_name',
    'db_user' => 'your_db_user',
    'db_pass' => 'your_db_password',

    // Short client links like /a/x7k2p need mod_rewrite (included .htaccess).
    // Set to false if /a/ links show "Not Found" on your hosting.
    'pretty_links' => true,

    // Google Drive (see README, step 4). Leave empty until you set it up.
    'google_client_id'     => '',
    'google_client_secret' => '',
    // 'drive.file' = the app only sees folders and files it creates (recommended).
    // Use 'drive' only if you want uploads inside an existing shared drive folder.
    'google_scope' => 'drive.file',

    // Facebook & Instagram posting (see README "Facebook and Instagram posting"). Leave empty until set up.
    'meta_app_id'     => '',
    'meta_app_secret' => '',
    'meta_config_id'  => '',   // Facebook Login for Business configuration ID
    // Instagram accounts without a Facebook Page (Instagram use case › API setup with Instagram login)
    'meta_ig_app_id'     => '',
    'meta_ig_app_secret' => '',

    // WhatsApp Cloud API (see README, step 5). Leave 'whatsapp_enabled' false to skip.
    'whatsapp_enabled'          => false,
    'whatsapp_token'            => '',
    'whatsapp_phone_number_id'  => '',
    'whatsapp_api_version'      => 'v21.0',
    'whatsapp_template_team'    => 'workflow_update',   // see README step 5 for the template text
    'whatsapp_template_client'  => 'approval_request',  // see README step 5 for the template text
    'whatsapp_template_lang'    => 'en',
];
