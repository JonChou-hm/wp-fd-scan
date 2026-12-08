<?php

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_Review_Notice
{
    private static $instance = null;

    public static function instance()
    {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        add_action('admin_notices', [$this, 'render_notice']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_dominopost_dismiss_review', [$this, 'ajax_dismiss_review']);
    }

    public function enqueue_assets()
    {
        // Enqueue jQuery just in case
        wp_enqueue_script('jquery');
    }

    public function render_notice()
    {
        // Check if user has dismissed it forever
        if (get_option('dominopost_review_dismissed_forever')) {
            return;
        }

        // Check if user has asked to be reminded later (7 days)
        $remind_later = get_transient('dominopost_review_remind_later');
        if ($remind_later) {
            return;
        }

        // Only show to users who can install plugins
        if (!current_user_can('install_plugins')) {
            return;
        }

        // Modern UI HTML & CSS
        ?>
        <div id="dominopost-review-notice" class="notice notice-info is-dismissible" style="display: none;">
            <div class="dominopost-review-container">
                <div class="dominopost-review-icon">
                    <span class="dashicons dashicons-star-filled"></span>
                    <span class="dashicons dashicons-star-filled"></span>
                    <span class="dashicons dashicons-star-filled"></span>
                    <span class="dashicons dashicons-star-filled"></span>
                    <span class="dashicons dashicons-star-filled"></span>
                </div>
                <div class="dominopost-review-content">
                    <h3>Are you enjoying DominoPost - Advanced Post Editor?</h3>
                    <p>
                        We're thrilled to see you using DominoPost! If our plugin has helped speed up your workflow and save you time, 
                        would you consider taking a brief moment to leave a positive review? 
                        <br><br>
                        <strong>Good reviews keep us highly motivated to deliver exciting new features and fast updates!</strong>
                    </p>
                    <div class="dominopost-review-actions">
                        <a href="https://wordpress.org/plugins/dominopost-advanced-post-editor/#reviews" target="_blank" class="dominopost-btn dominopost-btn-primary" id="dominopost-review-now">
                            <span class="dashicons dashicons-external"></span> Yes, Review Now!
                        </a>
                        <button type="button" class="dominopost-btn dominopost-btn-secondary" id="dominopost-remind-later">
                            Remind Me Later
                        </button>
                        <button type="button" class="dominopost-btn dominopost-btn-tertiary" id="dominopost-already-did">
                            I already did!
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <style>
            #dominopost-review-notice {
                border-left-color: #8b5cf6;
                background: linear-gradient(135deg, #f5f3ff 0%, #ffffff 100%);
                padding: 0;
                display: block !important;
                border-radius: 8px;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
                overflow: hidden;
                margin-top: 20px;
                margin-bottom: 20px;
                border: 1px solid #e2e8f0;
                border-left: 4px solid #8b5cf6;
            }
            .dominopost-review-container {
                display: flex;
                align-items: center;
                padding: 24px;
                gap: 24px;
            }
            .dominopost-review-icon {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                background: #8b5cf6;
                padding: 20px;
                border-radius: 16px;
                color: #fff;
                box-shadow: 0 10px 15px -3px rgba(139, 92, 246, 0.3);
                min-width: 100px;
                text-align: center;
            }
            .dominopost-review-icon .dashicons {
                font-size: 24px;
                width: 24px;
                height: 24px;
                margin: 2px 0;
            }
            .dominopost-review-content h3 {
                margin: 0 0 10px 0;
                font-size: 18px;
                color: #1e293b;
                font-weight: 700;
            }
            .dominopost-review-content p {
                margin: 0 0 16px 0;
                color: #475569;
                font-size: 14px;
                line-height: 1.6;
                max-width: 800px;
            }
            .dominopost-review-content strong {
                color: #334155;
            }
            .dominopost-review-actions {
                display: flex;
                gap: 12px;
                flex-wrap: wrap;
            }
            .dominopost-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                padding: 8px 16px;
                border-radius: 6px;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
                transition: all 0.2s ease;
                text-decoration: none;
                border: none;
            }
            .dominopost-btn .dashicons {
                font-size: 16px;
                width: 16px;
                height: 16px;
            }
            .dominopost-btn-primary {
                background: #8b5cf6;
                color: #ffffff !important;
                box-shadow: 0 4px 6px -1px rgba(139, 92, 246, 0.4);
            }
            .dominopost-btn-primary:hover {
                background: #7c3aed;
                transform: translateY(-1px);
                box-shadow: 0 6px 8px -1px rgba(139, 92, 246, 0.5);
            }
            .dominopost-btn-secondary {
                background: #f1f5f9;
                color: #475569;
                border: 1px solid #cbd5e1;
            }
            .dominopost-btn-secondary:hover {
                background: #e2e8f0;
                color: #1e293b;
            }
            .dominopost-btn-tertiary {
                background: transparent;
                color: #64748b;
            }
            .dominopost-btn-tertiary:hover {
                color: #ef4444;
                text-decoration: underline;
            }

            @media (max-width: 768px) {
                .dominopost-review-container {
                    flex-direction: column;
                    text-align: center;
                }
                .dominopost-review-icon {
                    flex-direction: row;
                    padding: 12px 20px;
                }
                .dominopost-review-icon .dashicons {
                    margin: 0 4px;
                }
                .dominopost-review-actions {
                    justify-content: center;
                }
            }
        </style>

        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var noticeEl = document.getElementById('dominopost-review-notice');
                if (!noticeEl) return;

                function dismissReviewNotice(action) {
                    noticeEl.style.transition = 'opacity 0.3s ease';
                    noticeEl.style.opacity = '0';
                    setTimeout(function() {
                        noticeEl.style.setProperty('display', 'none', 'important');
                    }, 300);
                    
                    var formData = new FormData();
                    formData.append('action', 'dominopost_dismiss_review');
                    formData.append('dismiss_action', action);
                    formData.append('nonce', '<?php echo wp_create_nonce("dominopost_review_nonce"); ?>');

                    fetch(window.ajaxurl, {
                        method: 'POST',
                        body: formData
                    });
                }

                var btnReview = document.getElementById('dominopost-review-now');
                if (btnReview) {
                    btnReview.addEventListener('click', function(e) {
                        dismissReviewNotice('forever');
                    });
                }

                var btnRemind = document.getElementById('dominopost-remind-later');
                if (btnRemind) {
                    btnRemind.addEventListener('click', function(e) {
                        e.preventDefault();
                        dismissReviewNotice('later');
                    });
                }

                var btnAlready = document.getElementById('dominopost-already-did');
                if (btnAlready) {
                    btnAlready.addEventListener('click', function(e) {
                        e.preventDefault();
                        dismissReviewNotice('forever');
                    });
                }

                // Handle the default WP dismiss 'X' button
                document.addEventListener('click', function(e) {
                    if (e.target && e.target.closest && e.target.closest('#dominopost-review-notice .notice-dismiss')) {
                        dismissReviewNotice('later');
                    }
                });
            });
        </script>
        <?php
    }

    public function ajax_dismiss_review()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost_review_nonce')) {
            wp_send_json_error('Invalid nonce');
        }

        $action = isset($_POST['dismiss_action']) ? sanitize_text_field($_POST['dismiss_action']) : '';

        if ($action === 'forever') {
            update_option('dominopost_review_dismissed_forever', true);
        } elseif ($action === 'later') {
            set_transient('dominopost_review_remind_later', true, 7 * DAY_IN_SECONDS);
        }

        wp_send_json_success();
    }
}
