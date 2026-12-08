<?php
if (!defined('ABSPATH')) exit;

class Mimamebu_Page_Settings {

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
        $this->active_currencies = get_option('mimamebu_active_currencies', ['USD']);
        if (empty($this->active_currencies) || !is_array($this->active_currencies)) {
            $this->active_currencies = ['USD'];
        }

        /** Load currencies list (JSON) */
        $this->currencies = json_decode(file_get_contents(MIMAMEBU_PATH . 'assets/currencies.json'), true);
        if (!is_array($this->currencies)) {
            $this->currencies = [];
        }

        /** Load category names (legacy for now) */
        global $wpdb;
        $cat_table = $wpdb->prefix . 'mimamebu_categories';
        $cache_key = 'mmb_settings_cat_names_' . $this->default_lang;
        $categories = wp_cache_get( $cache_key, 'mima-menu-builder' );
        if ( false === $categories ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (wpdb prefix + fixed suffix).
			$categories = $wpdb->get_results( "SELECT * FROM `{$cat_table}`" );
            wp_cache_set( $cache_key, $categories, 'mima-menu-builder', HOUR_IN_SECONDS );
        }
        foreach ($categories as $cat) {
            $this->category_names[$cat->id] = $cat->{'name_' . $this->default_lang} ?? 'Unnamed';
        }
    }

    public function render() {
        ?><div class="easymenu-box">
            <h1>Manage Menu Currencies</h1>

            <form method="post" id="currency-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mimamebu_save_currencies">
                <?php wp_nonce_field('mimamebu_save_currencies'); ?>

                <label for="currency_select" style="margin-bottom:8px;display:block;"><strong>Active Currencies</strong></label>

                <div class="easymenu-actions-row">
                    <select id="currency_select" class="easymenu-select">
                        <option value="">Search or select a currency</option>
                        <?php foreach ($this->currencies as $code => $name): ?>
                            <option value="<?php echo esc_attr($code); ?>">
                                <?php echo esc_html("$code — $name"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="easymenu-btn-primary" id="add_currency" disabled>Add</button>
                </div>

                <div id="active-currencies-list" style="margin-bottom:10px;">
                    <?php foreach ((array)$this->active_currencies as $currency): ?>
                        <div class="easymenu-currency-row">
                        <span><?php $name = $this->currencies[$currency] ?? ''; echo esc_html(trim("$currency — $name", " —")); ?></span>
                            <input type="hidden" name="mimamebu_active_currencies[]" value="<?php echo esc_attr($currency); ?>">
                            <button type="button" class="easymenu-btn-outline remove-currency-btn">Remove</button>
                        </div>
                    <?php endforeach; ?>
                </div>

                <span id="em-curr-save-status" class="em-inline-status" aria-live="polite" style="display:block;margin:6px 0 0;color:#6b7280;"></span>

                <div class="easymenu-help-text" style="color:#70819b; font-size:12px; margin-top:6px; line-height:1.4;">
                    <?php echo esc_html__('Search, add, remove, or drag to reorder currencies. The first currency is the default.', 'mima-menu-builder'); ?>
                </div>

                <button type="submit" class="easymenu-btn-green">Save Currencies</button>
            </form>
        </div>

        
        <?php
    }
}