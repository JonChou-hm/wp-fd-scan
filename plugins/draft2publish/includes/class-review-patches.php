<?php
/** Exact, bounded review edits. No model-produced document replaces the writer's draft. */
class Draft2_Free_Review_Patches {
    /** Why the last apply() returned false; logged so rejected patches can be diagnosed. */
    public static $last_rejection = '';

    private static function reject($reason) {
        self::$last_rejection = $reason;
        return false;
    }

    public static function targets($article, $meta, $excerpt, $issues) {
        $fields = self::fields($article, $meta, $excerpt);
        $targets = array();
        if (!is_array($issues)) { return $targets; }
        foreach (array_slice($issues, 0, 10, true) as $index => $issue) {
            if (!is_int($index) || !is_array($issue)) { continue; }
            $field = $issue['field'] ?? '';
            $field = array('article' => 'content', 'body' => 'content', 'meta' => 'meta_description')[$field] ?? $field;
            $needle = $issue['excerpt'] ?? '';
            if (!isset($fields[$field]) || !is_string($needle) || trim($needle) === '' || strlen($needle) > 4000) { continue; }
            $target = self::locate($fields[$field], $needle, $field === 'content');
            if ($target === false) { continue; }
            $targets[] = array('issue_index' => $index, 'field' => $field, 'original' => substr($fields[$field], $target[0], $target[1]), 'start' => $target[0], 'length' => $target[1]);
        }
        // Overlapping review excerpts (several issues in one paragraph) become a
        // single target covering their combined span, so one patch resolves them
        // together instead of no patch being possible at all.
        usort($targets, static function ($a, $b) { return array($a['field'], $a['start']) <=> array($b['field'], $b['start']); });
        $merged = array();
        foreach ($targets as $target) {
            $last = count($merged) - 1;
            if ($last >= 0 && $merged[$last]['field'] === $target['field'] && $target['start'] < $merged[$last]['start'] + $merged[$last]['length']) {
                $end = max($merged[$last]['start'] + $merged[$last]['length'], $target['start'] + $target['length']);
                $merged[$last]['length'] = $end - $merged[$last]['start'];
                $merged[$last]['issue_indexes'][] = $target['issue_index'];
                continue;
            }
            $target['issue_indexes'] = array($target['issue_index']);
            $merged[] = $target;
        }
        $fields_by_name = $fields;
        foreach ($merged as $i => $target) {
            // A combined span larger than a few paragraphs is no longer a scoped edit.
            if ($target['length'] > 4000) { unset($merged[$i]); continue; }
            sort($merged[$i]['issue_indexes']);
            $merged[$i]['issue_index'] = $merged[$i]['issue_indexes'][0];
            $merged[$i]['original'] = substr($fields_by_name[$target['field']], $target['start'], $target['length']);
        }
        usort($merged, static function ($a, $b) { return $a['issue_index'] <=> $b['issue_index']; });
        return $merged;
    }

