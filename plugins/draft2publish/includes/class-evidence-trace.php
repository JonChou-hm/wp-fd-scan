<?php
/** Bounded provenance checks. Quote matching is not semantic fact verification. */
class Draft2_Free_Evidence_Trace {
    const MAX_CLAIMS = 48;
    const MAX_EVIDENCE_IDS = 6;
    const MAX_UNITS = 100;

    public static function clip($value, $bytes) {
        $value = (string) $value;
        if (function_exists('mb_strcut')) return mb_strcut($value, 0, $bytes, 'UTF-8');
        $value = substr($value, 0, $bytes);
        // Input is normalized UTF-8; discard an incomplete trailing code point.
        for ($i = 0; $i < 4 && preg_match('//u', $value) !== 1; $i++) $value = substr($value, 0, -1);
        return preg_match('//u', $value) === 1 ? $value : '';
    }

    /** Fingerprint the final saved database fields, separate from review input. */
    public static function saved_fields_hash($title, $content, $meta, $excerpt) {
        $encoded = json_encode(array('version'=>1, 'title'=>(string)$title, 'content'=>(string)$content,
            'meta'=>(string)$meta, 'excerpt'=>(string)$excerpt), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $encoded === false ? '' : 'v1:' . hash('sha256', $encoded);
    }

    private static function plain($value) {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<\/(?:p|li|h[1-6]|div|td|th|tr|blockquote)>/i', '$0 ', (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function normalized($value) {
        $value = self::plain($value);
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value));
    }

    /** Bind review evidence to retrieved original text from its own exact URL.
     * Selecting a paragraph is retrieval, not a declaration of semantic support.
     * Model-produced extraction prose is never promoted to original source text.
     */
    public static function prepare_review_registry($registry, $full_source_text) {
        $originals = array();
        foreach (preg_split('/\n\s*\n(?=https?:\/\/[^\s]+\s*\n)/', (string) $full_source_text) as $section) {
            $parts = explode("\n", trim($section), 2);
            if (count($parts) !== 2 || !preg_match('~^https?://[^\s]+$~', trim($parts[0]))) { continue; }
            $url = rtrim(trim($parts[0]), '/');
            if (!isset($originals[$url]) && count($originals) >= 6) { continue; }
            $originals[$url] = self::clip(($originals[$url] ?? '') . "\n" . trim($parts[1]), 16000);
        }
        $prepared = array();
        foreach (array_slice((array) $registry, 0, self::MAX_CLAIMS + 12, true) as $id => $row) {
            if (!is_array($row)) { continue; }
            $url = rtrim(trim((string) ($row['source_url'] ?? '')), '/');
            $original = $originals[$url] ?? '';
            $stored = self::normalized($row['source_excerpt'] ?? '');
            $terms = array_fill_keys(array_filter(explode(' ', self::normalized(($row['claim'] ?? '') . ' ' . ($row['source_excerpt'] ?? ''))), static function ($word) {
                return strlen($word) >= 4 && !in_array($word, array('that','this','with','from','have','were','been','their','there','about','which','source','claim'), true);
            }), true);
            $selected = ''; $best = -1;
            foreach (preg_split('/\n+/', $original, -1, PREG_SPLIT_NO_EMPTY) as $paragraph) {
                $plain = self::plain($paragraph);
                if ($plain === '') { continue; }
                $normalized = self::normalized($plain);
                $exact = $stored !== '' && strpos(' ' . $normalized . ' ', ' ' . $stored . ' ') !== false;
                $score = count(array_intersect_key($terms, array_fill_keys(explode(' ', $normalized), true)));
                if ($exact || $score > $best) { $selected = self::clip($plain, 1000); $best = $score; }
                if ($exact) { break; }
            }
            $row['source_excerpt'] = $selected;
            $row['original_verified'] = $selected !== '';
            $row['original_verification'] = $selected !== '' ? 'retrieved_same_url' : 'unavailable';
            $prepared[$id] = $row;
        }
        return $prepared;
    }

    private static function claim_issue($claim, $reason, $type = 'needs_verification') {
        return array('field' => $claim['field'] ?? 'content', 'type' => $type,
            'excerpt' => self::clip($claim['excerpt'] ?? $claim['claim'] ?? '', 4000),
            'reason' => self::clip($reason, 400), 'evidence_id' => $claim['evidence_ids'][0] ?? 'unresolved',
            'instruction' => $type === 'correction'
                ? 'Correct only this flagged assertion using the original source evidence; preserve all unflagged wording.'
                : 'Verify this specific assertion against the original source; preserve supported detail and leave unresolved if evidence is unavailable.');
    }

    /** Claim verdicts are semantic judgments from the reviewer. Code validates
     * their provenance and original-text quotation constraints, never infers
     * factual truth from keyword or number overlap.
     */
    private static function audit_claims($verdict, $article, $meta, $excerpt, $registry, $today) {
        $fields = array('content' => (string) (is_array($article) ? ($article['content'] ?? '') : $article),
            'title' => (string) (is_array($article) ? ($article['title'] ?? '') : ''), 'meta' => (string) $meta, 'excerpt' => (string) $excerpt);
        $issues = array(); $warnings = array(); $support = array(); $claims = array();
        if (($verdict['complete'] ?? false) !== true || !isset($verdict['claims']) || !is_array($verdict['claims']) || array_values($verdict['claims']) !== $verdict['claims'] || count($verdict['claims']) > self::MAX_UNITS) {
            $issues[] = self::claim_issue(array('field'=>'content','excerpt'=>'Final article review'), 'Claim-level review is incomplete or exceeds its bounded capacity.');
        }
        if (empty($verdict['claims']) && implode('', array_map(array(__CLASS__, 'plain'), $fields)) !== '') {
            $issues[] = self::claim_issue(array('field'=>'content','excerpt'=>'Final article review'), 'No assertion-level review was returned for the article.');
        }
        $seen = array();
        foreach (array_slice((array) ($verdict['claims'] ?? array()), 0, self::MAX_UNITS) as $index => $input) {
            if (!is_array($input)) { $issues[] = self::claim_issue(array(), 'Claim review contains an invalid record.'); continue; }
            $field = ($input['field'] ?? '') === 'meta_description' ? 'meta' : ($input['field'] ?? '');
            $claim = array('field'=>$field, 'excerpt'=>self::clip(self::plain($input['excerpt'] ?? ''), 4000),
                'claim'=>self::clip(self::plain($input['claim'] ?? ''), 4000),
                'evidence_ids'=>is_array($input['evidence_ids'] ?? null) ? array_values($input['evidence_ids']) : array(),
                'verdict'=>$input['verdict'] ?? '', 'reason'=>self::clip(self::plain($input['reason'] ?? ''), 400));
            if (!isset($fields[$field]) || $claim['claim'] === '' || !in_array($claim['verdict'], array('supported','contradicted','insufficient'), true) || count($claim['evidence_ids']) > self::MAX_EVIDENCE_IDS) {
                $issues[] = self::claim_issue(array('field'=>'content','excerpt'=>'Final article review'), 'Claim review has an invalid field, assertion, verdict or evidence list.'); continue;
            }
            $unique_ids = array(); $duplicate_ids = array();
            foreach ($claim['evidence_ids'] as $id) {
                if (in_array($id, $unique_ids, true)) {
                    if (is_string($id) && isset($registry[$id]) && ($registry[$id]['original_verified'] ?? false) === true) { $duplicate_ids[] = $id; }
                    continue;
                }
                $unique_ids[] = $id;
            }
            $claim['evidence_ids'] = $unique_ids;
            $key = $field . '|' . $claim['excerpt'] . '|' . $claim['claim'];
            if (isset($seen[$key])) {
                if ($seen[$key] !== $claim['verdict']) { $issues[] = self::claim_issue($claim, 'Duplicate claim reviews disagree.'); }
                else { $warnings[] = array('type'=>'duplicate_claim','field'=>$field,'excerpt'=>$claim['excerpt'],'reason'=>'Duplicate claim review was ignored.'); }
                continue;
            }
            $seen[$key] = $claim['verdict'];
            $field_text = self::plain($fields[$field]);
            $located = $claim['excerpt'] !== '' && strpos($field_text, $claim['excerpt']) !== false;
            $location_recovered = false;
            if (!$located && strpos($field_text, $claim['claim']) !== false) {
                $claim['excerpt'] = $claim['claim']; $located = true; $location_recovered = true;
            }
            if (!$located) { $issues[] = self::claim_issue($claim, 'Reviewed assertion cannot be located in the current article field.'); }
            $valid = array(); $bad_reference = false;
            foreach ($claim['evidence_ids'] as $id) {
                if (!is_string($id) || !isset($registry[$id]) || ($registry[$id]['original_verified'] ?? false) !== true || trim((string) ($registry[$id]['source_excerpt'] ?? '')) === '') {
                    $issues[] = self::claim_issue($claim, 'Claim cites an unknown evidence ID or original source text is unavailable.'); $bad_reference = true; continue;
                }
                $valid[$id] = (string) $registry[$id]['source_excerpt'];
            }
            if ($claim['verdict'] !== 'supported') {
                $issues[] = self::claim_issue($claim, $claim['reason'] ?: 'The reviewer could not support this assertion from the original evidence.', $claim['verdict'] === 'contradicted' ? 'correction' : 'needs_verification');
            } elseif (!$valid && !$bad_reference) {
                $issues[] = self::claim_issue($claim, 'Supported assertion has no verified original-source reference.');
            }
            $claims[] = $claim;
            if ($located && $valid && count($valid) === count($claim['evidence_ids']) && $claim['verdict'] === 'supported') {
                if ($duplicate_ids) { $warnings[] = array('type'=>'duplicate_evidence_id','field'=>$field,'excerpt'=>$claim['excerpt'],'evidence_ids'=>array_values(array_unique($duplicate_ids)), 'reason'=>'Duplicate known evidence IDs were normalized; verified original-source support is unchanged.'); }
                if ($location_recovered) { $warnings[] = array('type'=>'display_location','field'=>$field,'excerpt'=>$claim['excerpt'],'reason'=>'Display excerpt was recovered from the exact assertion text.'); }
                $unit = 'c' . count($claims);
                $support[$unit] = array('unit_id'=>$unit, 'field'=>$field, 'article_excerpt'=>$claim['excerpt'], 'evidence_ids'=>array_keys($valid), 'source_quotes'=>$valid);
            }
        }
        // Literal quotations need original words from the sources cited for the
        // containing assertion, not another publisher or a model extraction.
        foreach ($fields as $field => $html) {
            preg_match_all('/["“]([^"”]{12,3000})["”]/u', self::plain($html), $matches);
            foreach (array_unique($matches[1]) as $quote) {
                if (str_word_count($quote) < 3) { continue; }
                $quote_text = self::quote_text($quote); $covered = false;
                foreach ($claims as $claim) {
                    if ($claim['field'] !== $field || $claim['verdict'] !== 'supported' || strpos(self::quote_text($claim['excerpt']), $quote_text) === false) { continue; }
                    foreach ($claim['evidence_ids'] as $id) {
                        if (isset($registry[$id]) && ($registry[$id]['original_verified'] ?? false) === true
                            && strpos(self::quote_text($registry[$id]['source_excerpt']), $quote_text) !== false) { $covered = true; break 2; }
                    }
                }
                if (!$covered) { $issues[] = self::claim_issue(array('field'=>$field,'excerpt'=>$quote), 'Literal quotation is not present in its cited original source.', 'correction'); }
            }
        }
        // A missing map must not hide currentness assertions. Dated historical
        // attribution is fine; newest/current wording requires a reviewed claim
        // with explicit current source support. Historical attribution is exempt.
        foreach ($fields as $field => $html) {
            $text = self::plain($html);
            foreach (preg_split('/(?<!\d)[.!?]\s+|[.!?](?!\d)\s+|\n+/u', $text) as $segment) {
                if (!preg_match('/\b(?:latest|newest|current)\b/i', $segment)) { continue; }
                if (!preg_match('/\b(?:release|update|version)\b/i', $segment)) { continue; }
                $historical = (bool) preg_match('/\b(?:at the time|then[- ](?:latest|current)|was (?:the )?latest)\b/i', $segment);
                if (preg_match('/\b(?:as of|in|on)\s+((?:January|February|March|April|May|June|July|August|September|October|November|December)\s+(?:\d{1,2},?\s+)?\d{4}|\d{4}-\d{2}-\d{2})\b/i', $segment, $date_match)) {
                    $historical_date = strtotime($date_match[1]);
                    if ($historical_date !== false && gmdate('Y-m-d', $historical_date) < $today) { $historical = true; }
                }
                if ($historical) { continue; }
                $has_current = false;
                foreach ($claims as $claim) {
                    if ($claim['field'] !== $field || $claim['verdict'] !== 'supported' || strpos(self::quote_text($segment), self::quote_text($claim['excerpt'])) === false) { continue; }
                    foreach ($claim['evidence_ids'] as $id) {
                        if (!isset($registry[$id]) || ($registry[$id]['original_verified'] ?? false) !== true) { continue; }
                        $row = $registry[$id]; $date = substr((string) ($row['published_date'] ?? ''), 0, 10);
                        if ($date !== $today || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { continue; }
                        if (preg_match('/\b(?:latest|newest|current)\b/i', $row['source_excerpt'])) { $has_current = true; }
                    }
                }
                if (!$has_current) { $issues[] = self::claim_issue(array('field'=>$field,'excerpt'=>trim($segment)), 'Current-release wording lacks explicit original-source support. Attribute the release to its source date or verify currentness.'); }
            }
        }
        // Preserve the existing overlap guard. Only original source text counts;
        // literal quotations were checked above and are excluded from overlap.
        $overlap_html = preg_replace('/<(blockquote|q)\b[^>]*>.*?<\/\1>/is', '', $fields['content']);
        foreach (self::units($overlap_html) as $unit => $text) {
            $unquoted = preg_replace('/["“][^"”]*["”]/u', ' ', $text);
            $words = explode(' ', self::normalized($unquoted));
            if (count($words) < 16) { continue; }
            foreach ($registry as $id => $row) {
                if (($row['original_verified'] ?? false) !== true) { continue; }
                $source = ' ' . self::normalized($row['source_excerpt'] ?? '') . ' ';
                for ($i = 0, $last = count($words) - 16; $i <= $last; $i++) {
                    if (strpos($source, ' ' . implode(' ', array_slice($words, $i, 16)) . ' ') !== false) {
                        $issues[] = self::claim_issue(array('field'=>'content','excerpt'=>$text,'evidence_ids'=>array((string)$id)), 'Article repeats at least 16 consecutive original source words outside an explicit quotation.', 'correction');
                        break 2;
                    }
                }
            }
        }
        $unique = array();
        foreach ($issues as $issue) { $unique[hash('sha256', json_encode($issue))] = $issue; }
        return array('issues'=>array_values($unique), 'support'=>$support, 'claims'=>$claims, 'warnings'=>$warnings,
            'provenance_status'=>$unique ? 'incomplete' : ($warnings ? 'complete_with_warnings' : 'complete'));
    }

    private static function quote_text($value) {
        $value = self::plain($value);
        $value = str_replace(array('“','”','‘','’','–','—'), array('"','"',"'","'",'-','-'), $value);
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        return trim($value, " \t\n\r,.;:!?'\"");
    }

    public static function registry($facts, $sources, $objects = array()) {
        $rows = array();
        $source_map = array();
        $original_ids = array();
        foreach (array_slice((array) $facts, 0, self::MAX_CLAIMS) as $fact) {
            if (!is_array($fact)) { continue; }
            $original_id = trim((string) ($fact['claim_id'] ?? $fact['id'] ?? ''));
            if ($original_id !== '') {
                $fact_key = (string) ($fact['source_url'] ?? $fact['url'] ?? '') . '|' . self::normalized($fact['claim'] ?? $fact['fact'] ?? '');
                $original_ids[$fact_key] = $original_id;
            }
        }
        foreach (array_slice((array) $sources, 0, 6) as $source) {
            if (!is_array($source)) { continue; }
            $url = (string) ($source['source_url'] ?? $source['url'] ?? '');
            if ($url !== '') { $source_map[$url] = $source; }
        }
        foreach (array_slice((array) $objects, 0, 6) as $object) {
            if (!is_array($object)) { continue; }
            foreach (array_slice((array) ($object['claims'] ?? array()), 0, 8) as $claim) {
                if (!is_array($claim)) { continue; }
                $rows[] = array_merge($object, $claim, array('source_excerpt' => $claim['evidence_span'] ?? $claim['source_excerpt'] ?? $claim['evidence_snippet'] ?? $claim['context'] ?? ''));
            }
        }
        // Flat facts may carry IDs absent from older canonical objects.
        foreach (array_slice((array) $facts, 0, self::MAX_CLAIMS) as $fact) {
            if (is_array($fact)) { $rows[] = $fact; }
        }
        $registry = array();
        $seen = array();
        foreach ($rows as $row) {
            $claim = self::clip(self::plain($row['claim'] ?? $row['fact'] ?? ''), 600);
            if ($claim === '') { continue; }
            $url = (string) ($row['source_url'] ?? $row['url'] ?? $row['resolved_url'] ?? '');
            $source = $source_map[$url] ?? array();
            $key = $url . '|' . self::normalized($claim);
            if (isset($seen[$key])) { continue; }
            $id = trim((string) ($row['claim_id'] ?? $row['id'] ?? ''));
            if ($id === '' && isset($original_ids[$key])) { $id = $original_ids[$key]; }
            if ($id === '') { $id = 'ev_' . substr(hash('sha256', $key), 0, 20); }
            // Colliding original IDs cannot safely identify two different claims.
            if (isset($registry[$id])) { continue; }
            $registry[$id] = array(
                'id' => $id,
                'claim' => $claim,
                'source_excerpt' => self::clip(self::plain($row['source_excerpt'] ?? $row['evidence_span'] ?? $row['evidence_snippet'] ?? $row['context'] ?? ''), 1000),
                'source_url' => substr($url, 0, 2000),
                'published_date' => substr((string) ($row['published_date'] ?? $row['published'] ?? $source['published_date'] ?? $source['date'] ?? ''), 0, 40),
                'source_id' => (string) ($row['source_id'] ?? $source['source_id'] ?? ''),
            );
            $seen[$key] = true;
            if (count($registry) >= self::MAX_CLAIMS) { break; }
        }
        return $registry;
    }

    /** Stable paragraph/list-item IDs; this method never changes public HTML. */
    public static function units($html) {
        $html = (string) $html;
        $html = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html);
        $html = preg_replace('/<h[1-6]\b[^>]*>\s*(?:Sources|References|Sources and references)\s*<\/h[1-6]>.*$/is', '', $html);
        $units = array();
        if (class_exists('DOMDocument')) {
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $loaded = $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if ($loaded) {
                $xpath = new DOMXPath($document);
                foreach ($xpath->query('//p|//li|//td|//th') as $node) {
                    $copy = $node->cloneNode(true);
                    // A parent list item/cell may have its own text plus nested paragraphs.
                    // Each nested content unit receives its own ID exactly once.
                    foreach (array('p', 'li', 'td', 'th') as $tag) {
                        while (($children = $copy->getElementsByTagName($tag))->length) {
                            $child = $children->item(0);
                            $child->parentNode->removeChild($child);
                        }
                    }
                    $text = self::plain($copy->textContent);
                    if ($text !== '') { $units['p' . (count($units) + 1)] = $text; }
                }
                if ($units) { return $units; }
            }
        }
        preg_match_all('/<(p|li|td|th)\b[^>]*>(.*?)<\/\1>/is', $html, $matches);
        foreach ($matches[2] as $body) {
            $text = self::plain($body);
            if ($text !== '') { $units['p' . (count($units) + 1)] = $text; }
        }
        if (!$units && self::plain($html) !== '') { $units['p1'] = self::plain($html); }
        return $units;
    }

    private static function issue($unit, $text, $reason, $instruction, $id = '') {
        $field = in_array($unit, array('title', 'meta', 'excerpt'), true) ? $unit : 'content';
        return array('field' => $field, 'type' => 'correction', 'excerpt' => self::clip($text, 600), 'reason' => $reason, 'evidence_id' => $id, 'instruction' => $instruction);
    }

    public static function audit($verdict, $article, $meta, $excerpt, $registry, $topic, $today, $full_source_text = '') {
        if (($verdict['protocol_version'] ?? 0) === 2) { return self::audit_claims($verdict, $article, $meta, $excerpt, $registry, $today); }
        $body = is_array($article) ? (string) ($article['content'] ?? $article['article'] ?? '') : (string) $article;
        $units = self::units($body);
        $issues = array();
        $warnings = array();
        $full_text = self::normalized($full_source_text);
        $all_evidence_text = '';
        foreach ((array) $registry as $row) {
            $all_evidence_text .= ' ' . self::plain($row['source_excerpt'] ?? '') . ' ' . self::plain($row['claim'] ?? '');
        }
        if (count($units) > self::MAX_UNITS) {
            $issues[] = self::issue('content', '', 'Article exceeds bounded provenance review capacity.', 'Reduce the article to at most 100 paragraph/list units and review again.');
        }
        $units = array_slice($units, 0, self::MAX_UNITS, true);
        $title = is_array($article) ? self::plain($article['title'] ?? '') : '';
        if ($title !== '') { $units['title'] = $title; }
        if (self::plain($meta) !== '') { $units['meta'] = self::plain($meta); }
        if (self::plain($excerpt) !== '') { $units['excerpt'] = self::plain($excerpt); }
        $support = array();
        $approved = is_array($verdict) && !empty($verdict['approved']);
        $support_entries = (array) ($verdict['support'] ?? array());
        if (count($support_entries) > self::MAX_UNITS + 3) {
            $issues[] = self::issue('content', '', 'Support exceeds bounded review capacity.', 'Limit support to 100 body units plus title, meta and excerpt.');
        }
        foreach (array_slice($support_entries, 0, self::MAX_UNITS + 3) as $entry) {
            if (!is_array($entry)) { continue; }
            $unit = (string) ($entry['unit_id'] ?? '');
            if (!isset($units[$unit])) {
                $issues[] = self::issue('content', '', 'Support cites an unknown article unit.', 'Map support to the supplied article unit IDs.');
                continue;
            }
            $ids = isset($entry['evidence_ids']) && is_array($entry['evidence_ids']) ? $entry['evidence_ids'] : array();
            $quotes = isset($entry['source_quotes']) && is_array($entry['source_quotes']) ? $entry['source_quotes'] : array();
            $valid = array();
            if (count($ids) > 3) {
                $issues[] = self::issue($unit, $units[$unit], 'Support exceeds three evidence IDs for one unit.', 'Use at most three relevant evidence IDs for this unit.');
            }
            foreach (array_slice($ids, 0, 3) as $id) {
                if (!is_string($id) || !isset($registry[$id])) {
                    $issues[] = self::issue($unit, $units[$unit], 'Support cites an unknown evidence ID.', 'Use only supplied evidence IDs with exact supporting source quotes.');
                    continue;
                }
                $quote = self::normalized($quotes[$id] ?? '');
                $span = self::normalized($registry[$id]['source_excerpt'] ?? '');
                $quote_length = strlen((string) ($quotes[$id] ?? ''));
                $too_short = count(explode(' ', $quote)) < 5 && $quote !== $span;
                $contains = static function ($haystack, $needle) {
                    return $haystack !== '' && strpos(' ' . $haystack . ' ', ' ' . $needle . ' ') !== false;
                };
                $in_source = $contains($span, $quote) || $contains($full_text, $quote);
                // Reviewers often quote the verified extracted claim for this same
                // evidence ID. That still ties the unit to checked evidence, so it
                // counts as support but is surfaced for human review.
                $in_claim = !$in_source && $contains(self::normalized($registry[$id]['claim'] ?? ''), $quote);
                if ($quote === '' || $too_short || $quote_length > 500 || (!$in_source && !$in_claim)) {
                    $issues[] = self::issue($unit, $units[$unit], 'Supporting quote is missing or absent from the saved source excerpt.', 'Supply an exact supporting source quote or remove/revise the claim.', $id);
                    continue;
                }
                if ($in_claim) {
                    $warnings[] = array('unit_id' => $unit, 'evidence_id' => $id, 'reason' => 'Support quotes the extracted claim rather than verbatim source text.');
                }
                $valid[$id] = (string) $quotes[$id];
            }
            if ($valid) {
                if (!isset($support[$unit])) { $support[$unit] = array('unit_id' => $unit, 'evidence_ids' => array(), 'source_quotes' => array()); }
                $merged_quotes = array_merge($support[$unit]['source_quotes'], $valid);
                if (count($merged_quotes) > 3) {
                    $issues[] = self::issue($unit, $units[$unit], 'Repeated support mappings exceed three evidence IDs for one unit.', 'Combine support into at most three evidence IDs per unit.');
                }
                $support[$unit]['source_quotes'] = array_slice($merged_quotes, 0, 3, true);
                $support[$unit]['evidence_ids'] = array_keys($support[$unit]['source_quotes']);
            }
        }
        $today_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today) ? $today : '';
        foreach ($units as $unit => $text) {
            // Table headers and short labels ("Primary risk", "Step 2: Review")
            // carry no factual claim, so they need no source mapping.
            $is_label = strpos($unit, 'p') === 0 && count(explode(' ', self::normalized($text))) < 5 && !preg_match('/\d/', $text);
            if ($approved && empty($support[$unit]) && !$is_label) {
                $issues[] = self::issue($unit, $text, 'Approved verdict has no validated support for this article unit.', 'Map this unit to evidence IDs and exact supporting source quotes, or remove unsupported prose.');
            }
            if (!empty($support[$unit])) {
                // A number is supported when the cited evidence states it, not
                // only when the reviewer happened to include it in the short quote.
                $supported_text = implode(' ', $support[$unit]['source_quotes']);
                foreach ($support[$unit]['evidence_ids'] as $cited_id) {
                    $supported_text .= ' ' . self::plain($registry[$cited_id]['source_excerpt'] ?? '') . ' ' . self::plain($registry[$cited_id]['claim'] ?? '');
                }
                preg_match_all('/(?<![\p{L}\p{N}])\d+(?:\.\d+)*(?:%|[x×])?(?![\p{L}\p{N}])/u', $text, $numbers);
                foreach (array_unique($numbers[0]) as $number) {
                    // A sentence-ending period is not part of a version ("September 24."),
                    // but "7.1" must not match inside "7.1.1".
                    $number_pattern = '/(?<![\p{L}\p{N}])(?<!\d\.)' . preg_quote($number, '/') . '(?![\p{L}\p{N}])(?!\.\d)/u';
                    if (!preg_match($number_pattern, $supported_text)) {
                        if (preg_match($number_pattern, $all_evidence_text)) {
                            // Stated by other verified evidence: the support map cited a
                            // different row. A mapping gap, not an unsupported number.
                            $warnings[] = array('unit_id' => $unit, 'evidence_id' => '', 'reason' => 'Number ' . $number . ' is not in the evidence cited for this unit.');
                        } else {
                            $issues[] = self::issue($unit, $text, 'Numeric or version claim has no matching token in this unit\'s supporting source quotes.', 'Quote the source span containing this exact value/version, or correct/remove the claim.');
                        }
                        break;
                    }
                }
            }
            if ($today_date !== '' && preg_match('/\b(?:latest|newest|current)\b.{0,50}\b(?:release|update|version)\b|\b(?:release|update|version)\b.{0,35}\b(?:latest|newest|current)\b/i', $text) && !empty($support[$unit])) {
                $has_current = false;
                foreach ($support[$unit]['evidence_ids'] as $id) {
                    $date = substr((string) ($registry[$id]['published_date'] ?? ''), 0, 10);
                    $source_text = (string) ($registry[$id]['source_excerpt'] ?? '');
                    if ($date === $today_date && preg_match('/\b(?:latest|newest|current)\b/i', $source_text)) { $has_current = true; }
                }
                if (!$has_current) {
                    $issues[] = self::issue($unit, $text, 'Current-release wording lacks explicit currentness support published on the site date.', 'Attribute the release to its source date and remove unverified latest/current wording; a source date alone does not establish the newest release.');
                }
            }
        }
        foreach ((array) ($verdict['issues'] ?? array()) as $issue) {
            $id = is_array($issue) ? trim((string) ($issue['evidence_id'] ?? '')) : '';
            if ($id !== '' && !in_array($id, array('unsupported', 'unresolved'), true) && !isset($registry[$id])) {
                $issues[] = self::issue('content', '', 'Review issue cites an unknown evidence ID.', 'Use a supplied evidence ID or explicitly mark the claim unsupported/unresolved.');
            }
        }
        // Explicitly quoted passages are excluded; source references are removed upstream.
        $overlap_html = preg_replace('/<(blockquote|q)\b[^>]*>.*?<\/\1>/is', '', $body);
        foreach (self::units($overlap_html) as $unit => $text) {
            $words = explode(' ', self::normalized($text));
            if (count($words) < 16) { continue; }
            foreach ($registry as $id => $row) {
                $span = ' ' . self::normalized($row['source_excerpt'] ?? '') . ' ';
                for ($i = 0, $last = count($words) - 16; $i <= $last; $i++) {
                    if (strpos($span, ' ' . implode(' ', array_slice($words, $i, 16)) . ' ') !== false) {
                        $issues[] = self::issue($unit, $text, 'Article repeats at least 16 consecutive source words outside an explicit quotation.', 'Paraphrase the supported information in the selected voice or use a short attributed quotation.', (string) $id);
                        break 2;
                    }
                }
            }
        }
        return array('issues' => $issues, 'support' => $support, 'warnings' => $warnings);
    }
}
