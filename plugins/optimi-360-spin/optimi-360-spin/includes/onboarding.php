<?php
/**
 * Copied from Optimi AI Search 1.11.1 and renamed (how-to-build 5.x): the
 * plans, the signup with its code step, the key fold, the release on
 * deactivation. Optimi 360 Spin's words replace the search's. The first page
 * asks where the store's data is processed (EU or Global); its choice rides
 * with the signup, or is posted to `data-region` (how-to-build 5.14; 0.5.1).
 *
 * Onboarding from inside the plugin (optimi-apps build plan 19 and 20, portal
 * plan 41 and 42, how-to-build 5): the ONE screen a shop sees while it has
 * no key.
 *
 * What is on it, one short sales page in the order a reader decides: the
 * heading; what it costs, said first - a new store starts with 3 free credits
 * (the portal's grant, platform-api decision 80), no payment details; three
 * reasons, one line each; the ONE primary action, the email
 * field with "Start for free"; the credits the portal sells, each with its
 * price; the terms and privacy links, and the key fold. Optimi 360 Spin sells
 * credits only (LESSONS 2026-10-06/07): no plan table, no subscription, no
 * trial (sprint copy 4).
 *
 * BUYING READS LIKE A SHOP (optimi-apps CLAUDE.md 19, how-to-build 5.12): a
 * button and a line say what the reader gets - "Start for free", "Sign up",
 * "Buy credits" - with the price beside it, never "pay and you get". Every price
 * says "excl. VAT". The owner's screens are
 * English source with a .po per language; this plugin prints nothing for a
 * visitor (includes/search.php).
 *
 * THE PACKS AND PRICES COME FROM THE APP (GET /360-spin/v1/plans, no key)
 * AND FROM NOWHERE ELSE. No price, pack name or rule lives in this code; a
 * price changed in the portal reaches this screen within ten minutes. The
 * plugin keeps the answer in a transient for those ten minutes so the page
 * does not call the app on every load.
 *
 * THE SAME ANSWER SAYS HOW THIS APP SIGNS UP (`signup`, 1.3.0): `free` and
 * `paid` show the email field with the packs; `closed` - a private app,
 * or signups from a module switched off - shows the key field only, because
 * the key then comes from the service page Optimi set up.
 *
 * Submit posts the address to the app (POST /360-spin/v1/signup, no key);
 * the app forwards it with this site and the address it saw this server on.
 * What comes back decides the next screen (build plan 20.3):
 *
 *   the key (200)           an unknown address on a free app, or a known one
 *                           after its code: the plugin stores the key, checks
 *                           it and is live. The portal mails the login.
 *   code_sent (202)         the portal knows the address and mailed it a
 *                           six-digit code first: the code field, a resend
 *                           link. The address waits in a transient between
 *                           the two steps and is stored nowhere else.
 *   code_invalid (400)      the code field again, with the sentence.
 *   service_exists (409)    the address already has a live service of this
 *                           app: the key field, open, with the app's door in
 *                           the portal linked (links.app, 1.4.5) - paste the
 *                           key from there, or make a new one on its
 *                           Connection tab.
 *   pay_in_portal (402)     no free door: "buy credits in the portal" with the
 *                           portal's page, the packs with their prices, and
 *                           the key field to paste the key afterwards.
 *                           Payment happens in the browser, never here.
 *   signup_closed (403)     a forged post on a closed app: the sentence and
 *                           the key field.
 *
 * The other door stays open on every screen: a shop that got its key from
 * the portal (an offer, or Optimi assigning the app) pastes it in the fold at
 * the bottom - or in the open key field of the screens that lead there.
 *
 * BEFORE ALL OF IT (how-to-build 5.14; 0.5.1): the first page asks where the
 * store's data is processed, the EU or Global - see the data-region part at
 * the end of this file. Its choice rides with the signup, or is posted to
 * `data-region` after a `check` that answers none.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

const OPTIMI_360_SPIN_PLANS_TRANSIENT = 'optimi_360_spin_plans';
const OPTIMI_360_SPIN_PLANS_SECONDS   = 600;
const OPTIMI_360_SPIN_STEP_SECONDS    = 900;   // the address between the two signup steps
const OPTIMI_360_SPIN_PLANS_FAILED_TRANSIENT = 'optimi_360_spin_plans_failed';
const OPTIMI_360_SPIN_PLANS_RETRY_SECONDS    = 300;   // the activated screen asks again after a failed `plans`
// Nothing is asked of Optimi before a press: the choice on the first page, a
// pasted key or the signup (optimi_360_spin_contact_allowed()). The page says
// what fetching the packs sends: the plugin's version, nothing about the
// website or its visitors.

function optimi_360_spin_onboarding_hooks(): void
{
    add_action('admin_post_optimi_360_spin_signup', 'optimi_360_spin_signup_submit');
    add_action('admin_post_optimi_360_spin_data_region', 'optimi_360_spin_data_region_submit');
}

/** May the plugin ask Optimi anything without a key? Only after a press: a key, or a choice of EU or Global kept here. */
function optimi_360_spin_contact_allowed(): bool
{
    return optimi_360_spin_settings()['key'] !== '' || optimi_360_spin_data_region_stored() !== null;
}

// -- the plans ------------------------------------------------------------------

/** The last `plans` answer's data, from the transient, or null. */
function optimi_360_spin_plans_cached(): ?array
{
    $cached = get_transient(OPTIMI_360_SPIN_PLANS_TRANSIENT);

    return is_array($cached) && isset($cached['plans']) ? $cached : null;
}

/**
 * The plans: the transient when it is fresh, else one keyless call to
 * the app. Answers ['data' => array|null, 'answer' => array|null]; `data` is
 * null when neither is there, and `answer` says why.
 *
 * An answer without the terms and privacy links is not usable: a sign-up is
 * never offered without them in view, so such an answer is not kept and the
 * screen treats it as no answer.
 */
function optimi_360_spin_plans(bool $refresh = false): array
{
    if (!$refresh) {
        $cached = optimi_360_spin_plans_cached();
        if ($cached !== null) {
            return ['data' => $cached, 'answer' => null];
        }
    }
    if (!optimi_360_spin_contact_allowed()) {
        // Before the choice on the first page (or a key) nothing is asked (how-to-build 5.8, 5.14).
        return ['data' => null, 'answer' => null];
    }

    $answer = optimi_360_spin_keyless_client()->plans(OPTIMI_360_SPIN_SLUG);

    if ($answer['ok'] && is_array($answer['data']) && isset($answer['data']['plans'])
        && is_string($answer['data']['links']['terms'] ?? null) && $answer['data']['links']['terms'] !== ''
        && is_string($answer['data']['links']['privacy'] ?? null) && $answer['data']['links']['privacy'] !== '') {
        set_transient(OPTIMI_360_SPIN_PLANS_TRANSIENT, $answer['data'], OPTIMI_360_SPIN_PLANS_SECONDS);

        return ['data' => $answer['data'], 'answer' => $answer];
    }

    return ['data' => null, 'answer' => $answer];
}

/**
 * The `plans` answer for the portal links of the activated screen
 * (optimi_360_spin_app_url()): the cached one, else one keyless call - but
 * not again for five minutes after one failed, so a host that is away costs
 * the settings page one wait, not one on every load. Null when there is none.
 */
function optimi_360_spin_plans_for_links(): ?array
{
    $cached = optimi_360_spin_plans_cached();
    if ($cached !== null) {
        return $cached;
    }
    if (get_transient(OPTIMI_360_SPIN_PLANS_FAILED_TRANSIENT) !== false) {
        return null;
    }

    $data = optimi_360_spin_plans(true)['data'];
    if ($data === null) {
        set_transient(OPTIMI_360_SPIN_PLANS_FAILED_TRANSIENT, 1, OPTIMI_360_SPIN_PLANS_RETRY_SECONDS);
    }

    return $data;
}

/**
 * How this app signs up, from the `plans` answer: free, paid or closed
 * (portal plan 42.1). A portal that says nothing has a free door (it is from
 * before the modes); a word this plugin does not know is read as closed, so
 * nothing is ever offered that the portal did not name.
 */
