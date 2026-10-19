<?php

if (!defined('ABSPATH')) {
    exit;
}

/*----------------------------------------
ライセンス：管理画面サブメニューを登録
----------------------------------------*/
function immf_add_license_page() {

    add_submenu_page(
        'edit.php?post_type=im_mail_form',
        __(
            'Add-ons',
            'im-mail-form'
        ),
        __(
            'Add-ons',
            'im-mail-form'
        ),
        'manage_options',
        'im-mail-form-license',
        'immf_render_license_page',
        999
    );

}

add_action(
    'admin_menu',
    'immf_add_license_page'
);


/*----------------------------------------
ライセンス：ページ専用CSSを読み込み
----------------------------------------*/
function immf_enqueue_license_page_assets($hook) {

    if ($hook !== 'im_mail_form_page_im-mail-form-license') {
        return;
    }

    $common_style_path = IMMF_PATH
        . 'assets/css/admin/form-editor.css';

    wp_enqueue_style(
        'im-mail-form-admin',
        IMMF_URL . 'assets/css/admin/form-editor.css',
        ['dashicons'],
        file_exists($common_style_path)
            ? filemtime($common_style_path)
            : IMMF_VERSION
    );

    $style_path = IMMF_PATH
        . 'assets/css/admin/license-page.css';

    wp_enqueue_style(
        'im-mail-form-license-page',
        IMMF_URL . 'assets/css/admin/license-page.css',
        ['im-mail-form-admin'],
        file_exists($style_path)
            ? filemtime($style_path)
            : IMMF_VERSION
    );

}

add_action(
    'admin_enqueue_scripts',
    'immf_enqueue_license_page_assets'
);


/*----------------------------------------
ライセンス：登録セクションを取得

アドオンは `im_mail_form_license_sections` フィルターへ配列を
追加することで、このページへ独自のライセンス状態セクションを
登録できます。

登録例:

    add_filter('im_mail_form_license_sections', function ($sections) {
        $sections[] = [
            'id'              => 'my-addon',
            'name'            => __('My Add-on', 'my-addon-text-domain'),
            'state'           => 'active',
            'render_callback' => 'my_addon_render_license_section',
            'description'     => __('Short description.', 'my-addon-text-domain'),
            'detail_url'      => '', // Set after the official detail page is published.
            'priority'        => 10,
            'metadata'        => [],
        ];
        return $sections;
    });

登録内容の検証・正規化ルールは immf_normalize_license_sections() を
参照してください。
----------------------------------------*/
function immf_get_license_sections() {

    $raw_sections = apply_filters(
        'im_mail_form_license_sections',
        []
    );

    return immf_merge_official_addon_catalog(
        immf_normalize_license_sections($raw_sections)
    );

}


/*----------------------------------------
公式Add-onカタログ

商品情報と導線だけをCoreが保持する。ライセンス状態・Trial・認証処理は
従来どおり各Add-onのrender_callbackへ委譲する。
----------------------------------------*/
function immf_get_official_addon_catalog() {

    return [
        [
            'id'          => 'im-mail-form-conditional-logic',
            'name'        => __('IM Mail Form Conditional Logic', 'im-mail-form'),
            'description' => __('Show or hide fields based on form input, so visitors see only the fields relevant to their answers.', 'im-mail-form'),
            'plugin_file' => 'im-mail-form-conditional-logic/im-mail-form-conditional-logic.php',
            'detail_url'  => 'https://im.ichimaru.tokyo/immf-conditional-logic/',
            'priority'    => 10,
        ],
        [
            'id'          => 'im-mail-form-recipient-routing',
            'name'        => __('IM Mail Form Recipient Routing', 'im-mail-form'),
            'description' => __('Automatically route notification emails based on form input, sending inquiries to different staff members or departments according to the submitted answers.', 'im-mail-form'),
            'plugin_file' => 'im-mail-form-recipient-routing/im-mail-form-recipient-routing.php',
            'detail_url'  => 'https://im.ichimaru.tokyo/immf-recipient-routing/',
            'priority'    => 20,
        ],
        [
            'id'          => 'im-mail-form-webhook',
            'name'        => __('IM Mail Form Webhook', 'im-mail-form'),
            'description' => __('Send form submission data to external services via webhooks, enabling integrations with external systems and web services whenever a form is submitted.', 'im-mail-form'),
            'plugin_file' => 'im-mail-form-webhook/im-mail-form-webhook.php',
            'detail_url'  => 'https://im.ichimaru.tokyo/immf-webhook/',
            'priority'    => 30,
        ],
    ];

}


/*----------------------------------------
プラグイン状態を取得
----------------------------------------*/
function immf_get_addon_plugin_state($plugin_file, $installed_plugins = null) {

    if ($installed_plugins === null) {

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $installed_plugins = get_plugins();

    }

    if (!is_array($installed_plugins) || !isset($installed_plugins[$plugin_file])) {
        return 'not_installed';
    }

    $active = function_exists('is_plugin_active') && is_plugin_active($plugin_file);

    if (
        !$active &&
        is_multisite() &&
        function_exists('is_plugin_active_for_network')
    ) {
        $active = is_plugin_active_for_network($plugin_file);
    }

    return $active ? 'active' : 'inactive';

}


