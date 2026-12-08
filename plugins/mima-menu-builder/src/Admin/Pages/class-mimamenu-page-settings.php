<?php
if (!defined('ABSPATH')) exit;

class MimaMenu_Page_Settings {

    protected $currencies = [];
    protected $active_currencies = [];
    protected $default_lang = 'en';
    protected $category_names = [];
    protected $items = [];

    public function __construct() {
        $this->load_data();
    }

    private function load_data() {

        /** Active currencies */
        $this->active_currencies = get_option('mimamenu_active_currencies', ['USD']);
        if (empty($this->active_currencies) || !is_array($this->active_currencies)) {
            $this->active_currencies = ['USD'];
        }

        /** Load currencies list (JSON) */
        $this->currencies = json_decode(file_get_contents(MIMAMENU_PATH . 'assets/currencies.json'), true);
        if (!is_array($this->currencies)) {
            $this->currencies = [];
        }

        /** Load category names (legacy for now) */
        global $wpdb;
        $cat_table = $wpdb->prefix . 'mimamenu_categories';
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic database identifier is plugin-owned and sanitized before query execution. Direct query is required for plugin admin/order data. Direct query is required for plugin admin/order data and should not be cached. Dynamic table name belongs to this plugin and is built from $wpdb->prefix.
        $categories = $wpdb->get_results("SELECT * FROM $cat_table");

        foreach ($categories as $cat) {
            $this->category_names[$cat->id] = $cat->{'name_' . $this->default_lang} ?? 'Unnamed';
        }
    }

    public function render() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings tab parameter.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'hours';
        $allowed_tabs = ['hours'];
        if (!in_array($tab, $allowed_tabs, true)) {
            $tab = 'currencies';
        }

        $base_url = admin_url('admin.php?page=mimamenu_settings');
        ?>

        <div class="wrap">
            <div class="mimamenu-page-header">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__('Working Hours', 'mima-menu-builder'); ?></h1>
                    <p class="mimamenu-page-description"><?php echo esc_html__('Set opening hours, preparation time, and automatic order availability.', 'mima-menu-builder'); ?></p>
                </div>
            </div>
            <hr class="wp-header-end">

            <?php if ($tab === 'currencies'): ?>
            <div class="mimamenu-box" style="margin-top:16px;">
                <h1><?php echo esc_html__('Manage Menu Currencies', 'mima-menu-builder'); ?></h1>

            <form method="post" id="currency-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ezm_save_currencies">
                <?php wp_nonce_field('ezm_save_currencies'); ?>

                <label for="currency_select" style="margin-bottom:8px;display:block;"><strong>Active Currencies</strong></label>