function optimi_360_spin_signup_mode(?array $plans): string
{
    if (!is_array($plans) || !array_key_exists('signup', $plans)) {
        return 'free';
    }
    $mode = $plans['signup'];

    return in_array($mode, ['free', 'paid', 'closed'], true) ? $mode : 'closed';
}

/**
 * A credit pack's name in the plugin's own words (1.11.1): "5,000 credits",
 * "5.000 créditos". The portal names a pack in English ("5000 credits"); when
 * the pack carries its `units`, the plugin builds the name itself with the
 * language's thousands mark. A pack without `units` keeps the portal's name.
 */
function optimi_360_spin_pack_name(array $pack): string
{
    $units = isset($pack['units']) && is_numeric($pack['units']) ? (int) $pack['units'] : 0;
    if ($units <= 0) {
        return (string) ($pack['name'] ?? '');
    }

    /* translators: %s: a number of credits, "10" */
    return sprintf(_n('%s credit', '%s credits', $units, 'optimi-360-spin'), optimi_360_spin_number($units));
}

/**
 * "€19.00" in English, "€ 19,00" in Dutch, "19,00 €" in German, Spanish,
 * French, Portuguese and Italian - the portal's cents in the marks of our
 * words' language (OPTIMI_360_SPIN_NUMBER_MARKS, includes/languages.php), the
 * sign placed the way that language writes it (a translatable word). The words
 * around it are the screen's.
 */
function optimi_360_spin_price(int $cents, string $currency): string
{
    $symbols = ['EUR' => '€', 'USD' => '$', 'GBP' => '£'];
    $amount  = optimi_360_spin_number($cents / 100, 2);

    if (!isset($symbols[$currency])) {
        return $amount . ' ' . $currency;
    }

    // Where the admin language puts the sign is a word the translation chooses
    // (1.6.0; before, a format made of two placeholders only, which
    // wordpress.org's checks refuse as empty): "space" (€ 19,00), "no-space"
    // (€19.00), or since 1.11.0 "after" (19,00 €, with a non-breaking space:
    // German, Spanish, French, Portuguese). Any other value is "no-space".
    // The context below is the msgid's key: changing it makes a new string.
    $place = _x('no-space', 'price: "space" when your language writes a space between the currency sign and the amount (€ 19,00), else "no-space" (€19.00)', 'optimi-360-spin');

    if ($place === 'after') {
        return $amount . "\u{00A0}" . $symbols[$currency];
    }

    return $symbols[$currency] . ($place === 'space' ? ' ' : '') . $amount;
}

/**
 * The spin packs of a `plans` answer as one line, each with its price:
 * "10 spins for €4.99 excl. VAT, 40 spins for €17.99 excl. VAT" - '' when the
 * answer has none. Optimi 360 Spin sells credits only (LESSONS 2026-10-06/07): no
 * plan, no subscription, no trial is shown anywhere; the packs are what is
 * bought, in the Optimi Portal. Also the product box's out-of-spins line.
 */
function optimi_360_spin_packs_text(?array $data): string
{
    if (!is_array($data) || empty($data['packs']) || !is_array($data['packs'])) {
        return '';
    }
    $currency = is_string($data['currency'] ?? null) ? $data['currency'] : 'EUR';
    $packs    = [];
    foreach ($data['packs'] as $pack) {
        if (is_array($pack) && isset($pack['name'], $pack['price_cents'])) {
            // The pack's name in the plugin's words, "10 credits" (1.11.1).
            /* translators: 1: the credits the portal sells ("10 credits"), 2: their price */
            $packs[] = sprintf(__('%1$s for %2$s excl. VAT', 'optimi-360-spin'), optimi_360_spin_pack_name($pack),
                optimi_360_spin_price((int) $pack['price_cents'], $currency));
        }
    }

    return implode(', ', $packs);
}

// -- the signup ----------------------------------------------------------------

/**
 * The signup button, the code step, a resend, a restart: one handler, `do`
 * says which. The address goes to the app, the key comes back once and is
 * stored at once; a known address gets its code step first (build plan
 * 20.2). A refusal is shown on the same screen in the app's own words, with
 * the portal link where the portal is the answer.
 */
function optimi_360_spin_signup_submit(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_signup');

    $do   = isset($_POST['do']) ? sanitize_key(wp_unslash((string) $_POST['do'])) : 'signup';
    $back = admin_url('admin.php?page=optimi-360-spin');
    $step = optimi_360_spin_signup_step();

    if ($do === 'restart') {
        // "Use another address": the step is forgotten, the screen starts over.
        optimi_360_spin_signup_step_clear();
        wp_safe_redirect($back);
        exit;
    }

    if (optimi_360_spin_settings()['key'] !== '') {
        // A key arrived meanwhile (another admin, the fold): nothing to do.
        optimi_360_spin_signup_step_clear();
        wp_safe_redirect($back);
        exit;
    }

    if (!optimi_360_spin_contact_allowed()) {
        // A stale or forged form posted before the choice of EU or Global sends nothing (how-to-build 5.14).
        wp_safe_redirect($back);
        exit;
    }

    // No plans means no terms and privacy links in view: the screen offers
    // no sign-up then, and neither does this side of it.
    $plans = optimi_360_spin_plans()['data'];
    if ($plans === null) {
        optimi_360_spin_onboarding_notice_set('plans_unavailable', null);
        wp_safe_redirect($back);
        exit;
    }

    // A closed app never shows the email field; a post that arrives anyway
    // is answered without asking the app, the way the app would answer it.
    if (optimi_360_spin_signup_mode($plans) === 'closed') {
        optimi_360_spin_signup_step_clear();
        optimi_360_spin_onboarding_notice_set('signup_closed', null);
        wp_safe_redirect($back);
        exit;
    }

    $code = null;
    if ($do === 'code' || $do === 'resend') {
        // The address of the step, never one from the form: the code proves
        // the mailbox the portal wrote to.
        if ($step === null || $step['step'] !== 'code') {
            wp_safe_redirect($back);
            exit;
        }
        $email = (string) $step['email'];
        if ($do === 'code') {
            $code = isset($_POST['code']) ? preg_replace('/\D+/', '', sanitize_text_field(wp_unslash((string) $_POST['code']))) : '';
            if (!is_string($code) || !preg_match('/^[0-9]{6}$/', $code)) {
                optimi_360_spin_onboarding_notice_set('code_shape', null);
                wp_safe_redirect($back);
                exit;
            }
        }
    } else {
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '';
        if ($email === '' || !is_email($email)) {
            optimi_360_spin_onboarding_notice_set('bad_request', __('That doesn\'t look like an email address.', 'optimi-360-spin'));
            wp_safe_redirect($back);
            exit;
        }
    }

    // The owner's choice of the first page travels with the signup (how-to-build 5.14).
    $extra  = optimi_360_spin_data_region_signup_extra();
    // And the owner's language (1.11.0, how-to-build 5.1): the one chosen in the plugin's switch,
    // else English (the screens' language; optimi_360_spin_owner_language()), two letters. The portal makes the new client in it when it
    // speaks it (its welcome mail included), and in English otherwise. The code step sends it too.
    $extraForSignup = $extra;
    $language       = optimi_360_spin_owner_language();
    if ($language !== '') {
        $extraForSignup['language'] = $language;
    }
    $answer = optimi_360_spin_keyless_client()->signup(OPTIMI_360_SPIN_SLUG, $email, optimi_360_spin_site(), $code, $extraForSignup);

    // The key: stored once and never shown. update_option_optimi_360_spin_settings
    // (settings.php) then resets the state, runs `check` and marks everything
    // as it does for a pasted key.
    if ($answer['ok'] && is_array($answer['data']) && is_string($answer['data']['key'] ?? null)
        && Client::key_well_formed($answer['data']['key'])) {
        $settings        = optimi_360_spin_settings();
        $settings['key'] = $answer['data']['key'];
        update_option('optimi_360_spin_settings', $settings);
        optimi_360_spin_signup_step_clear();

        wp_safe_redirect(add_query_arg('done', 'signup', $back));
        exit;
    }

    // The portal mailed a code first (202): the code field is next.
    if ($answer['ok'] && is_array($answer['data']) && ($answer['data']['state'] ?? null) === 'code_sent') {
        $mailed = is_string($answer['data']['email'] ?? null) && $answer['data']['email'] !== '' ? $answer['data']['email'] : $email;
        optimi_360_spin_signup_step_set(['step' => 'code', 'email' => $mailed]);
        if ($do === 'resend') {
            optimi_360_spin_onboarding_notice_set('code_resent', null);
        }
        wp_safe_redirect($back);
        exit;
    }

    $refusal = (string) ($answer['code'] ?? 'bad_answer');

    switch ($refusal) {
        case 'service_exists':
            // The key field, open, with the app's door in the portal linked
            // (20.3). The answer's `url` is not kept: the link is always
            // optimi_360_spin_app_url(), never the page of one service (1.4.5).
            optimi_360_spin_signup_step_set(['step' => 'exists', 'email' => $email,
                'nickname' => $answer['nickname'], 'message' => $answer['message']]);
            break;
        case 'pay_in_portal':
            // The portal's page for ordering this app (<portal>/apps/<slug>/new):
            // app-level, so it may be kept for this screen's button.
            optimi_360_spin_signup_step_set(['step' => 'pay', 'email' => $email, 'url' => $answer['url'],
                'nickname' => null, 'message' => $answer['message']]);
            break;
        case 'signup_closed':
            optimi_360_spin_signup_step_clear();
            optimi_360_spin_onboarding_notice_set($refusal, $answer['message']);
            break;
        default:
            // code_invalid, rate_limited on a resend, the host away in the
            // middle of the step: the code screen stays, the sentence on it.
            // Any refusal of the first step leaves the address screen as it was.
            optimi_360_spin_onboarding_notice_set($refusal, $answer['message'], $answer['retry_after']);
            break;
    }

    wp_safe_redirect($back);
    exit;
}

