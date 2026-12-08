<?php
/**
 * Copied from Optimi AI Search 1.11.1 and renamed (ids and classes carry
 * our prefix, so the dialogs of two Optimi plugins never meet).
 *
 * "Before you go" (1.8.2; Carlos, 2026-10-01): one small question on the
 * Plugins page when the owner clicks Deactivate on this plugin and it holds a
 * key - why? Seven reasons as radios, one line of note, Deactivate,
 * "Deactivate without answering" and Cancel (1.11.1: Cancel, Escape and the
 * backdrop keep the plugin active; before, they deactivated it).
 *
 * WHERE THE ANSWER GOES. The dialog stores the choice on this website, in a
 * transient, through the site's own admin-ajax; the deactivation hook reads
 * it once and puts it in the `unbind` it already makes (platform-api 19.1).
 * No call to Optimi beyond that one, nothing stored here afterwards, and
 * deactivating without answering sends nothing. The portal shows the answers to Optimi; the plugin
 * never reads them back.
 *
 * WHEN IT SHOWS. Only on wp-admin/plugins.php, only on this plugin's own
 * Deactivate link, only with a key stored. A store without a key deactivates
 * as before, because there is nothing to tell. Nothing of this touches the
 * search, the sender or any other screen.
 */

defined('ABSPATH') || exit;

/** The transient the dialog writes and the deactivation hook reads once. */
const OPTIMI_360_SPIN_LEAVE_TRANSIENT = 'optimi_360_spin_leave';

/** How long a stored answer waits for the deactivation that follows it, in seconds. */
const OPTIMI_360_SPIN_LEAVE_TTL = 600;

/** The note's longest form, in characters (the portal's column). */
const OPTIMI_360_SPIN_LEAVE_NOTE_MAX = 500;

/**
 * The reasons, in the order the dialog lists them. The codes are the
 * contract's (platform-api 19.1); the words are what the owner reads.
 */
function optimi_360_spin_leave_reasons(): array
{
    return [
        'not_working'   => __('It didn\'t work on my website', 'optimi-360-spin'),
        'few_results'   => __('The 360s weren\'t good enough for my products', 'optimi-360-spin'),
        'too_expensive' => __('Too expensive for my store', 'optimi-360-spin'),
        'temporary'     => __('Temporary, I\'ll be back', 'optimi-360-spin'),
        'moving'        => __('I\'m moving to another website', 'optimi-360-spin'),
        'found_other'   => __('I found another solution', 'optimi-360-spin'),
        'other'         => __('Something else', 'optimi-360-spin'),
    ];
}

function optimi_360_spin_leave_hooks(): void
{
    add_action('admin_enqueue_scripts', 'optimi_360_spin_leave_assets');
    // admin_footer, not admin_footer-plugins.php: that one fires AFTER the
    // footer scripts, and leave.js would find no dialog to attach to.
    add_action('admin_footer', 'optimi_360_spin_leave_dialog');
    add_action('wp_ajax_optimi_360_spin_leave', 'optimi_360_spin_ajax_leave');
}

/** Whether the dialog belongs on this request: the Plugins page, a key, someone who may deactivate. */
function optimi_360_spin_leave_wanted(): bool
{
    return current_user_can('activate_plugins') && optimi_360_spin_settings()['key'] !== '';
}

