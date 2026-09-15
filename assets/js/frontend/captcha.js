(() => {
    'use strict';

    const WRAPPER_SELECTOR = '[data-im-mail-form-captcha]';
    const WIDGET_SELECTOR = '[data-im-mail-form-captcha-widget]';
    const TOKEN_SELECTOR = '[data-im-mail-form-captcha-token]';

    const turnstileWrappers = [];
    const recaptchaV2Wrappers = [];
    const recaptchaV3Wrappers = [];

    /*----------------------------------------
    ページ内のウィジェットラッパーを収集

    同じラッパーを二重に扱わないよう、収集済みフラグを立てる。
    ----------------------------------------*/
    const collectWrappers = () => {

        document.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {

            if (wrapper.dataset.immfCaptchaCollected === '1') {
                return;
            }

            wrapper.dataset.immfCaptchaCollected = '1';

            const provider = wrapper.dataset.provider;

            if (provider === 'turnstile') {

                turnstileWrappers.push(wrapper);

            } else if (provider === 'recaptcha_v2') {

                recaptchaV2Wrappers.push(wrapper);

            } else if (provider === 'recaptcha_v3') {

                recaptchaV3Wrappers.push(wrapper);
                bindRecaptchaV3Submit(wrapper);
            }

        });

    };

    /*----------------------------------------
    Cloudflare Turnstileウィジェットを描画
    ----------------------------------------*/
    const renderTurnstileWidgets = () => {

        if (
            typeof window.turnstile === 'undefined' ||
            typeof window.turnstile.render !== 'function'
        ) {
            return;
        }

        turnstileWrappers.forEach((wrapper) => {

            if (wrapper.dataset.immfCaptchaRendered === '1') {
                return;
            }

            const widgetElement =
                wrapper.querySelector(WIDGET_SELECTOR);

            const tokenField =
                wrapper.querySelector(TOKEN_SELECTOR);

            if (!widgetElement || !tokenField) {
                return;
            }

            wrapper.dataset.immfCaptchaRendered = '1';

            const widgetId = window.turnstile.render(widgetElement, {
                sitekey: wrapper.dataset.sitekey || '',
                theme: wrapper.dataset.theme || 'light',
                action: wrapper.dataset.action || '',
                callback: (token) => {
                    tokenField.value = token;
                },
                'error-callback': () => {
                    tokenField.value = '';
                },
                'expired-callback': () => {
                    tokenField.value = '';
                },
            });

            wrapper.dataset.immfCaptchaWidgetId = widgetId;

            bindTurnstileSubmitSync(wrapper, widgetId, tokenField);

        });

    };

    /*----------------------------------------
    Cloudflare Turnstile：フォームの最終送信（確認画面を使わない
    直接送信、または確認画面での action=submit）の直前にのみ、
    そのウィジェット専用の隠しトークン欄をgetResponse()の値へ
    同期する

    確認画面のaction=confirmや戻る/編集のaction=back（つまり
    im_mail_form_action !== 'submit'）では同期せずそのまま返す
    ―― この時点ではまだ最終送信ではないため、トークンを
    書き換えない。submitterやactionが取得できない場合は、
    安全側として通常送信の同期を維持する。

    callbackによる同期を主としつつ、この同期は送信直前の保険。
    送信を横取り・再送信することはなく、preventDefault()も
    呼ばない。ウィジェットIDはこのラッパーがrender()で受け取った
    ものだけを参照するため、同一ページに複数フォームがあっても
    別フォームのウィジェットを参照することはない。
    ----------------------------------------*/
    const bindTurnstileSubmitSync = (wrapper, widgetId, tokenField) => {

        const form = wrapper.closest('form');

        if (!form) {
            return;
        }

        form.addEventListener('submit', (event) => {

            const submitter = event.submitter;

            if (
                submitter &&
                submitter.name === 'im_mail_form_action' &&
                submitter.value !== 'submit'
            ) {
                return;
            }

            if (
                typeof window.turnstile === 'undefined' ||
                typeof window.turnstile.getResponse !== 'function'
            ) {
                return;
            }

            tokenField.value =
                window.turnstile.getResponse(widgetId) || '';

        });

    };

    /*----------------------------------------
    Google reCAPTCHA v2ウィジェットを描画（チェックボックス）
    ----------------------------------------*/
    const renderRecaptchaV2Widgets = () => {

        if (
            typeof window.grecaptcha === 'undefined' ||
            typeof window.grecaptcha.render !== 'function'
        ) {
            return;
        }

        recaptchaV2Wrappers.forEach((wrapper) => {

            if (wrapper.dataset.immfCaptchaRendered === '1') {
                return;
            }

            const widgetElement =
                wrapper.querySelector(WIDGET_SELECTOR);

            const tokenField =
                wrapper.querySelector(TOKEN_SELECTOR);

            if (!widgetElement || !tokenField) {
                return;
            }

            wrapper.dataset.immfCaptchaRendered = '1';

            window.grecaptcha.render(widgetElement, {
                sitekey: wrapper.dataset.sitekey || '',
                theme: wrapper.dataset.theme || 'light',
                callback: (token) => {
                    tokenField.value = token;
                },
                'error-callback': () => {
                    tokenField.value = '';
                },
                'expired-callback': () => {
                    tokenField.value = '';
                },
            });

        });

    };

    /*----------------------------------------
    Google reCAPTCHA v3ウィジェットを描画（invisible）

    Googleの公式FAQに沿い、v3もrender()で明示的に描画し
    （size: 'invisible'、想定するaction、callback/error-callback/
    expired-callbackを指定）、戻り値のwidget（client）IDを
    保持する。トークンはexecute()の戻り値（Promise）ではなく、
    このcallbackを通じて受け取る。

    フォーム状態（pending, bypass, submitter）はwrapperに
    保持し、submitイベントとcallbackで共有する。
    ----------------------------------------*/
    const renderRecaptchaV3Widgets = () => {

        if (
            typeof window.grecaptcha === 'undefined' ||
            typeof window.grecaptcha.render !== 'function'
        ) {
            return;
        }

        recaptchaV3Wrappers.forEach((wrapper) => {

            if (wrapper.dataset.immfCaptchaRendered === '1') {
                return;
            }

            const widgetElement =
                wrapper.querySelector(WIDGET_SELECTOR);

            const tokenField =
                wrapper.querySelector(TOKEN_SELECTOR);

            const form = wrapper.closest('form');

            if (!widgetElement || !tokenField || !form) {
                return;
            }

            wrapper.dataset.immfCaptchaRendered = '1';

            // Store form state per wrapper to share between event listener and callback
            wrapper.__immfFormState = {
                pending: false,
                bypass: false,
                submitter: null,
            };

            const widgetId = window.grecaptcha.render(widgetElement, {
                sitekey: wrapper.dataset.sitekey || '',
                size: 'invisible',
                action: wrapper.dataset.action || 'submit',
                callback: (token) => {

                    tokenField.value = token;

                    if (wrapper.__immfFormState.pending) {
                        wrapper.__immfFormState.pending = false;

                        const submitter = wrapper.__immfFormState.submitter;

                        wrapper.__immfFormState.submitter = null;
                        wrapper.__immfFormState.bypass = true;

                        // requestSubmit preserves the original submit button's
                        // name/value and re-enters the listener once. The
                        // one-shot bypass above lets that submission continue.
                        if (typeof form.requestSubmit === 'function') {
                            form.requestSubmit(submitter || undefined);
                            return;
                        }

                        // Older-browser fallback: native submit() does not
                        // include submitter data, so mirror it in a hidden
                        // field before submitting.
                        if (submitter && submitter.name) {
                            const submitterField = document.createElement('input');

                            submitterField.type = 'hidden';
                            submitterField.name = submitter.name;
                            submitterField.value = submitter.value;
                            form.appendChild(submitterField);
                        } else {
                            wrapper.__immfFormState.bypass = false;
                        }

                        form.submit();
                    }

                },
                'error-callback': () => {
                    tokenField.value = '';
                    wrapper.__immfFormState.pending = false;
                },
                'expired-callback': () => {
                    tokenField.value = '';
                },
            });

            // grecaptcha.render() returns a numeric widget (client) ID.
            wrapper.dataset.immfCaptchaWidgetId = String(widgetId);

        });

    };

    /*----------------------------------------
    reCAPTCHA v3：フォームの実際の送信をインターセプトし、
    送信のたびにexecute(widgetId)で新しいトークンを取得してから
    再送信する

    サイトキーではなく、render()が返したwidget（client）IDを
    execute()へ渡す。form.submit()はブラウザネイティブの送信で
    'submit'イベントを再発火させないため、このハンドラー自身を
    再帰的に呼び出すことはない。

    確認画面の「戻る」ボタンはそのまま通常送信させる。
    token取得後の再送信は1回だけbypassし、requestSubmit対応環境
    では元の送信ボタンの名前・値を保持する。
    ----------------------------------------*/
    const bindRecaptchaV3Submit = (wrapper) => {

        const form = wrapper.closest('form');

        if (!form) {
            return;
        }

        form.addEventListener('submit', (event) => {

            // CAPTCHA取得後のrequestSubmit()だけを一度通過させる。
            if (wrapper.__immfFormState && wrapper.__immfFormState.bypass) {
                wrapper.__immfFormState.bypass = false;
                return;
            }

            const widgetId = wrapper.dataset.immfCaptchaWidgetId;

            if (
                typeof window.grecaptcha === 'undefined' ||
                typeof window.grecaptcha.execute !== 'function' ||
                typeof widgetId === 'undefined'
            ) {
                // ウィジェット未準備。サーバー側のフォールクローズ
                // 検証に委ね、素通りさせる。
                return;
            }

            const submitter = event.submitter;

            // 確認画面の「戻る」ボタンをチェック
            // im_mail_form_action=back の場合はCAPTCHAをバイパス
            if (
                submitter &&
                submitter.name === 'im_mail_form_action' &&
                submitter.value === 'back'
            ) {
                return;
            }

            event.preventDefault();

            if (wrapper.__immfFormState && wrapper.__immfFormState.pending) {
                return;
            }

            if (wrapper.__immfFormState) {
                wrapper.__immfFormState.pending = true;
                wrapper.__immfFormState.submitter = submitter;
            }

            window.grecaptcha.execute(Number(widgetId));

        });

    };

    /*----------------------------------------
    Cloudflare / Googleスクリプトの読み込み完了コールバック

    グローバル関数名は固定・単一だが、複数フォーム・複数
    プロバイダーが混在してもラッパー単位で描画するため衝突しない。
    ----------------------------------------*/
    window.immfCaptchaTurnstileOnload = () => {
        renderTurnstileWidgets();
    };

    window.immfCaptchaGoogleOnload = () => {
        renderRecaptchaV2Widgets();
        renderRecaptchaV3Widgets();
    };

    const init = () => {

        collectWrappers();

        // 外部スクリプトがこのスクリプトより先に読み込み済みの場合に備える
        renderTurnstileWidgets();
        renderRecaptchaV2Widgets();
        renderRecaptchaV3Widgets();

    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
