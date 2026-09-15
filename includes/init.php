<?php

if (!defined('ABSPATH')) {
    exit;
}

$immf_files = [
    'common.php',
    'template-settings.php',
    'post-type.php',
    'admin-ui.php',
    'admin-columns.php',
    'admin-duplicate.php',
    'meta-box-settings.php',
    'meta-box-fields.php',
    'meta-box-mail.php',
    'save.php',
    'admin-assets.php',
    'admin-tabs.php',
    'frontend-assets.php',
    'shortcode.php',
    'mail-logs.php',
    'mail-logs-page.php',
    'license-page.php',
    'captcha.php',
    'submit.php',
];

foreach ($immf_files as $immf_file) {
    require_once IMMF_PATH
        . 'includes/'
        . $immf_file;
}