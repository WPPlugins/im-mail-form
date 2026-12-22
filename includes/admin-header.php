<?php

if (!defined('ABSPATH')) {
    exit;
}

$is_japanese = in_array(determine_locale(), ['ja', 'ja_JP'], true);
$official_site = $is_japanese ? 'https://im-ja.ichimaru.tokyo' : 'https://im.ichimaru.tokyo';

?>

<div class="im-mail-form-admin-header">

        <div class="im-mail-form-admin-header__logo">
            <img
                src="<?php echo esc_url(
                    IMMF_URL . 'assets/img/admin/IM-Mail-Form-Logo.png'
                ); ?>"
                alt="<?php esc_attr_e('IM Mail Form', 'im-mail-form'); ?>"
            >
            <span>IM Mail Form</span>
        </div>

        <nav class="im-mail-form-admin-header__nav">

            <a href="<?php echo esc_url($official_site . '/category/immf/'); ?>" target="_blank">
                <?php echo esc_html__('Documentation', 'im-mail-form'); ?>
            </a>

            <a href="<?php echo esc_url($official_site . '/im-mail-form/support/'); ?>" target="_blank">
                <?php echo esc_html__('Support', 'im-mail-form'); ?>
            </a>

        </nav>

    </div>