/** The refusal shown once, to the admin who pressed the button. */
function optimi_360_spin_onboarding_notice_set(string $code, ?string $message, ?int $retryAfter = null): void
{
    set_transient('optimi_360_spin_signup_notice_' . get_current_user_id(),
        ['code' => $code, 'message' => $message, 'retry_after' => $retryAfter], 300);
}

function optimi_360_spin_onboarding_notice_take(): ?array
{
    $key    = 'optimi_360_spin_signup_notice_' . get_current_user_id();
    $notice = get_transient($key);
    if (is_array($notice)) {
        delete_transient($key);

        return $notice;
    }

    return null;
}

// -- the step between two signup calls -------------------------------------------

/**
 * Where a signup stands for the admin who started it: `code` (the portal
 * emailed a code; `email` is the address it wrote to), `exists` (a live
 * service exists; `nickname`), `pay` (buy spins in the portal; `url`, the
 * app's order page). A transient of fifteen minutes, per user - the address is
 * stored nowhere permanent, and a key stored by any door clears it.
 *
 * Only `pay` has a `url`. A step kept by a version before 1.4.5 may still
 * carry the page of one service on `exists`; it is dropped here, so the
 * screen links to the app's door (optimi_360_spin_app_url()).
 */
function optimi_360_spin_signup_step(): ?array
{
    $step = get_transient('optimi_360_spin_signup_step_' . get_current_user_id());

    if (!is_array($step) || !in_array($step['step'] ?? null, ['code', 'exists', 'pay'], true) || !is_string($step['email'] ?? null)) {
        return null;
    }
    if ($step['step'] !== 'pay' || !optimi_360_spin_link_ok($step['url'] ?? null)) {
        unset($step['url']);
    }

    return $step + ['url' => null, 'nickname' => null, 'message' => null];
}

function optimi_360_spin_signup_step_set(array $step): void
{
    set_transient('optimi_360_spin_signup_step_' . get_current_user_id(), $step, OPTIMI_360_SPIN_STEP_SECONDS);
}

function optimi_360_spin_signup_step_clear(): void
{
    delete_transient('optimi_360_spin_signup_step_' . get_current_user_id());
}

/**
 * What a signup refusal means, in the plugin's words. The app's sentence is
 * shown next to it; `portal` is true when the portal is the answer.
 */
function optimi_360_spin_signup_explanation(string $code): array
{
    switch ($code) {
        case 'signup_cap':
            return ['text' => __('This email address can\'t sign up another free website for Optimi 360 Spin. Log in to the Optimi Portal and add this website there.', 'optimi-360-spin'), 'portal' => true];
        case 'site_taken':
            return ['text' => __('This website already has a service with a working license key. Log in to the Optimi Portal to find it, or paste its license key below.', 'optimi-360-spin'), 'portal' => true];
        case 'bad_request':
            return ['text' => __('The email address or the website wasn\'t accepted. Check the address and try again.', 'optimi-360-spin'), 'portal' => false];
        case 'rate_limited':
            return ['text' => __('Too many signups from this website or address right now.', 'optimi-360-spin'), 'portal' => false];
        case 'module_outdated':
            return ['text' => __('This version of the plugin is too old for the service. Update the plugin first.', 'optimi-360-spin'), 'portal' => false];
        case 'plans_unavailable':
            return ['text' => __('We couldn\'t load the prices just now, so you can\'t sign up yet. Try again in 5 minutes.', 'optimi-360-spin'), 'portal' => false];
        case 'code_invalid':
            return ['text' => __('That code isn\'t right or has expired. Check your email and enter it again, or ask for a new code.', 'optimi-360-spin'), 'portal' => false];
        case 'code_shape':
            return ['text' => __('Enter the 6 digits from your email.', 'optimi-360-spin'), 'portal' => false];
        case 'signup_closed':
            return ['text' => __('You can\'t sign up for this app from the plugin. Create a license key on your Optimi 360 Spin page in the Optimi Portal and paste it here.', 'optimi-360-spin'), 'portal' => true];
        default:
            return ['text' => __('Optimi couldn\'t complete the signup just now. Try again in 5 minutes; nothing was created.', 'optimi-360-spin'), 'portal' => false];
    }
}

/** "Try again in 9 minutes." - the Retry-After of a 429, rounded up to minutes. */
function optimi_360_spin_retry_sentence(int $seconds): string
{
    $minutes = max(1, (int) ceil($seconds / 60));

    /* translators: %d: number of minutes */
    return sprintf(_n('Try again in %d minute.', 'Try again in %d minutes.', $minutes, 'optimi-360-spin'), $minutes);
}

// -- release on deactivation ---------------------------------------------------

/**
 * Tell the app this site lets go of the key (`unbind`). The result is kept in
 * the state for the settings page; a failure is not retried - the site can be
 * released on the portal's Connection tab too.
 *
 * $key is the key to let go of - the stored one by default, or the one that
 * was just removed from the settings. The client is built for that key
 * directly: this is the one call that runs while the plugin is stopped, and
 * it must be the LAST call made with the key (optimi_360_spin_deactivate()).
 * The request carries this site like every other; the portal releases only
 * when it matches the bound site (platform-api 19), and answers
 * key_site_mismatch naming the bound site when the key is bound elsewhere -
 * nothing was released, and the settings page says so once.
 *
 * $leave is the owner's answer to the Plugins page's "Before you go" dialog
 * (1.8.2; includes/leave.php): ['reason' => code, 'note' => string], or []
 * when there is none. It rides in this same call and in no other.
 *
 * $why is why the key goes: 'deactivated' (the plugin was deactivated) or
 * 'removed' (the owner removed the key in the settings). The settings page
 * prints the sentence that matches it (gate 0.4.2, WRONG 3).
 */
