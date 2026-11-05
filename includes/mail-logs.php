<?php

if (!defined('ABSPATH')) {
    exit;
}

/*----------------------------------------
メール送信履歴テーブル名を取得
----------------------------------------*/
function immf_mail_logs_table_name() {

    global $wpdb;

    return $wpdb->prefix . 'im_mail_form_logs';

}


/*----------------------------------------
メール送信履歴テーブルが実在するか確認
----------------------------------------*/
function immf_mail_logs_table_exists() {

    global $wpdb;

    $table_name = immf_mail_logs_table_name();

    // テーブルの実在確認のための直接クエリ。テーブル名はesc_like()で
    // ワイルドカード文字をエスケープした上でプレースホルダーへ渡す。
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $found_table_name = $wpdb->get_var(
        $wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $wpdb->esc_like($table_name)
        )
    );

    return $found_table_name === $table_name;

}


/*----------------------------------------
メール送信履歴テーブルの必須schemaを確認
----------------------------------------*/
function immf_mail_logs_schema_ready() {

    global $wpdb;

    if (!immf_mail_logs_table_exists()) {
        return false;
    }

    $table_name = immf_mail_logs_table_name();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verifying plugin-owned schema after dbDelta().
    $columns = $wpdb->get_col(
        "SHOW COLUMNS FROM {$table_name}"
    );

    if (
        !is_array($columns) ||
        !in_array('submission_id', $columns, true) ||
        !in_array('inquiry_number', $columns, true) ||
        !in_array('admin_error_code', $columns, true) ||
        !in_array('reply_error_code', $columns, true)
    ) {
        return false;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verifying plugin-owned schema after dbDelta().
    $indexes = $wpdb->get_results(
        "SHOW INDEX FROM {$table_name} WHERE Key_name = 'submission_id'",
        ARRAY_A
    );

    return is_array($indexes) &&
        count($indexes) === 1 &&
        (int) ($indexes[0]['Non_unique'] ?? 1) === 0;

}


/*----------------------------------------
メール送信履歴テーブルを作成・更新
----------------------------------------*/
function immf_create_mail_logs_table() {

    global $wpdb;

    $table_name = immf_mail_logs_table_name();

    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        submission_id char(36) DEFAULT NULL,
        inquiry_number varchar(32) NOT NULL DEFAULT '',
        form_post_id bigint(20) unsigned NOT NULL,
        form_title varchar(255) NOT NULL DEFAULT '',
        form_id varchar(191) NOT NULL DEFAULT '',
        sent_at_gmt datetime NOT NULL,
        ip_address varchar(45) NOT NULL DEFAULT '',
        admin_status varchar(20) NOT NULL DEFAULT '',
        admin_error_code varchar(32) NOT NULL DEFAULT '',
        admin_to varchar(255) NOT NULL DEFAULT '',
        admin_cc text NOT NULL,
        admin_bcc text NOT NULL,
        reply_status varchar(20) NOT NULL DEFAULT '',
        reply_error_code varchar(32) NOT NULL DEFAULT '',
        reply_skip_reason varchar(20) NOT NULL DEFAULT '',
        reply_to varchar(255) NOT NULL DEFAULT '',
        reply_bcc text NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY submission_id (submission_id),
        KEY sent_at_gmt (sent_at_gmt),
        KEY inquiry_number (inquiry_number),
        KEY form_post_id (form_post_id),
        KEY form_id (form_id)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta($sql);

    /*
    * テーブルの実在を確認できた場合だけDBバージョンを更新します。
    * 作成・更新に失敗した場合はバージョンを進めず、次回の
    * plugins_loadedで再度dbDelta()を試みられるようにします。
    */
    if (!immf_mail_logs_schema_ready()) {
        return false;
    }

    update_option(
        'immf_db_version',
        IMMF_DB_VERSION
    );

    return true;

}


/*----------------------------------------
90日削除Cronを未登録の場合だけ予約
----------------------------------------*/
function immf_schedule_mail_logs_cleanup_cron() {

    if (
        !wp_next_scheduled(
            'immf_cleanup_mail_logs'
        )
    ) {
        wp_schedule_event(
            time(),
            'daily',
            'immf_cleanup_mail_logs'
        );
    }

}


/*----------------------------------------
メール履歴削除ロックのoption名を取得
----------------------------------------*/
function immf_mail_logs_cleanup_lock_option_name() {

    return 'immf_mail_logs_cleanup_lock';

}


/*----------------------------------------
メール履歴削除に必要なInnoDB構成を確認
----------------------------------------*/
function immf_mail_logs_cleanup_supports_transactions() {

    global $wpdb;

    $required_tables = [
        $wpdb->options,
        immf_mail_logs_table_name(),
    ];

    try {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Engine verification must fail closed before cleanup.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT TABLE_NAME, ENGINE
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME IN (%s, %s)',
                $required_tables[0],
                $required_tables[1]
            ),
            ARRAY_A
        );
    } catch (\Throwable) {
        return false;
    }

    if (!is_array($rows) || count($rows) !== 2) {
        return false;
    }

    $engines = [];

    foreach ($rows as $row) {
        $table_name = is_string($row['TABLE_NAME'] ?? null)
            ? $row['TABLE_NAME']
            : '';
        $engine = is_string($row['ENGINE'] ?? null)
            ? strtolower($row['ENGINE'])
            : '';

        if (!in_array($table_name, $required_tables, true)) {
            return false;
        }

        $engines[$table_name] = $engine;
    }

    foreach ($required_tables as $table_name) {
        if (($engines[$table_name] ?? '') !== 'innodb') {
            return false;
        }
    }

    return true;

}