/*----------------------------------------
公式カタログとAdd-on登録sectionを統合

公式3商品は常に先頭へ固定順で表示する。公式IDと一致する登録sectionは
ライセンスUIだけを提供し、商品名・説明・URLはCoreカタログを正本とする。
残りのsectionは第三者Add-onとして従来どおり表示する。
----------------------------------------*/
function immf_merge_official_addon_catalog($registered_sections, $installed_plugins = null) {

    if ($installed_plugins === null) {

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $installed_plugins = get_plugins();

    }

    $registered_by_id = [];

    foreach ($registered_sections as $section) {
        $registered_by_id[$section['id']] = $section;
    }

    $sections = [];

    foreach (immf_get_official_addon_catalog() as $addon) {

        $registered = $registered_by_id[$addon['id']] ?? null;
        unset($registered_by_id[$addon['id']]);

        $sections[] = [
            'id'              => $addon['id'],
            'name'            => $addon['name'],
            'state'           => $registered['state'] ?? '',
            'render_callback' => $registered['render_callback'] ?? null,
            'description'     => $addon['description'],
            'detail_url'      => esc_url_raw($addon['detail_url'], ['https']),
            'priority'        => $addon['priority'],
            'metadata'        => $registered['metadata'] ?? [],
            'official'        => true,
            'plugin_state'    => immf_get_addon_plugin_state(
                $addon['plugin_file'],
                $installed_plugins
            ),
        ];

    }

    foreach ($registered_sections as $section) {

        if (!isset($registered_by_id[$section['id']])) {
            continue;
        }

        $section['official']     = false;
        $section['plugin_state'] = 'active';
        $sections[]              = $section;

    }

    return $sections;

}


/*----------------------------------------
ライセンス：登録セクションを正規化

受け付ける登録形式（連想配列）:

- id              (string|int, 必須) セクションの識別子。sanitize_key()相当で正規化する。
- name            (string, 必須) 見出しとして表示する名称。
- render_callback (callable, 必須) セクション本文を出力するコールバック。
                   コールバックは受け取った正規化済みセクション配列を引数に呼び出される。
                   コールバック自身が、出力するHTMLのエスケープに責任を持つ。
- state           (string, 任意) 状態を表す文字列。省略時は空文字。
- description     (string, 任意) 見出し下に表示する短い説明文。省略時は空文字。
- detail_url      (string, 任意) アドオン紹介ページのHTTP/HTTPS URL。省略時・無効時は空文字。
- priority        (int, 任意) 表示順。数値が小さいほど先に表示する。省略時は10。
- metadata        (array, 任意) アドオン独自の追加データ。coreは表示に使用しない。

無効化の扱い:

- array以外の登録項目は無視する。
- IDが空、またはsanitize_key相当の正規化後に空になる場合は無視する。
- nameが空、または文字列でない場合は無視する。
- render_callbackがcallableでない場合は無視する。
- IDが重複する場合は、最初に検証を通過した有効な登録を採用し、以降は無視する。
- state・description・detail_url・metadataが不正な型の場合は、登録自体は無視せず、既定値へ置き換える。

並び順:

- priorityの昇順。
- priorityが同じ場合はID文字列の昇順（deterministic）。
----------------------------------------*/
function immf_normalize_license_sections($raw_sections) {

    if (!is_array($raw_sections)) {
        return [];
    }

    $normalized = [];

    foreach ($raw_sections as $raw_section) {

        if (!is_array($raw_section)) {
            continue;
        }

        if (
            !isset($raw_section['id']) ||
            !is_scalar($raw_section['id'])
        ) {
            continue;
        }

        $id = sanitize_key((string) $raw_section['id']);

        if ($id === '') {
            continue;
        }

        if (
            !isset($raw_section['name']) ||
            !is_string($raw_section['name']) ||
            trim($raw_section['name']) === ''
        ) {
            continue;
        }

        if (
            !isset($raw_section['render_callback']) ||
            !is_callable($raw_section['render_callback'])
        ) {
            continue;
        }

        /*
        重複IDは、最初に検証を通過した有効な登録を採用する。
        ここまで到達していない（＝無効だった）先行登録はカウントしない。
        */
        if (isset($normalized[$id])) {
            continue;
        }

        $priority = isset($raw_section['priority']) && is_numeric($raw_section['priority'])
            ? (int) $raw_section['priority']
            : 10;

        $description = isset($raw_section['description']) && is_string($raw_section['description'])
            ? $raw_section['description']
            : '';

        $state = isset($raw_section['state']) && is_string($raw_section['state'])
            ? $raw_section['state']
            : '';

        $detail_url = isset($raw_section['detail_url']) && is_string($raw_section['detail_url'])
            ? esc_url_raw(trim($raw_section['detail_url']), ['http', 'https'])
            : '';

        $metadata = isset($raw_section['metadata']) && is_array($raw_section['metadata'])
            ? $raw_section['metadata']
            : [];

        $normalized[$id] = [
            'id'              => $id,
            'name'            => $raw_section['name'],
            'state'           => $state,
            'render_callback' => $raw_section['render_callback'],
            'description'     => $description,
            'detail_url'      => $detail_url,
            'priority'        => $priority,
            'metadata'        => $metadata,
        ];

    }

    uasort(
        $normalized,
        function ($a, $b) {

            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }

            return strcmp($a['id'], $b['id']);

        }
    );

    return array_values($normalized);

}