function optimi_360_spin_release_site(?string $key = null, array $leave = [], string $why = 'deactivated'): void
{
    $key ??= optimi_360_spin_settings()['key'];
    if ($key === '' || !Client::key_well_formed($key)) {
        return;
    }

    $client = optimi_360_spin_client_for($key);
    $answer = is_string($leave['reason'] ?? null) && $leave['reason'] !== ''
        ? $client->unbind_with(OPTIMI_360_SPIN_SLUG, $leave['reason'], (string) ($leave['note'] ?? ''))
        : $client->unbind(OPTIMI_360_SPIN_SLUG);
    $state  = optimi_360_spin_state();

    $state['release'] = [
        'ok'      => $answer['ok'],
        'code'    => $answer['code'],
        'message' => $answer['message'],
        'site'    => $answer['site'],
        'why'     => $why === 'removed' ? 'removed' : 'deactivated',
        'at'      => time(),
    ];
    if ($answer['ok']) {
        // The bound site and server are gone from the portal; the last
        // `check` no longer describes them.
        $state['check'] = null;
    }
    optimi_360_spin_state_save($state);
}

/// -- the screen ------------------------------------------------------------------

/**
 * The first screen (design sprint Wave 2, mockup first-screen.html, A1
 * "Drag it yourself"): left the sample 360 to drag and the two photos it was
 * made from; right the promise, three reasons and the signup card, which
 * also holds the code step, the "already a client" and "buy first" steps,
 * and the warning when the prices cannot be fetched; under both the spin
 * packs with their prices, the terms line and the key fold. Rendered by the
 * settings page while there is no key.
 */
function optimi_360_spin_render_onboarding(): void
{
    $plans    = optimi_360_spin_plans();
    $data     = $plans['data'];
    $mode     = optimi_360_spin_signup_mode($data);
    $notice   = optimi_360_spin_onboarding_notice_take();
    $step     = $mode === 'closed' ? null : optimi_360_spin_signup_step();
    $portal   = optimi_360_spin_app_url($data);   // the app's door, never one service's page
    $currency = is_array($data) && is_string($data['currency'] ?? null) ? $data['currency'] : 'EUR';
    $site     = optimi_360_spin_site();
    $photos   = plugins_url('assets/sample/', OPTIMI_360_SPIN_FILE);
    ?>
    <div class="optimi-card optimi-first optimi-onboarding">
        <div class="optimi-first-grid">
            <div class="optimi-proof">
                <div class="optimi-proof-card"><?php echo wp_kses(optimi_360_spin_sample_viewer_html(), optimi_360_spin_kses_allowed()); ?></div>
                <div class="optimi-proof-photos">
                    <figure><img src="<?php echo esc_url($photos . 'jersey-front.webp'); ?>" alt="<?php esc_attr_e('Front photo of the jersey', 'optimi-360-spin'); ?>" width="120" height="120" loading="lazy" decoding="async"><figcaption><?php echo esc_html_x('Front', 'photo side', 'optimi-360-spin'); ?></figcaption></figure>
                    <figure><img src="<?php echo esc_url($photos . 'jersey-back.webp'); ?>" alt="<?php esc_attr_e('Back photo of the jersey', 'optimi-360-spin'); ?>" width="120" height="120" loading="lazy" decoding="async"><figcaption><?php echo esc_html_x('Back', 'photo side', 'optimi-360-spin'); ?></figcaption></figure>
                    <p><b><?php esc_html_e('Made from these 2 photos, nothing else.', 'optimi-360-spin'); ?></b> <?php esc_html_e('Yours is made the same way.', 'optimi-360-spin'); ?></p>
                </div>
            </div>

            <div class="optimi-pitch">
                <h2><?php esc_html_e('Your front and back photo, as a 360° view.', 'optimi-360-spin'); ?></h2>
                <p class="optimi-sub"><?php
                    // The free truth said once, here (sprint copy 4), and only where it is true (walk W3): not on the step that
                    // asks to buy credits, not on a closed app, and not once a step is under way (the code, an account that
                    // already has Optimi 360 Spin) or Optimi couldn't be reached: then it isn't known to be true (walk W3).
                    // How many free credits a site starts with is the portal's (apps.signup_credits, mirrored in the constant).
                    $free = $mode === 'free' && $data !== null && $step === null;
                    if ($mode === 'paid') {
                        esc_html_e('Shoppers drag your product around on your own product page. You buy credits in the Optimi Portal; the plugin never asks for payment details.', 'optimi-360-spin');
                    } elseif (!$free) {
                        esc_html_e('Shoppers drag your product around on your own product page.', 'optimi-360-spin');
                    } else {
                        /* translators: %s: the free credits a new store starts with, "3" */
                        echo esc_html(sprintf(_n('Shoppers drag your product around on your own product page. A new store starts with %s free credit. No card.', 'Shoppers drag your product around on your own product page. A new store starts with %s free credits. No card.', OPTIMI_360_SPIN_SIGNUP_CREDITS, 'optimi-360-spin'), optimi_360_spin_number(OPTIMI_360_SPIN_SIGNUP_CREDITS)));
                    } ?></p>
                <ul class="optimi-reasons">
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M8 6l1.5-2h5L16 6"/><circle cx="12" cy="13" r="3.5"/></svg>
                        <span><b><?php esc_html_e('No photo shoot.', 'optimi-360-spin'); ?></b> <?php esc_html_e('Two photos you already have are enough. No turntable, no 72 photos.', 'optimi-360-spin'); ?></span></li>
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="m9 12 2 2 4-4"/></svg>
                        <span><b><?php esc_html_e('Your photos stay yours.', 'optimi-360-spin'); ?></b> <?php esc_html_e('The views between your front and back are generated from them. You see the 360 before anything shows on your store.', 'optimi-360-spin'); ?></span></li>
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        <span><b><?php esc_html_e('A failure uses no credit.', 'optimi-360-spin'); ?></b> <?php esc_html_e('A 360 that fails never uses a credit. Each 360 includes up to 3 extra takes.', 'optimi-360-spin'); ?></span></li>
                </ul>

                <?php optimi_360_spin_render_signup_notice($notice, $step, $portal); ?>
                <?php optimi_360_spin_render_signup_card($data, $mode, $step, $portal, $site); ?>

                <p class="optimi-eu"><?php
                    // What the app's code guarantees (apps/360-spin: photos never stored, deleted when the job ends): no provider
                    // named, no promise beyond that (sprint copy 3, CLAUDE.md 18).
                    esc_html_e('Processed in the EU. The 360 plays from your own website; shoppers never load anything from Optimi.', 'optimi-360-spin'); ?></p>
            </div>
        </div>

        <?php optimi_360_spin_render_packages($data, $currency, $mode); ?>
        <?php
        // The fold only where the card does not hold the key form itself (walk W3: two fields with one id).
        if ($mode !== 'closed' && !($step !== null && in_array($step['step'], ['exists', 'pay'], true))) {
            optimi_360_spin_render_key_fold();
        } ?>
    </div>
    <?php
}

/**
 * The sample 360 on the first screen: the shop viewer's own markup
 * (includes/viewer.php, optimi_360_spin_viewer_html(): the same parts in the
 * same order, one data attribute) with the plugin's bundled frames as the
 * base - 36 frames of a jersey Optimi shot and rendered once. The viewer's
 * script and style are enqueued through viewer.php's own function; nothing
 * about the sample is sent anywhere.
 */
