<?php

if (!defined('ABSPATH')) {
    exit;
}

/*----------------------------------------
CAPTCHA：サイト共通オプション名
----------------------------------------*/
function immf_captcha_option_name() {

    return 'immf_captcha_options';

}


/*----------------------------------------
CAPTCHA：設定画面のスラッグ
----------------------------------------*/
function immf_captcha_settings_page_slug() {

    return 'im-mail-form-captcha';

}


/*----------------------------------------
CAPTCHA：設定画面のURLを取得
----------------------------------------*/
function immf_get_captcha_settings_page_url() {

    return admin_url(
        'edit.php?post_type=im_mail_form&page='
        . immf_captcha_settings_page_slug()
    );

}


/*----------------------------------------
CAPTCHA：サイト共通オプションの既定値
----------------------------------------*/
function immf_captcha_default_options() {

    return [
        'turnstile_site'         => '',
        'turnstile_secret'       => '',
        'turnstile_theme'        => 'light',

        'recaptcha_v2_site'      => '',
        'recaptcha_v2_secret'    => '',
        'recaptcha_v2_theme'     => 'light',

        'recaptcha_v3_site'      => '',
        'recaptcha_v3_secret'    => '',
        'recaptcha_v3_threshold' => 0.5,
    ];

}


/*----------------------------------------
CAPTCHA：サイト共通オプションを取得

保存済みの値のうち既知のキーだけを既定値へマージする。
未知のキー・不正な型のオプション値は無視する。
----------------------------------------*/
function immf_get_captcha_options() {

    $defaults = immf_captcha_default_options();

    $saved = get_option(
        immf_captcha_option_name(),
        []
    );

    if (!is_array($saved)) {
        return $defaults;
    }

    $saved = array_intersect_key(
        $saved,
        $defaults
    );

    return array_merge(
        $defaults,
        $saved
    );

}


/*----------------------------------------
CAPTCHA：テーマ選択値をサニタイズ
----------------------------------------*/
function immf_sanitize_captcha_theme(
    $theme,
    $allowed_themes
) {

    $theme = sanitize_key((string) $theme);

    if (
        in_array(
            $theme,
            $allowed_themes,
            true
        )
    ) {
        return $theme;
    }

    return $allowed_themes[0];

}


/*----------------------------------------
CAPTCHA：しきい値の入力を検証（純粋関数）

数値でない、または0.0〜1.0の範囲外の入力は不正として扱い、
$fallback（通常は保存済みの直前の値）をそのまま返す。非数値の
入力を暗黙に0へ変換することはしない。WordPress関数に依存しない
ため、テストから直接呼び出せる。
----------------------------------------*/
function immf_validate_captcha_threshold(
    $raw,
    $fallback
) {

    if (!is_numeric($raw)) {
        return $fallback;
    }

    $value = (float) $raw;

    if (
        $value < 0 ||
        $value > 1
    ) {
        return $fallback;
    }

    return $value;

}


/*----------------------------------------
CAPTCHA：選択可能なプロバイダー一覧
----------------------------------------*/
function immf_captcha_allowed_providers() {

    return [
        'none',
        'turnstile',
        'recaptcha_v2',
        'recaptcha_v3',
    ];

}


/*----------------------------------------
CAPTCHA：プロバイダーの表示名一覧
----------------------------------------*/
function immf_captcha_provider_labels() {

    return [
        'none'         => __(
            'None',
            'im-mail-form'
        ),
        'turnstile'    => __(
            'Cloudflare Turnstile',
            'im-mail-form'
        ),
        'recaptcha_v2' => __(
            'Google reCAPTCHA v2',
            'im-mail-form'
        ),
        'recaptcha_v3' => __(
            'Google reCAPTCHA v3',
            'im-mail-form'
        ),
    ];

}


/*----------------------------------------
CAPTCHA：プロバイダーがサイト共通設定で
利用可能か確認する（サイトキー・シークレットキー双方が必要）
----------------------------------------*/
function immf_captcha_provider_available($provider) {

    if ($provider === 'none') {
        return true;
    }

    $options = immf_get_captcha_options();

    switch ($provider) {

        case 'turnstile':
            return $options['turnstile_site'] !== ''
                && $options['turnstile_secret'] !== '';

        case 'recaptcha_v2':
            return $options['recaptcha_v2_site'] !== ''
                && $options['recaptcha_v2_secret'] !== '';

        case 'recaptcha_v3':
            return $options['recaptcha_v3_site'] !== ''
                && $options['recaptcha_v3_secret'] !== '';

        default:
            return false;
    }

}


/*----------------------------------------
CAPTCHA：フォームごとの選択プロバイダーを取得

未設定・空値は 'none' として扱う。非空の不正・未対応値は
'invalid' として扱い、検証側で失敗させる。鍵が削除されて利用不可に
なった場合でも、保存済みの選択値そのものは変更しない。
----------------------------------------*/
function immf_get_form_captcha_provider($post_id) {

    $provider = sanitize_key(
        get_post_meta(
            $post_id,
            'immf_captcha_provider',
            true
        )
    );

    if ($provider === '') {
        return 'none';
    }

    if (
        !in_array(
            $provider,
            immf_captcha_allowed_providers(),
            true
        )
    ) {
        return 'invalid';
    }

    return $provider;

}


/*----------------------------------------
CAPTCHA：Turnstile / reCAPTCHA v3の
期待されるaction値を取得

フォームの投稿IDから決定論的に生成するため、他フォームや
別ページのトークンを使い回すリプレイを防ぐ一助になる。
----------------------------------------*/
function immf_captcha_expected_action($post_id) {

    return sanitize_key(
        'immf_submit_' . absint($post_id)
    );

}