                <div class="mimamenu-actions-row">
                    <select id="currency_select" class="mimamenu-select">
                        <option value="">Search or select a currency</option>
                        <?php foreach ($this->currencies as $code => $name): ?>
                            <option value="<?php echo esc_attr($code); ?>">
                                <?php echo esc_html("$code — $name"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="mimamenu-btn-primary" id="add_currency" disabled>Add</button>
                </div>

                <div id="active-currencies-list" style="margin-bottom:10px;">
                    <?php foreach ((array)$this->active_currencies as $currency): ?>
                        <div class="mimamenu-currency-row">
                        <span><?php $name = $this->currencies[$currency] ?? ''; echo esc_html(trim("$currency — $name", " —")); ?></span>
                            <input type="hidden" name="mimamenu_active_currencies[]" value="<?php echo esc_attr($currency); ?>">
                            <button type="button" class="mimamenu-btn-outline remove-currency-btn">Remove</button>
                        </div>
                    <?php endforeach; ?>
                </div>

                <span id="em-curr-save-status" class="em-inline-status" aria-live="polite" style="display:block;margin:6px 0 0;color:#6b7280;"></span>

                <div class="mimamenu-help-text" style="color:#70819b; font-size:12px; margin-top:6px; line-height:1.4;">
                    <?php echo esc_html__('Search, add, remove, or drag to reorder currencies. The first currency is the default.', 'mima-menu-builder'); ?>
                </div>

                <button type="submit" class="mimamenu-btn-green">Save Currencies</button>
            </form>
            </div>
            <?php endif; ?>

            <?php if ($tab === 'hours'): ?>
            <div class="mimamenu-box mimamenu-box-wide" style="margin-top:16px;">
                <h1><?php echo esc_html__('Working Hours', 'mima-menu-builder'); ?></h1>

            <?php
            $tz = MimaMenu_Working_Hours::get_timezone_string();
            $auto = (int) get_option('mimamenu_auto_open_close', 1);
            $hours = MimaMenu_Working_Hours::get_hours();
            $days = MimaMenu_Working_Hours::days_map();
            $today_key = MimaMenu_Working_Hours::current_day_key();
            $is_open_now = MimaMenu_Working_Hours::is_open_by_hours();
            ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ezm-hours-form" class="ezm-hours-form" data-mode="view">
                <input type="hidden" name="action" value="ezm_save_time_hours">
                <?php wp_nonce_field('ezm_save_time_hours'); ?>

                <div class="ezm-hours-top">
                    <div class="ezm-hours-top-left">
						<?php $prep_minutes = (int) get_option( 'mimamenu_preparation_time_minutes', 30 ); ?>
						<div style="margin-top:14px;">
							<label style="display:block;margin-bottom:6px;"><strong><?php echo esc_html__( 'Preparation time (minutes)', 'mima-menu-builder' ); ?></strong></label>
							<input
								type="number"
								name="mimamenu_prep_time_minutes"
								value="<?php echo esc_attr( $prep_minutes ); ?>"
								min="0"
								max="1440"
								step="1"
								class="mimamenu-input"
								style="max-width:220px;"
							/>
							<div class="mimamenu-help-text" style="margin-top:6px;">
								<?php echo esc_html__( 'Used to automatically move scheduled (pre-order) orders into Needs Action before their scheduled time.', 'mima-menu-builder' ); ?>
							</div>
						</div>
                    </div>

                    <div class="ezm-hours-top-right">
                        <div class="ezm-hours-now">
                            <span class="ezm-badge"><?php echo esc_html__('Today', 'mima-menu-builder'); ?></span>
                            <span class="ezm-pill <?php echo $is_open_now ? 'is-open' : 'is-closed'; ?>">
                                <?php echo esc_html($is_open_now ? __('Open', 'mima-menu-builder') : __('Closed', 'mima-menu-builder')); ?>
                            </span>
                        </div>

                        <div class="ezm-hours-editbar">
                            <button type="button" class="ezm-btn ezm-btn-danger" id="ezm-hours-edit-btn">
                                <?php echo esc_html__('Edit Working Hours', 'mima-menu-builder'); ?>
                            </button>
                            <button type="submit" class="ezm-btn ezm-btn-success" id="ezm-hours-save-btn" style="display:none;">
                                <?php echo esc_html__('Save', 'mima-menu-builder'); ?>
                            </button>

</div>

                        <label class="ezm-hours-auto">
                            <input type="checkbox" name="mimamenu_auto_open_close" value="1" <?php checked($auto, 1); ?> disabled />
                            <strong><?php echo esc_html__('Auto Open/Close by working hours', 'mima-menu-builder'); ?></strong>
                        </label>
                    </div>
                </div>

                <div class="ezm-hours-grid ezm-hours-list" id="ezm-hours-grid">
                    <?php foreach ($days as $key => $label):
                        $row = isset($hours[$key]) ? $hours[$key] : ['enabled'=>0,'shifts'=>[]];
                        $en = !empty($row['enabled']) ? 1 : 0;
                        $shifts = (isset($row['shifts']) && is_array($row['shifts']) && !empty($row['shifts'])) ? $row['shifts'] : [ ['open'=>'12:00','close'=>'23:30'] ];
                        $is_today = ($today_key === $key);
                        ?>
                        <div class="ezm-day-card ezm-day-row" data-day="<?php echo esc_attr($key); ?>">
                            <div class="ezm-day-head">
                                <div class="ezm-day-title">
                                    <span class="ezm-day-name"><?php echo esc_html($label); ?></span>
                                    <?php if ($is_today): ?>
                                        <span class="ezm-badge ezm-badge-today"><?php echo esc_html__('Today', 'mima-menu-builder'); ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="ezm-day-toggle">
                                    <label class="ezm-switch">
                                        <input type="checkbox" class="ezm-day-enabled" name="hours[<?php echo esc_attr($key); ?>][enabled]" value="1" <?php checked($en, 1); ?> disabled />
                                        <span class="ezm-slider" aria-hidden="true"></span>
                                    </label>
                                    <span class="ezm-day-state"><?php echo esc_html($en ? __('Open', 'mima-menu-builder') : __('Closed', 'mima-menu-builder')); ?></span>
                                </div>
                            </div>

                            <div class="ezm-day-body">
                                <div class="ezm-shifts">
                                    <?php foreach ($shifts as $i => $s):
                                        $op = isset($s['open']) ? $s['open'] : '12:00';
                                        $cl = isset($s['close']) ? $s['close'] : '23:30';
                                        ?>
                                        <div class="ezm-shift-row" data-shift-index="<?php echo esc_attr((string)$i); ?>">
                                            <div class="ezm-shift-view" aria-hidden="false">
                                                <span class="ezm-shift-time ezm-open-text"></span>
                                                <span class="ezm-shift-sep"><?php echo esc_html__('to', 'mima-menu-builder'); ?></span>
                                                <span class="ezm-shift-time ezm-close-text"></span>
                                                <span class="ezm-duration" aria-live="polite"></span>
                                            </div>

                                            <div class="ezm-shift-edit" aria-hidden="true">
                                                <input type="time" class="ezm-time" name="hours[<?php echo esc_attr($key); ?>][shifts][<?php echo esc_attr((string)$i); ?>][open]" value="<?php echo esc_attr($op); ?>" disabled />
                                                <span class="ezm-shift-sep"><?php echo esc_html__('to', 'mima-menu-builder'); ?></span>
                                                <input type="time" class="ezm-time" name="hours[<?php echo esc_attr($key); ?>][shifts][<?php echo esc_attr((string)$i); ?>][close]" value="<?php echo esc_attr($cl); ?>" disabled />
                                                <button type="button" class="button-link-delete ezm-remove-shift" title="<?php echo esc_attr__('Remove shift', 'mima-menu-builder'); ?>" style="display:none;">×</button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="ezm-day-actions">
                                    <button type="button" class="button ezm-add-shift" style="display:none;"><?php echo esc_html__('+ Add shift', 'mima-menu-builder'); ?></button>
                                    <button type="button" class="button ezm-copy-to-all" style="display:none;"><?php echo esc_html__('Copy to all', 'mima-menu-builder'); ?></button>
                                </div>

                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mimamenu-help-text" style="margin-top:12px;">
                    <?php echo esc_html__('If Close is earlier than Open, it will be treated as overnight (next day).', 'mima-menu-builder'); ?>
                </div>
            </form>
            </div>
            <?php endif; ?>

            <script>
                window.mimamenu_settings_data = {
                    ajax_url: "<?php echo esc_url(admin_url('admin-ajax.php')); ?>",
                    nonce: "<?php echo esc_js(wp_create_nonce('mimamenu_settings')); ?>"
                };
            </script>
        </div>
        <?php
    }
}
