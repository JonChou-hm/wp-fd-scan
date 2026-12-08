<?php
/**
 * Report a problem — the plugin's half of the support flow (1.3.11).
 *
 * Sam's decision of 4 September 2026: no form and no modal inside the plugin;
 * the form lives on tamrank.com/support/. Since 18 September 2026 (option B)
 * the row is one button, "Report a problem", that POSTs the context to that
 * page in a new tab, where the support form opens with it filled in and the
 * user reads, edits and sends the report. Say it as it is: the click itself
 * transfers the fields and the diagnostics block to tamrank.com, that is how
 * the form gets filled in (option B is not a preview before transport; plan
 * Website/Support meldflow en veilige screenshots, 18 Sep 2026). A note on
 * the button says so (its tooltip since 19 Sep 2026), and so do the readme's
 * External services section and changelog. The plugin never transfers
 * anything on its own: the browser does the POST on the click, and there is
 * no outgoing HTTP request anywhere in this file.
 *
 * The parameter contract is fixed on the receiving side by the theme
 * (tamrank_feedback_query_map() in inc/feedback-form.php, PR #40, 6 Sep 2026),
 * which reads the same names from GET (1.3.10 links) and POST (this button).
 * Names and maximum lengths in tamrank_report_problem_contract() ARE that
 * contract; renaming one here without renaming it there silently drops the
 * field on arrival. `site` has to carry its scheme, because the endpoint only
 * couples a report to an activation on scheme + host. The diagnostics block
 * travels as one extra field, `diag`: too large for a querystring, and a URL
 * ends up in server logs.
 *
 * page_url is deliberately absent: the form's own JS fills that in.
 *
 * @package TamRank
 * @since 1.3.11
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The support form the button posts to.
 *
 * @return string
 */
function tamrank_report_problem_form_url()
{
    return 'https://tamrank.com/support/';
}

/**
 * The field contract: parameter name => maximum length in characters.
 *
 * Order matters only for readability of the markup; the theme reads by name.
 *
 * @return array<string,int>
 */
function tamrank_report_problem_contract()
{
    return array(
        'v'      => 32,
        'wp'     => 32,
        'php'    => 32,
        'plan'   => 8,
        'lang'   => 16,
        'screen' => 120,
        'site'   => 512,
    );
}

/**
 * The one collector: LicenseManager::register_payload(), reached through its
 * public accessor. There is deliberately no second gatherer of version fields
 * in this file — register_payload() has built them since 1.3.10 and the
 * check-in path uses the very same array.
 *
 * Guarded rather than assumed: a partially loaded plugin must not fatal the
 * admin footer. An empty array costs the form its version fields, never the
 * button itself.
 *
 * @return array
 */
function tamrank_report_problem_environment()
{
    if (!class_exists('\\TamRank\\LicenseManager')) {
        return array();
    }

    $manager = new \TamRank\LicenseManager();
    if (!method_exists($manager, 'environment_payload')) {
        return array();
    }

    return (array) $manager->environment_payload();
}

/**
 * The most bytes the diagnostics block may take on the wire, as `diag`.
 *
 * The receiving side's cap (TAMRANK_FEEDBACK_DIAG_MAX_BYTES, theme
 * inc/feedback-form.php). Part of the same contract as the fields above.
 *
 * @return int
 */
function tamrank_report_problem_diag_max_bytes()
{
    return 8192;
}

/**
 * The current admin screen id, e.g. "toplevel_page_tam-rank-dashboard".
 *
 * Read off get_current_screen() rather than $_GET['page'] on purpose: the
 * screen id is derived by WordPress and cannot be steered from the request.
 *
 * @return string
 */
function tamrank_report_problem_screen_id()
{
    if (!function_exists('get_current_screen')) {
        return '';
    }

    $screen = get_current_screen();
    if (!$screen || empty($screen->id)) {
        return '';
    }

    return (string) $screen->id;
}