function optimi_360_spin_sample_viewer_html(): string
{
    $base   = plugins_url('assets/sample/', OPTIMI_360_SPIN_FILE);
    $n      = 36;
    $poster = 4;   // a little past the front, so the sleeve shows it turns (the mockup's choice)
    $px     = 960;
    $name   = __('Team jersey black & yellow', 'optimi-360-spin');
    $config = ['base' => $base, 'n' => $n, 'poster' => $poster, 'front' => 0, 'w' => $px, 'h' => $px, 'label' => $name];
    /* translators: %s: the product's name */
    $alt    = sprintf(__('360° view of %s', 'optimi-360-spin'), $name);
    $src    = $base . optimi_360_spin_frame_name($poster);
    $id     = wp_unique_id('optimi-360-spin-');
    optimi_360_spin_viewer_enqueue();

    $html  = '<div class="optimi-360-spin-viewer optimi-360-spin-viewer--sample" id="' . esc_attr($id) . '"'
        . ' data-optimi-360-spin="' . esc_attr((string) wp_json_encode($config)) . '" style="aspect-ratio:1/1">';
    $html .= '<img class="optimi-360-spin__poster skip-lazy" src="' . esc_url($src) . '" width="' . (int) $px . '" height="' . (int) $px . '" decoding="async" alt="' . esc_attr($alt) . '">';
    $html .= '<div class="optimi-360-spin__stage" hidden><canvas class="optimi-360-spin__canvas" aria-hidden="true"></canvas></div>';
    $html .= '<span class="optimi-360-spin__chip" aria-hidden="true" hidden>360°</span>';
    $html .= '<div class="optimi-360-spin__controls" hidden>'
        . '<button type="button" class="optimi-360-spin__rotate-left">' . esc_html__('Rotate left', 'optimi-360-spin') . '</button>'
        . '<button type="button" class="optimi-360-spin__rotate-right">' . esc_html__('Rotate right', 'optimi-360-spin') . '</button>'
        . '<button type="button" class="optimi-360-spin__enlarge">' . esc_html__('Enlarge 360° view', 'optimi-360-spin') . '</button>'
        . '</div>';
    $html .= '<span class="optimi-360-spin__live screen-reader-text" aria-live="polite"></span>';

    return $html . '</div>';
}

/** A refusal or "code sent again", once, above the signup card. */
function optimi_360_spin_render_signup_notice(?array $notice, ?array $step, string $portal): void
{
    if ($notice === null) {
        return;
    }
    if ($notice['code'] === 'code_resent') {
        echo '<p class="optimi-strip" role="status">' . esc_html(sprintf(
            /* translators: %s: the email address the code was mailed to */
            __('A new code is on its way to %s.', 'optimi-360-spin'), (string) ($step['email'] ?? ''))) . '</p>';
        return;
    }
    $why = optimi_360_spin_signup_explanation((string) $notice['code']);
    ?>
    <div class="optimi-strip optimi-tone-bad" role="alert">
        <p class="optimi-strip-text"><strong><?php echo esc_html($why['text']); ?></strong>
            <?php if (is_int($notice['retry_after'] ?? null) && $notice['retry_after'] > 0) : ?>
                <?php echo ' ' . esc_html(optimi_360_spin_retry_sentence((int) $notice['retry_after'])); ?>
            <?php elseif ($notice['code'] === 'rate_limited') : // A no with a way out, also without the host's minutes (the native check of 1.10.0). ?>
                <?php echo ' ' . esc_html__('Try again in 5 minutes.', 'optimi-360-spin'); ?>
            <?php endif; ?>
            <?php if (is_string($notice['message']) && $notice['message'] !== '') : ?>
                <br><span class="optimi-message"><?php echo esc_html($notice['message']); ?></span>
            <?php endif; ?></p>
        <?php if ($why['portal']) : ?>
            <a class="button optimi-btn-quiet" href="<?php echo esc_url($portal); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open the Optimi Portal', 'optimi-360-spin'); ?></a>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * The signup card, by where the signup stands: the address and "Start for
 * free"; the warning when the prices could not be fetched (no sign-up is
 * offered without the terms in view); the code step; "already a client";
 * "buy your first credits"; or, on a closed app, the key alone.
 */
function optimi_360_spin_render_signup_card(?array $data, string $mode, ?array $step, string $portal, string $site): void
{
    if ($mode === 'closed') {
        // A private app, or signups from the plugin switched off: the key is the only door.
        ?>
        <div class="optimi-signup">
            <p class="optimi-lead"><?php esc_html_e('Your license key', 'optimi-360-spin'); ?></p>
            <p class="optimi-under"><?php esc_html_e('Optimi set up this service for you. Create your license key on your Optimi 360 Spin page in the Optimi Portal, paste it below, and save. The plugin checks it.', 'optimi-360-spin'); ?></p>
            <?php optimi_360_spin_render_settings_form(true, __('Connect', 'optimi-360-spin'), 'guide'); ?>
        </div>
        <?php
        return;
    }

    if ($step !== null && $step['step'] === 'code') {
        // The portal emailed the address a code (20.3): the code field, a resend, a way back.
        ?>
        <div class="optimi-signup">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('optimi_360_spin_signup'); ?>
                <input type="hidden" name="action" value="optimi_360_spin_signup">
                <input type="hidden" name="do" value="code">
                <p class="optimi-lead"><?php
                    /* translators: %s: the email address the code was sent to */
                    echo esc_html(sprintf(__('We emailed a code to %s', 'optimi-360-spin'), (string) $step['email'])); ?></p>
                <p class="optimi-under"><?php esc_html_e('Enter it to connect this website to your Optimi account. The code is valid for 10 minutes.', 'optimi-360-spin'); ?></p>
                <label for="optimi-code" class="optimi-sr"><?php esc_html_e('The code from your email', 'optimi-360-spin'); ?></label>
                <div class="optimi-code">
                    <input type="text" id="optimi-code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" spellcheck="false" placeholder="······" required>
                    <button type="submit" class="button button-primary button-hero"><?php esc_html_e('Connect', 'optimi-360-spin'); ?></button>
                </div>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-button-row">
                <?php wp_nonce_field('optimi_360_spin_signup'); ?>
                <input type="hidden" name="action" value="optimi_360_spin_signup">
                <button type="submit" class="button optimi-btn-quiet" name="do" value="resend"><?php esc_html_e('Send a new code', 'optimi-360-spin'); ?></button>
                <button type="submit" class="button optimi-btn-quiet" name="do" value="restart"><?php esc_html_e('Use another address', 'optimi-360-spin'); ?></button>
            </form>
        </div>
        <?php
        return;
    }

    if ($step !== null && $step['step'] === 'exists') {
        // The address already has a live service of this app (20.3): the key field, open.
        ?>
        <div class="optimi-signup">
            <p class="optimi-lead"><?php esc_html_e('You already have Optimi 360 Spin', 'optimi-360-spin'); ?></p>
            <p class="optimi-under"><?php
                if (is_string($step['nickname']) && $step['nickname'] !== '') {
                    /* translators: %s: the name of the service in the portal */
                    echo esc_html(sprintf(__('Your Optimi account already has Optimi 360 Spin (%s). Paste its license key below. No longer have it? Create a new one on the Connection tab of its page in the Optimi Portal; the old one stops working. For another website, add it in the Optimi Portal first.', 'optimi-360-spin'), (string) $step['nickname']));
                } else {
                    esc_html_e('Your Optimi account already has Optimi 360 Spin. Paste its license key below. No longer have it? Create a new one on the Connection tab of its page in the Optimi Portal; the old one stops working. For another website, add it in the Optimi Portal first.', 'optimi-360-spin');
                } ?></p>
            <?php if (is_string($step['message']) && $step['message'] !== '') : ?>
                <p class="optimi-message"><?php echo esc_html($step['message']); ?></p>
            <?php endif; ?>
            <div class="optimi-button-row">
                <a class="button button-primary" href="<?php echo esc_url($portal); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open the Optimi Portal', 'optimi-360-spin'); ?></a>
                <?php optimi_360_spin_render_restart(); ?>
            </div>
            <?php optimi_360_spin_render_settings_form(false, __('Connect', 'optimi-360-spin'), 'guide'); ?>
        </div>
        <?php
        return;
    }

    if ($step !== null && $step['step'] === 'pay') {
        // No free door (20.3): credits are bought in the portal, the key pasted afterwards.
        ?>
        <div class="optimi-signup">
            <p class="optimi-lead"><?php esc_html_e('Your account is ready. Buy your first credits.', 'optimi-360-spin'); ?></p>
            <p class="optimi-under"><?php esc_html_e('We\'ve emailed you a link to the Optimi Portal. Buy credits there, then create your license key on your Optimi 360 Spin page, paste it below, and save.', 'optimi-360-spin'); ?></p>
            <?php if (is_string($step['message']) && $step['message'] !== '') : ?>
                <p class="optimi-message"><?php echo esc_html($step['message']); ?></p>
            <?php endif; ?>
            <div class="optimi-button-row">
                <a class="button button-primary" href="<?php echo esc_url($step['url'] ?? $portal); ?>" target="_blank" rel="noopener"><?php esc_html_e('Buy credits in the Optimi Portal', 'optimi-360-spin'); ?></a>
                <?php optimi_360_spin_render_restart(); ?>
            </div>
            <?php optimi_360_spin_render_settings_form(false, __('Connect', 'optimi-360-spin'), 'guide'); ?>
        </div>
        <?php
        return;
    }

    if (!is_array($data)) {
        // No plans: no terms and privacy links in view, so no sign-up is offered (optimi_360_spin_signup_submit() refuses it too).
        ?>
        <div class="optimi-signup">
            <div class="optimi-unavail">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 3 2 21h20L12 3z"/><path d="M12 10v5"/><path d="M12 18h.01"/></svg>
                <div>
                    <p class="optimi-lead"><?php esc_html_e('Optimi can\'t be reached right now.', 'optimi-360-spin'); ?></p>
                    <p><?php esc_html_e('Try again in 5 minutes. Your store is not affected.', 'optimi-360-spin'); ?></p>
                </div>
            </div>
            <div class="optimi-button-row">
                <?php // The one thing that works here is the primary (walk W3: a disabled "Start for free" led). ?>
                <a class="button button-primary button-hero" href="<?php echo esc_url(admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE)); ?>"><?php esc_html_e('Try again', 'optimi-360-spin'); ?></a>
            </div>
        </div>
        <?php
        return;
    }

    // One primary action: the address and "Start for free".
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-signup">
        <?php wp_nonce_field('optimi_360_spin_signup'); ?>
        <input type="hidden" name="action" value="optimi_360_spin_signup">
        <input type="hidden" name="do" value="signup">
        <label for="optimi-email"><?php esc_html_e('Your email address', 'optimi-360-spin'); ?></label>
        <div class="optimi-signup-row">
            <input type="email" id="optimi-email" name="email" required autocomplete="email" spellcheck="false" inputmode="email" placeholder="shop@example.com"
                   value="<?php echo esc_attr((string) get_option('admin_email')); ?>">
            <button type="submit" class="button button-primary button-hero"><?php echo esc_html($mode === 'paid' ? __('Sign up', 'optimi-360-spin') : __('Start for free', 'optimi-360-spin')); ?></button>
        </div>
        <p class="optimi-next"><?php
            // What comes next differs per door (walk W3): a paid signup goes to the portal first.
            echo esc_html($mode === 'paid'
                ? __('Next: we email you a link to the Optimi Portal to buy credits.', 'optimi-360-spin')
                : __('Next: we pick a product and you see your first 360.', 'optimi-360-spin')); ?></p>
        <p class="optimi-fine"><?php
            if ($mode === 'paid') {
                /* translators: %s: this site's home URL */
                echo esc_html(sprintf(__('This creates your Optimi account for %s and emails you a link to the Optimi Portal. There you buy credits, then create your license key on your Optimi 360 Spin page. Already an Optimi client? We email you a code first.', 'optimi-360-spin'), $site));
            } else {
                /* translators: %s: this site's home URL */
                echo esc_html(sprintf(__('This sets up your free service for %s and saves the license key here. Already an Optimi client? We email you a code first.', 'optimi-360-spin'), $site));
            } ?></p>
        <p class="optimi-fine"><?php
            // The links are always there: optimi_360_spin_plans() keeps no answer without them. A sign-up is never
            // offered without the terms in view.
            printf(
                /* translators: 1: link to the terms, 2: link to the privacy statement */
                esc_html__('By signing up you agree to the %1$s and the %2$s.', 'optimi-360-spin'),
                '<a href="' . esc_url((string) $data['links']['terms']) . '" target="_blank" rel="noopener">' . esc_html__('terms', 'optimi-360-spin') . '</a>',
                '<a href="' . esc_url((string) $data['links']['privacy']) . '" target="_blank" rel="noopener">' . esc_html__('privacy policy', 'optimi-360-spin') . '</a>'
            ); ?></p>
    </form>
    <?php
}