/*----------------------------------------
CAPTCHA：検証結果と比較する正規化済みホスト名を取得
----------------------------------------*/
function immf_captcha_expected_hostname() {

    $host = wp_parse_url(
        home_url(),
        PHP_URL_HOST
    );

    if (!is_string($host)) {
        return '';
    }

    return strtolower($host);

}


/*----------------------------------------
CAPTCHA：ユーザー向けエラーメッセージ

原因（未設定・通信失敗・スコア不足等）を問わず、送信者には
常に同一の文言のみを表示する。
----------------------------------------*/
function immf_captcha_error_message() {

    return __(
        'Please complete the verification, then submit again.',
        'im-mail-form'
    );

}


/*----------------------------------------
CAPTCHA：応答のホスト名が期待値と一致するか確認

期待するホスト名（自サイトのホスト名）が取得できない場合、
応答にホスト名が含まれない場合、または一致しない場合を
すべて失敗（フォールクローズ）として扱う。
----------------------------------------*/
function immf_captcha_response_hostname_matches($data) {

    $expected_hostname = immf_captcha_expected_hostname();

    if ($expected_hostname === '') {
        return false;
    }

    if (
        !isset($data['hostname']) ||
        !is_string($data['hostname'])
    ) {
        return false;
    }

    $response_hostname = trim($data['hostname']);

    if ($response_hostname === '') {
        return false;
    }

    return strtolower($response_hostname)
        === $expected_hostname;

}


/*----------------------------------------
CAPTCHA：応答のaction値が期待値と一致するか確認

action値が存在しない・空・不一致のいずれも失敗として扱う
（Turnstile / reCAPTCHA v3専用）。
----------------------------------------*/
function immf_captcha_response_action_matches(
    $data,
    $expected_action
) {

    if ($expected_action === '') {
        return false;
    }

    if (
        !isset($data['action']) ||
        !is_string($data['action'])
    ) {
        return false;
    }

    $response_action = trim($data['action']);

    if ($response_action === '') {
        return false;
    }

    return $response_action === $expected_action;

}


/*----------------------------------------
CAPTCHA：siteverifyエンドポイントへ問い合わせる共通処理

通信失敗・タイムアウト・非2xx・不正な応答本文は、すべて
呼び出し元でnullとして扱われ、失敗（フォールクローズ）になる。
----------------------------------------*/
function immf_captcha_remote_verify(
    $url,
    $body
) {

    $response = wp_remote_post(
        $url,
        [
            'timeout'   => 10,
            'sslverify' => true,
            'body'      => $body,
        ]
    );

    if (is_wp_error($response)) {
        return null;
    }

    $response_code = wp_remote_retrieve_response_code(
        $response
    );

    if (
        $response_code < 200 ||
        $response_code >= 300
    ) {
        return null;
    }

    $data = json_decode(
        wp_remote_retrieve_body($response),
        true
    );

    if (!is_array($data)) {
        return null;
    }

    return $data;

}


/*----------------------------------------
CAPTCHA：siteverifyリクエストのボディを生成

remoteipは任意パラメータのため、値が空の場合は送信しない。
----------------------------------------*/
function immf_captcha_build_verify_body(
    $secret,
    $token,
    $remote_ip
) {

    $body = [
        'secret'   => $secret,
        'response' => $token,
    ];

    if ($remote_ip !== '') {
        $body['remoteip'] = $remote_ip;
    }

    return $body;

}


/*----------------------------------------
CAPTCHA：Cloudflare公式のTurnstileテスト用サイトキーか確認

Cloudflareが公開している5種のダミーサイトキーのみを、文字列の
完全一致で判定する。localhost判定・WP_DEBUG・環境検出などは
一切行わない（本番サイトキーでの検証を弱めないため）。
----------------------------------------*/
function immf_captcha_is_official_turnstile_test_sitekey($site_key) {

    return in_array(
        $site_key,
        [
            '1x00000000000000000000AA',
            '2x00000000000000000000AB',
            '1x00000000000000000000BB',
            '2x00000000000000000000BB',
            '3x00000000000000000000FF',
        ],
        true
    );

}


/*----------------------------------------
CAPTCHA：Turnstile公式テストキーを利用できる環境か確認

WordPress標準の環境種別がlocalまたはdevelopmentの場合だけ許可する。
未設定時のproduction、staging、未知の値はすべて拒否する。
----------------------------------------*/
function immf_captcha_turnstile_test_keys_allowed() {

    return in_array(
        wp_get_environment_type(),
        ['local', 'development'],
        true
    );

}


/*----------------------------------------
CAPTCHA：Google公式のreCAPTCHA v2テスト用サイトキーか確認

Googleが公開しているreCAPTCHA v2テスト用サイトキーのみを、
文字列の完全一致で判定する。localhost判定・WP_DEBUG・環境検出
などは一切行わない（本番サイトキーでの検証を弱めないため）。
----------------------------------------*/
function immf_captcha_is_official_recaptcha_v2_test_sitekey(
    $site_key
) {

    return $site_key
        === '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';

}


/*----------------------------------------
CAPTCHA：Cloudflare Turnstileトークンを検証

サイト共通設定のサイトキーがCloudflare公式のテスト用サイトキー
（immf_captcha_is_official_turnstile_test_sitekey()）と完全一致
する場合に限り、siteverify成功後のホスト名・action値の一致確認を
省略する。Cloudflareのテスト用トークンはダミーのホスト名・
action値を返すことがあるため。success=falseは常に失敗のまま。
----------------------------------------*/
function immf_verify_turnstile_token(
    $token,
    $remote_ip,
    $post_id
) {

    $options = immf_get_captcha_options();

    $secret = $options['turnstile_secret'];

    if (
        $secret === '' ||
        $token === ''
    ) {
        return false;
    }

    $data = immf_captcha_remote_verify(
        'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        immf_captcha_build_verify_body(
            $secret,
            $token,
            $remote_ip
        )
    );

    if ($data === null) {
        return false;
    }

    if (
        !array_key_exists('success', $data) ||
        $data['success'] !== true
    ) {
        return false;
    }

    if (
        immf_captcha_is_official_turnstile_test_sitekey(
            $options['turnstile_site']
        )
    ) {
        return immf_captcha_turnstile_test_keys_allowed();
    }

    if (!immf_captcha_response_hostname_matches($data)) {
        return false;
    }

    $expected_action = immf_captcha_expected_action(
        $post_id
    );

    if (
        !immf_captcha_response_action_matches(
            $data,
            $expected_action
        )
    ) {
        return false;
    }

    return true;

}


