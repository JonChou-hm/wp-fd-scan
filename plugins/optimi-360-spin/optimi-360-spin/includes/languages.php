<?php
/**
 * Languages (CLAUDE.md 19, how-to-build 5.12 and 12): English source; Dutch
 * shipped from the first line, German, Spanish, French, Portuguese and Italian
 * with the full pack, in the structure of Optimi AI Product Reviews 0.1.1
 * (itself Optimi AI Search 1.13.0's), renamed. Every other locale of a shipped
 * language reads that language's file (nl_BE reads nl_NL, de_AT and de_CH
 * de_DE, fr_BE and fr_CA fr_FR, pt_BR pt_PT, every Spanish locale es_ES).
 * Who reads what:
 *
 *   the owner's screens   the plugin's own switch (includes/admin-lang.php),
 *                         the product's box on WordPress's product screen too
 *                         (optimi_360_spin_in_admin_locale())
 *   the batch email       the language of the owner who pressed Create
 *                         (includes/batch.php)
 *   what a shopper reads  the viewer's buttons, the disclosure: the visited page
 *
 * Our words in one locale come from optimi_360_spin_in_locale(): our own text
 * domain, set aside and loaded in that locale for the one call, never
 * switch_to_locale() (it needs WordPress's core pack and reloads every
 * plugin). Numbers, prices and month names follow our words through the
 * tables below, not WordPress's core pack, which a site may lack for the
 * language the owner chose.
 *
 * And the one product a spin belongs to: the parent of a variation, and under
 * WPML or Polylang the translation group's original (one 360 per group).
 */

defined('ABSPATH') || exit;

/**
 * The locales shipped, English first (the source), each as
 * languages/optimi-360-spin-<locale>.mo, the full pack (CLAUDE.md 19). Every
 * other locale of these languages reads the one file of its language
 * (optimi_360_spin_shipped_locale(), optimi_360_spin_mofile()): nl_BE and
 * nl_NL_formal the Dutch file (Dutch says je, CLAUDE.md 19), de_AT, de_CH and
 * the formal German locales the German one (the owner's screens say du, and
 * this plugin has no buyer to address with Sie), every Spanish locale es_ES,
 * fr_BE and fr_CA fr_FR, pt_BR and pt_AO pt_PT. A language pack from
 * translate.wordpress.org for the exact locale, when the site has one, is
 * read instead: WordPress's own order.
 */
const OPTIMI_360_SPIN_LOCALES = ['en_US', 'nl_NL', 'de_DE', 'es_ES', 'fr_FR', 'pt_PT', 'it_IT'];

/** Two lower-case letters of a locale or language code: nl_NL -> nl. */
function optimi_360_spin_lang_code($value): string
{
    $code = strtolower(substr((string) $value, 0, 2));

    return preg_match('/^[a-z]{2}$/', $code) === 1 ? $code : '';
}

/** The shipped locale a locale reads: itself when shipped, else the first shipped locale of its language, else null. */
function optimi_360_spin_shipped_locale(string $locale): ?string
{
    if (in_array($locale, OPTIMI_360_SPIN_LOCALES, true)) {
        return $locale;
    }
    $code = optimi_360_spin_lang_code($locale);
    foreach (OPTIMI_360_SPIN_LOCALES as $shipped) {
        if ($code !== '' && substr($shipped, 0, 2) === $code) {
            return $shipped;
        }
    }

    return null;
}

/** load_textdomain_mofile for our domain: optimi-360-spin-nl_BE.mo reads optimi-360-spin-nl_NL.mo in the same directory. */
function optimi_360_spin_mofile($mofile, $domain)
{
    $prefix = 'optimi-360-spin-';
    $base   = is_string($mofile) ? basename($mofile) : '';
    if ($domain !== 'optimi-360-spin' || !str_starts_with($base, $prefix) || !str_ends_with($base, '.mo')
        || optimi_360_spin_translation_exists($mofile)) {
        return $mofile;
    }
    $locale  = substr($base, strlen($prefix), -3);
    $shipped = optimi_360_spin_shipped_locale($locale);
    if ($shipped === null || $shipped === $locale || $shipped === 'en_US') {
        return $mofile;
    }
    $mapped = dirname($mofile) . '/' . $prefix . $shipped . '.mo';

    return optimi_360_spin_translation_exists($mapped) ? $mapped : $mofile;
}