/**
 * The credits the portal sells, from the `plans` answer, as cards with their
 * prices - number, price, "excl. VAT · €0.50 per credit" - or the line that says the
 * prices could not be fetched; then where the buying happens and what
 * fetching the packs sent (after the choice of EU or Global).
 * Shop-style (how-to-build 5.12): each pack with its price beside it.
 */
function optimi_360_spin_render_packages(?array $data, string $currency, string $mode): void
{
    $packs = is_array($data) && is_array($data['packs'] ?? null) ? array_filter($data['packs'], static fn ($p): bool => is_array($p) && isset($p['name'], $p['price_cents'])) : [];
    ?>
    <div class="optimi-packs-h">
        <h3><?php esc_html_e('Credits and prices', 'optimi-360-spin'); ?></h3>

        <span><?php esc_html_e('1 credit = 1 product. Each 360 includes up to 3 extra takes.', 'optimi-360-spin'); ?></span>
    </div>
    <?php if (!is_array($data)) : ?>
        <div class="optimi-packs-off"><?php esc_html_e('Packs and prices show again once Optimi can be reached.', 'optimi-360-spin'); ?></div>
    <?php elseif ($packs !== []) : ?>
        <div class="optimi-packs">
            <?php foreach ($packs as $pack) : $units = isset($pack['units']) && is_numeric($pack['units']) ? (int) $pack['units'] : 0; ?>
                <div class="optimi-pack">
                    <div class="optimi-pack-n"><?php
                        if ($units > 0) {
                            echo esc_html(optimi_360_spin_number($units)) . '<small>' . esc_html(_n('credit', 'credits', $units, 'optimi-360-spin')) . '</small>';
                        } else {
                            echo esc_html((string) $pack['name']);
                        } ?></div>
                    <div class="optimi-pack-p"><?php echo esc_html(optimi_360_spin_price((int) $pack['price_cents'], $currency)); ?></div>
                    <div class="optimi-pack-per"><?php
                        echo esc_html($units > 0
                            /* translators: %s: the price of one credit, "€0.50" */
                            ? sprintf(__('excl. VAT · %s per credit', 'optimi-360-spin'), optimi_360_spin_price((int) round((int) $pack['price_cents'] / $units), $currency))
                            : __('excl. VAT', 'optimi-360-spin')); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="optimi-terms"><?php
        echo esc_html(($mode === 'paid'
            ? __('Checkout is in the Optimi Portal; prices excl. VAT. You buy credits and find your invoices there.', 'optimi-360-spin')
            : __('Checkout is in the Optimi Portal; prices excl. VAT.', 'optimi-360-spin')) . ' '
            . __('To show the packs, the plugin asks Optimi for them. Only the plugin version goes along, nothing about your website or your visitors.', 'optimi-360-spin')); ?></p>
    <?php
}

/** The manual door: "I already have a license key", folded, under the packs. */
function optimi_360_spin_render_key_fold(): void
{
    ?>
    <details class="optimi-fold">
        <summary><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><span><?php esc_html_e('I already have a license key', 'optimi-360-spin'); ?></span></summary>
        <div class="optimi-fold-body">
            <p><?php esc_html_e('A license key from the Optimi Portal, for a service Optimi set up for you. Paste it here and connect.', 'optimi-360-spin'); ?></p>
            <?php optimi_360_spin_render_settings_form(false, __('Connect', 'optimi-360-spin'), 'guide'); ?>
        </div>
    </details>
    <?php
}

/** "Use another address" beside the screens that reached the portal: back to the address screen. */
function optimi_360_spin_render_restart(): void
{
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-inline">
        <?php wp_nonce_field('optimi_360_spin_signup'); ?>
        <input type="hidden" name="action" value="optimi_360_spin_signup">
        <button type="submit" class="button optimi-btn-quiet" name="do" value="restart"><?php esc_html_e('Use another address', 'optimi-360-spin'); ?></button>
    </form>
    <?php
}