/*----------------------------------------
CAPTCHA：Google reCAPTCHA v2トークンを検証

サイト共通設定のサイトキーがGoogle公式のreCAPTCHA v2テスト用
サイトキーと完全一致する場合に限り、siteverify成功後のホスト名
としてtestkey.google.comを許可する。公式テストキーであっても、
別のホスト名・ホスト名欠落・success=falseは常に失敗とする。
----------------------------------------*/
function immf_verify_recaptcha_v2_token(
    $token,
    $remote_ip
) {

    $options = immf_get_captcha_options();

    $secret = $options['recaptcha_v2_secret'];

    if (
        $secret === '' ||
        $token === ''
    ) {
        return false;
    }

    $data = immf_captcha_remote_verify(
        'https://www.google.com/recaptcha/api/siteverify',
        immf_captcha_build_verify_body(
            $secret,
            $token,
            $remote_ip
        )
    );

    if ($data === null) {
        return false;
    }

    if (
        !array_key_exists('success', $data) ||
        $data['success'] !== true
    ) {
        return false;
    }

    if (
        immf_captcha_is_official_recaptcha_v2_test_sitekey(
            $options['recaptcha_v2_site']
        )
    ) {
        if (
            !isset($data['hostname']) ||
            !is_string($data['hostname'])
        ) {
            return false;
        }

        $response_hostname = trim($data['hostname']);

        return strtolower($response_hostname)
            === 'testkey.google.com';
    }

    if (!immf_captcha_response_hostname_matches($data)) {
        return false;
    }

    return true;

}


/*----------------------------------------
CAPTCHA：Google reCAPTCHA v3トークンを検証
----------------------------------------*/
function immf_verify_recaptcha_v3_token(
    $token,
    $remote_ip,
    $post_id
) {

    $options = immf_get_captcha_options();

    $secret = $options['recaptcha_v3_secret'];

    if (
        $secret === '' ||
        $token === ''
    ) {
        return false;
    }

    $data = immf_captcha_remote_verify(
        'https://www.google.com/recaptcha/api/siteverify',
        immf_captcha_build_verify_body(
            $secret,
            $token,
            $remote_ip
        )
    );

    if ($data === null) {
        return false;
    }

    if (
        !array_key_exists('success', $data) ||
        $data['success'] !== true
    ) {
        return false;
    }

    /*
    * GoogleはreCAPTCHA v3の無料枠超過時に、固定スコアとともに
    * error-codesを返してフェイルオープンする場合がある。
    * 正常応答ではerror-codesは省略または空配列なので、非空の
    * エラー情報および不正な型はIM Mail Form側で拒否する。
    */
    if (
        array_key_exists('error-codes', $data) &&
        (
            !is_array($data['error-codes']) ||
            !empty($data['error-codes'])
        )
    ) {
        return false;
    }

    if (!immf_captcha_response_hostname_matches($data)) {
        return false;
    }

    $expected_action = immf_captcha_expected_action(
        $post_id
    );

    if (
        !immf_captcha_response_action_matches(
            $data,
            $expected_action
        )
    ) {
        return false;
    }

    if (
        !isset($data['score']) ||
        !is_numeric($data['score'])
    ) {
        return false;
    }

    $score = (float) $data['score'];

    $threshold = isset(
        $options['recaptcha_v3_threshold']
    )
        ? (float) $options['recaptcha_v3_threshold']
        : 0.5;

    if ($score < $threshold) {
        return false;
    }

    return true;

}


/*----------------------------------------
CAPTCHA：投稿からフォーム固有のトークンを取得

標準のグローバルフィールド名（g-recaptcha-response /
cf-turnstile-response）は使用しない。同一ページに複数フォームが
存在する場合でも、必ずそのフォーム（投稿ID）宛てのトークンだけを
読み取る。
----------------------------------------*/
function immf_get_posted_captcha_token($post_id) {

    if (
        !isset($_POST['im_mail_form_captcha_token']) ||
        !is_array($_POST['im_mail_form_captcha_token']) ||
        !isset(
            $_POST['im_mail_form_captcha_token'][$post_id]
        ) ||
        !is_scalar(
            $_POST['im_mail_form_captcha_token'][$post_id]
        )
    ) {
        return '';
    }

    return sanitize_text_field(
        wp_unslash(
            $_POST['im_mail_form_captcha_token'][$post_id]
        )
    );

}


/*----------------------------------------
CAPTCHA：フォーム送信を検証（中央集約）

プロバイダーが'none'の場合は常に通過する。プロバイダーが
選択されているのにサイト共通設定で鍵が揃っていない場合は、
フォールクローズとして常に失敗させる。
----------------------------------------*/
function immf_verify_form_captcha($post_id) {

    $provider = immf_get_form_captcha_provider(
        $post_id
    );

    if ($provider === 'none') {
        return true;
    }

    if (!immf_captcha_provider_available($provider)) {
        return false;
    }

    $token = immf_get_posted_captcha_token(
        $post_id
    );

    $remote_ip = immf_get_client_ip();

    switch ($provider) {

        case 'turnstile':

            return immf_verify_turnstile_token(
                $token,
                $remote_ip,
                $post_id
            );

        case 'recaptcha_v2':

            return immf_verify_recaptcha_v2_token(
                $token,
                $remote_ip
            );

        case 'recaptcha_v3':

            return immf_verify_recaptcha_v3_token(
                $token,
                $remote_ip,
                $post_id
            );

        default:
            return false;
    }

}