function optimi_360_spin_translation_exists(string $mofile): bool
{
    return is_readable($mofile) || is_readable(substr($mofile, 0, -3) . '.l10n.php');
}

/** The translation file of a shipped locale: a language pack's when the site has one, else ours; null when neither. */
function optimi_360_spin_translation_file(string $locale): ?string
{
    foreach ([WP_LANG_DIR . '/plugins/', OPTIMI_360_SPIN_DIR . 'languages/'] as $dir) {
        $file = $dir . 'optimi-360-spin-' . $locale . '.mo';
        if (optimi_360_spin_translation_exists($file)) {
            return $file;
        }
    }

    return null;
}

/**
 * Runs $fn with OUR text domain in another locale, and only ours: the
 * product's box in the switch's language on WordPress's product screen, the
 * batch email in the presser's. Any locale is read through its shipped one; a
 * locale of a language we do not ship reads English.
 */
function optimi_360_spin_in_locale(string $locale, callable $fn)
{
    global $l10n, $l10n_unloaded;

    $domain = 'optimi-360-spin';
    $locale = optimi_360_spin_shipped_locale($locale) ?? 'en_US';
    if ($locale === optimi_360_spin_words_locale()) {   // our words are in it already (the request's own, or an outer call's)
        return $fn();
    }

    $l10n          = (array) $l10n;
    $l10n_unloaded = (array) $l10n_unloaded;  // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- set aside and put back below, our domain only.
    $hadDomain     = array_key_exists($domain, $l10n);
    $keptDomain    = $hadDomain ? $l10n[$domain] : null;
    $hadUnloaded   = array_key_exists($domain, $l10n_unloaded);
    $controller    = class_exists('WP_Translation_Controller') ? WP_Translation_Controller::get_instance() : null;
    $keptLocale    = $controller !== null ? $controller->get_locale() : null;

    unset($l10n[$domain]);
    $l10n_unloaded[$domain] = true;
    if ($locale !== 'en_US') {
        $file = optimi_360_spin_translation_file($locale);
        if ($file !== null) {
            load_textdomain($domain, $file, $locale);
        }
    }
    if ($controller !== null) {
        $controller->set_locale($locale);
    }
    $outer = $GLOBALS['optimi_360_spin_in_locale'] ?? null;   // a call inside another one puts the outer locale back
    $GLOBALS['optimi_360_spin_in_locale'] = $locale;          // numbers and dates follow our words (optimi_360_spin_words_locale())
    try {
        return $fn();
    } finally {
        if ($outer !== null) {
            $GLOBALS['optimi_360_spin_in_locale'] = $outer;
        } else {
            unset($GLOBALS['optimi_360_spin_in_locale']);
        }
        if ($controller !== null && $keptLocale !== null) {
            $controller->set_locale($keptLocale);
        }
        unset($l10n[$domain]);
        if ($hadDomain) {
            $l10n[$domain] = $keptDomain;
        }
        if ($hadUnloaded) {
            $l10n_unloaded[$domain] = true;
        } else {
            unset($l10n_unloaded[$domain]);
        }
    }
}

/**
 * The shipped locale our own words are in right now: the one of
 * optimi_360_spin_in_locale() inside it (the product's box, the batch email),
 * else the one WordPress determined for this request - on the plugin's
 * screens the language chosen in the switch (includes/admin-lang.php).
 */
function optimi_360_spin_words_locale(): string
{
    $in = $GLOBALS['optimi_360_spin_in_locale'] ?? '';
    if (is_string($in) && $in !== '') {
        return $in;
    }

    return optimi_360_spin_shipped_locale((string) determine_locale()) ?? 'en_US';
}