/*----------------------------------------
メール履歴削除ロックを原子的に取得
----------------------------------------*/
function immf_acquire_mail_logs_cleanup_lock() {

    global $wpdb;

    $option_name = immf_mail_logs_cleanup_lock_option_name();
    $owner = wp_generate_uuid4();
    $lock = [
        'owner'      => $owner,
        'expires_at' => time() + (10 * MINUTE_IN_SECONDS),
    ];

    if (add_option($option_name, $lock, '', false)) {
        return $owner;
    }

    $current_serialized = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT option_value FROM %i WHERE option_name = %s',
            $wpdb->options,
            $option_name
        )
    );

    if (!is_string($current_serialized)) {
        return false;
    }

    $current = maybe_unserialize($current_serialized);

    if (
        !is_array($current) ||
        !isset($current['expires_at']) ||
        (int) $current['expires_at'] > time()
    ) {
        return false;
    }

    $updated = $wpdb->query(
        $wpdb->prepare(
            'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
            $wpdb->options,
            maybe_serialize($lock),
            $option_name,
            $current_serialized
        )
    );

    wp_cache_delete($option_name, 'options');

    return $updated === 1
        ? $owner
        : false;

}


/*----------------------------------------
所有中のメール履歴削除ロックを更新
----------------------------------------*/
function immf_refresh_mail_logs_cleanup_lock($owner) {

    global $wpdb;

    if (!is_string($owner) || !wp_is_uuid($owner, 4)) {
        return false;
    }

    $option_name = immf_mail_logs_cleanup_lock_option_name();
    $current_serialized = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT option_value FROM %i WHERE option_name = %s FOR UPDATE',
            $wpdb->options,
            $option_name
        )
    );

    if (!is_string($current_serialized)) {
        return false;
    }

    $current = maybe_unserialize($current_serialized);

    if (
        !is_array($current) ||
        !hash_equals((string) ($current['owner'] ?? ''), $owner)
    ) {
        return false;
    }

    $current['expires_at'] = max(
        (int) ($current['expires_at'] ?? 0) + 1,
        time() + (10 * MINUTE_IN_SECONDS)
    );
    $updated = $wpdb->query(
        $wpdb->prepare(
            'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
            $wpdb->options,
            maybe_serialize($current),
            $option_name,
            $current_serialized
        )
    );

    wp_cache_delete($option_name, 'options');

    return $updated === 1;

}


/*----------------------------------------
所有中のメール履歴削除ロックだけを解放
----------------------------------------*/
function immf_release_mail_logs_cleanup_lock($owner) {

    global $wpdb;

    if (!is_string($owner) || !wp_is_uuid($owner, 4)) {
        return;
    }

    $option_name = immf_mail_logs_cleanup_lock_option_name();
    $current_serialized = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT option_value FROM %i WHERE option_name = %s',
            $wpdb->options,
            $option_name
        )
    );

    if (!is_string($current_serialized)) {
        return;
    }

    $current = maybe_unserialize($current_serialized);

    if (
        !is_array($current) ||
        !hash_equals((string) ($current['owner'] ?? ''), $owner)
    ) {
        return;
    }

    $wpdb->query(
        $wpdb->prepare(
            'DELETE FROM %i WHERE option_name = %s AND option_value = %s',
            $wpdb->options,
            $option_name,
            $current_serialized
        )
    );

    wp_cache_delete($option_name, 'options');

}