/*----------------------------------------
CAPTCHA：サイト共通設定サブメニューを登録
----------------------------------------*/
function immf_add_captcha_settings_page() {

    add_submenu_page(
        'edit.php?post_type=im_mail_form',
        __(
            'CAPTCHA Settings',
            'im-mail-form'
        ),
        __(
            'CAPTCHA Settings',
            'im-mail-form'
        ),
        'manage_options',
        immf_captcha_settings_page_slug(),
        'immf_render_captcha_settings_page',
        4
    );

}

add_action(
    'admin_menu',
    'immf_add_captcha_settings_page'
);


/*----------------------------------------
CAPTCHA：設定画面専用のスタイル読み込み

includes/admin-assets.php は既存の未コミット変更が残っている
ため変更しない。このページのフック名（im_mail_form_page_接頭辞）
はadmin-assets.php側の判定対象に含まれておらず読み込まれない
ため、同じハンドル・同じCSSファイル・同じ依存関係で個別に
読み込む（二重登録になっても`wp_enqueue_style()`は同一ハンドルを
上書きするだけで無害）。共有ヘッダーの巨大ロゴ崩れを防ぐ。
----------------------------------------*/
function immf_enqueue_captcha_settings_page_assets($hook) {

    if (
        $hook !== 'im_mail_form_page_'
            . immf_captcha_settings_page_slug()
    ) {
        return;
    }

    $style_path = IMMF_PATH
        . 'assets/css/admin/form-editor.css';

    wp_enqueue_style(
        'im-mail-form-admin',
        IMMF_URL
            . 'assets/css/admin/form-editor.css',
        ['dashicons'],
        file_exists($style_path)
            ? filemtime($style_path)
            : IMMF_VERSION
    );

}

add_action(
    'admin_enqueue_scripts',
    'immf_enqueue_captcha_settings_page_assets'
);


/*----------------------------------------
CAPTCHA：サイト共通設定を保存

シークレットキーは空欄のまま保存すると既存値を維持し、明示的な
削除チェックボックスが選択された場合のみ空にする（保存画面には
既存のシークレット値そのものを出力しない）。
----------------------------------------*/
function immf_save_captcha_settings() {

    if (
        !isset($_POST['immf_captcha_settings_nonce'])
    ) {
        return;
    }

    if (!current_user_can('manage_options')) {
        return;
    }

    if (
        !wp_verify_nonce(
            sanitize_text_field(
                wp_unslash(
                    $_POST['immf_captcha_settings_nonce']
                )
            ),
            'immf_save_captcha_settings'
        )
    ) {
        return;
    }

    $options = immf_get_captcha_options();

    /*----------------------------------------
    Turnstile
    ----------------------------------------*/
    $turnstile_site_input = sanitize_text_field(
        wp_unslash(
            $_POST['immf_turnstile_site'] ?? ''
        )
    );

    $turnstile_secret_input = trim(
        sanitize_text_field(
            wp_unslash(
                $_POST['immf_turnstile_secret'] ?? ''
            )
        )
    );

    $turnstile_test_key_rejected =
        immf_captcha_is_official_turnstile_test_sitekey(
            $turnstile_site_input
        ) &&
        !immf_captcha_turnstile_test_keys_allowed();

    if ($turnstile_test_key_rejected) {

        set_transient(
            'immf_captcha_turnstile_test_key_rejected_'
                . get_current_user_id(),
            true,
            30
        );

    } else {

        $options['turnstile_site'] = $turnstile_site_input;

        if ($turnstile_secret_input !== '') {

            $options['turnstile_secret'] =
                $turnstile_secret_input;

        } elseif (
            !empty($_POST['immf_turnstile_secret_delete'])
        ) {

            $options['turnstile_secret'] = '';
        }
    }

    $options['turnstile_theme'] =
        immf_sanitize_captcha_theme(
            wp_unslash(
                $_POST['immf_turnstile_theme'] ?? ''
            ),
            ['light', 'dark']
        );

    /*----------------------------------------
    reCAPTCHA v2
    ----------------------------------------*/
    $options['recaptcha_v2_site'] = sanitize_text_field(
        wp_unslash(
            $_POST['immf_recaptcha_v2_site'] ?? ''
        )
    );

    $recaptcha_v2_secret_input = trim(
        sanitize_text_field(
            wp_unslash(
                $_POST['immf_recaptcha_v2_secret'] ?? ''
            )
        )
    );

    if ($recaptcha_v2_secret_input !== '') {

        $options['recaptcha_v2_secret'] =
            $recaptcha_v2_secret_input;

    } elseif (
        !empty($_POST['immf_recaptcha_v2_secret_delete'])
    ) {

        $options['recaptcha_v2_secret'] = '';
    }

    $options['recaptcha_v2_theme'] =
        immf_sanitize_captcha_theme(
            wp_unslash(
                $_POST['immf_recaptcha_v2_theme'] ?? ''
            ),
            ['light', 'dark']
        );

    /*----------------------------------------
    reCAPTCHA v3
    ----------------------------------------*/
    $options['recaptcha_v3_site'] = sanitize_text_field(
        wp_unslash(
            $_POST['immf_recaptcha_v3_site'] ?? ''
        )
    );

    $recaptcha_v3_secret_input = trim(
        sanitize_text_field(
            wp_unslash(
                $_POST['immf_recaptcha_v3_secret'] ?? ''
            )
        )
    );

    if ($recaptcha_v3_secret_input !== '') {

        $options['recaptcha_v3_secret'] =
            $recaptcha_v3_secret_input;

    } elseif (
        !empty($_POST['immf_recaptcha_v3_secret_delete'])
    ) {

        $options['recaptcha_v3_secret'] = '';
    }

    $options['recaptcha_v3_threshold'] =
        immf_validate_captcha_threshold(
            isset($_POST['immf_recaptcha_v3_threshold'])
                ? wp_unslash(
                    $_POST['immf_recaptcha_v3_threshold']
                )
                : null,
            $options['recaptcha_v3_threshold']
        );

    update_option(
        immf_captcha_option_name(),
        $options
    );

    set_transient(
        'immf_captcha_settings_saved_'
            . get_current_user_id(),
        true,
        30
    );

    wp_safe_redirect(
        immf_get_captcha_settings_page_url()
    );

    exit;

}