// -- where the data is processed (how-to-build 5.14), copied from AI Product Reviews ---
//
// THE FIRST PAGE: two equal cards, no preselection, no skip. Its press is the
// consent: nothing reaches Optimi before it (optimi_360_spin_contact_allowed()).
// Kept here until the portal holds it; the signup carries it, or a key holder
// posts it to `data-region` after a `check` that answers none. A refused post
// is never the connection state. Changed only in the Optimi Portal.

const OPTIMI_360_SPIN_DATA_REGION_OPTION = 'optimi_360_spin_data_region';
const OPTIMI_360_SPIN_DATA_REGION_SENT   = 'optimi_360_spin_data_region_sent';
const OPTIMI_360_SPIN_DATA_REGIONS       = ['eu', 'global'];

function optimi_360_spin_data_region_stored(): ?string
{
    $value = get_option(OPTIMI_360_SPIN_DATA_REGION_OPTION, '');

    return is_string($value) && in_array($value, OPTIMI_360_SPIN_DATA_REGIONS, true) ? $value : null;
}

function optimi_360_spin_data_region_forget(): void
{
    delete_option(OPTIMI_360_SPIN_DATA_REGION_OPTION);
    delete_option(OPTIMI_360_SPIN_DATA_REGION_SENT);
}

/** What the last `check` said: ['known' => did it carry the field, 'value' => eu, global or null]. */
function optimi_360_spin_data_region_checked(): array
{
    $check = optimi_360_spin_state()['check'] ?? null;
    if (!is_array($check) || empty($check['data_region_known'])) {
        return ['known' => false, 'value' => null];
    }

    return ['known' => true, 'value' => in_array($check['data_region'] ?? null, OPTIMI_360_SPIN_DATA_REGIONS, true) ? $check['data_region'] : null];
}

/** Is the first page due: no key and no choice kept, or a key whose check answered none and none kept. */
function optimi_360_spin_data_page_due(): bool
{
    if (optimi_360_spin_data_region_stored() !== null) {
        return false;
    }
    if (optimi_360_spin_settings()['key'] === '') {
        return true;
    }
    $checked = optimi_360_spin_data_region_checked();

    return $checked['known'] && $checked['value'] === null;
}

function optimi_360_spin_data_region_signup_extra(): array
{
    $region = optimi_360_spin_data_region_stored();

    return $region !== null ? ['data_region' => $region] : [];
}

/** POST /360-spin/v1/data-region with the kept choice, never through optimi_360_spin_record(). */
function optimi_360_spin_data_region_post(): ?array
{
    $region = optimi_360_spin_data_region_stored();
    $client = optimi_360_spin_client();
    if ($region === null || $client === null) {
        return null;
    }
    $answer = $client->submit(OPTIMI_360_SPIN_SLUG, 'data-region', ['data_region' => $region]);
    if ($answer['ok']) {
        delete_option(OPTIMI_360_SPIN_DATA_REGION_OPTION);
        update_option(OPTIMI_360_SPIN_DATA_REGION_SENT, time(), false);
        $held  = $answer['data']['data_region'] ?? null;
        $state = optimi_360_spin_state();
        if (is_array($state['check']) && in_array($held, OPTIMI_360_SPIN_DATA_REGIONS, true)) {
            $state['check']['data_region']       = $held;
            $state['check']['data_region_known'] = true;
            optimi_360_spin_state_save($state);
        }
    }

    return $answer;
}

/** After every `check`: a choice answered drops ours; none answered posts ours, if any. */
function optimi_360_spin_data_region_follow(array $answer): void
{
    if (!$answer['ok'] || !is_array($answer['data'])) {
        return;
    }
    if (in_array($answer['data']['data_region'] ?? null, OPTIMI_360_SPIN_DATA_REGIONS, true)) {
        optimi_360_spin_data_region_forget();
        return;
    }
    optimi_360_spin_data_region_post();
}

/** "Choose EU" / "Choose Global": the press that is the consent (how-to-build 5.14). */
function optimi_360_spin_data_region_submit(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_data_region');
    $region = isset($_POST['optimi_360_spin_data_region']) ? sanitize_key(wp_unslash((string) $_POST['optimi_360_spin_data_region'])) : '';
    $done   = '';
    if (in_array($region, OPTIMI_360_SPIN_DATA_REGIONS, true)) {
        if (optimi_360_spin_data_region_stored() === null) {
            update_option(OPTIMI_360_SPIN_DATA_REGION_OPTION, $region, false);
            delete_option(OPTIMI_360_SPIN_DATA_REGION_SENT);
        }
        $done = 'data_' . $region;
        if (optimi_360_spin_settings()['key'] !== '') {
            $answer = optimi_360_spin_data_region_post();
            if (!is_array($answer) || !$answer['ok']) {
                $done = 'data_later';
            }
        }
    }
    if ($done !== '') {
        optimi_360_spin_data_region_flash_set($done);   // shown once, never carried in the address
    }
    wp_safe_redirect(admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE));
    exit;
}

/** The line after a choice, for the admin who pressed: a per-user transient of a minute. */
function optimi_360_spin_data_region_flash_set(string $done): void
{
    set_transient('optimi_360_spin_data_flash_' . get_current_user_id(), $done, MINUTE_IN_SECONDS);
}

function optimi_360_spin_data_region_flash_take(): string
{
    $key  = 'optimi_360_spin_data_flash_' . get_current_user_id();
    $done = get_transient($key);
    if (!is_string($done)) {
        return '';
    }
    delete_transient($key);

    return $done;
}

/** The line after a choice, at the top of the plugin's page (settings.php prints it; never an admin_notices hook). */
function optimi_360_spin_render_data_flash(string $done): void
{
    $texts = [
        'data_eu'     => __('Saved. Your store\'s data is processed in the EU.', 'optimi-360-spin'),
        'data_global' => __('Saved. Your store\'s data is processed in the Optimi location closest to your store.', 'optimi-360-spin'),
        'data_later'  => __('Your choice is saved here. Optimi didn\'t answer just now, so the plugin sends it at the next check.', 'optimi-360-spin'),
    ];
    if (!isset($texts[$done])) {
        return;
    }
    echo '<p class="optimi-strip' . ($done === 'data_later' ? ' optimi-tone-warn' : '') . '" role="status">' . esc_html($texts[$done]) . '</p>';
}

/** The EU flag: twelve gold stars in a circle on blue, drawn here. */
function optimi_360_spin_eu_flag_svg(): string
{
    $star = static function (float $cx, float $cy, float $r): string {
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $a        = -M_PI / 2 + $i * M_PI / 5;
            $len      = $i % 2 === 0 ? $r : $r * 0.382;
            $points[] = round($cx + $len * cos($a), 2) . ',' . round($cy + $len * sin($a), 2);
        }

        return '<polygon points="' . implode(' ', $points) . '"/>';
    };
    $stars = '';
    for ($i = 0; $i < 12; $i++) {
        $a      = -M_PI / 2 + $i * M_PI / 6;
        $stars .= $star(36 + 13.5 * cos($a), 24 + 13.5 * sin($a), 2.6);
    }

    return '<svg class="optimi-360-spin-region-flag" viewBox="0 0 72 48" width="96" height="64" aria-hidden="true" focusable="false">'
        . '<rect width="72" height="48" rx="6" fill="#003399"/><g fill="#ffcc00">' . $stars . '</g></svg>';
}

function optimi_360_spin_globe_svg(): string
{
    return '<svg class="optimi-360-spin-region-globe" viewBox="0 0 48 48" width="48" height="48" aria-hidden="true" focusable="false"'
        . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">'
        . '<circle cx="24" cy="24" r="20"/><ellipse cx="24" cy="24" rx="8.5" ry="20"/>'
        . '<path d="M4 24h40M7.5 13.5h33M7.5 34.5h33"/></svg>';
}

function optimi_360_spin_check_svg(): string
{
    return '<svg class="optimi-360-spin-region-tick" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"'
        . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3L13 4.5"/></svg>';
}