/*----------------------------------------
DBバージョンを確認し、必要な場合だけテーブルを更新
----------------------------------------*/
function immf_maybe_upgrade_mail_logs_db() {

    $installed_version = get_option(
        'immf_db_version',
        ''
    );

    if ($installed_version !== IMMF_DB_VERSION) {
        immf_create_mail_logs_table();
    }

    /*
    * DBバージョンが一致している場合でも、Cronの登録状態は
    * 毎回確認します。wp_next_scheduled()はcronオプション
    * （自動読み込み済み）を参照するだけの軽量な確認であり、
    * 何らかの理由でCronだけが失われた場合の自動復旧になります。
    */
    immf_schedule_mail_logs_cleanup_cron();

}

add_action(
    'plugins_loaded',
    'immf_maybe_upgrade_mail_logs_db'
);


/*----------------------------------------
現在のサイトにテーブル作成とCron予約を行う
----------------------------------------*/
function immf_activate_mail_logs_for_site() {

    immf_create_mail_logs_table();

    immf_schedule_mail_logs_cleanup_cron();

}


/*----------------------------------------
プラグイン有効化時の処理
----------------------------------------*/
function immf_activate_mail_logs($network_wide = false) {

    if (is_multisite() && $network_wide) {

        $site_ids = get_sites([
            'fields' => 'ids',
            'number' => 0,
        ]);

        foreach ($site_ids as $site_id) {

            switch_to_blog($site_id);

            immf_activate_mail_logs_for_site();

            restore_current_blog();
        }

        return;
    }

    immf_activate_mail_logs_for_site();

}


/*----------------------------------------
プラグイン無効化時の処理
----------------------------------------*/
function immf_deactivate_mail_logs($network_wide = false) {

    if (is_multisite() && $network_wide) {

        $site_ids = get_sites([
            'fields' => 'ids',
            'number' => 0,
        ]);

        foreach ($site_ids as $site_id) {

            switch_to_blog($site_id);

            wp_clear_scheduled_hook(
                'immf_cleanup_mail_logs'
            );

            wp_clear_scheduled_hook(
                'immf_continue_mail_logs_cleanup'
            );

            restore_current_blog();
        }

        return;
    }

    wp_clear_scheduled_hook(
        'immf_cleanup_mail_logs'
    );

    wp_clear_scheduled_hook(
        'immf_continue_mail_logs_cleanup'
    );

}


/*----------------------------------------
90日を超えたメール送信履歴を削除
----------------------------------------*/
function immf_cleanup_mail_logs() {

    global $wpdb;

    if (!immf_mail_logs_cleanup_supports_transactions()) {
        immf_report_mail_logs_cleanup_failure(
            'mail_history_cleanup_unsupported_engine'
        );
        return;
    }

    $lock_owner = immf_acquire_mail_logs_cleanup_lock();

    if ($lock_owner === false) {
        return;
    }

    $table_name = immf_mail_logs_table_name();

    $threshold_gmt = gmdate(
        'Y-m-d H:i:s',
        time() - (90 * DAY_IN_SECONDS)
    );

    $transaction_started = false;
    $transaction_committed = false;

    try {
        // Lock the option row and the bounded DELETE in one transaction.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $transaction_started = $wpdb->query('START TRANSACTION') !== false;

        if (!$transaction_started) {
            immf_report_mail_logs_cleanup_failure(
                'mail_history_cleanup_failed'
            );
            return;
        }

        /*
         * 期限切れロックを別workerが回収した後に古いworkerが復帰しても
         * 削除を続けないよう、option行をFOR UPDATEで固定した状態で所有権を
         * 再確認してleaseを更新します。期限切れ回収はcommitまで待機します。
         */
        if (!immf_refresh_mail_logs_cleanup_lock($lock_owner)) {
            return;
        }

        // 保存期間(90日)を超えた履歴を古い順に最大100件削除する直接クエリ。
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i
                WHERE sent_at_gmt < %s
                ORDER BY sent_at_gmt ASC, id ASC
                LIMIT 100",
                $table_name,
                $threshold_gmt
            )
        );

        if ($deleted === false) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query('ROLLBACK');
            $transaction_started = false;
            immf_report_mail_logs_cleanup_failure(
                'mail_history_cleanup_failed'
            );
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->query('COMMIT') === false) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query('ROLLBACK');
            $transaction_started = false;
            immf_report_mail_logs_cleanup_failure(
                'mail_history_cleanup_failed'
            );
            return;
        }

        $transaction_committed = true;

        if ($deleted !== 100) {
            return;
        }

        if (wp_next_scheduled('immf_continue_mail_logs_cleanup')) {
            return;
        }

        $scheduled = wp_schedule_single_event(
            time() + MINUTE_IN_SECONDS,
            'immf_continue_mail_logs_cleanup',
            [],
            true
        );

        if (is_wp_error($scheduled) || $scheduled !== true) {
            immf_report_mail_logs_cleanup_failure(
                'mail_history_cleanup_schedule_failed'
            );
        }
    } finally {
        if ($transaction_started && !$transaction_committed) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query('ROLLBACK');
        }
        immf_release_mail_logs_cleanup_lock($lock_owner);
    }

}