/**
 * The decimal and thousands marks of each shipped language (Optimi AI Search's
 * table, as in Optimi AI Product Reviews), for numbers and prices. Not
 * WordPress's own marks: those come from its core language pack, so a German
 * owner on an English WordPress without the German pack would read "19.00 €"
 * in German screens. French groups thousands with a narrow no-break space
 * (U+202F), as its typography writes it. A language we do not ship reads
 * English words, so English marks.
 */
const OPTIMI_360_SPIN_NUMBER_MARKS = [
    'en' => ['.', ','],
    'nl' => [',', '.'],
    'de' => [',', '.'],
    'es' => [',', '.'],
    'fr' => [',', "\u{202F}"],
    'pt' => [',', '.'],
    'it' => [',', '.'],
];

/**
 * The month names of each shipped language, January first, so a date reads in
 * the language of the text it sits in, also where WordPress has no core pack
 * for that language. A table here, where the reference module has twelve
 * strings: the .pot is frozen before the pack (docs/briefs/language-pack.md 1).
 * The names are the ones the reference module's language files write. The
 * order of day, month and year is the translation's own date format
 * (optimi_360_spin_owner_date(), includes/state.php).
 */
const OPTIMI_360_SPIN_MONTHS = [
    'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    'nl' => ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
    'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
    'es' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
    'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
    'pt' => ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'],
    'it' => ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
];

/** [decimal mark, thousands mark] of the language our words are in. */
function optimi_360_spin_number_marks(): array
{
    return OPTIMI_360_SPIN_NUMBER_MARKS[optimi_360_spin_lang_code(optimi_360_spin_words_locale())] ?? OPTIMI_360_SPIN_NUMBER_MARKS['en'];
}

/** A number in the marks of our words' language: "1,234" / "1.234" / "1 234". $decimals for an amount like 19.00. */
function optimi_360_spin_number($n, int $decimals = 0): string
{
    [$dec, $thou] = optimi_360_spin_number_marks();

    return number_format((float) $n, $decimals, $dec, $thou);
}

/** The month names of the language our words are in: 1 => January ... 12 => December. */
function optimi_360_spin_months(): array
{
    $names = OPTIMI_360_SPIN_MONTHS[optimi_360_spin_lang_code(optimi_360_spin_words_locale())] ?? OPTIMI_360_SPIN_MONTHS['en'];

    return array_combine(range(1, 12), $names);
}

/**
 * wp_date() with the month name of our words' language for each F of the
 * format (as Optimi AI Search's optimi_ai_search_wp_date()); every other
 * format character is wp_date()'s own, and a backslash-escaped one stays as
 * it is.
 */
function optimi_360_spin_wp_date(string $format, int $time): string
{
    $name   = optimi_360_spin_months()[(int) wp_date('n', $time)] ?? '';
    $split  = static fn (string $text): array => preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $escape = static fn (string $text): string => implode('', array_map(static fn (string $c): string => chr(92) . $c, $split($text)));
    $chars  = $split($format);
    $out    = '';
    for ($i = 0, $n = count($chars); $i < $n; $i++) {
        $c = $chars[$i];
        if ($c === chr(92) && $i + 1 < $n) {
            $out .= $c . $chars[++$i];
        } elseif ($c === 'F' && $name !== '') {
            $out .= $escape($name);
        } else {
            $out .= $c;
        }
    }

    return (string) wp_date($out, $time);
}

/**
 * Italian elides the article before the 8th and the 11th (otto, undici): "il 8 novembre" becomes "l'8 novembre",
 * and the joined prepositions dal, al, del, nel, sul become dall', all', dell', nell', sull' ("dal 11 novembre" ->
 * "dall'11 novembre"). Only before one of our own dates: the number must be followed by a space and an Italian
 * month name, so the 12th, the 18th and "il 81" stay as they are, and a text without such a date comes back byte
 * for byte. Any other language: the text as it is. The apostrophe is the straight one.
 */
