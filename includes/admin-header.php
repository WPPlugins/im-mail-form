<?php

if (!defined('ABSPATH')) {
    exit;
}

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

            <a href="https://im.ichimaru.tokyo/im-mail-form/" target="_blank">
                <?php echo esc_html__('Documentation', 'im-mail-form'); ?>
            </a>

            <a href="https://im.ichimaru.tokyo/im-mail-form/support" target="_blank">
                <?php echo esc_html__('Support', 'im-mail-form'); ?>
            </a>

        </nav>

    </div>