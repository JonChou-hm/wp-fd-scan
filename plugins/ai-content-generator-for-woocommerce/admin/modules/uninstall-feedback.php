<?php
if (!defined('ABSPATH')) {
    exit;
}

class Wtai_Uninstall_Feedback //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
{
    protected $api_url = 'https://feedback.webtoffee.com/wp-json/aicontentgenerator/v1/uninstall';
    protected $current_version = WTOFE_AI_VERSION;
    protected $auth_key = 'aicontentgenerator_uninstall_1234#';
    protected $plugin_id = 'aicontentgenerator';

    public function __construct()
    {
        add_action('admin_footer', [$this, 'deactivate_scripts']);
        add_action('wp_ajax_wtai_submit_uninstall_reason', [$this, 'send_uninstall_reason']);
        add_filter('plugin_action_links_' . WTOFE_AI_PLUGIN_BASENAME, [$this, 'plugin_action_links']);
    }

    public function plugin_action_links($links)
    {
        if (isset($links['deactivate'])) {
            $links['deactivate'] = str_replace(
                '<a',
                '<a class="wtai-deactivate-link"',
                $links['deactivate']
            );
        }
        return $links;
    }

    private function get_uninstall_reasons()
    {
        return [
            [
                'id' => 'could-not-understand',
                'text' => __('I couldn\'t understand how to use the plugin', 'ai-content-generator-for-woocommerce'),
                'type' => 'textarea',
                'placeholder' => __('What part was confusing?', 'ai-content-generator-for-woocommerce')
            ],

            [
                'id' => 'ai-generation-issues',
                'text' => __('AI content generation issues', 'ai-content-generator-for-woocommerce'),
                'type' => 'main_reason',
                'sub_reason' => [
                    [
                        'id' => 'image-generation-failed',
                        'text' => __('Image generation is not working', 'ai-content-generator-for-woocommerce'),
                        'type' => 'textarea',
                        'placeholder' => __('What error did you see?', 'ai-content-generator-for-woocommerce'),
                    ],
                    [
                        'id' => 'text-generation-low-quality',
                        'text' => __('Generated descriptions are not good enough', 'ai-content-generator-for-woocommerce'),
                        'type' => 'textarea',
                        'placeholder' => __('What was missing or incorrect?', 'ai-content-generator-for-woocommerce'),
                    ],
                    [
                        'id' => 'slow-api-response',
                        'text' => __('AI responses are too slow', 'ai-content-generator-for-woocommerce'),
                        'type' => 'textarea',
                        'placeholder' => __('How slow was it?', 'ai-content-generator-for-woocommerce'),
                    ],
                    [
                        'id' => 'api-key-issues',
                        'text' => __('OpenAI API key issues', 'ai-content-generator-for-woocommerce'),
                        'type' => 'text',
                        'placeholder' => __('Describe the issue', 'ai-content-generator-for-woocommerce'),
                    ],
                ]
            ],

            [
                'id' => 'missing-features',
                'text' => __('Missing features I need', 'ai-content-generator-for-woocommerce'),
                'type' => 'main_reason',
                'sub_reason' => [
                    [
                        'id' => 'missing-tone-options',
                        'text' => __('Need more content tone options', 'ai-content-generator-for-woocommerce'),
                        'type' => 'text',
                        'placeholder' => __('Which tones do you need?', 'ai-content-generator-for-woocommerce'),
                    ],
                    [
                        'id' => 'missing-control-over-output',
                        'text' => __('Need more control over AI output', 'ai-content-generator-for-woocommerce'),
                        'type' => 'textarea',
                        'placeholder' => __('What controls are missing?', 'ai-content-generator-for-woocommerce'),
                    ],
                    [
                        'id' => 'missing-bulk-generation',
                        'text' => __('Need bulk generation features', 'ai-content-generator-for-woocommerce'),
                        'type' => 'text',
                        'placeholder' => __('Describe your workflow', 'ai-content-generator-for-woocommerce'),
                    ],
                ]
            ],

            [
                'id' => 'openai-costs',
                'text' => __('OpenAI API costs are too high', 'ai-content-generator-for-woocommerce'),
                'type' => 'textarea',
                'placeholder' => __('What pricing issue did you face?', 'ai-content-generator-for-woocommerce')
            ],

            [
                'id' => 'found-alternative',
                'text' => __('I found a better plugin or service', 'ai-content-generator-for-woocommerce'),
                'type' => 'text',
                'placeholder' => __('Which alternative?', 'ai-content-generator-for-woocommerce')
            ],

            [
                'id' => 'temporary-use',
                'text' => __('I only needed it temporarily', 'ai-content-generator-for-woocommerce'),
                'type' => '',
                'placeholder' => ''
            ],

            [
                'id' => 'compatibility-issues',
                'text' => __('Compatibility issues with my site', 'ai-content-generator-for-woocommerce'),
                'type' => 'main_reason',
                'sub_reason' => [
                    [
                        'id' => 'theme-conflict',
                        'text' => __('Theme conflict', 'ai-content-generator-for-woocommerce'),
                        'type' => 'textarea',
                        'placeholder' => __('Which theme?', 'ai-content-generator-for-woocommerce'),
                    ],
                    [
                        'id' => 'plugin-conflict',
                        'text' => __('Conflict with another plugin', 'ai-content-generator-for-woocommerce'),
                        'type' => 'text',
                        'placeholder' => __('Which plugin?', 'ai-content-generator-for-woocommerce'),
                    ],
                    [
                        'id' => 'woocommerce-issue',
                        'text' => __('WooCommerce related issues', 'ai-content-generator-for-woocommerce'),
                        'type' => 'textarea',
                        'placeholder' => __('Describe the issue', 'ai-content-generator-for-woocommerce'),
                    ],
                ]
            ],

            [
                'id' => 'other',
                'text' => __('Other', 'ai-content-generator-for-woocommerce'),
                'type' => 'textarea',
                'placeholder' => __('Please tell us more', 'ai-content-generator-for-woocommerce')
            ],
        ];
    }