function optimi_360_spin_region_icon(string $which): string
{
    $paths = [
        'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M8.8 12.2l2.2 2.1 4.3-4.4"/>',
        'nobody' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.8-3.6 3.6-5.5 7-5.5s6.2 1.9 7 5.5"/><path d="M4 4l16 16"/>',
        'store'  => '<path d="M4 9.5L5.5 4h13L20 9.5"/><path d="M4 9.5c0 1.4 1.1 2.5 2.7 2.5s2.6-1.1 2.6-2.5c0 1.4 1.1 2.5 2.7 2.5s2.7-1.1 2.7-2.5c0 1.4 1 2.5 2.6 2.5S20 10.9 20 9.5"/><path d="M5.5 12v8h13v-8M10 20v-4.5h4V20"/>',
        'switch' => '<path d="M7 7h11l-3-3M17 17H6l3 3"/>',
    ];

    return '<svg class="optimi-360-spin-region-svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none"'
        . ' stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $paths[$which] . '</svg>';
}

/**
 * The first page (how-to-build 5.14), AI Product Reviews's layout with Optimi
 * 360 Spin's words: what is processed is the store's product photos. The lines
 * that hold for both cards say what the plugin sends and nothing more: nothing
 * about the shoppers, and the photos are deleted once the work on them is done.
 */
function optimi_360_spin_render_data_page(): void
{
    $cards = [
        'eu' => [
            'icon'   => optimi_360_spin_eu_flag_svg(),
            'title'  => __('European Union', 'optimi-360-spin'),
            'lead'   => __('Processed and stored entirely within the EU', 'optimi-360-spin'),
            'lines'  => [
                __('Compliant with EU privacy law by design.', 'optimi-360-spin'),
                __('Your product photos stay in the EU.', 'optimi-360-spin'),
                __('Fast servers, close by.', 'optimi-360-spin'),
            ],
            'badges' => [__('GDPR', 'optimi-360-spin'), __('EU data residency', 'optimi-360-spin'), __('ISO 27001', 'optimi-360-spin')],
            'button' => __('Choose EU', 'optimi-360-spin'),
        ],
        'global' => [
            'icon'   => optimi_360_spin_globe_svg(),
            'title'  => __('Global', 'optimi-360-spin'),
            'lead'   => __('Processed in the Optimi location closest to your store', 'optimi-360-spin'),
            'lines'  => [
                __('The best speed and connectivity, wherever your store is.', 'optimi-360-spin'),
                __('The same security and the same features.', 'optimi-360-spin'),
                __('You can change it later.', 'optimi-360-spin'),
            ],
            'badges' => [],
            'button' => __('Choose Global', 'optimi-360-spin'),
        ],
    ];
    $promises = [
        'nobody' => __('Nothing about your shoppers is sent', 'optimi-360-spin'),
        'store'  => __('Your photos are deleted once the work on them is done', 'optimi-360-spin'),
        'switch' => __('Change your choice any time in the Optimi Portal', 'optimi-360-spin'),
    ];
    ?>
    <section class="optimi-360-spin-region" aria-labelledby="optimi-360-spin-region-title">
        <header class="optimi-360-spin-region-hero">
            <p class="optimi-360-spin-region-eyebrow"><?php echo wp_kses(optimi_360_spin_region_icon('shield'), optimi_360_spin_kses_allowed()); ?><span><?php esc_html_e('Your data, your choice', 'optimi-360-spin'); ?></span></p>
            <h2 id="optimi-360-spin-region-title"><?php esc_html_e('Where is your store\'s data processed?', 'optimi-360-spin'); ?></h2>
            <p class="optimi-360-spin-region-lede"><?php esc_html_e('Choose where Optimi processes your product photos. Your choice is kept with your service.', 'optimi-360-spin'); ?></p>
            <p class="optimi-360-spin-region-statement"><?php esc_html_e('Optimi was built in the EU under EU law. Compliance is not a feature we add later.', 'optimi-360-spin'); ?></p>
        </header>
        <div class="optimi-360-spin-region-cards">
            <?php foreach ($cards as $region => $card) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-360-spin-region-card optimi-360-spin-region-<?php echo esc_attr($region); ?>" aria-labelledby="optimi-360-spin-region-<?php echo esc_attr($region); ?>-title">
                    <?php wp_nonce_field('optimi_360_spin_data_region'); ?>
                    <input type="hidden" name="action" value="optimi_360_spin_data_region">
                    <input type="hidden" name="optimi_360_spin_data_region" value="<?php echo esc_attr($region); ?>">
                    <span class="optimi-360-spin-region-icon"><?php echo wp_kses($card['icon'], optimi_360_spin_kses_allowed()); ?></span>
                    <h3 id="optimi-360-spin-region-<?php echo esc_attr($region); ?>-title"><?php echo esc_html($card['title']); ?></h3>
                    <p class="optimi-360-spin-region-lead"><?php echo esc_html($card['lead']); ?></p>
                    <ul class="optimi-360-spin-region-lines">
                        <?php foreach ($card['lines'] as $line) : ?>
                            <li><?php echo wp_kses(optimi_360_spin_check_svg(), optimi_360_spin_kses_allowed()); ?><span><?php echo esc_html($line); ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($card['badges'] !== []) : ?>
                        <ul class="optimi-360-spin-region-badges" aria-label="<?php esc_attr_e('Standards', 'optimi-360-spin'); ?>">
                            <?php foreach ($card['badges'] as $badge) : ?><li><?php echo wp_kses(optimi_360_spin_region_icon('shield'), optimi_360_spin_kses_allowed()); ?><span><?php echo esc_html($badge); ?></span></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <p class="optimi-360-spin-region-action"><button type="submit" class="button button-primary button-hero"><?php echo esc_html($card['button']); ?></button></p>
                </form>
            <?php endforeach; ?>
        </div>
        <p class="optimi-360-spin-region-later"><?php esc_html_e('You can change this later in the Optimi Portal.', 'optimi-360-spin'); ?></p>
        <ul class="optimi-360-spin-region-promises">
            <?php foreach ($promises as $icon => $text) : ?>
                <li><span class="optimi-360-spin-region-promise-icon"><?php echo wp_kses(optimi_360_spin_region_icon($icon), optimi_360_spin_kses_allowed()); ?></span><span><?php echo esc_html($text); ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php
}

/** "Your data: processed in the EU." in the connection card, with the way to change it. */
function optimi_360_spin_render_data_line(string $portal): void
{
    $checked = optimi_360_spin_data_region_checked();
    $stored  = optimi_360_spin_data_region_stored();
    $words   = [
        'eu'     => __('processed in the EU.', 'optimi-360-spin'),
        'global' => __('processed in the Optimi location closest to your store.', 'optimi-360-spin'),
    ];
    if ($checked['value'] !== null) {
        $text = $words[$checked['value']];
    } elseif ($stored !== null) {
        $text = $stored === 'eu'
            ? __('you chose the EU. It\'s saved with your service at the next check.', 'optimi-360-spin')
            : __('you chose Global. It\'s saved with your service at the next check.', 'optimi-360-spin');
    } else {
        $text = __('not chosen yet.', 'optimi-360-spin');
    }
    ?>
    <div class="optimi-360-spin-data-line" id="optimi-360-spin-data">
        <p class="optimi-360-spin-data-text"><strong><?php
            /* translators: the start of a line in the connection card: "Your data: processed in the EU." */
            esc_html_e('Your data:', 'optimi-360-spin'); ?></strong> <span><?php echo esc_html($text); ?></span></p>
        <?php if ($checked['value'] === null && $stored === null) : ?>
            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE)); ?>"><?php esc_html_e('Choose EU or Global', 'optimi-360-spin'); ?></a>
        <?php else : ?>
            <a class="button" href="<?php echo esc_url($portal); ?>" target="_blank" rel="noopener"><?php esc_html_e('Change in the Optimi Portal', 'optimi-360-spin'); ?></a>
        <?php endif; ?>
    </div>
    <?php
}
