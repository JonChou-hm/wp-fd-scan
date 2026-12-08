<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class KB_Handler {

    private static $table_name = 'sentient_ai_kb_files';
    private static $chunks_table_name = 'sentient_ai_kb_chunks';
    private static $upload_subdir = 'sentientai-kb';

    const CHUNK_MAX_CHARS = 1000;
    const CHUNK_OVERLAP   = 150;
    const CHUNK_MIN_CHARS = 50;

    public static function init() {
        add_action('init', [__CLASS__, 'ensure_tables_exist']);
    }

    /**
     * Create both KB tables if they do not exist.
     * Follows the Memory_Handler transient-gated pattern.
     */
    public static function ensure_tables_exist() {
        $cache_key = 'sentient_ai_kb_tables_exists';
        if (get_transient($cache_key)) {
            return;
        }
        self::create_table();
        self::create_chunks_table();
        set_transient($cache_key, true, HOUR_IN_SECONDS);
    }

    /**
     * Run dbDelta to create or upgrade the KB files table.
     */
    public static function create_table() {
        global $wpdb;

        $table   = $wpdb->prefix . self::$table_name;
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            filename    VARCHAR(255) NOT NULL,
            file_type   VARCHAR(10) NOT NULL,
            file_size   BIGINT UNSIGNED NOT NULL DEFAULT 0,
            word_count  INT UNSIGNED NOT NULL DEFAULT 0,
            char_count  INT UNSIGNED NOT NULL DEFAULT 0,
            text_path   VARCHAR(500) NOT NULL DEFAULT '',
            status      VARCHAR(20) NOT NULL DEFAULT 'pending',
            uploaded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at  DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_created (created_at)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Run dbDelta to create or upgrade the KB chunks table.
     */
    public static function create_chunks_table() {
        global $wpdb;

        $table   = $wpdb->prefix . self::$chunks_table_name;
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            kb_file_id  BIGINT UNSIGNED NOT NULL,
            chunk_index INT UNSIGNED NOT NULL DEFAULT 0,
            chunk_text  LONGTEXT NOT NULL,
            char_count  INT UNSIGNED NOT NULL DEFAULT 0,
            embedding   LONGTEXT DEFAULT NULL,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_file_chunk (kb_file_id, chunk_index),
            KEY idx_kb_file (kb_file_id)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Ensure the secure upload directory exists.
     *
     * @return string Directory path.
     */
    public static function ensure_upload_dir() {
        $upload_dir = wp_upload_dir();
        $kb_dir     = trailingslashit($upload_dir['basedir']) . self::$upload_subdir;

        if (!file_exists($kb_dir)) {
            wp_mkdir_p($kb_dir);

            global $wp_filesystem;
            if (!function_exists('WP_Filesystem')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            WP_Filesystem();

            $wp_filesystem->put_contents(
                $kb_dir . '/index.php',
                '<?php // Silence is golden',
                FS_CHMOD_FILE
            );
            $wp_filesystem->put_contents(
                $kb_dir . '/.htaccess',
                "Order deny,allow\nDeny from all",
                FS_CHMOD_FILE
            );
        }

        return $kb_dir;
    }

    /**
     * Save a parsed KB file to the database and filesystem.
     *
     * @param string $filename Original upload filename.
     * @param string $file_type Detected type (txt, md, pdf, docx).
     * @param int    $file_size Original file size in bytes.
     * @param string $text Extracted plain text content.
     * @param int    $user_id WordPress user ID who uploaded.
     * @return int|false Inserted row ID on success, false on failure.
     */
    public static function save_file($filename, $file_type, $file_size, $text, $user_id = 0) {
        global $wpdb;

        $kb_dir   = self::ensure_upload_dir();
        $table    = $wpdb->prefix . self::$table_name;
        $basename = sanitize_file_name(wp_unslash($filename));

        // Insert row first to get the ID for the text filename.
        $inserted = $wpdb->insert($table, [
            'filename'    => $basename,
            'file_type'   => strtolower($file_type),
            'file_size'   => (int) $file_size,
            'word_count'  => self::count_words($text),
            'char_count'  => strlen($text),
            'text_path'   => '', // Updated below after we know the ID.
            'status'      => 'pending',
            'uploaded_by' => (int) $user_id,
        ], ['%s', '%s', '%d', '%d', '%d', '%s', '%s', '%d']);

        if (!$inserted) {
            Logger::debug('[sentientai KB] DB insert failed: ' . $wpdb->last_error);
            return false;
        }

        $id        = (int) $wpdb->insert_id;
        $text_file = $id . '_' . preg_replace('/[^a-z0-9._-]/i', '', $basename) . '.txt';
        $text_path = trailingslashit($kb_dir) . $text_file;

        global $wp_filesystem;
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        if (!$wp_filesystem->put_contents($text_path, $text, FS_CHMOD_FILE)) {
            Logger::debug('[sentientai KB] Failed to write text file: ' . $text_path);
            $wpdb->delete($table, ['id' => $id], ['%d']);
            return false;
        }

        // Update the row with the correct text_path.
        $wpdb->update($table, ['text_path' => $text_path], ['id' => $id], ['%s'], ['%d']);

        // Auto-chunk and update status.
        $chunks = self::chunk_document($text);
        self::save_chunks($id, $chunks);
        self::update_status($id, 'processed');

        Logger::debug('[sentientai KB] Saved file #' . $id . ': ' . $basename . ' (' . count($chunks) . ' chunks)');

        return $id;
    }

    /**
     * Split text into chunks for embedding.
     *
     * @param string $text Full document text.
     * @return array Array of ['text' => string, 'char_count' => int].
     */
    public static function chunk_document($text) {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $max  = self::CHUNK_MAX_CHARS;
        $over = self::CHUNK_OVERLAP;
        $min  = self::CHUNK_MIN_CHARS;
        $chunks = [];

        $paragraphs = preg_split('/\n\s*\n/', $text, -1, PREG_SPLIT_NO_EMPTY);

        $buffer = '';
        foreach ($paragraphs as $para) {
            $para = trim($para);

            if (strlen($buffer . "\n\n" . $para) <= $max) {
                $buffer = $buffer === '' ? $para : $buffer . "\n\n" . $para;
                continue;
            }

            if ($buffer !== '') {
                $chunks[] = $buffer;
                $overlapping = self::get_trailing_overlap($buffer, $over);
                $buffer = $overlapping ? $overlapping . "\n\n" . $para : $para;
            } else {
                $buffer = $para;
            }

            if (strlen($buffer) > $max) {
                $split_chunks = self::split_oversized($buffer, $max, $over);
                foreach ($split_chunks as $sc) {
                    $chunks[] = $sc;
                }
                $last = end($split_chunks);
                $buffer = self::get_trailing_overlap($last, $over);
            }
        }

        if (trim($buffer) !== '' && strlen(trim($buffer)) >= $min) {
            $chunks[] = $buffer;
        }

        $result = [];
        foreach ($chunks as $index => $chunk) {
            $chunk = trim($chunk);
            if ($chunk !== '' && strlen($chunk) >= $min) {
                $result[] = [
                    'text'       => $chunk,
                    'char_count' => strlen($chunk),
                ];
            }
        }

        return $result;
    }

    /**
     * Get trailing characters from text for overlap.
     *
     * @param string $text Source text.
     * @param int    $length Max overlap length.
     * @return string
     */
    private static function get_trailing_overlap($text, $length) {
        if (strlen($text) <= $length) {
            return $text;
        }
        $start = strlen($text) - $length;
        $overlap = substr($text, $start);

        // Try to break at a word boundary.
        $space_pos = strpos($overlap, ' ');
        if ($space_pos !== false) {
            return substr($overlap, $space_pos + 1);
        }
        return $overlap;
    }

    /**
     * Split an oversized chunk that exceeds max characters.
     *
     * @param string $text The oversized text.
     * @param int    $max  Max chars per chunk.
     * @param int    $over Overlap chars.
     * @return array Array of split strings.
     */
    private static function split_oversized($text, $max, $over) {
        if (strlen($text) <= $max) {
            return [$text];
        }

        $results = [];
        while (strlen($text) > $max) {
            $cut = strrpos(substr($text, 0, $max), ' ');
            if ($cut === false || $cut < $max * 0.5) {
                $cut = $max;
            }
            $results[] = substr($text, 0, $cut);
            $text = self::get_trailing_overlap(substr($text, 0, $cut), $over) . substr($text, $cut);
        }

        if (trim($text) !== '') {
            $results[] = $text;
        }

        return $results;
    }

    /**
     * Save chunks to the database.
     *
     * @param int   $kb_file_id Parent file ID.
     * @param array $chunks Array of ['text' => string, 'char_count' => int].
     * @return bool
     */
    public static function save_chunks($kb_file_id, $chunks) {
        global $wpdb;

        $table = $wpdb->prefix . self::$chunks_table_name;

        // Delete existing chunks first.
        $wpdb->delete($table, ['kb_file_id' => (int) $kb_file_id], ['%d']);

        if (empty($chunks)) {
            return true;
        }

        $inserted = 0;
        foreach ($chunks as $index => $chunk) {
            $result = $wpdb->insert($table, [
                'kb_file_id'  => (int) $kb_file_id,
                'chunk_index' => $index,
                'chunk_text'  => $chunk['text'],
                'char_count'  => $chunk['char_count'],
            ], ['%d', '%d', '%s', '%d']);

            if ($result) {
                $inserted++;
            }
        }

        Logger::debug('[sentientai KB] Saved ' . $inserted . ' chunks for file #' . $kb_file_id);
        return $inserted === count($chunks);
    }

    /**
     * Get all chunks for a KB file.
     *
     * @param int $kb_file_id Parent file ID.
     * @return array Array of chunk objects.
     */
    public static function get_file_chunks($kb_file_id) {
        global $wpdb;

        $table = $wpdb->prefix . self::$chunks_table_name;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE kb_file_id = %d ORDER BY chunk_index ASC",
                (int) $kb_file_id
            )
        );
    }

    /**
     * Get a single chunk by its ID.
     *
     * @param int $chunk_id Chunk ID.
     * @return object|null Chunk row or null.
     */
    public static function get_chunk($chunk_id) {
        global $wpdb;

        $table = $wpdb->prefix . self::$chunks_table_name;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE id = %d",
                (int) $chunk_id
            )
        );
    }

    /**
     * Get chunk count for a KB file.
     *
     * @param int $kb_file_id Parent file ID.
     * @return int
     */
    public static function get_chunk_count($kb_file_id) {
        global $wpdb;

        $table = $wpdb->prefix . self::$chunks_table_name;
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $table WHERE kb_file_id = %d", (int) $kb_file_id)
        );
    }

    /**
     * Delete all chunks for a KB file.
     *
     * @param int $kb_file_id Parent file ID.
     * @return bool
     */
    public static function delete_chunks($kb_file_id) {
        global $wpdb;

        $table = $wpdb->prefix . self::$chunks_table_name;
        $deleted = $wpdb->delete($table, ['kb_file_id' => (int) $kb_file_id], ['%d']);

        Logger::debug('[sentientai KB] Deleted chunks for file #' . $kb_file_id);
        return (bool) $deleted;
    }

    /**
     * Re-chunk an existing KB file from its stored text.
     *
     * @param int $id KB file ID.
     * @return int Chunk count, or false on failure.
     */
    public static function rechunk_file($id) {
        $text = self::get_file_text($id);
        if ($text === false) {
            return false;
        }

        $chunks = self::chunk_document($text);
        self::save_chunks($id, $chunks);

        return count($chunks);
    }

    /**
     * Generate embeddings for all chunks of a KB file that are not yet indexed.
     *
     * @param int $file_id KB file ID.
     * @return array ['indexed' => int, 'skipped' => int, 'total' => int].
     */
    public static function index_file($file_id) {
        global $wpdb;

        $chunks_table = $wpdb->prefix . self::$chunks_table_name;
        $file_id      = (int) $file_id;

        $chunks = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $chunks_table WHERE kb_file_id = %d AND (embedding IS NULL OR embedding = '') ORDER BY chunk_index ASC",
                $file_id
            )
        );

        $indexed  = 0;
        $skipped  = 0;
        foreach ($chunks as $chunk) {
            $embedding = Vector_DB::generate_embedding($chunk->chunk_text);
            if (empty($embedding)) {
                $skipped++;
                continue;
            }
            $updated = $wpdb->update(
                $chunks_table,
                ['embedding' => wp_json_encode($embedding)],
                ['id' => (int) $chunk->id],
                ['%s'],
                ['%d']
            );
            if ($updated !== false) {
                $indexed++;
            } else {
                $skipped++;
            }
        }

        $total = self::get_chunk_count($file_id);
        $remaining = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $chunks_table WHERE kb_file_id = %d AND (embedding IS NULL OR embedding = '')",
                $file_id
            )
        );

        if ($remaining === 0) {
            self::update_status($file_id, 'indexed');
        }

        Logger::debug('[sentientai KB] Indexed file #' . $file_id . ': ' . $indexed . ' new embeddings, ' . $skipped . ' skipped');

        return ['indexed' => $indexed, 'skipped' => $skipped, 'total' => $total];
    }

    /**
     * Count indexed (embedded) chunks for a KB file.
     *
     * @param int $file_id KB file ID.
     * @return int
     */
    public static function get_indexed_count($file_id) {
        global $wpdb;

        $chunks_table = $wpdb->prefix . self::$chunks_table_name;
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $chunks_table WHERE kb_file_id = %d AND embedding IS NOT NULL AND embedding <> ''",
                (int) $file_id
            )
        );
    }

    /**
     * Search indexed KB chunks for a semantically similar query.
     *
     * @param string $query Raw query text.
     * @param int    $limit Max results.
     * @return array Array of ['chunk_id', 'file_id', 'filename', 'score', 'preview'].
     */
    public static function search($query, $limit = 5) {
        global $wpdb;

        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $embedding = Vector_DB::generate_embedding($query);
        if (empty($embedding)) {
            return [];
        }

        $chunks_table = $wpdb->prefix . self::$chunks_table_name;
        $files_table  = $wpdb->prefix . self::$table_name;
        $limit        = (int) $limit;

        $chunks = $wpdb->get_results(
            "SELECT c.id, c.kb_file_id, c.chunk_text, c.embedding, f.filename
             FROM $chunks_table c
             INNER JOIN $files_table f ON f.id = c.kb_file_id
             WHERE c.embedding IS NOT NULL AND c.embedding <> ''"
        );

        if (empty($chunks)) {
            return [];
        }

        $results = [];
        foreach ($chunks as $chunk) {
            $decoded = json_decode($chunk->embedding, true);
            if (!is_array($decoded) || empty($decoded)) {
                continue;
            }
            $score = Vector_DB::cosine_similarity($embedding, $decoded);
            if ($score <= 0.5) {
                continue;
            }
            $results[] = [
                'chunk_id'  => (int) $chunk->id,
                'file_id'   => (int) $chunk->kb_file_id,
                'filename'  => $chunk->filename,
                'score'     => round($score * 100, 1),
                'preview'   => mb_substr(wp_strip_all_tags($chunk->chunk_text), 0, 200),
                'full_text' => wp_strip_all_tags($chunk->chunk_text),
            ];
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }

    /**
     * Get a list of uploaded KB files with chunk counts.

     *
     * @param int $limit  Maximum rows to return.
     * @param int $offset Row offset.
     * @return array Array of row objects.
     */
    public static function get_files($limit = 50, $offset = 0) {
        global $wpdb;

        $files_table  = $wpdb->prefix . self::$table_name;
        $chunks_table = $wpdb->prefix . self::$chunks_table_name;
        $limit        = (int) $limit;
        $offset       = (int) $offset;

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT f.*, COUNT(c.id) AS chunk_count
                 FROM {$files_table} f
                 LEFT JOIN {$chunks_table} c ON c.kb_file_id = f.id
                 GROUP BY f.id
                 ORDER BY f.created_at DESC
                 LIMIT %d OFFSET %d",
                $limit,
                $offset
            )
        );
    }

    /**
     * Count total KB files.
     *
     * @return int
     */
    public static function get_file_count() {
        global $wpdb;

        $table = $wpdb->prefix . self::$table_name;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM $table");
    }

    /**
     * Get a single KB file row by ID.
     *
     * @param int $id Row ID.
     * @return object|null
     */
    public static function get_file($id) {
        global $wpdb;

        $table = $wpdb->prefix . self::$table_name;
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM $table WHERE id = %d", (int) $id)
        );
    }

    /**
     * Read the extracted text content for a KB file.
     *
     * @param int $id Row ID.
     * @return string|false File contents or false on failure.
     */
    public static function get_file_text($id) {
        $file = self::get_file($id);
        if (!$file || empty($file->text_path) || !is_file($file->text_path)) {
            return false;
        }
        return file_get_contents($file->text_path);
    }

    /**
     * Delete a KB file row, its chunks, and its associated text file.
     *
     * @param int $id Row ID.
     * @return bool True on success.
     */
    public static function delete_file($id) {
        global $wpdb;

        $file  = self::get_file((int) $id);
        $table = $wpdb->prefix . self::$table_name;

        if (!$file) {
            return false;
        }

        // Delete stored translations for this file's chunks (before chunks are removed).
        if (class_exists('\SentientAi\Language_Handler')) {
            \SentientAi\Language_Handler::delete_kb_file_translations((int) $id);
        }

        // Delete chunks first.
        self::delete_chunks((int) $id);

        // Delete the text file from disk.
        if (!empty($file->text_path) && is_file($file->text_path)) {
            @unlink($file->text_path);
        }

        $deleted = $wpdb->delete($table, ['id' => (int) $id], ['%d']);

        if ($deleted) {
            Logger::debug('[sentientai KB] Deleted file #' . $id . ': ' . $file->filename);
        }

        return (bool) $deleted;
    }

    /**
     * Update the processing status of a KB file.
     *
     * @param int    $id Row ID.
     * @param string $status New status value.
     * @return bool True on success.
     */
    public static function update_status($id, $status) {
        global $wpdb;

        $allowed = ['pending', 'processed', 'indexed'];
        if (!in_array($status, $allowed, true)) {
            return false;
        }

        $table = $wpdb->prefix . self::$table_name;
        return (bool) $wpdb->update(
            $table,
            ['status' => $status],
            ['id' => (int) $id],
            ['%s'],
            ['%d']
        );
    }

    /**
     * Delete the KB uploads directory and all its contents.
     * Called from uninstall.php.
     */
    public static function delete_upload_dir() {
        $upload_dir = wp_upload_dir();
        $kb_dir     = trailingslashit($upload_dir['basedir']) . self::$upload_subdir;

        if (!is_dir($kb_dir)) {
            return;
        }

        $files = glob($kb_dir . '/*');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }

        @rmdir($kb_dir);
    }

    /**
     * Count words (unicode-aware), consistent with File_Parser.
     *
     * @param string $text Text to count.
     * @return int
     */
    private static function count_words($text) {
        if ('' === trim($text)) {
            return 0;
        }
        if (preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}''\-]*/u", $text, $m)) {
            return count($m[0]);
        }
        return count(preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }
}
