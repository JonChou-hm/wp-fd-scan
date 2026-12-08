<?php
/**
 * TamRank Keyword Match
 *
 * The one rule for "Keyword in Title" and "Keyword in Description". Its twin in
 * JS is TamRank.meta.kwMatch() in assets/js/tr-meta-api.js; both are held to
 * the same vectors in tests/fixtures/kw-match-vectors.json, so change them
 * together or not at all.
 *
 * Outcomes:
 *   phrase    all keyword words in a row, in keyword order    → passes
 *   reordered all keyword words present, in another order     → passes
 *   partial   some keyword words present                      → fails; names the missing runs
 *   none      no keyword word present                         → fails
 *
 * A word is a run of letters and digits; case, accents and punctuation do not
 * count. A word also matches its plural in either direction: -s -es -en -n -e
 * -x, y → ies, the Dutch doubling (bak → bakken) and vowel shortening
 * (maat → maten). The stem needs at least 3 letters. Compounds do not match
 * (maat ≠ maatwerk).
 *
 * Everything counts characters, not bytes (mb_* and /u), or the 3-letter stem
 * and the doubling rule drift on multibyte letters. This class returns no
 * offsets: preg offsets are bytes, JS ranges are UTF-16, and only JS needs them.
 *
 * Known difference with JS, on purpose not "fixed": without intl the fold falls
 * back to remove_accents(), which also rewrites ß → ss, æ → ae, ø → o (and œ, ł,
 * đ, þ). NFD in JS leaves those letters alone. None of the shared vectors hit it.
 *
 * @package TamRank
 * @since 1.3.11
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Keyword_Match
{
    /**
     * Fold with Normalizer when intl is there (null), or force it on/off.
     * Only the test harness sets this, to run the remove_accents() lane.
     *
     * @var bool|null
     */
    public static $use_normalizer = null;

    /**
     * Match a focus keyword against a text.
     *
     * @param string $text    Title or description.
     * @param string $keyword Focus keyword.
     * @return array{status: string, missing: string[]} status is phrase, reordered, partial or none;
     *               missing holds the absent keyword runs (keyword spelling) and is only filled for partial.
     */
    public static function match($text, $keyword)
    {
        $keyword = (string) $keyword;
        $k = self::tokens($keyword);
        $t = self::tokens((string) $text);
        if (!$k || !$t) {
            return array('status' => 'none', 'missing' => array());
        }

        $kn = count($k);
        $tn = count($t);
        for ($i = 0; $i + $kn <= $tn; $i++) {
            $all = true;
            for ($j = 0; $j < $kn; $j++) {
                if (!self::same_word($t[$i + $j]['w'], $k[$j]['w'])) {
                    $all = false;
                    break;
                }
            }
            if ($all) {
                return array('status' => 'phrase', 'missing' => array());
            }
        }

        $found = 0;
        $runs = array();
        $run = null;
        foreach ($k as $kw) {
            $hit = false;
            foreach ($t as $tw) {
                if (self::same_word($tw['w'], $kw['w'])) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                $found++;
                $run = null;
                continue;
            }
            if ($run === null) {
                $runs[] = array();
                $run = count($runs) - 1;
            }
            $runs[$run][] = $kw['raw'];
        }

        if ($found === $kn) {
            return array('status' => 'reordered', 'missing' => array());
        }
        if ($found === 0) {
            return array('status' => 'none', 'missing' => array());
        }
        return array(
            'status'  => 'partial',
            'missing' => array_map(function ($r) { return implode(' ', $r); }, $runs),
        );
    }

    /**
     * Whether a match result counts for the score: phrase or reordered.
     *
     * @param array $match Result of match().
     * @return bool
     */
    public static function passes($match)
    {
        return is_array($match) && isset($match['status'])
            && ($match['status'] === 'phrase' || $match['status'] === 'reordered');
    }

    /**
     * Lowercase without accents: NFD, drop U+0300-U+036F, lowercase.
     *
     * @param string $s
     * @return string
     */
    public static function fold($s)
    {
        $s = (string) $s;
        $normalizer = self::$use_normalizer === null ? class_exists('Normalizer') : (bool) self::$use_normalizer;
        if ($normalizer) {
            $d = Normalizer::normalize($s, Normalizer::FORM_D);
            if ($d !== false) {
                $s = preg_replace('/[\x{0300}-\x{036F}]/u', '', $d);
            }
        } else {
            // Not remove_accents(): it also maps Ø, œ and ß (and ä to ae under
            // a German locale), which NFD leaves alone, so the browser said
            // "none" where PHP said "phrase" (scan 2 October 2026, F11).
            if (self::$fold_map === null) {
                self::$fold_map = require __DIR__ . '/class-tamrank-keyword-fold-map.php';
            }
            $s = preg_replace('/[\x{0300}-\x{036F}]/u', '', strtr($s, self::$fold_map));
        }
        return mb_strtolower($s, 'UTF-8');
    }

    /**
     * The NFD fold map, loaded on first use without intl.
     *
     * @var array<string, string>|null
     */
    private static $fold_map = null;

    /**
     * Runs of letters and digits, each folded, with the original spelling kept.
     *
     * @param string $s
     * @return array<int, array{w: string, raw: string}>
     */
    private static function tokens($s)
    {
        if ($s === '' || !preg_match_all('/[\p{L}\p{N}]+/u', $s, $m)) {
            return array();
        }
        $out = array();
        foreach ($m[0] as $raw) {
            $out[] = array('w' => self::fold($raw), 'raw' => $raw);
        }
        return $out;
    }

    /**
     * Is $l a plural form of $s?
     *
     * @param string $l Folded longer word.
     * @param string $s Folded shorter word.
     * @return bool
     */
    private static function plural($l, $s)
    {
        $sl = mb_strlen($s, 'UTF-8');
        if ($sl < 3 || mb_strlen($l, 'UTF-8') <= $sl) {
            return false;
        }
        if (mb_substr($l, 0, $sl, 'UTF-8') === $s
            && in_array(mb_substr($l, $sl, null, 'UTF-8'), array('s', 'es', 'en', 'n', 'e', 'x'), true)) {
            return true;
        }
        // bak → bakken
        if (preg_match('/[^aeiouy]$/u', $s) && $l === $s . mb_substr($s, -1, 1, 'UTF-8') . 'en') {
            return true;
        }
        // maat → maten, boom → bomen
        if (preg_match('/^(.*)([aeou])\2([^aeiouy])$/u', $s, $v) && $l === $v[1] . $v[2] . $v[3] . 'en') {
            return true;
        }
        // category → categories
        return preg_match('/[^aeiou]y$/u', $s) && $l === mb_substr($s, 0, -1, 'UTF-8') . 'ies';
    }

    /**
     * @param string $a
     * @param string $b
     * @return bool
     */
    private static function same_word($a, $b)
    {
        return $a === $b || self::plural($a, $b) || self::plural($b, $a);
    }
}