/*----------------------------------------
ライセンス：管理画面を表示
----------------------------------------*/
function immf_render_license_page() {

    if (!current_user_can('manage_options')) {
        wp_die(
            esc_html__(
                'You do not have permission to access this page.',
                'im-mail-form'
            )
        );
    }

    $sections = immf_get_license_sections();

    ?>

    <div class="wrap im-mail-form-license-page">

        <?php immf_render_admin_header(); ?>

        <h1>
            <?php
            esc_html_e(
                'Add-ons',
                'im-mail-form'
            );
            ?>
        </h1>

        <p>
            <?php
            esc_html_e(
                'Discover IM Mail Form add-ons and manage installed add-on licenses.',
                'im-mail-form'
            );
            ?>
        </p>

        <div class="im-mail-form-license-page__content">

        <?php foreach ($sections as $section) : ?>
            <?php immf_render_license_section($section); ?>
        <?php endforeach; ?>

        </div>

    </div>

    <?php
}


/*----------------------------------------
ライセンス：セクション1件を表示
----------------------------------------*/
function immf_render_license_section($section) {

    ?>

    <div
        class="im-mail-form-license-section"
        data-im-mail-form-license-id="<?php echo esc_attr($section['id']); ?>"
    >

        <h2 class="im-mail-form-license-section__name">
            <?php echo esc_html($section['name']); ?>

            <?php if ($section['state'] !== '') : ?>
                <span class="im-mail-form-license-section__state">
                    (<?php echo esc_html($section['state']); ?>)
                </span>
            <?php endif; ?>
        </h2>

        <?php if ($section['description'] !== '') : ?>
            <p class="description">
                <?php echo esc_html($section['description']); ?>
            </p>
        <?php endif; ?>

        <div class="im-mail-form-license-section__body">
            <span class="im-mail-form-license-section__status-label">
                <?php esc_html_e('Status', 'im-mail-form'); ?>
            </span>
            <?php

            $rendered = immf_render_license_section_body($section);

            if (!$rendered) {

                ?>
                <p class="im-mail-form-license-section__error">
                    <?php
                    esc_html_e(
                        'This license section could not be displayed.',
                        'im-mail-form'
                    );
                    ?>
                </p>
                <?php

            }

            ?>
        </div>

        <?php if (
            $section['detail_url'] !== '' &&
            ($section['plugin_state'] ?? 'active') !== 'not_installed'
        ) : ?>
            <p class="im-mail-form-license-section__detail-link">
                <a href="<?php echo esc_url($section['detail_url']); ?>">
                    <?php
                    if (!empty($section['official'])) {
                        esc_html_e('View Add-on', 'im-mail-form');
                    } else {
                        esc_html_e('Learn More', 'im-mail-form');
                    }
                    ?>
                </a>
            </p>
        <?php endif; ?>

    </div>

    <?php
}


/*----------------------------------------
ライセンス：状態別のsection本体を表示
----------------------------------------*/
function immf_render_license_section_body($section) {

    if (empty($section['official'])) {
        return immf_invoke_license_section_callback($section);
    }

    if ($section['plugin_state'] === 'not_installed') {

        ?>
        <p>
            <strong><?php esc_html_e('Not installed', 'im-mail-form'); ?></strong>
        </p>
        <p>
            <?php esc_html_e('Get this add-on to extend IM Mail Form.', 'im-mail-form'); ?>
        </p>
        <?php if ($section['detail_url'] !== '') : ?>
            <p>
                <a
                    class="im-mail-form-license-section__get-addon"
                    href="<?php echo esc_url($section['detail_url']); ?>"
                >
                    <?php esc_html_e('Get Add-on', 'im-mail-form'); ?>
                </a>
            </p>
        <?php endif; ?>
        <?php

        return true;

    }

    if ($section['plugin_state'] === 'inactive') {

        ?>
        <p>
            <strong><?php esc_html_e('Installed / Inactive', 'im-mail-form'); ?></strong>
        </p>
        <p>
            <?php esc_html_e('Activate this add-on to manage its license and trial information.', 'im-mail-form'); ?>
        </p>
        <?php

        return true;

    }

    if (!is_callable($section['render_callback'])) {
        return false;
    }

    return immf_invoke_license_section_callback($section);

}


/*----------------------------------------
ライセンス：セクションのrender_callbackを安全に実行

render_callbackはアドオン提供コードであり、想定外の例外・エラーで
ページ全体をFatalにしないよう、呼び出しをtry/catchで保護する。
コールバックが出力するHTMLのエスケープはコールバック自身の責任。
----------------------------------------*/
function immf_invoke_license_section_callback($section) {

    try {

        call_user_func(
            $section['render_callback'],
            $section
        );

        return true;

    } catch (\Throwable $e) {

        return false;

    }

}