function optimi_360_spin_leave_assets(string $hook): void
{
    if ($hook !== 'plugins.php' || !optimi_360_spin_leave_wanted()) {
        return;
    }

    wp_enqueue_style('optimi-360-spin-leave', plugins_url('assets/leave.css', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/leave.css'));
    wp_enqueue_script('optimi-360-spin-leave', plugins_url('assets/leave.js', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/leave.js'), true);
    wp_localize_script('optimi-360-spin-leave', 'optimi360SpinLeave', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('optimi_360_spin_leave'),
        'plugin'  => plugin_basename(OPTIMI_360_SPIN_FILE),
    ]);
}

/** The dialog's markup, hidden until the Deactivate link is clicked. Printed once, under the plugins table. */
function optimi_360_spin_leave_dialog(): void
{
    if (($GLOBALS['hook_suffix'] ?? '') !== 'plugins.php' || !optimi_360_spin_leave_wanted()) {
        return;
    }
    // In the plugin's own language switch, like its other owner screens (CLAUDE.md 19; walk W3).
    optimi_360_spin_in_admin_locale('optimi_360_spin_leave_dialog_html');
}

/** The dialog itself, printed in the switch's language. */
function optimi_360_spin_leave_dialog_html(): void
{
    ?>
    <div id="optimi-360-spin-leave" class="optimi-360-spin-leave" hidden>
      <div class="optimi-360-spin-leave-backdrop" data-optimi-360-spin-leave="cancel"></div>
      <div class="optimi-360-spin-leave-dialog" role="dialog" aria-modal="true" aria-labelledby="optimi-360-spin-leave-title" aria-describedby="optimi-360-spin-leave-lede">
        <form id="optimi-360-spin-leave-form" novalidate>
          <h2 id="optimi-360-spin-leave-title"><?php esc_html_e('Before you go.', 'optimi-360-spin'); ?></h2>
          <p id="optimi-360-spin-leave-lede" class="optimi-360-spin-leave-lede"><?php esc_html_e('Why are you deactivating Optimi 360 Spin? One click helps us.', 'optimi-360-spin'); ?></p>
          <fieldset class="optimi-360-spin-leave-reasons">
            <legend class="screen-reader-text"><?php esc_html_e('Reason', 'optimi-360-spin'); ?></legend>
            <?php foreach (optimi_360_spin_leave_reasons() as $code => $label) : ?>
              <label class="optimi-360-spin-leave-reason" for="optimi-360-spin-leave-<?php echo esc_attr($code); ?>">
                <input type="radio" id="optimi-360-spin-leave-<?php echo esc_attr($code); ?>" name="reason" value="<?php echo esc_attr($code); ?>">
                <span><?php echo esc_html($label); ?></span>
              </label>
            <?php endforeach; ?>
          </fieldset>
          <label class="optimi-360-spin-leave-note" for="optimi-360-spin-leave-note">
            <span class="screen-reader-text"><?php esc_html_e('Note', 'optimi-360-spin'); ?></span>
            <input type="text" id="optimi-360-spin-leave-note" name="note" maxlength="<?php echo (int) OPTIMI_360_SPIN_LEAVE_NOTE_MAX; ?>" placeholder="<?php esc_attr_e('Anything we should know?', 'optimi-360-spin'); ?>" autocomplete="off">
          </label>
          <p class="optimi-360-spin-leave-facts"><?php echo esc_html(optimi_360_spin_leave_facts()); ?></p>
          <div class="optimi-360-spin-leave-actions">
            <button type="submit" class="button button-primary" id="optimi-360-spin-leave-send"><?php esc_html_e('Deactivate', 'optimi-360-spin'); ?></button>
            <button type="button" class="button" data-optimi-360-spin-leave="skip"><?php esc_html_e('Deactivate without answering', 'optimi-360-spin'); ?></button>
            <?php // 1.11.1: Cancel, Escape and the backdrop close the dialog and keep the plugin active. ?>
            <button type="button" class="button" data-optimi-360-spin-leave="cancel"><?php esc_html_e('Never mind', 'optimi-360-spin'); ?></button>
          </div>
        </form>
      </div>
    </div>
    <?php
}

/**
 * The facts under the reasons (presentation plan 13.1), true for this store:
 * what stays, what stops, what deleting the plugin would do with the setting
 * as it is now, and a batch in progress.
 */
function optimi_360_spin_leave_facts(): string
{
    $facts = __('Your frames stay in your website\'s uploads folder; the 360s stop showing while the plugin is off. Your license key stays saved.', 'optimi-360-spin') . ' '
        . ((string) get_option(OPTIMI_360_SPIN_DELETE_OPTION, '0') === '1'
            ? __('Deleting the plugin also deletes the frames: you switched that on under Settings.', 'optimi-360-spin')
            : __('Deleting the plugin keeps the frames, unless you switch on "Delete all Optimi 360 Spin data" under Settings.', 'optimi-360-spin'));
    $b = optimi_360_spin_batch();
    if ($b !== null && $b['done_at'] === 0) {
        $facts .= ' ' . __('A batch in progress pauses and continues when you activate the plugin again.', 'optimi-360-spin');
    }

    return $facts;
}

/**
 * The dialog's answer, stored for the deactivation that follows in the same
 * breath. A reason outside the list is refused here (the dialog cannot send
 * one); the note is one trimmed line, cut at its longest form.
 */
function optimi_360_spin_ajax_leave(): void
{
    if (!current_user_can('activate_plugins')) {
        wp_send_json_error(['message' => __('Only an administrator can do this.', 'optimi-360-spin')], 403);
    }
    check_ajax_referer('optimi_360_spin_leave', 'nonce');

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by check_ajax_referer() above.
    $reason = isset($_POST['reason']) ? sanitize_key(wp_unslash($_POST['reason'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by check_ajax_referer() above.
    $note = isset($_POST['note']) ? optimi_360_spin_leave_note(sanitize_text_field(wp_unslash($_POST['note']))) : '';

    if (!isset(optimi_360_spin_leave_reasons()[$reason])) {
        wp_send_json_error(['message' => __('Choose a reason, or skip.', 'optimi-360-spin')], 400);
    }

    set_transient(OPTIMI_360_SPIN_LEAVE_TRANSIENT, ['reason' => $reason, 'note' => $note], OPTIMI_360_SPIN_LEAVE_TTL);
    wp_send_json_success(['stored' => true]);
}

/** One line, trimmed, at most OPTIMI_360_SPIN_LEAVE_NOTE_MAX characters; '' when nothing is left. */
function optimi_360_spin_leave_note(string $raw): string
{
    $note = trim((string) preg_replace('/\s+/u', ' ', $raw));

    return $note === '' ? '' : (string) mb_substr($note, 0, OPTIMI_360_SPIN_LEAVE_NOTE_MAX);
}

/**
 * The stored answer for the deactivation hook, read once and forgotten:
 * ['reason' => code, 'note' => string] or [] when the owner skipped, pressed
 * Escape, deactivated from WP-CLI or a bulk action, or left the dialog
 * standing for more than ten minutes.
 */
function optimi_360_spin_leave_take(): array
{
    $stored = get_transient(OPTIMI_360_SPIN_LEAVE_TRANSIENT);
    delete_transient(OPTIMI_360_SPIN_LEAVE_TRANSIENT);

    if (!is_array($stored) || !is_string($stored['reason'] ?? null) || !isset(optimi_360_spin_leave_reasons()[$stored['reason']])) {
        return [];
    }

    return [
        'reason' => $stored['reason'],
        'note'   => is_string($stored['note'] ?? null) ? optimi_360_spin_leave_note($stored['note']) : '',
    ];
}