    public static function apply($response, $article, $meta, $excerpt, $issues) {
        self::$last_rejection = '';
        if (is_string($response)) { $response = json_decode(preg_replace('/^```(?:json)?\s*|\s*```\s*$/', '', trim($response)), true); }
        if (!is_array($response) || array_keys($response) !== array('patches') || !is_array($response['patches']) || !$response['patches'] || count($response['patches']) > 10 || array_values($response['patches']) !== $response['patches']) { return self::reject('response is not {"patches":[...]} with 1-10 patches'); }
        $targets = array();
        $aliases = array();
        foreach (self::targets($article, $meta, $excerpt, $issues) as $target) {
            $targets[$target['issue_index']] = $target;
            foreach ($target['issue_indexes'] as $covered) { $aliases[$covered] = $target['issue_index']; }
        }
        $fields = self::fields($article, $meta, $excerpt);
        $edits = array();
        $seen = array();
        foreach ($response['patches'] as $patch) {
            // Writers may echo a target's issue_indexes list; it grants nothing extra.
            if (is_array($patch)) { unset($patch['issue_indexes']); }
            if (!is_array($patch) || count($patch) !== 4 || !isset($patch['issue_index'], $patch['field'], $patch['original'], $patch['replacement']) || !is_int($patch['issue_index']) || !is_string($patch['field']) || !is_string($patch['original']) || !is_string($patch['replacement'])) { return self::reject('patch keys must be exactly issue_index, field, original, replacement'); }
            // An issue merged into a combined target is patched through that target.
            $index = $aliases[$patch['issue_index']] ?? $patch['issue_index'];
            if (isset($seen[$index])) { return self::reject('two patches for one target (issue ' . $index . ')'); }
            if (!isset($targets[$index])) { return self::reject('patch names unknown issue_index ' . $patch['issue_index']); }
            $target = $targets[$index];
            if ($patch['field'] !== $target['field']) { return self::reject('patch field does not match its target'); }
            if ($patch['original'] !== $target['original']) { return self::reject('patch original is not the exact target text (issue ' . $index . ')'); }
            if (strlen($patch['replacement']) > 6000 || !preg_match('//u', $patch['replacement']) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $patch['replacement'])) { return self::reject('replacement too long or not clean UTF-8 text'); }
            // A replacement is text, never executable markup or a new document.
            if (preg_match('/<\/?[a-z!][^>]*>/i', $patch['replacement'])) { return self::reject('replacement contains markup'); }
            $target['replacement'] = $target['field'] === 'content'
                ? self::restore_links(htmlspecialchars($patch['replacement'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $target['original'])
                : $patch['replacement'];
            $seen[$index] = true;
            $edits[] = $target;
        }
        usort($edits, static function ($a, $b) { return $b['start'] <=> $a['start']; });
        foreach ($edits as $edit) {
            $value = $fields[$edit['field']];
            $fields[$edit['field']] = substr($value, 0, $edit['start']) . $edit['replacement'] . substr($value, $edit['start'] + $edit['length']);
        }
        if (is_array($article)) { $article['title'] = $fields['title']; $article['content'] = $fields['content']; }
        else { $article = $fields['content']; }
        return array('article' => $article, 'meta_description' => $fields['meta_description'], 'excerpt' => $fields['excerpt']);
    }

    /**
     * Replacements are plain text. Re-wrap any original link whose anchor text
     * survives unchanged in the replacement, so correcting a sentence does not
     * silently delete its internal or source link.
     */
    private static function restore_links($escaped_replacement, $original_html) {
        if (!preg_match_all('~<a\b[^>]*>(.*?)</a>~is', $original_html, $links, PREG_SET_ORDER)) { return $escaped_replacement; }
        // Find every match in the original text-only replacement. Never search
        // HTML inserted by an earlier link, which can match its text or href and
        // create nested anchors when two links share the same visible label.
        $edits = array();
        foreach ($links as $link) {
            $anchor = htmlspecialchars(html_entity_decode(strip_tags($link[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ($anchor === '') { continue; }
            $offset = 0;
            while (($pos = strpos($escaped_replacement, $anchor, $offset)) !== false) {
                $end = $pos + strlen($anchor);
                $occupied = false;
                foreach ($edits as $edit) {
                    if ($pos < $edit['end'] && $end > $edit['start']) { $occupied = true; break; }
                }
                if (!$occupied) {
                    $edits[] = array('start' => $pos, 'end' => $end, 'html' => $link[0]);
                    break;
                }
                $offset = $end;
            }
        }
        usort($edits, static function ($left, $right) { return $right['start'] <=> $left['start']; });
        foreach ($edits as $edit) {
            $escaped_replacement = substr($escaped_replacement, 0, $edit['start']) . $edit['html'] . substr($escaped_replacement, $edit['end']);
        }
        return $escaped_replacement;
    }

    private static function fields($article, $meta, $excerpt) {
        return array('title' => is_array($article) ? (string) ($article['title'] ?? '') : '', 'content' => is_array($article) ? (string) ($article['content'] ?? '') : (string) $article, 'meta_description' => (string) $meta, 'excerpt' => (string) $excerpt);
    }

    /** Visible text plus byte provenance, retaining the original HTML rather than serializing a DOM. */
    private static function visible($value, $html) {
        preg_match_all($html ? '/<[^>]*>|&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]+);|./isu' : '/./su', $value, $tokens, PREG_OFFSET_CAPTURE);
        $text = ''; $starts = array(); $ends = array();
        foreach ($tokens[0] as $token) {
            list($raw, $offset) = $token;
            if ($html && $raw[0] === '<') {
                if (preg_match('/^<\/?(?:p|div|li|h[1-6]|br|td|th|blockquote)\b/i', $raw)) { $decoded = ' '; } else { continue; }
            } else { $decoded = $html ? html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $raw; }
            preg_match_all('/./su', $decoded, $characters);
            foreach ($characters[0] as $character) {
                if (preg_match('/^[\s\x{00A0}]$/u', $character)) { $character = ' '; if ($text === '' || substr($text, -1) === ' ') { continue; } }
                $byte = strlen($text);
                $text .= $character;
                for ($i = 0; $i < strlen($character); $i++) { $starts[$byte + $i] = $offset; $ends[$byte + $i] = $offset + strlen($raw); }
            }
        }
        return array($text, $starts, $ends);
    }

    private static function locate($value, $excerpt, $html) {
        list($text, $starts, $ends) = self::visible($value, $html);
        // Review excerpts are visible plain text. Entity spellings and inline markup are accepted.
        list($needle) = self::visible($excerpt, $html);
        $needle = trim($needle);
        if ($needle === '' || ($html && $needle === trim($text))) { return false; }
        $pos = strpos($text, $needle);
        if ($pos === false || strpos($text, $needle, $pos + 1) !== false) { return false; }
        $last = $pos + strlen($needle) - 1;
        // A multi-character entity is indivisible: never alter its unflagged characters.
        if (($pos > 0 && $starts[$pos] === $starts[$pos - 1]) || (isset($ends[$last + 1]) && $ends[$last] === $ends[$last + 1])) { return false; }
        $start = $starts[$pos]; $end = $ends[$last];
        if ($html) {
            preg_match_all('/<(script|style|textarea|iframe|object)\b[^>]*>.*?(?:<\/\1\s*>|$)/is', $value, $hidden, PREG_OFFSET_CAPTURE);
            foreach ($hidden[0] as $region) {
                if ($start < $region[1] + strlen($region[0]) && $end > $region[1]) { return false; }
            }
            // Balance only adjacent inline tags, never absorb unrelated prose or block wrappers.
            for ($attempt = 0; $attempt < 20; $attempt++) {
                $span = substr($value, $start, $end - $start);
                $balance = self::balance($span);
                if ($balance === true) { return array($start, $end - $start); }
                if ($balance === false) { return false; }
                list($direction, $tag) = $balance;
                if ($direction === 'open' && preg_match('/<' . $tag . '\b[^>]*>$/i', substr($value, 0, $start), $match)) { $start -= strlen($match[0]); }
                elseif ($direction === 'close' && preg_match('/^<\/' . $tag . '\s*>/i', substr($value, $end), $match)) { $end += strlen($match[0]); }
                else { return false; }
            }
            return false;
        }
        return array($start, $end - $start);
    }

    private static function balance($span) {
        preg_match_all('/<[^>]*>/', $span, $tags);
        $stack = array();
        foreach ($tags[0] as $tag) {
            if (!preg_match('/^<(\/)?(a|strong|b|em|i|u|s|span|code|small|sup|sub|mark|abbr|cite|q)\b[^>]*>$/i', $tag, $parts)) { return false; }
            $name = strtolower($parts[2]);
            if (empty($parts[1])) { $stack[] = $name; }
            elseif (!$stack) { return array('open', $name); }
            elseif (array_pop($stack) !== $name) { return false; }
        }
        return $stack ? array('close', end($stack)) : true;
    }
}
