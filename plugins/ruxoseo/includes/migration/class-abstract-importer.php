<?php
/**
 * Abstract Importer
 *
 * @package RuxoSEO\Includes\Migration
 * @since 16.1.0
 */

namespace RuxoSEO\Includes\Migration;

if (!defined('ABSPATH')) {
    exit;
}

abstract class Abstract_Importer
{
    /** @var string */
    protected $source_slug;

    /** @var array Statistici cumulate pentru batch-ul curent */
    protected $batch_stats = [
        'processed' => 0,
        'imported'  => 0,
        'skipped'   => 0,
        'errors'    => 0,
        'log'       => [],
    ];

    // ── API PUBLICĂ ───────────────────────────────────────────────────────────

    abstract public function count_items();
    abstract public function scan_stats();
    abstract protected function get_items($offset, $limit);
    abstract protected function migrate_item($post_id, $overwrite);

    /**
     * Procesează un batch de itemi
     */
    public function run_batch($offset = 0, $limit = 25, $overwrite = false)
    {
        $this->batch_stats = [
            'processed' => 0,
            'imported'  => 0,
            'skipped'   => 0,
            'errors'    => 0,
            'log'       => [],
        ];

        $items = $this->get_items($offset, $limit);

        foreach ($items as $post_id) {
            $this->batch_stats['processed']++;
            try {
                $result = $this->migrate_item((int) $post_id, $overwrite);
                if ($result === true) {
                    $this->batch_stats['imported']++;
                    update_post_meta($post_id, '_ruxoseo_migrated_from', $this->source_slug);
                    update_post_meta($post_id, '_ruxoseo_migrated_at',   time());
                } else {
                    $this->batch_stats['skipped']++;
                }
            } catch (\Exception $e) {
                $this->batch_stats['errors']++;
                $this->log_err("Post #{$post_id}: " . $e->getMessage());
            }
        }

        return $this->batch_stats;
    }

    // ── HELPERS ───────────────────────────────────────────────────────────────

    /**
     * Salvează un câmp meta — respectă flag-ul overwrite
     */
    protected function map_meta($post_id, $ruxo_key, $value, $overwrite)
    {
        if ($value === '' || $value === null || $value === false) {
            return false;
        }
        // Arrays serialized sunt valide
        if (is_array($value) && empty($value)) {
            return false;
        }

        $existing = get_post_meta($post_id, $ruxo_key, true);
        if (!empty($existing) && !$overwrite) {
            return false;
        }

        return (bool) update_post_meta($post_id, $ruxo_key, $value);
    }

    /**
     * Titlul postului pentru log-uri lizibile
     */
    protected function post_label($post_id)
    {
        $title = get_the_title($post_id);
        return $title ? "\"" . mb_substr($title, 0, 40) . "\" (#{$post_id})" : "#{$post_id}";
    }

    protected function log_ok($msg)   { $this->batch_stats['log'][] = "✅ {$msg}"; }
    protected function log_skip($msg) { $this->batch_stats['log'][] = "⏭ {$msg}"; }
    protected function log_err($msg)  { $this->batch_stats['log'][] = "❌ {$msg}"; }
    protected function log_info($msg) { $this->batch_stats['log'][] = "ℹ️ {$msg}"; }
}