    public function deactivate_scripts()
    {
        global $pagenow;

        if ($pagenow !== 'plugins.php') {
            return;
        }

        $reasons = $this->get_uninstall_reasons();
        $nonce = wp_create_nonce('wtai_nonce');
        ?>
        <div class="wtai-modal" id="wtai-modal">
            <div class="wtai-modal-wrap">
                <div class="wtai-modal-header">
                    <h3><?php esc_html_e('If you have a moment, please tell us why you are deactivating:', 'ai-content-generator-for-woocommerce'); ?></h3>
                </div>

                <div class="wtai-modal-body">
                    <ul class="reasons">
                        <?php foreach ($reasons as $reason): ?>
                            <li data-type="<?php echo esc_attr($reason['type']); ?>"
                                data-placeholder="<?php echo esc_attr($reason['placeholder'] ?? ''); ?>">
                                <label>
                                    <input type="radio" name="selected-reason"
                                           value="<?php echo esc_attr($reason['id']); ?>">
                                    <?php echo esc_html($reason['text']); ?>
                                </label>

                                <?php if ($reason['type'] === 'main_reason'): ?>
                                    <ul class="sub_reasons" data-parent="<?php echo esc_attr($reason['id']); ?>">
                                        <?php foreach ($reason['sub_reason'] as $sub): ?>
                                            <li data-type="<?php echo esc_attr($sub['type']); ?>"
                                                data-placeholder="<?php echo esc_attr($sub['placeholder']); ?>">
                                                <label>
                                                    <input type="radio" name="selected-sub-reason"
                                                           value="<?php echo esc_attr($sub['id']); ?>">
                                                    <?php echo esc_html($sub['text']); ?>
                                                </label>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <hr>

                    <label>
                        <input class="wtai-contact-me" type="checkbox" id="wtai_contact_me">
                        <?php esc_html_e('WebToffee can contact me about this feedback.', 'ai-content-generator-for-woocommerce'); ?>
                    </label>

                    <div class="wtai-email-wrap" id="wtai_email_wrap" style="display:none;">
                        <input type="email" id="wtai_email"
                               placeholder="<?php esc_attr_e('Enter email', 'ai-content-generator-for-woocommerce'); ?>">
                        <div id="wtai_email_error" style="color:red; display:none;"></div>
                    </div>
                    <br>
                    <label>
                        <input type="checkbox" id="wtai_delete_settings">
                        <?php esc_html_e('Delete all plugin data', 'ai-content-generator-for-woocommerce'); ?>
                    </label>
                </div>
                <div class="wtai-policy">
                    <?php esc_html_e("We do not collect any personal data when you submit this form. It's your feedback that we value.", 'ai-content-generator-for-woocommerce'); ?>
                    <a href="https://www.webtoffee.com/privacy-policy/" target="_blank">
                        <?php esc_html_e('Privacy Policy', 'ai-content-generator-for-woocommerce'); ?>
                    </a>
                </div>
                <div class="wtai-modal-footer">
                    <button class="button-primary wtai-submit"><?php esc_html_e('Submit & Deactivate', 'ai-content-generator-for-woocommerce'); ?></button>
                    <button class="button wtai-cancel"><?php esc_html_e('Cancel', 'ai-content-generator-for-woocommerce'); ?></button>
                    <a href="#" class="wtai-skip"><?php esc_html_e('I rather wouldn\'t say', 'ai-content-generator-for-woocommerce'); ?></a>
                </div>
            </div>
        </div>
        <style>
            .wtai-modal {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(0,0,0,0.55);
                z-index: 99999;
            }

            .wtai-modal.active {
                display: block;
            }

            .wtai-modal-wrap {
                width: 50%;
                max-width: 92%;
                background: #fff;
                margin: 8% auto;
                border-radius: 6px;
                overflow: hidden;
                box-shadow: 0 10px 40px rgba(0,0,0,0.25);
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto;
            }

            .wtai-modal-header {
                padding: 18px 22px;
                border-bottom: 1px solid #eee;
            }

            .wtai-modal-header h3 {
                margin: 0;
                font-size: 15px;
                font-weight: 600;
            }

            .wtai-modal-body {
                padding: 18px 22px;
                max-height: 420px;
                overflow-y: auto;
            }

            .wtai-modal-body ul.reasons {
                margin: 0;
                padding: 0;
                list-style: none;
            }

            .wtai-modal-body li {
                margin-bottom: 10px;
            }

            .wtai-modal-body label {
                font-size: 13px;
                line-height: 1.4;
            }

            .sub_reasons {
                margin: 8px 0 0 18px;
                display: none;
            }

            .reason-input {
                margin-top: 8px;
            }

            .wtai-email-wrap {
                margin-top: 8px;
            }

            .reason-input input,
            .reason-input textarea, 
            .wtai-email-wrap input {
                width: 95%;
                padding: 8px;
                border: 1px solid #ddd;
                border-radius: 4px;
                font-size: 13px;
            }

            .wtai-modal-footer {
                padding: 14px 22px;
                border-top: 1px solid #eee;
                display: flex;
                gap: 10px;
                align-items: center;
            }

            .wtai-modal-footer .button-primary {
                background: #2d6cdf;
            }

            .wtai-skip {
                margin-left: auto;
                color: #666;
            }

            .wtai-policy {
                font-size: 11px;
                color: #888;    
                margin-top: 15px;
                line-height: 1.4;
                padding: 10px;
            }

            .wtai-policy a {
                color: #4b9cc3;
                text-decoration: none;
            }
        </style>


<script type="text/javascript">
    var wtaiData = <?php echo wp_json_encode( array( 'nonce' => $nonce ) ); ?>;
    (function ($) {
        $(function () {

            var modal = $('#wtai-modal');
            var deactivateLink = '';

            /**
             * Open modal on deactivate click
             */
            $('#the-list').on('click', 'a.wtai-deactivate-link', function (e) {
                e.preventDefault();
                modal.addClass('active');
                deactivateLink = $(this).attr('href');
                modal.find('.wtai-skip').attr('href', deactivateLink);
                modal.find('.wtai-skip').attr('data-href', deactivateLink);
                modal.find('input[type="radio"]:checked').prop('checked', false);
                modal.find('.reason-input').remove();
                modal.find('.sub_reasons').hide();
            });

            /**
             * Cancel button
             */
            modal.on('click', '.wtai-cancel', function (e) {
                e.preventDefault();
                modal.removeClass('active');
            });

            /**
             * Toggle email field
             */
            $('#wtai_contact_me').on('change', function () {
                if ($(this).is(':checked')) {
                    $('#wtai_email_wrap').slideDown();
                } else {
                    $('#wtai_email_wrap').slideUp();
                    $('#wtai_email').val('');
                    $('#wtai_email_error').hide();
                }
            });

            /**
             * Radio + sub reason + textarea logic
             */
            modal.on('click', 'input[type="radio"]', function () {
                var reason_id = $(this).val();
                var parent = $(this).parents('li:first');
                var inputType = parent.data('type');

                modal.find('.reason-input').remove();

                if ($(this).attr('name') == 'selected-reason') {
                    modal.find('.sub_reasons').hide();
                }

                if (inputType == 'main_reason') {
                    modal.find('.sub_reasons[data-parent="' + reason_id + '"]').show();
                    modal.find('.sub_reasons[data-parent="' + reason_id + '"] input[type="radio"]:checked').trigger('click');
                } else {
                    var inputPlaceholder = parent.data('placeholder'),
                        reasonInputHtml = '<div class="reason-input">' + (('text' === inputType) ? '<input type="text" class="input-text wtai-reason-input" size="40" />' : '<textarea class="wtai-reason-input" rows="5" cols="45"></textarea>') + '</div>';

                    if (inputType !== '') {
                        parent.append($(reasonInputHtml));
                        parent.find('input, textarea').attr('placeholder', inputPlaceholder).focus();
                    }
                }
            });

            /**
             * Submit feedback + deactivate
             */
            modal.on('click', '.wtai-submit', function (e) {
                e.preventDefault();

                var button = $(this);
                if (button.hasClass('disabled')) {
                    return;
                }

                var reason_id = 'none';
                var reason_info = '';
                var $radio = $('input[type="radio"][name="selected-reason"]:checked', modal);

                if ($radio.length > 0) {
                    reason_id = $radio.val();
                    var $selected_reason = $radio.parents('li:first');

                    if ($selected_reason.attr('data-type') == 'main_reason') {
                        var sub_reason = $selected_reason.find('.sub_reasons');
                        var sub_reason_input = sub_reason.find('input[type="radio"][name="selected-sub-reason"]:checked');
                        if (sub_reason_input.length > 0) {
                            reason_id += ' | ' + sub_reason_input.val();
                            var sub_reason_info_input = sub_reason_input.parents('li:first').find('textarea, input[type="text"]');
                            if (sub_reason_info_input.length > 0) {
                                reason_info = $.trim(sub_reason_info_input.val());
                            }
                        }
                    } else {
                        var reason_info_input = $selected_reason.find('textarea, input[type="text"]');
                        if (reason_info_input.length > 0) {
                            reason_info = $.trim(reason_info_input.val());
                        }
                    }
                }

                // Email validation
                var emailCheckbox = $('#wtai_contact_me');
                var emailField = $('#wtai_email');
                var emailError = $('#wtai_email_error');
                emailError.hide();

                if (emailCheckbox.is(':checked')) {
                    var emailVal = emailField.val();
                    var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailVal || !emailPattern.test(emailVal)) {
                        emailError.text('<?php echo esc_js( __( 'Please enter a valid email address.', 'ai-content-generator-for-woocommerce' ) ); ?>').show();
                        emailField.focus();
                        return;
                    }
                }

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'wtai_submit_uninstall_reason',
                        _wpnonce: wtaiData.nonce,
                        reason_id: reason_id,
                        reason_info: reason_info,
                        user_email: $('#wtai_contact_me').is(':checked') ? $('#wtai_email').val() : ''
                    },
                    beforeSend: function () {
                        button.addClass('disabled');
                        button.text('Processing...');
                    },
                    complete: function () {
                        window.location.href = deactivateLink;
                    }
                });
            });

        });
    }(jQuery));