function optimi_360_spin_elide(string $text): string
{
    if (optimi_360_spin_lang_code(optimi_360_spin_words_locale()) !== 'it') {
        return $text;
    }
    $months = implode('|', array_map(static fn (string $m): string => preg_quote($m, '/'), optimi_360_spin_months()));

    return (string) preg_replace_callback(
        '/\b(il|dal|al|del|nel|sul) (?=(?:8|11) (?:' . $months . ')\b)/iu',
        static function (array $m): string {
            $low = strtolower($m[1]);
            $out = $low === 'il' ? "l'" : substr($low, 0, -1) . "ll'";

            return ctype_upper($m[1][0]) ? ucfirst($out) : $out;
        },
        $text
    );
}

/** sprintf() for a sentence of ours that holds a date: the Italian article before it elided (optimi_360_spin_elide()). */
function optimi_360_spin_sprintf(string $format, ...$args): string
{
    return optimi_360_spin_elide(vsprintf($format, $args));
}

/**
 * The product a spin belongs to: a variation's parent, then the translation
 * group's original (WPML: the element whose source language is null;
 * Polylang: the product in the default language). 0 when it is not a product.
 */
function optimi_360_spin_spin_product(int $productId): int
{
    $product = function_exists('wc_get_product') ? wc_get_product($productId) : null;
    if (!$product instanceof WC_Product) {
        return 0;
    }
    $id = $product->get_parent_id() ?: $product->get_id();

    if (has_filter('wpml_object_id') && has_filter('wpml_default_language')) {
        $default  = apply_filters('wpml_default_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public filter.
        $original = apply_filters('wpml_object_id', $id, 'product', true, $default); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public filter.
        if (is_numeric($original) && (int) $original > 0) {
            $id = (int) $original;
        }
    } elseif (function_exists('pll_get_post') && function_exists('pll_default_language')) {
        $original = pll_get_post($id, pll_default_language());
        if (is_numeric($original) && (int) $original > 0) {
            $id = (int) $original;
        }
    }

    return (int) $id;
}

/** "45 s", "3 min 10", "1 h 4 min": an elapsed time, always true, never a countdown. */
function optimi_360_spin_span(int $seconds): string
{
    $seconds = max(0, $seconds);
    if ($seconds < 60) {
        /* translators: %d: seconds */
        return sprintf(__('%d s', 'optimi-360-spin'), $seconds);
    }
    if ($seconds < 3600) {
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;

        /* translators: 1: minutes, 2: seconds, as in "3 min 10" */
        return $s > 0 ? sprintf(__('%1$d min %2$d', 'optimi-360-spin'), $m, $s) : sprintf(__('%d min', 'optimi-360-spin'), $m);
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);

    /* translators: 1: hours, 2: minutes, as in "1 h 4 min" */
    return sprintf(__('%1$d h %2$d min', 'optimi-360-spin'), $h, $m);
}

/**
 * A duration in a sentence, with its units: "37 seconds", "21 minutes",
 * "1 hour 4 minutes" ("Made in 21 minutes from 2 photos"). The clock form
 * "21 min 18" (optimi_360_spin_span()) is for a ticking label only (walk W3).
 */
function optimi_360_spin_duration(int $seconds): string
{
    $seconds = max(0, $seconds);
    if ($seconds < 60) {
        /* translators: %s: number of seconds */
        return sprintf(_n('%s second', '%s seconds', $seconds, 'optimi-360-spin'), optimi_360_spin_number($seconds));
    }
    $minutes = (int) round($seconds / 60);
    if ($minutes < 60) {
        /* translators: %s: number of minutes */
        return sprintf(_n('%s minute', '%s minutes', $minutes, 'optimi-360-spin'), optimi_360_spin_number($minutes));
    }
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    /* translators: %s: number of hours */
    $hours = sprintf(_n('%s hour', '%s hours', $h, 'optimi-360-spin'), optimi_360_spin_number($h));
    if ($m === 0) {
        return $hours;
    }

    /* translators: %s: number of minutes */
    return $hours . ' ' . sprintf(_n('%s minute', '%s minutes', $m, 'optimi-360-spin'), optimi_360_spin_number($m));
}