add_action(
    'immf_cleanup_mail_logs',
    'immf_cleanup_mail_logs'
);

add_action(
    'immf_continue_mail_logs_cleanup',
    'immf_cleanup_mail_logs'
);


/*----------------------------------------
メール送信履歴を1件保存
----------------------------------------*/
function immf_insert_mail_log($log_data) {

    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserting mail log data into the plugin's custom table.
    return $wpdb->insert(
        immf_mail_logs_table_name(),
        [
            'submission_id'     => isset($log_data['submission_id']) &&
                is_string($log_data['submission_id']) &&
                wp_is_uuid($log_data['submission_id'], 4)
                    ? $log_data['submission_id']
                    : null,
            'inquiry_number'    => sanitize_text_field(
                $log_data['inquiry_number'] ?? ''
            ),
            'form_post_id'      => absint(
                $log_data['form_post_id'] ?? 0
            ),
            'form_title'        => sanitize_text_field(
                $log_data['form_title'] ?? ''
            ),
            'form_id'           => sanitize_key(
                $log_data['form_id'] ?? ''
            ),
            'sent_at_gmt'       => sanitize_text_field(
                $log_data['sent_at_gmt'] ?? ''
            ),
            'ip_address'        => sanitize_text_field(
                $log_data['ip_address'] ?? ''
            ),
            'admin_status'      => sanitize_key(
                $log_data['admin_status'] ?? ''
            ),
            'admin_error_code'  => immf_sanitize_mail_error_code(
                $log_data['admin_error_code'] ?? ''
            ),
            'admin_to'          => sanitize_text_field(
                $log_data['admin_to'] ?? ''
            ),
            'admin_cc'          => sanitize_text_field(
                $log_data['admin_cc'] ?? ''
            ),
            'admin_bcc'         => sanitize_text_field(
                $log_data['admin_bcc'] ?? ''
            ),
            'reply_status'      => sanitize_key(
                $log_data['reply_status'] ?? ''
            ),
            'reply_error_code'  => immf_sanitize_mail_error_code(
                $log_data['reply_error_code'] ?? ''
            ),
            'reply_skip_reason' => sanitize_key(
                $log_data['reply_skip_reason'] ?? ''
            ),
            'reply_to'          => sanitize_text_field(
                $log_data['reply_to'] ?? ''
            ),
            'reply_bcc'         => sanitize_text_field(
                $log_data['reply_bcc'] ?? ''
            ),
        ],
        [
            '%s',
            '%s',
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
        ]
    ) !== false;

}


/*----------------------------------------
メール送信エラーコードを安全な固定値へ制限
----------------------------------------*/
function immf_sanitize_mail_error_code($error_code) {

    $error_code = is_string($error_code)
        ? sanitize_key($error_code)
        : '';

    return in_array(
        $error_code,
        [
            '',
            'wp_mail_false',
            'wp_mail_throwable',
        ],
        true
    )
        ? $error_code
        : '';

}


/*----------------------------------------
履歴保存失敗を機密情報なしでベストエフォート通知
----------------------------------------*/
function immf_report_mail_history_insert_failure(
    $submission_id,
    $form_post_id
) {

    $event = [
        'code'            => 'mail_history_insert_failed',
        'submission_id'   => is_string($submission_id) &&
            wp_is_uuid($submission_id, 4)
                ? $submission_id
                : '',
        'form_post_id'    => absint($form_post_id),
        'occurred_at_gmt' => gmdate('Y-m-d H:i:s'),
    ];

    try {
        do_action('immf_operational_error', $event);
    } catch (\Throwable) {
        // Operational reporting must never interrupt the submission flow.
    }

    try {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed code and non-secret identifiers only; DB logging is unavailable here.
        @error_log(
            sprintf(
                '[IM Mail Form] %s submission_id=%s form_post_id=%d',
                $event['code'],
                $event['submission_id'],
                $event['form_post_id']
            )
        );
    } catch (\Throwable) {
        // Logging failure is intentionally ignored.
    }

}