/**
 * Clamp a value to the contract: strip what the parameter may not carry, then
 * cut to its maximum length.
 *
 * @param string $param Contract parameter name.
 * @param string $value Raw value.
 * @return string
 */
function tamrank_report_problem_clamp($param, $value)
{
    $contract = tamrank_report_problem_contract();
    if (!isset($contract[$param])) {
        return '';
    }

    $value = (string) $value;

    switch ($param) {
        case 'plan':
            // Whitelist, not a filter: the theme accepts these two words only.
            $value = ('pro' === $value) ? 'pro' : 'free';
            break;

        case 'lang':
            // Locales are nl_NL-shaped: letter case and the underscore stay.
            $value = preg_replace('/[^A-Za-z0-9_-]/', '', $value);
            break;

        case 'screen':
            $value = preg_replace('/[^A-Za-z0-9_-]/', '', $value);
            break;

        case 'site':
            // Scheme + host is what couples the report to an activation, so
            // the one thing this may never do is hand over a bare hostname.
            $value = esc_url_raw($value);
            if ('' !== $value && '' === (string) wp_parse_url($value, PHP_URL_SCHEME)) {
                $value = 'https://' . ltrim($value, '/');
            }
            break;

        default:
            // Version strings: 8.2.20, 6.7.1, 8.2.20-1+ubuntu22.04~jammy.
            $value = preg_replace('/[^A-Za-z0-9._+~-]/', '', $value);
            break;
    }

    if (null === $value) {
        return '';
    }

    // mb_substr when it exists, so a multibyte locale cannot be cut mid-char.
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $contract[$param]);
    }

    return substr($value, 0, $contract[$param]);
}

/**
 * Build the seven contract parameters for the current screen.
 *
 * @param string|null $screen_id Override for the screen id (tests, wizard).
 * @return array<string,string>
 */
function tamrank_report_problem_params($screen_id = null)
{
    $env    = tamrank_report_problem_environment();
    $screen = (null === $screen_id) ? tamrank_report_problem_screen_id() : (string) $screen_id;

    $is_pro = function_exists('tam_rank_license_active') ? (bool) tam_rank_license_active() : false;

    $raw = array(
        'v'      => isset($env['plugin_version']) ? $env['plugin_version'] : (defined('TAM_RANK_VERSION') ? TAM_RANK_VERSION : ''),
        'wp'     => isset($env['wp_version']) ? $env['wp_version'] : '',
        'php'    => isset($env['php_version']) ? $env['php_version'] : '',
        'plan'   => $is_pro ? 'pro' : 'free',
        'lang'   => isset($env['locale']) ? $env['locale'] : '',
        'screen' => $screen,
        'site'   => isset($env['site_url']) ? $env['site_url'] : '',
    );

    $params = array();
    foreach (array_keys(tamrank_report_problem_contract()) as $param) {
        $value = tamrank_report_problem_clamp($param, $raw[$param]);
        if ('' === $value) {
            // An empty parameter tells the reader nothing; leave the field
            // out rather than send a blank.
            continue;
        }
        $params[$param] = $value;
    }

    return $params;
}

/**
 * Mask anything that looks like a credential.
 *
 * Runs over the log tail, where TamRank does not control what was written,
 * and a second time over the assembled block as a backstop. The block itself
 * is built from a fixed list of scalars — there is no loop over options, no
 * request data and no serialized blob in it — so this is the belt on top of
 * the braces, not the only defence.
 *
 * @param string $text      Text to scrub.
 * @param bool   $aggressive Also mask long opaque strings (log tail only).
 * @return string
 */