add_action(
    'admin_init',
    'immf_save_captcha_settings'
);


/*----------------------------------------
CAPTCHA：サイト共通設定画面を表示
----------------------------------------*/
function immf_render_captcha_settings_page() {

    if (!current_user_can('manage_options')) {
        wp_die(
            esc_html__(
                'You do not have permission to access this page.',
                'im-mail-form'
            )
        );
    }

    $options = immf_get_captcha_options();

    $saved = get_transient(
        'immf_captcha_settings_saved_'
            . get_current_user_id()
    );

    if ($saved) {

        delete_transient(
            'immf_captcha_settings_saved_'
                . get_current_user_id()
        );
    }

    $turnstile_test_key_rejected = get_transient(
        'immf_captcha_turnstile_test_key_rejected_'
            . get_current_user_id()
    );

    if ($turnstile_test_key_rejected) {

        delete_transient(
            'immf_captcha_turnstile_test_key_rejected_'
                . get_current_user_id()
        );
    }

    $turnstile_test_key_not_allowed =
        immf_captcha_is_official_turnstile_test_sitekey(
            $options['turnstile_site']
        ) &&
        !immf_captcha_turnstile_test_keys_allowed();

    ?>

    <div class="wrap">

        <?php immf_render_admin_header(); ?>

        <h1>
            <?php
            esc_html_e(
                'CAPTCHA Settings',
                'im-mail-form'
            );
            ?>
        </h1>

        <p>
            <?php
            esc_html_e(
                'Configure the site-wide keys for each CAPTCHA provider. Each form can then choose which provider to use in its General Settings.',
                'im-mail-form'
            );
            ?>
        </p>

        <?php if ($saved) : ?>

            <div class="notice notice-success is-dismissible">
                <p>
                    <?php
                    esc_html_e(
                        'CAPTCHA settings saved.',
                        'im-mail-form'
                    );
                    ?>
                </p>
            </div>

        <?php endif; ?>

        <?php if (
            $turnstile_test_key_rejected ||
            $turnstile_test_key_not_allowed
        ) : ?>

            <div class="notice notice-error">
                <p>
                    <?php
                    esc_html_e(
                        'Cloudflare Turnstile test keys can only be used in local or development environments. Use production keys for this environment.',
                        'im-mail-form'
                    );
                    ?>
                </p>
            </div>

        <?php endif; ?>

        <form
            method="post"
            action="<?php echo esc_url(
                immf_get_captcha_settings_page_url()
            ); ?>"
        >

            <?php
            wp_nonce_field(
                'immf_save_captcha_settings',
                'immf_captcha_settings_nonce'
            );
            ?>

            <h2>
                <?php
                esc_html_e(
                    'Cloudflare Turnstile',
                    'im-mail-form'
                );
                ?>
            </h2>

            <table class="form-table" role="presentation">
                <tbody>

                    <tr>
                        <th scope="row">
                            <label for="immf-turnstile-site">
                                <?php
                                esc_html_e(
                                    'Site Key',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="immf-turnstile-site"
                                name="immf_turnstile_site"
                                value="<?php echo esc_attr(
                                    $options['turnstile_site']
                                ); ?>"
                                class="regular-text"
                            >
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="immf-turnstile-secret">
                                <?php
                                esc_html_e(
                                    'Secret Key',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="password"
                                id="immf-turnstile-secret"
                                name="immf_turnstile_secret"
                                value=""
                                class="regular-text"
                                autocomplete="off"
                                placeholder="<?php echo esc_attr(
                                    $options['turnstile_secret'] !== ''
                                        ? __(
                                            'Leave blank to keep the saved secret',
                                            'im-mail-form'
                                        )
                                        : __(
                                            'Not set',
                                            'im-mail-form'
                                        )
                                ); ?>"
                            >

                            <p class="description">
                                <?php if ($options['turnstile_secret'] !== '') : ?>
                                    <?php
                                    esc_html_e(
                                        'A secret key is currently saved.',
                                        'im-mail-form'
                                    );
                                    ?>
                                    <label>
                                        <input
                                            type="checkbox"
                                            name="immf_turnstile_secret_delete"
                                            value="1"
                                        >
                                        <?php
                                        esc_html_e(
                                            'Delete the saved secret key',
                                            'im-mail-form'
                                        );
                                        ?>
                                    </label>
                                <?php else : ?>
                                    <?php
                                    esc_html_e(
                                        'No secret key is saved yet.',
                                        'im-mail-form'
                                    );
                                    ?>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="immf-turnstile-theme">
                                <?php
                                esc_html_e(
                                    'Widget Theme',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <select
                                id="immf-turnstile-theme"
                                name="immf_turnstile_theme"
                            >
                                <?php foreach (
                                    [
                                        'light' => __(
                                            'Light',
                                            'im-mail-form'
                                        ),
                                        'dark'  => __(
                                            'Dark',
                                            'im-mail-form'
                                        ),
                                    ] as $theme_key => $theme_label
                                ) : ?>
                                    <option
                                        value="<?php echo esc_attr($theme_key); ?>"
                                        <?php selected(
                                            $options['turnstile_theme'],
                                            $theme_key
                                        ); ?>
                                    >
                                        <?php echo esc_html($theme_label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                </tbody>
            </table>

            <h2>
                <?php
                esc_html_e(
                    'Google reCAPTCHA v2',
                    'im-mail-form'
                );
                ?>
            </h2>

            <table class="form-table" role="presentation">
                <tbody>

                    <tr>
                        <th scope="row">
                            <label for="immf-recaptcha-v2-site">
                                <?php
                                esc_html_e(
                                    'Site Key',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="immf-recaptcha-v2-site"
                                name="immf_recaptcha_v2_site"
                                value="<?php echo esc_attr(
                                    $options['recaptcha_v2_site']
                                ); ?>"
                                class="regular-text"
                            >
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="immf-recaptcha-v2-secret">
                                <?php
                                esc_html_e(
                                    'Secret Key',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="password"
                                id="immf-recaptcha-v2-secret"
                                name="immf_recaptcha_v2_secret"
                                value=""
                                class="regular-text"
                                autocomplete="off"
                                placeholder="<?php echo esc_attr(
                                    $options['recaptcha_v2_secret'] !== ''
                                        ? __(
                                            'Leave blank to keep the saved secret',
                                            'im-mail-form'
                                        )
                                        : __(
                                            'Not set',
                                            'im-mail-form'
                                        )
                                ); ?>"
                            >

                            <p class="description">
                                <?php if ($options['recaptcha_v2_secret'] !== '') : ?>
                                    <?php
                                    esc_html_e(
                                        'A secret key is currently saved.',
                                        'im-mail-form'
                                    );
                                    ?>
                                    <label>
                                        <input
                                            type="checkbox"
                                            name="immf_recaptcha_v2_secret_delete"
                                            value="1"
                                        >
                                        <?php
                                        esc_html_e(
                                            'Delete the saved secret key',
                                            'im-mail-form'
                                        );
                                        ?>
                                    </label>
                                <?php else : ?>
                                    <?php
                                    esc_html_e(
                                        'No secret key is saved yet.',
                                        'im-mail-form'
                                    );
                                    ?>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="immf-recaptcha-v2-theme">
                                <?php
                                esc_html_e(
                                    'Widget Theme',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <select
                                id="immf-recaptcha-v2-theme"
                                name="immf_recaptcha_v2_theme"
                            >
                                <?php foreach (
                                    [
                                        'light' => __(
                                            'Light',
                                            'im-mail-form'
                                        ),
                                        'dark'  => __(
                                            'Dark',
                                            'im-mail-form'
                                        ),
                                    ] as $theme_key => $theme_label
                                ) : ?>
                                    <option
                                        value="<?php echo esc_attr($theme_key); ?>"
                                        <?php selected(
                                            $options['recaptcha_v2_theme'],
                                            $theme_key
                                        ); ?>
                                    >
                                        <?php echo esc_html($theme_label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                </tbody>
            </table>

            <h2>
                <?php
                esc_html_e(
                    'Google reCAPTCHA v3',
                    'im-mail-form'
                );
                ?>
            </h2>

            <table class="form-table" role="presentation">
                <tbody>

                    <tr>
                        <th scope="row">
                            <label for="immf-recaptcha-v3-site">
                                <?php
                                esc_html_e(
                                    'Site Key',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="immf-recaptcha-v3-site"
                                name="immf_recaptcha_v3_site"
                                value="<?php echo esc_attr(
                                    $options['recaptcha_v3_site']
                                ); ?>"
                                class="regular-text"
                            >
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="immf-recaptcha-v3-secret">
                                <?php
                                esc_html_e(
                                    'Secret Key',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="password"
                                id="immf-recaptcha-v3-secret"
                                name="immf_recaptcha_v3_secret"
                                value=""
                                class="regular-text"
                                autocomplete="off"
                                placeholder="<?php echo esc_attr(
                                    $options['recaptcha_v3_secret'] !== ''
                                        ? __(
                                            'Leave blank to keep the saved secret',
                                            'im-mail-form'
                                        )
                                        : __(
                                            'Not set',
                                            'im-mail-form'
                                        )
                                ); ?>"
                            >

                            <p class="description">
                                <?php if ($options['recaptcha_v3_secret'] !== '') : ?>
                                    <?php
                                    esc_html_e(
                                        'A secret key is currently saved.',
                                        'im-mail-form'
                                    );
                                    ?>
                                    <label>
                                        <input
                                            type="checkbox"
                                            name="immf_recaptcha_v3_secret_delete"
                                            value="1"
                                        >
                                        <?php
                                        esc_html_e(
                                            'Delete the saved secret key',
                                            'im-mail-form'
                                        );
                                        ?>
                                    </label>
                                <?php else : ?>
                                    <?php
                                    esc_html_e(
                                        'No secret key is saved yet.',
                                        'im-mail-form'
                                    );
                                    ?>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="immf-recaptcha-v3-threshold">
                                <?php
                                esc_html_e(
                                    'Score Threshold',
                                    'im-mail-form'
                                );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="number"
                                id="immf-recaptcha-v3-threshold"
                                name="immf_recaptcha_v3_threshold"
                                value="<?php echo esc_attr(
                                    $options['recaptcha_v3_threshold']
                                ); ?>"
                                class="small-text"
                                step="0.1"
                                min="0"
                                max="1"
                            >

                            <p class="description">
                                <?php
                                esc_html_e(
                                    'Submissions scoring below this value (0.0–1.0) are rejected. Default: 0.5.',
                                    'im-mail-form'
                                );
                                ?>
                            </p>
                        </td>
                    </tr>

                </tbody>
            </table>

            <?php
            submit_button(
                __(
                    'Save CAPTCHA Settings',
                    'im-mail-form'
                )
            );
            ?>

        </form>

    </div>

    <?php
}


/*----------------------------------------
CAPTCHA：フォームごとのメタボックスを登録
----------------------------------------*/
function immf_add_captcha_meta_box() {

    add_meta_box(
        'im_mail_form_captcha',
        __(
            'CAPTCHA',
            'im-mail-form'
        ),
        'immf_captcha_meta_box_callback',
        'im_mail_form',
        'side',
        'default'
    );

}

add_action(
    'add_meta_boxes',
    'immf_add_captcha_meta_box'
);


/*----------------------------------------
CAPTCHA：フォームごとのメタボックス表示

現在選択中のプロバイダーは、鍵が削除されて利用不可になっても
選択状態と警告表示を維持する（サーバー側の検証は失敗させる）。
まだ選択されていない利用不可のプロバイダーは選べないよう
無効化する。
----------------------------------------*/
function immf_captcha_meta_box_callback($post) {

    wp_nonce_field(
        'immf_save_captcha_settings_meta',
        'im_mail_form_captcha_nonce'
    );

    $provider = immf_get_form_captcha_provider(
        $post->ID
    );

    $provider_labels =
        immf_captcha_provider_labels();

    ?>

    <p>
        <?php
        esc_html_e(
            'Choose a spam protection provider for this form.',
            'im-mail-form'
        );
        ?>
    </p>

    <?php if ($provider === 'invalid') : ?>

        <p class="im-mail-form-admin__required im-mail-form-captcha__warning">
            <?php
            esc_html_e(
                'The saved CAPTCHA provider is invalid. Submissions are blocked until you select a valid provider.',
                'im-mail-form'
            );
            ?>
        </p>

    <?php endif; ?>

    <?php foreach ($provider_labels as $provider_key => $provider_label) :

        $is_available =
            immf_captcha_provider_available(
                $provider_key
            );

        $is_disabled =
            !$is_available &&
            $provider !== $provider_key;

        ?>

        <p>
            <label>
                <input
                    type="radio"
                    name="im_mail_form_captcha_provider"
                    value="<?php echo esc_attr($provider_key); ?>"
                    <?php checked($provider, $provider_key); ?>
                    <?php disabled($is_disabled); ?>
                >
                <?php echo esc_html($provider_label); ?>
            </label>

            <?php if (
                $provider_key !== 'none' &&
                !$is_available
            ) : ?>
                <br>
                <span class="im-mail-form-admin__required im-mail-form-captcha__warning">
                    <?php
                    esc_html_e(
                        'Not configured. This provider will block submissions until keys are added.',
                        'im-mail-form'
                    );
                    ?>
                </span>
            <?php endif; ?>
        </p>

    <?php endforeach; ?>

    <p>
        <a
            href="<?php echo esc_url(
                immf_get_captcha_settings_page_url()
            ); ?>"
        >
            <?php
            esc_html_e(
                'Manage CAPTCHA keys',
                'im-mail-form'
            );
            ?>
        </a>
    </p>

    <?php
}


/*----------------------------------------
CAPTCHA：フォームごとの選択プロバイダーを保存

送信されたプロバイダーが未対応・空の場合（無効化された選択肢が
提出されない場合を含む）は、既存の保存値をそのまま維持する。
----------------------------------------*/
function immf_save_contact_form_captcha($post_id) {

    if (!immf_can_save($post_id)) {
        return;
    }

    if (
        !isset($_POST['im_mail_form_captcha_nonce']) ||
        !wp_verify_nonce(
            sanitize_text_field(
                wp_unslash(
                    $_POST['im_mail_form_captcha_nonce']
                )
            ),
            'immf_save_captcha_settings_meta'
        )
    ) {
        return;
    }

    $current_provider = immf_get_form_captcha_provider(
        $post_id
    );

    $submitted_provider = isset(
        $_POST['im_mail_form_captcha_provider']
    )
        ? sanitize_key(
            wp_unslash(
                $_POST['im_mail_form_captcha_provider']
            )
        )
        : '';

    /*
    * 送信された値は、既知のプロバイダーであり、かつ
    * 「none」または「現在保存されている値と同じ」または
    * 「サイト共通設定で実際に利用可能」のいずれかを満たす
    * 場合にのみ採用する。利用不可のプロバイダーへ切り替えようと
    * する（悪意あるPOSTを含む）試みは、現在の保存値を維持する
    * ことで拒否する。ただし、既に選択済みの値が後から鍵削除で
    * 利用不可になった場合は、その値を再送されたときに限り
    * 維持できる（フォールクローズは検証側が担う）。
    */
    $provider = $current_provider;

    if (
        in_array(
            $submitted_provider,
            immf_captcha_allowed_providers(),
            true
        ) &&
        (
            $submitted_provider === 'none' ||
            $submitted_provider === $current_provider ||
            immf_captcha_provider_available($submitted_provider)
        )
    ) {
        $provider = $submitted_provider;
    }

    update_post_meta(
        $post_id,
        'immf_captcha_provider',
        $provider
    );

}

add_action(
    'save_post_im_mail_form',
    'immf_save_contact_form_captcha'
);


/*----------------------------------------
CAPTCHA：フロントエンドで必要になったプロバイダーを記録

ショートコード描画中にウィジェットを出力したプロバイダーだけを
記録する。'none'のみのページでは何も記録されず、外部スクリプトは
一切読み込まれない。
----------------------------------------*/
function immf_captcha_mark_provider_needed($provider) {

    global $immf_captcha_needed_providers;

    if (!is_array($immf_captcha_needed_providers)) {
        $immf_captcha_needed_providers = [];
    }

    if (
        !in_array(
            $provider,
            $immf_captcha_needed_providers,
            true
        )
    ) {
        $immf_captcha_needed_providers[] = $provider;
    }

}


/*----------------------------------------
CAPTCHA：フロントエンドで必要になったプロバイダー一覧を取得
----------------------------------------*/
function immf_captcha_get_needed_providers() {

    global $immf_captcha_needed_providers;

    return is_array($immf_captcha_needed_providers)
        ? $immf_captcha_needed_providers
        : [];

}


/*----------------------------------------
CAPTCHA：フォームの最終送信ボタン直前に出力するウィジェット

プロバイダーが'none'、または鍵未設定で利用不可の場合は何も
出力しない（利用不可のまま選択されているフォームは、送信時に
サーバー側の検証で必ず失敗する＝フォールクローズ）。
----------------------------------------*/
function immf_render_form_captcha_widget($post_id) {

    $provider = immf_get_form_captcha_provider(
        $post_id
    );

    if ($provider === 'none') {
        return;
    }

    if (!immf_captcha_provider_available($provider)) {
        return;
    }

    immf_captcha_mark_provider_needed($provider);

    $options = immf_get_captcha_options();

    $expected_action = immf_captcha_expected_action(
        $post_id
    );

    $widget_id =
        'im-mail-form-captcha-widget-'
        . absint($post_id)
        . '-'
        . wp_unique_id();

    ?>

    <div
        class="im-mail-form__captcha im-mail-form__captcha--<?php echo esc_attr($provider); ?>"
        data-im-mail-form-captcha
        data-provider="<?php echo esc_attr($provider); ?>"
        data-post-id="<?php echo esc_attr($post_id); ?>"
        data-action="<?php echo esc_attr($expected_action); ?>"

        <?php if ($provider === 'turnstile') : ?>
            data-sitekey="<?php echo esc_attr(
                $options['turnstile_site']
            ); ?>"
            data-theme="<?php echo esc_attr(
                $options['turnstile_theme']
            ); ?>"
        <?php elseif ($provider === 'recaptcha_v2') : ?>
            data-sitekey="<?php echo esc_attr(
                $options['recaptcha_v2_site']
            ); ?>"
            data-theme="<?php echo esc_attr(
                $options['recaptcha_v2_theme']
            ); ?>"
        <?php elseif ($provider === 'recaptcha_v3') : ?>
            data-sitekey="<?php echo esc_attr(
                $options['recaptcha_v3_site']
            ); ?>"
        <?php endif; ?>
    >

        <div
            class="im-mail-form__captcha-widget"
            id="<?php echo esc_attr($widget_id); ?>"
            data-im-mail-form-captcha-widget
        ></div>

        <input
            type="hidden"
            name="im_mail_form_captcha_token[<?php echo esc_attr($post_id); ?>]"
            value=""
            data-im-mail-form-captcha-token
        >

    </div>

    <?php
}


