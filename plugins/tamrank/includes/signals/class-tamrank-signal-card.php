<?php
/**
 * Tam Rank™ — the card contract.
 *
 * A signal's payload has two halves. `card` is everything the free plugin
 * renders, already translated by the detector. `detail` is the detector's own
 * scratch space and is, from here, an opaque blob: this class never opens it,
 * never counts it, never passes it on.
 *
 * That split is the whole point of the seam. A detector lives outside this
 * renderer — the PRO add-on registers its own through a filter — so the free
 * plugin holds no line of code that knows what a decline, a CTR gap or a
 * near-winner is, and it holds no line that trusts a detector either. What
 * arrives is plain text and a key from a list this file owns; anything else is
 * cut down to size or dropped.
 *
 * Five rules, all enforced here and nowhere else:
 *
 *   1. Only the fields in ALLOWED_FIELDS are read. An unknown key is ignored.
 *   2. `icon` is a key from ICONS. Unknown → DEFAULT_ICON. Markup in the
 *      payload is never markup on the screen.
 *   3. Every string is escaped at render time. The detector delivers text.
 *   4. `evidence` is at most 3 items, label ≤ 40 and value ≤ 24 characters.
 *   5. `v` is checked. A payload from a future contract is skipped whole,
 *      never half-rendered.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Signal_Card
{
    /** Highest payload version this renderer understands. */
    const VERSION = 1;

    /** Hard caps on the evidence row (contract §4). */
    const EVIDENCE_MAX   = 3;
    const LABEL_MAX      = 40;
    const VALUE_MAX      = 24;

    /** Fallback icon for an unknown key. */
    const DEFAULT_ICON = 'default';

    /**
     * The closed set of card fields. Anything outside this list is not read.
     *
     * The contract doc writes out five (icon, headline, explain, evidence,
     * cta); the approved v3 design also carries the coloured tag and the grey
     * provenance line above the headline, and both are detector-specific
     * translated strings that the free plugin cannot derive for itself — a
     * free renderer that knew "Daling" would know what a decline is. They are
     * therefore part of the card, as `label` and `source`.
     *
     * @var string[]
     */
    const ALLOWED_FIELDS = array('icon', 'label', 'source', 'headline', 'explain', 'evidence', 'cta');

    /**
     * The icon whitelist. Owned by the free plugin, keyed by intent, and it
     * carries the tone as well: a detector picks an icon, never a colour, so a
     * hostile payload cannot paint itself green.
     *
     * @return array<string,array{tone:string,path:string}>
     */
    public static function icons()
    {
        return array(
            'default' => array(
                'tone' => 'neutral',
                'path' => '<circle cx="12" cy="12" r="9"/><path d="M12 16v-5"/><path d="M12 8h.01"/>',
            ),
            'trend-up' => array(
                'tone' => 'positive',
                'path' => '<path d="M5 16l4-4 3 3 7-8"/><path d="M14 7h5v5"/>',
            ),
            'trend-down' => array(
                'tone' => 'negative',
                'path' => '<path d="M5 8l4 4 3-3 7 8"/><path d="M14 17h5v-5"/>',
            ),
            'alert-404' => array(
                'tone' => 'warning',
                'path' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6"/><path d="M12 17h.01"/>',
            ),
            'alert' => array(
                'tone' => 'warning',
                'path' => '<path d="M10.3 4.3 1.9 18a2 2 0 0 0 1.7 3h16.8a2 2 0 0 0 1.7-3L13.7 4.3a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
            ),
            'search' => array(
                'tone' => 'neutral',
                'path' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
            ),
            'link' => array(
                'tone' => 'neutral',
                'path' => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
            ),
            'clock' => array(
                'tone' => 'neutral',
                'path' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
            ),
            'gauge' => array(
                'tone' => 'neutral',
                'path' => '<path d="M4 18a8 8 0 1 1 16 0"/><path d="m12 14 4-4"/>',
            ),
        );
    }

    /**
     * Turn a stored payload into a card this renderer is willing to paint, or
     * null when it must be skipped.
     *
     * Never touches $payload['detail'].
     *
     * @param string|array $payload Stored JSON (or an already decoded array).
     * @return array|null Normalised card, or null when the payload is unusable.
     */
    public static function normalise($payload)
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }

        if (!is_array($payload) || empty($payload['card']) || !is_array($payload['card'])) {
            return null;
        }

        // Rule 5: a payload from a contract we do not know is skipped whole.
        $version = isset($payload['v']) ? $payload['v'] : 0;
        if (!is_numeric($version) || (int) $version < 1 || (int) $version > self::VERSION) {
            return null;
        }

        $raw = $payload['card'];

        // Rule 1: read the closed set, nothing else.
        $card = array();
        foreach (self::ALLOWED_FIELDS as $field) {
            $card[$field] = isset($raw[$field]) ? $raw[$field] : null;
        }

        // Rule 2: an icon is a key, and the key decides the tone.
        $icons = self::icons();
        $icon  = is_string($card['icon']) ? $card['icon'] : '';
        if (!isset($icons[$icon])) {
            $icon = self::DEFAULT_ICON;
        }

        $headline = self::text($card['headline']);
        if ($headline === '') {
            return null;
        }

        return array(
            'icon'     => $icon,
            'tone'     => $icons[$icon]['tone'],
            'label'    => self::clip(self::text($card['label']), 24),
            'source'   => self::clip(self::text($card['source']), 80),
            'headline' => self::clip($headline, 160),
            'explain'  => self::clip(self::text($card['explain']), 240),
            'evidence' => self::evidence($card['evidence']),
            'cta'      => self::cta($card['cta']),
        );
    }

    /**
     * Rule 4: at most three items, each with a clipped label and value and a
     * tone from a fixed set.
     *
     * @param mixed $evidence Raw evidence from the payload.
     * @return array[]
     */
    private static function evidence($evidence)
    {
        if (!is_array($evidence)) {
            return array();
        }

        $out = array();

        foreach ($evidence as $item) {
            if (count($out) >= self::EVIDENCE_MAX) {
                break;
            }

            if (!is_array($item)) {
                continue;
            }

            $label = self::clip(self::text(isset($item['label']) ? $item['label'] : ''), self::LABEL_MAX);
            $value = self::clip(self::text(isset($item['value']) ? $item['value'] : ''), self::VALUE_MAX);

            if ($label === '' && $value === '') {
                continue;
            }

            $tone = isset($item['tone']) && is_string($item['tone']) ? $item['tone'] : 'neutral';
            if (!in_array($tone, array('positive', 'negative', 'neutral'), true)) {
                $tone = 'neutral';
            }

            $out[] = array('label' => $label, 'value' => $value, 'tone' => $tone);
        }

        return $out;
    }

    /**
     * The single primary action. An off-site or unsafe URL is dropped rather
     * than rendered: the section links into the plugin, not out of it.
     *
     * @param mixed $cta Raw cta from the payload.
     * @return array|null
     */
    private static function cta($cta)
    {
        if (!is_array($cta)) {
            return null;
        }

        // Korter dan een evidence-label: dit staat op een knop, en een knop van
        // veertig tekens duwt de kolom ernaast weg.
        $label = self::clip(self::text(isset($cta['label']) ? $cta['label'] : ''), 24);
        $url   = isset($cta['url']) && is_string($cta['url']) ? $cta['url'] : '';

        if ($label === '' || $url === '') {
            return null;
        }

        // esc_url_raw drops javascript: and data: outright; the admin-host test
        // keeps a detector from turning a dashboard row into an off-site link.
        $url = esc_url_raw($url);
        if ($url === '' || strpos($url, admin_url()) !== 0) {
            return null;
        }

        return array('label' => $label, 'url' => $url);
    }

    /**
     * Flatten whatever arrived to a single line of plain text.
     *
     * Tags are stripped here as well as escaped at render time — belt and
     * braces, and it keeps a clipped string from ending mid-entity.
     *
     * @param mixed $value Raw value.
     * @return string
     */
    private static function text($value)
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (!is_string($value)) {
            return '';
        }

        $value = wp_strip_all_tags($value, true);

        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * Clip to a character budget, with an ellipsis when something was lost.
     *
     * @param string $value Text.
     * @param int    $max   Character budget.
     * @return string
     */
    private static function clip($value, $max)
    {
        $max = (int) $max;

        if ($value === '' || $max <= 0) {
            return '';
        }

        if (function_exists('mb_strlen') && mb_strlen($value, 'UTF-8') > $max) {
            return rtrim(mb_substr($value, 0, $max - 1, 'UTF-8')) . '…';
        }

        if (!function_exists('mb_strlen') && strlen($value) > $max) {
            return rtrim(substr($value, 0, $max - 1)) . '…';
        }

        return $value;
    }

    /**
     * The icon as inline SVG, built from the whitelist. The payload never
     * supplies markup, so there is nothing here to sanitise.
     *
     * @param string $key Whitelisted icon key.
     * @return string
     */
    public static function icon_svg($key)
    {
        $icons = self::icons();
        if (!isset($icons[$key])) {
            $key = self::DEFAULT_ICON;
        }

        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
            . 'stroke-linecap="round" stroke-linejoin="round">'
            . $icons[$key]['path']
            . '</svg>';
    }
}