</script>        

<?php
    }

    public function send_uninstall_reason()
    {
        check_ajax_referer('wtai_nonce');

        global $wpdb;
        $data = [
            'plugin' =>$this->plugin_id,
            'auth' =>$this->auth_key,
            'reason_id' => sanitize_text_field( wp_unslash( $_POST['reason_id']   ?? '' ) ),
            'reason_info' => sanitize_text_field( wp_unslash( $_POST['reason_info'] ?? '' ) ),
            'user_email'  => sanitize_email( wp_unslash( $_POST['user_email']       ?? '' ) ),
            'date' => gmdate("M d, Y h:i:s A"),
            'url' => '',
            'software' => isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '',
            'php_version' => phpversion(),
            'mysql_version' => $wpdb->db_version(),
            'wp_version' => get_bloginfo('version'),
            'wc_version' => (!class_exists( 'WooCommerce' )) ? '' : WC()->version,
            'locale' => get_locale(),
            'languages' => implode( ",", get_available_languages() ),
            'theme' => wp_get_theme()->get('Name'),
            'multisite' => is_multisite() ? 'Yes' : 'No',
            'aicontentgenerator_version' =>$this->current_version,
        ];

        if (!empty($this->api_url)) {
           $abcd = wp_remote_post($this->api_url, [
                'body'     => $data,
                'blocking' => false,
            ]);
        }

        wp_send_json_success();
    }
}

new Wtai_Uninstall_Feedback();