/*----------------------------------------
CAPTCHA：フロントエンド用JS・CSS・外部スクリプトを出力

実際にウィジェットが描画されたページでのみ読み込む。Cloudflare・
Googleの外部スクリプトはページ内でそれぞれ1本のみ読み込み、
v2とv3はGoogleの1本を共有する。
----------------------------------------*/
function immf_print_captcha_frontend_assets() {

    $providers = immf_captcha_get_needed_providers();

    if (empty($providers)) {
        return;
    }

    $needs_turnstile = in_array(
        'turnstile',
        $providers,
        true
    );

    $needs_google =
        in_array('recaptcha_v2', $providers, true) ||
        in_array('recaptcha_v3', $providers, true);

    $script_path = IMMF_PATH
        . 'assets/js/frontend/captcha.js';

    $script_version = file_exists($script_path)
        ? filemtime($script_path)
        : IMMF_VERSION;

    /*
    * WordPress 6.3以降のscript_argsは、in_footer・strategyを
    * 配列で受け付ける。'defer'を使ってもDOM順の実行順は保たれる
    * ため、外部スクリプトが読み込まれるより前に、コールバック
    * 関数を定義するこちらのスクリプトが必ず先に実行される。
    */
    $script_args = [
        'in_footer' => true,
        'strategy'  => 'defer',
    ];

    wp_enqueue_script(
        'im-mail-form-captcha',
        IMMF_URL . 'assets/js/frontend/captcha.js',
        [],
        $script_version,
        $script_args
    );

    $print_handles = ['im-mail-form-captcha'];

    if ($needs_turnstile) {

        wp_enqueue_script(
            'im-mail-form-captcha-turnstile-api',
            'https://challenges.cloudflare.com/turnstile/v0/api.js'
                . '?onload=immfCaptchaTurnstileOnload&render=explicit',
            ['im-mail-form-captcha'],
            null,
            $script_args
        );

        $print_handles[] =
            'im-mail-form-captcha-turnstile-api';
    }

    if ($needs_google) {

        wp_enqueue_script(
            'im-mail-form-captcha-recaptcha-api',
            'https://www.google.com/recaptcha/api.js'
                . '?onload=immfCaptchaGoogleOnload&render=explicit',
            ['im-mail-form-captcha'],
            null,
            $script_args
        );

        $print_handles[] =
            'im-mail-form-captcha-recaptcha-api';
    }

    $style_path = IMMF_PATH
        . 'assets/css/frontend/captcha.css';

    wp_enqueue_style(
        'im-mail-form-captcha',
        IMMF_URL . 'assets/css/frontend/captcha.css',
        [],
        file_exists($style_path)
            ? filemtime($style_path)
            : IMMF_VERSION
    );

    /*
    * ショートコードはコンテンツ描画時点（wp_headより後）に
    * 実行されるため、通常のwp_head用スタイル出力には間に合わない。
    * フッターでこのタイミングまでにキューへ積んだハンドルだけを
    * 明示的に出力する。
    */
    wp_print_scripts($print_handles);

    wp_print_styles(['im-mail-form-captcha']);

}

add_action(
    'wp_footer',
    'immf_print_captcha_frontend_assets',
    20
);