function tamrank_report_problem_redact($text, $aggressive = false)
{
    $text = (string) $text;

    $steps = array(
        // A JWT before anything else: three dot-separated base64url runs. Left
        // to the label rule below it would lose its header and keep
        // ".payload.signature", which tells a reader what it was.
        '/\b[A-Za-z0-9_-]{8,}(?:\.[A-Za-z0-9_-]{4,}){2}\b/' => '[redacted]',
        // Then the Authorization header shape, so "Bearer" survives as the
        // clue and the token does not.
        '/\bBearer\s+\S{8,}/i'                              => 'Bearer [redacted]',
    );

    // key: value / key = value / "key":"value", in the usual spellings. The
    // lookahead makes the rule idempotent: this function runs once over the
    // log tail and once over the finished block, and without it the second
    // pass would redact the first pass's own "[redacted]" and leave a stray
    // bracket behind.
    $labels = 'api[_\- ]?key|apikey|access[_\- ]?token|refresh[_\- ]?token|auth[_\- ]?token|authorization'
        . '|bearer|token|secret|password|passwd|pwd|private[_\- ]?key|licen[cs]e[_\- ]?key|license'
        . '|nonce|salt|signature|hmac|credential|cookie|session';

    // "Bearer" in the lookahead too: the rule above already handled that
    // shape, and without this the label rule would then redact the word
    // Bearer itself and throw away the one clue worth keeping.
    $steps['/((?:' . $labels . ')s?["\']?\s*(?:=>|[:=])\s*["\']?)(?!\[redacted\]|Bearer\b)([^\s"\',;&\]}]{4,})/i']
        = '$1[redacted]';

    if ($aggressive) {
        // A log line never needs a 32-character opaque run; a key or a token
        // is exactly that. Dots, colons and slashes are not in the class, so
        // hostnames, paths and timestamps survive.
        $steps['/(?<!\[)\b[A-Za-z0-9+=_-]{32,}\b(?!\])/'] = '[redacted]';
    }

    foreach ($steps as $pattern => $replacement) {
        $result = preg_replace($pattern, $replacement, $text);
        if (null !== $result) {
            $text = $result;
        }
    }

    return $text;
}

/**
 * The last lines of TamRank's own log, redacted.
 *
 * FREE writes no log file of its own (measured on 1.3.10: zero writes to any
 * .log path). The path is therefore a filter, not a guess: whoever adds a
 * logger registers it and this block starts carrying the tail. WP's own
 * debug.log is deliberately NOT read — it holds other plugins' output and is
 * not ours to send along with a customer's report.
 *
 * @param int $lines Number of trailing lines to keep.
 * @return string[]
 */