/*----------------------------------------
Add-on callback失敗を機密情報なしでベストエフォート通知
----------------------------------------*/
function immf_report_addon_callback_failure(
    $submission_id,
    $form_post_id
) {

    $event = [
        'code'            => 'addon_callback_throwable',
        'submission_id'   => is_string($submission_id) &&
            wp_is_uuid($submission_id, 4)
                ? $submission_id
                : '',
        'form_post_id'    => absint($form_post_id),
        'occurred_at_gmt' => gmdate('Y-m-d H:i:s'),
    ];

    try {
        do_action('immf_operational_error', $event);
    } catch (\Throwable) {
        // Operational reporting must never interrupt the submission flow.
    }

    try {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed code and non-secret identifiers only.
        @error_log(
            sprintf(
                '[IM Mail Form] %s submission_id=%s form_post_id=%d',
                $event['code'],
                $event['submission_id'],
                $event['form_post_id']
            )
        );
    } catch (\Throwable) {
        // Logging failure is intentionally ignored.
    }

}


/*----------------------------------------
履歴削除失敗を固定コードだけでベストエフォート通知
----------------------------------------*/
function immf_report_mail_logs_cleanup_failure($code) {

    if (
        !in_array(
            $code,
            [
                'mail_history_cleanup_failed',
                'mail_history_cleanup_schedule_failed',
                'mail_history_cleanup_unsupported_engine',
            ],
            true
        )
    ) {
        return;
    }

    $event = [
        'code'            => $code,
        'occurred_at_gmt' => gmdate('Y-m-d H:i:s'),
    ];

    try {
        do_action('immf_operational_error', $event);
    } catch (\Throwable) {
        // Operational reporting must never affect mail submission or cleanup.
    }

    try {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed non-secret code only.
        @error_log('[IM Mail Form] ' . $code);
    } catch (\Throwable) {
        // Logging failure is intentionally ignored.
    }

}


/*----------------------------------------
メール履歴を保存し、失敗時も送信処理を継続
----------------------------------------*/
function immf_save_mail_history_safely(
    $log_data,
    $submission_id,
    $form_post_id
) {

    try {
        $saved = immf_insert_mail_log($log_data);
    } catch (\Throwable) {
        $saved = false;
    }

    if (!$saved) {
        immf_report_mail_history_insert_failure(
            $submission_id,
            $form_post_id
        );
    }

    return $saved;

}


/*----------------------------------------
Submission IDでメール送信履歴を1件取得
----------------------------------------*/
function immf_get_mail_log_by_submission_id($submission_id) {

    global $wpdb;

    if (
        !is_string($submission_id) ||
        !wp_is_uuid($submission_id, 4)
    ) {
        return null;
    }

    $table_name = immf_mail_logs_table_name();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only lookup by the indexed shared submission identifier.
    $log = $wpdb->get_row(
        $wpdb->prepare(
            'SELECT * FROM %i WHERE submission_id = %s LIMIT 1',
            $table_name,
            $submission_id
        ),
        ARRAY_A
    );

    return is_array($log) ? $log : null;

}


/*----------------------------------------
メール送信履歴を新しい順に取得
----------------------------------------*/
function immf_get_mail_logs(
    $limit = 50,
    $offset = 0
) {

    global $wpdb;

    $table_name = immf_mail_logs_table_name();

    $limit = absint($limit);
    $offset = absint($offset);

    // 一覧取得のための直接クエリ。
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $logs = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM %i
            ORDER BY sent_at_gmt DESC, id DESC
            LIMIT %d OFFSET %d",
            $table_name,
            $limit,
            $offset
        ),
        ARRAY_A
    );

    if (!is_array($logs)) {
        return [];
    }

    return $logs;

}


/*----------------------------------------
メール送信履歴を1件取得
----------------------------------------*/
function immf_get_mail_log($id) {

    global $wpdb;

    $table_name = immf_mail_logs_table_name();

    $id = absint($id);

    if ($id === 0) {
        return null;
    }

    // 詳細画面用の1件取得のための直接クエリ。
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $log = $wpdb->get_row(
        $wpdb->prepare(
            'SELECT * FROM %i WHERE id = %d',
            $table_name,
            $id
        ),
        ARRAY_A
    );

    if (!is_array($log)) {
        return null;
    }

    return $log;

}


/*----------------------------------------
メール送信履歴の総件数を取得
----------------------------------------*/
function immf_get_mail_logs_count() {

    global $wpdb;

    $table_name = immf_mail_logs_table_name();

    // 総件数取得のための直接クエリ。
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $count = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT COUNT(*) FROM %i',
            $table_name
        )
    );

    return absint($count);

}
