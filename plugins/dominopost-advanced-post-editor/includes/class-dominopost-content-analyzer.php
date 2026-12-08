<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}


class DominoPost_Content_Analyzer
{

    /**
     * Count total words in content
     */
    public function get_word_count($content)
    {
        $text = wp_strip_all_tags($content);
        $text = strip_shortcodes($text);

        // Remove multiple spaces/newlines
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);

        if (empty($text)) {
            return 0;
        }

        // Simple space-based split is most accurate for Bengali/English mixed content
        // This mirrors wordcounter.net logic better than complex regex
        $words = explode(' ', $text);
        return count($words);
    }

    /**
     * Count total characters in content
     */
    public function get_character_count($content)
    {
        $text = wp_strip_all_tags($content);
        $text = strip_shortcodes($text);

        // Multibyte string length for correct character count
        if (function_exists('mb_strlen')) {
            return mb_strlen($text, 'UTF-8');
        }

        return strlen($text);
    }

    /**
     * Calculate keyword density
     * Returns top 5 keywords with their density percentages
     */
    public function get_keyword_density($content, $limit = 5)
    {
        // Decode HTML entities first (e.g., &nbsp; -> space, &amp; -> &)
        $text = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = wp_strip_all_tags($text);
        $text = strip_shortcodes($text);
        $text = strtolower($text);

        $text = preg_replace('/[^a-z0-9\s]/', '', $text);
        $words = str_word_count($text, 1);

        $stop_words = array(
            'the',
            'a',
            'an',
            'i',
            'you',
            'he',
            'she',
            'it',
            'we',
            'they',
            'me',
            'him',
            'her',
            'us',
            'them',
            'my',
            'your',
            'his',
            'its',
            'our',
            'their',
            'mine',
            'yours',
            'hers',
            'ours',
            'theirs',
            'this',
            'that',
            'these',
            'those',
            'who',
            'whom',
            'whose',
            'which',
            'what',
            'and',
            'or',
            'but',
            'nor',
            'so',
            'for',
            'yet',
            'in',
            'on',
            'at',
            'to',
            'of',
            'with',
            'by',
            'from',
            'as',
            'into',
            'through',
            'during',
            'before',
            'after',
            'above',
            'below',
            'up',
            'down',
            'out',
            'off',
            'over',
            'under',
            'is',
            'am',
            'are',
            'was',
            'were',
            'be',
            'been',
            'being',
            'have',
            'has',
            'had',
            'do',
            'does',
            'did',
            'will',
            'would',
            'could',
            'should',
            'may',
            'might',
            'must',
            'can',
            'not',
            'no',
            'only',
            'own',
            'same',
            'than',
            'too',
            'very',
            'just',
            'about',
            'all',
            'each',
            'every',
            'both',
            'few',
            'more',
            'most',
            'other',
            'some',
            'such',
            'when',
            'where',
            'why',
            'how',
            'get',
            'new',
            'there',
            'its'
        );

        $filtered_words = array_filter($words, function ($word) use ($stop_words) {
            return strlen($word) > 2 && !in_array($word, $stop_words);
        });

        $word_counts = array_count_values($filtered_words);
        arsort($word_counts);
        $top_keywords = array_slice($word_counts, 0, $limit, true);

        $total_words = count($words);

        $keyword_density = array();
        foreach ($top_keywords as $keyword => $count) {
            $density = ($count / $total_words) * 100;
            $keyword_density[] = array(
                'keyword' => $keyword,
                'count' => $count,
                'density' => round($density, 2)
            );
        }

        return $keyword_density;
    }

    /**
     * Calculate Flesch Reading Ease Score
     */
    public function get_readability_score($content)
    {
        $text = wp_strip_all_tags($content);
        $text = strip_shortcodes($text);

        $sentences = preg_split('/[.!?]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $sentence_count = count($sentences);

        if ($sentence_count === 0) {
            return array(
                'score' => 0,
                'level' => 'N/A',
                'grade' => 'N/A'
            );
        }

        $words = str_word_count($text, 1);
        $word_count = count($words);

        if ($word_count === 0) {
            return array(
                'score' => 0,
                'level' => 'N/A',
                'grade' => 'N/A'
            );
        }

        $syllable_count = 0;
        foreach ($words as $word) {
            $syllable_count += $this->count_syllables($word);
        }

        $score = 206.835 - 1.015 * ($word_count / $sentence_count) - 84.6 * ($syllable_count / $word_count);
        $score = round($score, 1);

        $level = $this->get_reading_level($score);
        $grade = $this->get_grade_level($score);

        return array(
            'score' => $score,
            'level' => $level,
            'grade' => $grade
        );
    }

    /**
     * Count syllables in a word
     */
    private function count_syllables($word)
    {
        $word = strtolower($word);
        $word = preg_replace('/[^a-z]/', '', $word);

        if (strlen($word) <= 3) {
            return 1;
        }

        $vowels = array('a', 'e', 'i', 'o', 'u', 'y');
        $syllable_count = 0;
        $previous_was_vowel = false;

        for ($i = 0; $i < strlen($word); $i++) {
            $is_vowel = in_array($word[$i], $vowels);

            if ($is_vowel && !$previous_was_vowel) {
                $syllable_count++;
            }

            $previous_was_vowel = $is_vowel;
        }

        if (substr($word, -1) === 'e') {
            $syllable_count--;
        }

        return max(1, $syllable_count);
    }

    /**
     * Get reading level from score
     */
    private function get_reading_level($score)
    {
        if ($score >= 90)
            return 'Very Easy';
        if ($score >= 80)
            return 'Easy';
        if ($score >= 70)
            return 'Fairly Easy';
        if ($score >= 60)
            return 'Standard';
        if ($score >= 50)
            return 'Fairly Difficult';
        if ($score >= 30)
            return 'Difficult';
        return 'Very Difficult';
    }

    /**
     * Get grade level from score
     */
    private function get_grade_level($score)
    {
        if ($score >= 90)
            return '5th grade';
        if ($score >= 80)
            return '6th grade';
        if ($score >= 70)
            return '7th grade';
        if ($score >= 60)
            return '8th-9th grade';
        if ($score >= 50)
            return '10th-12th grade';
        if ($score >= 30)
            return 'College';
        return 'College graduate';
    }

    /**
     * Calculate estimated reading time
     */
    public function get_reading_time($content)
    {
        $word_count = $this->get_word_count($content);

        if ($word_count === 0) {
            return '0 min';
        }

        $minutes = ceil($word_count / 200);

        if ($minutes < 1) {
            return '< 1 min';
        } elseif ($minutes === 1) {
            return '1 min';
        } else {
            return $minutes . ' mins';
        }
    }

    /**
     * Get all content statistics
     */
    public function get_content_stats($content)
    {
        return array(
            'word_count' => $this->get_word_count($content),
            'character_count' => $this->get_character_count($content),
            'keyword_density' => $this->get_keyword_density($content),
            'readability' => $this->get_readability_score($content),
            'reading_time' => $this->get_reading_time($content)
        );
    }
}