function tamrank_report_problem_log_tail($lines = 20)
{
    $path = (string) apply_filters('tamrank_diagnostics_log_file', '');
    if ('' === $path) {
        return array();
    }

    global $wp_filesystem;
    if (!function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    if (!WP_Filesystem()) {
        return array('(log unreadable: no filesystem access)');
    }

    if (!$wp_filesystem->exists($path) || !$wp_filesystem->is_readable($path)) {
        return array();
    }

    // Reading a log means reading all of it; refuse the ones that would cost
    // real memory rather than half-read them.
    $size = (int) $wp_filesystem->size($path);
    if ($size > 1048576) {
        return array('(log skipped: ' . $size . ' bytes)');
    }

    $all = $wp_filesystem->get_contents_array($path);
    if (!is_array($all) || array() === $all) {
        return array();
    }

    $tail = array_slice($all, -absint($lines));
    $out  = array();
    foreach ($tail as $line) {
        $out[] = tamrank_report_problem_redact(rtrim((string) $line, "\r\n"), true);
    }

    return $out;
}

/**
 * The block that travels in the form's `diag` field.
 *
 * Contents are exactly what the support contract asks for: the seven contract
 * fields, plus the active plugins, the theme, multisite yes/no, the permalink
 * structure and the tail of TamRank's own log. Labels stay English on purpose
 * — the block is read by support, not by the customer, and a translated one
 * is a block nobody can grep.
 *
 * @param string|null $screen_id Override for the screen id (tests, wizard).
 * @return string
 */
function tamrank_report_problem_diagnostics($screen_id = null)
{
    $params = tamrank_report_problem_params($screen_id);
    $env    = tamrank_report_problem_environment();

    $field = static function ($label, $value) {
        return str_pad($label . ':', 20) . $value;
    };

    $lines   = array();
    $lines[] = 'TamRank diagnostics';
    $lines[] = '===================';
    $lines[] = $field('Generated', gmdate('Y-m-d H:i:s') . ' UTC');
    $lines[] = '';
    $lines[] = $field('Plugin version', isset($params['v']) ? $params['v'] : '(unknown)');
    $lines[] = $field('Plan', isset($params['plan']) ? $params['plan'] : '(unknown)');
    $lines[] = $field('Screen', isset($params['screen']) ? $params['screen'] : '(unknown)');
    $lines[] = $field('Site URL', isset($params['site']) ? $params['site'] : '(unknown)');
    $lines[] = $field('WordPress', isset($params['wp']) ? $params['wp'] : '(unknown)');
    $lines[] = $field('PHP', isset($params['php']) ? $params['php'] : '(unknown)');
    $lines[] = $field('Site language', isset($params['lang']) ? $params['lang'] : '(unknown)');
    $lines[] = $field('Plugin language', isset($env['plugin_language']) ? $env['plugin_language'] : '(unknown)');
    $lines[] = $field('Environment', isset($env['environment_type']) ? $env['environment_type'] : '(unknown)');
    $lines[] = $field('Multisite', is_multisite() ? 'yes' : 'no');

    $permalinks = (string) get_option('permalink_structure', '');
    $lines[]    = $field('Permalinks', ('' === $permalinks) ? '(plain)' : $permalinks);

    $lines[] = '';
    $theme   = wp_get_theme();
    $lines[] = $field('Theme', $theme->get('Name') . ' ' . $theme->get('Version'));
    $parent  = $theme->parent();
    if ($parent) {
        $lines[] = $field('Parent theme', $parent->get('Name') . ' ' . $parent->get('Version'));
    }

    $lines[] = '';
    foreach (tamrank_report_problem_plugin_lines() as $line) {
        $lines[] = $line;
    }

    $lines[] = '';
    $log     = tamrank_report_problem_log_tail(20);
    if (array() === $log) {
        $lines[] = 'TamRank log: none (the free plugin writes no log file)';
    } else {
        $lines[] = 'TamRank log (last ' . count($log) . ' lines):';
        foreach ($log as $line) {
            $lines[] = '  ' . $line;
        }
    }

    $block = tamrank_report_problem_redact(implode("\n", $lines));

    // The support page takes at most 8192 bytes of `diag`
    // (TAMRANK_FEEDBACK_DIAG_MAX_BYTES in the theme) and cuts the rest; cut
    // here, on a line we choose, rather than have the far end cut mid-word.
    // A form POST sends every line break as CRLF, so each "\n" costs two
    // bytes on the wire: count them in.
    $max    = tamrank_report_problem_diag_max_bytes();
    $marker = "\n(truncated)";
    if (strlen($block) + substr_count($block, "\n") > $max) {
        $room  = $max - substr_count($block, "\n") - strlen($marker) - substr_count($marker, "\n");
        $cut   = function_exists('mb_strcut') ? mb_strcut($block, 0, $room, 'UTF-8') : substr($block, 0, $room);
        $nl    = strrpos($cut, "\n");
        $block = (false !== $nl ? substr($cut, 0, $nl) : $cut) . $marker;
    }

    return $block;
}

/**
 * "Active plugins (n):" followed by one indented name + version per plugin,
 * must-use plugins included: they are active by definition and are a common
 * cause of behaviour nobody can reproduce.
 *
 * @return string[]
 */
function tamrank_report_problem_plugin_lines()
{
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $installed = get_plugins();
    $active    = (array) get_option('active_plugins', array());

    if (is_multisite()) {
        $network = (array) get_site_option('active_sitewide_plugins', array());
        $active  = array_merge($active, array_keys($network));
    }

    $active = array_unique($active);

    $names = array();
    foreach ($active as $file) {
        if (isset($installed[$file])) {
            $names[] = trim($installed[$file]['Name'] . ' ' . $installed[$file]['Version']);
            continue;
        }
        // Activated but no longer on disk: worth seeing, exactly as stored.
        $names[] = $file . ' (missing)';
    }
    sort($names);

    $lines   = array();
    $lines[] = 'Active plugins (' . count($names) . '):';
    foreach ($names as $name) {
        $lines[] = '  - ' . $name;
    }

    $mu = function_exists('get_mu_plugins') ? get_mu_plugins() : array();
    if (!empty($mu)) {
        $mu_names = array();
        foreach ($mu as $file => $data) {
            $label      = !empty($data['Name']) ? $data['Name'] : $file;
            $mu_names[] = trim($label . ' ' . (isset($data['Version']) ? $data['Version'] : ''));
        }
        sort($mu_names);
        $lines[] = 'Must-use plugins (' . count($mu_names) . '):';
        foreach ($mu_names as $name) {
            $lines[] = '  - ' . $name;
        }
    }

    return $lines;
}

/**
 * Is the screen we are rendering one of TamRank's own admin pages?
 *
 * One gate, used by both the asset enqueue and the footer render, so the two
 * can never disagree about which screens carry the row. Every TamRank page
 * slug starts with tam-rank or tamrank, and WordPress builds the screen id
 * from that slug, so matching the slug covers the pages the free plugin
 * registers, the ones the PRO add-on registers and the hidden wizard alike.
 *
 * Post editor, media and taxonomy screens deliberately do not match: those
 * are WordPress's screens with a TamRank meta box on them, not TamRank's.
 *
 * @param string $hook Hook suffix, when the caller has one.
 * @return bool
 */
function tamrank_report_problem_is_tamrank_screen($hook = '')
{
    if (!current_user_can('manage_options')) {
        return false;
    }

    $candidates = array((string) $hook, tamrank_report_problem_screen_id());

    foreach ($candidates as $candidate) {
        if ('' === $candidate) {
            continue;
        }
        if (false !== strpos($candidate, 'tam-rank') || false !== strpos($candidate, 'tamrank')) {
            return true;
        }
    }

    return false;
}

/**
 * Register and enqueue the row's stylesheet and the tooltip it relies on.
 *
 * There is no row script: the button is a plain form submit. Its note is a
 * TamRank tooltip (Sam, 19 Sep 2026), so the row asks for the shared tooltip
 * script and sheet itself, with the same handles and arguments tam-rank.php
 * uses: a no-op where they are already queued, and the tooltip still works on
 * a TamRank screen that tam-rank.php does not recognise.
 *
 * The setup wizard gets nothing: it renders no footer bar and no row (Sam,
 * 19 Sep 2026, as in 1.3.10), and exits before admin-footer.php, so the
 * in_admin_footer fallback never reaches it either.
 *
 * @param string $hook Hook suffix from admin_enqueue_scripts.
 * @return void
 */
function tamrank_report_problem_enqueue_assets($hook = '')
{
    if (!tamrank_report_problem_is_tamrank_screen($hook) || 'admin_page_tamrank-onboarding' === $hook) {
        return;
    }

    // Depend on the token sheet when it is registered (it is, from
    // register_common_styles at priority 1) but never require it: a missing
    // dependency makes wp_enqueue_style print nothing at all, and every
    // declaration in report-problem.css carries a literal fallback anyway.
    $deps = wp_style_is('tamrank-variables', 'registered') ? array('tamrank-variables') : array();

    wp_enqueue_style(
        'tamrank-report-problem',
        TAM_RANK_PLUGIN_URL . 'assets/css/common/report-problem.css',
        $deps,
        TAM_RANK_VERSION
    );

    wp_enqueue_script(
        'tamrank-tooltip',
        TAM_RANK_PLUGIN_URL . 'assets/js/tr-tooltip.js',
        array(),
        TAM_RANK_VERSION,
        true
    );
    if (wp_style_is('tamrank-tooltip-css', 'registered')) {
        wp_enqueue_style('tamrank-tooltip-css');
    }
}
add_action('admin_enqueue_scripts', 'tamrank_report_problem_enqueue_assets');

/**
 * Render the row: one form, one button.
 *
 * A POST to tamrank.com/support/ in a new tab, carrying the seven contract
 * fields and the diagnostics block as hidden inputs. The block is built here,
 * in the page, rather than fetched on click: a click that first waits on an
 * AJAX call can lose the popup permission for target="_blank", and a nonce
 * that expired while the page sat open cannot break a plain submit.
 *
 * The note is the explanation the support plan asks for, in Sam's short form
 * (18 Sep 2026): "stuurt sitegegevens mee", lower case, no full stop. Since
 * 19 Sep 2026 (Sam) the bar shows only the button and the note is its
 * TamRank tooltip on hover and focus (data-tr-tooltip), above the button: the
 * bar sits at the bottom of every screen, and the script's flip from bottom
 * to top moves the bubble but leaves its caret pointing away. The bubble is
 * not tied to the button for assistive tech, so the note also stays in the
 * markup as a screen-reader-text span that the button names in
 * aria-describedby: a screen reader hears it with the button. The full
 * account of what travels is in the readme's External services section.
 *
 * @param string|null $screen_id Override for the screen id (wizard).
 * @return void
 */
function tamrank_report_problem_render($screen_id = null)
{
    static $rendered = false;
    if ($rendered) {
        return;
    }
    $rendered = true;

    $params      = tamrank_report_problem_params($screen_id);
    $diagnostics = tamrank_report_problem_diagnostics($screen_id);
    ?>
    <form class="tr-report"
          method="post"
          action="<?php echo esc_url(tamrank_report_problem_form_url()); ?>"
          target="_blank"
          rel="noopener">
        <?php foreach ($params as $name => $value) : ?>
        <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>">
        <?php endforeach; ?>
        <input type="hidden" name="diag" value="<?php echo esc_attr($diagnostics); ?>">
        <button type="submit" class="tr-report__button" aria-describedby="tr-report-note" data-tr-tooltip="<?php echo esc_attr(tamrank__('report_problem_note', 'sends site data along')); ?>" data-tr-tooltip-position="top">
            <?php echo esc_html(tamrank__('report_problem', 'Report a problem')); ?>
        </button>
        <span class="tr-report__note screen-reader-text" id="tr-report-note"><?php echo esc_html(tamrank__('report_problem_note', 'sends site data along')); ?></span>
    </form>
    <?php
}

/**
 * Hook the row into every TamRank admin page at once, as a safety net.
 *
 * Screens with the dark footer bar render the row inside that bar
 * (includes/footer.php, Sam 18 Sep 2026); the static guard above then makes
 * this hook a no-op for them. Since 18 Sep that includes the Schema Builder,
 * which used to get a loose line here. For any TamRank screen still without
 * the bar, in_admin_footer fires at the top of #wpfooter, which admin.css
 * already puts back in the normal flow on TamRank body classes (position:
 * relative), so the row adds a line instead of overlapping the page. The
 * setup wizard exits before admin-footer.php and never reaches this hook; it
 * shows no bar and no row at all (Sam, 19 Sep 2026).
 *
 * @return void
 */
function tamrank_report_problem_footer()
{
    if (!tamrank_report_problem_is_tamrank_screen()) {
        return;
    }

    tamrank_report_problem_render();
}
add_action('in_admin_footer', 'tamrank_report_problem_footer');
