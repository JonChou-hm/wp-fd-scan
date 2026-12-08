<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class File_Parser {

    const MAX_FILE_SIZE = 10485760; // 10 MB

    /**
     * Parse a file and extract plain text.
     *
     * @param string $file_path Absolute path to the file.
     * @param int    $max_bytes Maximum allowed file size in bytes.
     * @param string $original_filename Original upload filename (used for type
     *                                  detection when $file_path is a temp path
     *                                  without an extension, e.g. /tmp/phpXYZ).
     * @return array {success: bool, text: string, error: string, words: int}
     */
    public static function parse($file_path, $max_bytes = self::MAX_FILE_SIZE, $original_filename = '') {
        $result = [
            'success' => false,
            'text'    => '',
            'error'   => '',
            'words'   => 0,
        ];

        if (!is_string($file_path) || '' === $file_path || !is_file($file_path)) {
            $result['error'] = __('File does not exist.', 'sentient-ai');
            return $result;
        }

        $size = filesize($file_path);
        if (false === $size || 0 === $size) {
            $result['error'] = __('File is empty or unreadable.', 'sentient-ai');
            return $result;
        }

        if ($size > $max_bytes) {
            /* translators: %s: maximum allowed file size */
            $result['error'] = sprintf(__('File exceeds the maximum allowed size (%s).', 'sentient-ai'), size_format($max_bytes));
            return $result;
        }

        $type = self::detect_type($file_path, $original_filename);

        switch ($type) {
            case 'pdf':
                $result = self::parse_pdf($file_path);
                break;
            case 'docx':
                $result = self::parse_docx($file_path);
                break;
            case 'txt':
                $result = self::parse_txt($file_path);
                break;
            default:
                $result['error'] = __('Unsupported file type. Supported types: TXT, MD, PDF, DOCX.', 'sentient-ai');
                return $result;
        }

        if (empty($result['success'])) {
            return $result;
        }

        $result['text'] = self::clean_text($result['text']);

        if ('' === $result['text']) {
            $result['success'] = false;
            $result['error']   = __('No extractable text found in file.', 'sentient-ai');
            return $result;
        }

        $result['words'] = self::count_words($result['text']);

        return $result;
    }

    /**
     * Supported file extensions.
     *
     * @return array
     */
    public static function get_supported_extensions() {
        return ['txt', 'md', 'pdf', 'docx'];
    }

    /**
     * Detect the logical file type from magic bytes + original filename.
     *
     * Upload handlers often only have an extension-less temp path
     * (e.g. /tmp/phpABC123), so the original filename is used for extension
     * detection, with content sniffing as a last-resort fallback.
     *
     * @param string $file_path         Absolute path to the file.
     * @param string $original_filename Original upload filename (optional).
     * @return string One of: pdf, docx, txt, unknown.
     */
    private static function detect_type($file_path, $original_filename = '') {
        // Verify magic bytes so renamed files are not mis-detected.
        $header = (string) file_get_contents($file_path, false, null, 0, 5);

        if (0 === strpos($header, '%PDF')) {
            return 'pdf';
        }

        if ("PK\x03\x04" === substr($header, 0, 4)) {
            // ZIP container — confirm it is a DOCX before accepting it.
            if ('docx' === strtolower(pathinfo($original_filename, PATHINFO_EXTENSION))) {
                return 'docx';
            }
            return self::zip_has_word_document($file_path) ? 'docx' : 'unknown';
        }

        // Prefer the original upload name; fall back to the on-disk name.
        $ext = strtolower(pathinfo((string) $original_filename, PATHINFO_EXTENSION));
        if ('' === $ext) {
            $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
        }

        // Text extensions are only trusted when the content verifies as text.
        if (in_array($ext, ['txt', 'md', 'log', 'csv'], true)) {
            return self::looks_like_text($file_path) ? 'txt' : 'unknown';
        }

        // A pdf/docx claim without matching magic bytes is rejected above
        // (header checks) or below — never silently treated as text.
        if (in_array($ext, ['pdf', 'docx'], true)) {
            return 'unknown';
        }

        // No usable extension — sniff whether the content is plain text.
        if (self::looks_like_text($file_path)) {
            return 'txt';
        }

        return 'unknown';
    }

    /**
     * Check whether a ZIP container holds a Word document body.
     *
     * @param string $file_path Absolute path to the ZIP file.
     * @return bool
     */
    private static function zip_has_word_document($file_path) {
        if (!class_exists('\\ZipArchive')) {
            return false;
        }

        $zip = new \ZipArchive();
        if (true !== $zip->open($file_path, \ZipArchive::RDONLY)) {
            return false;
        }

        $has_doc = false !== $zip->locateName('word/document.xml');
        $zip->close();

        return $has_doc;
    }

    /**
     * Heuristic check for plain-text content.
     *
     * Rejects binary payloads (e.g. images renamed to .txt) using two signals:
     * null bytes, and the ratio of control characters in the sample.
     *
     * @param string $file_path Absolute path to the file.
     * @return bool
     */
    private static function looks_like_text($file_path) {
        $sample = (string) file_get_contents($file_path, false, null, 0, 8192);

        if ('' === $sample || false !== strpos($sample, "\0")) {
            return false;
        }

        // More than 5% control characters means this is not human text.
        $len       = strlen($sample);
        $control   = preg_match_all('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $sample);

        return ($control / max(1, $len)) <= 0.05;
    }

    /**
     * Parse a PDF file.
     *
     * Strategy: prefer the pdftotext binary when available, otherwise fall back
     * to an internal extraction of FlateDecode/plain text content streams.
     *
     * @param string $file_path Absolute path to the PDF.
     * @return array
     */
    private static function parse_pdf($file_path) {
        $binary = self::find_pdftotext();

        if ($binary) {
            $output = self::run_pdftotext($binary, $file_path);
            if (null !== $output && '' !== trim($output)) {
                return [
                    'success' => true,
                    'text'    => $output,
                    'error'   => '',
                    'words'   => 0,
                ];
            }
        }

        $text = self::extract_pdf_text_internal($file_path);

        if ('' !== trim($text)) {
            return [
                'success' => true,
                'text'    => $text,
                'error'   => '',
                'words'   => 0,
            ];
        }

        return [
            'success' => false,
            'text'    => '',
            'error'   => __('Could not extract text from this PDF. It may be scanned images or encrypted.', 'sentient-ai'),
            'words'   => 0,
        ];
    }

    /**
     * Locate the pdftotext binary, if present and callable.
     *
     * @return string|false Binary path or false when unavailable.
     */
    private static function find_pdftotext() {
        if (!function_exists('exec')) {
            return false;
        }

        foreach (['pdftotext', '/usr/bin/pdftotext', '/usr/local/bin/pdftotext'] as $candidate) {
            $out = [];
            $code = 1;
            @exec(self::escape_binary($candidate) . ' -v 2>&1', $out, $code);
            if (0 === $code) {
                return $candidate;
            }
        }

        return false;
    }

    /**
     * Run pdftotext against a file.
     *
     * @param string $binary    Binary name/path.
     * @param string $file_path Absolute path to the PDF.
     * @return string|null Extracted text or null on failure.
     */
    private static function run_pdftotext($binary, $file_path) {
        $out = [];
        $code = 1;
        @exec(
            self::escape_binary($binary) . ' ' . escapeshellarg($file_path) . ' - 2>/dev/null',
            $out,
            $code
        );

        if (0 !== $code) {
            return null;
        }

        return implode("\n", $out);
    }

    /**
     * Escape a binary name for shell usage.
     *
     * @param string $binary Binary name or path.
     * @return string
     */
    private static function escape_binary($binary) {
        return escapeshellarg($binary);
    }

    /**
     * Internal PDF text extraction without external binaries.
     *
     * Decompresses FlateDecode streams and parses Tj/TJ text operators.
     *
     * @param string $file_path Absolute path to the PDF.
     * @return string
     */
    private static function extract_pdf_text_internal($file_path) {
        $data = (string) file_get_contents($file_path);

        if ('' === $data) {
            return '';
        }

        $pieces = [];

        // Collect candidate content streams (compressed and plain).
        if (preg_match_all('/stream\r?\n(.*?)endstream/s', $data, $matches)) {
            foreach ($matches[1] as $raw) {
                $decoded = @gzuncompress($raw);
                if (false === $decoded) {
                    $decoded = @gzdecode($raw);
                }
                if (false === $decoded) {
                    $decoded = $raw;
                }

                // Only process streams that look like page content.
                if (false !== strpos($decoded, 'BT') && false !== strpos($decoded, 'ET')) {
                    $pieces[] = self::parse_content_stream($decoded);
                }
            }
        }

        return implode("\n", array_filter($pieces));
    }

    /**
     * Parse a decoded PDF content stream into text.
     *
     * @param string $stream Decoded content stream.
     * @return string
     */
    private static function parse_content_stream($stream) {
        $text = '';

        // Handle arrays of strings used by the TJ operator: [(A) -100 (B)] TJ
        if (preg_match_all('/\[((?:[^\[\]\\\\]|\\\\.)*)\]\s*TJ/', $stream, $tj_arrays)) {
            foreach ($tj_arrays[1] as $array_body) {
                $text .= self::extract_parenthesized_strings($array_body) . "\n";
            }
        }

        // Handle simple (string) Tj operators.
        if (preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj/', $stream, $tj_strings)) {
            foreach ($tj_strings[1] as $str) {
                $text .= self::unescape_pdf_string($str) . "\n";
            }
        }

        // Single-quote operator: (string) '
        if (preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\)\s*\'/', $stream, $sq_strings)) {
            foreach ($sq_strings[1] as $str) {
                $text .= self::unescape_pdf_string($str) . "\n";
            }
        }

        return $text;
    }

    /**
     * Extract all parenthesized strings from a raw fragment.
     *
     * @param string $fragment Raw fragment possibly containing (strings).
     * @return string
     */
    private static function extract_parenthesized_strings($fragment) {
        $out = '';
        if (preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\)/', $fragment, $m)) {
            foreach ($m[1] as $str) {
                $out .= self::unescape_pdf_string($str);
            }
        }
        return $out;
    }

    /**
     * Unescape a raw PDF literal string.
     *
     * @param string $str Raw string body without surrounding parens.
     * @return string
     */
    private static function unescape_pdf_string($str) {
        $replacements = [
            '\\\\' => "\\",
            '\('   => '(',
            '\)'   => ')',
            '\r'   => "\r",
            '\n'   => "\n",
            '\t'   => "\t",
        ];

        $str = strtr($str, $replacements);
        $str = preg_replace('/\\\\([0-7]{1,3})/', '_oct_$1_', $str);

        // Decode octal escapes collected above.
        return preg_replace_callback(
            '/_oct_([0-7]{1,3})_/',
            function ($m) {
                return chr(octdec($m[1]));
            },
            $str
        );
    }

    /**
     * Parse a DOCX file by reading word/document.xml from the ZIP container.
     *
     * @param string $file_path Absolute path to the DOCX.
     * @return array
     */
    private static function parse_docx($file_path) {
        if (!class_exists('\\ZipArchive')) {
            return [
                'success' => false,
                'text'    => '',
                'error'   => __('The PHP ZipArchive extension is required to read DOCX files.', 'sentient-ai'),
                'words'   => 0,
            ];
        }

        $zip = new \ZipArchive();
        $code = $zip->open($file_path, \ZipArchive::RDONLY);

        if (true !== $code) {
            return [
                'success' => false,
                'text'    => '',
                'error'   => __('Could not open the DOCX file. It may be corrupted.', 'sentient-ai'),
                'words'   => 0,
            ];
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (false === $xml || '' === $xml) {
            return [
                'success' => false,
                'text'    => '',
                'error'   => __('No document content found inside the DOCX file.', 'sentient-ai'),
                'words'   => 0,
            ];
        }

        // Paragraph, tab, and break markers become whitespace before stripping tags.
        $xml = str_replace(['</w:p>', '<w:br/>', '<w:v/>'], "\n", $xml);
        $xml = str_replace(['<w:tab/>', '<w:tab />'], "\t", $xml);

        // Remove all remaining XML tags and decode entities.
        $text = wp_strip_all_tags($xml);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return [
            'success' => true,
            'text'    => $text,
            'error'   => '',
            'words'   => 0,
        ];
    }

    /**
     * Parse a plain text file (TXT/MD/CSV).
     *
     * @param string $file_path Absolute path to the file.
     * @return array
     */
    private static function parse_txt($file_path) {
        $text = file_get_contents($file_path);

        if (false === $text) {
            return [
                'success' => false,
                'text'    => '',
                'error'   => __('Could not read the file.', 'sentient-ai'),
                'words'   => 0,
            ];
        }

        // Convert non-UTF-8 encodings when possible.
        if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
            if (function_exists('mb_detect_encoding')) {
                $from = mb_detect_encoding($text, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true);
                if ($from && function_exists('mb_convert_encoding')) {
                    $converted = @mb_convert_encoding($text, 'UTF-8', $from);
                    if (false !== $converted && '' !== $converted) {
                        $text = $converted;
                    }
                }
            }
        }

        return [
            'success' => true,
            'text'    => $text,
            'error'   => '',
            'words'   => 0,
        ];
    }

    /**
     * Normalize extracted text.
     *
     * @param string $text Raw extracted text.
     * @return string
     */
    private static function clean_text($text) {
        // Normalize line endings.
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // Collapse runs of spaces/tabs, keep intentional line breaks.
        $text = preg_replace('/[ \t]+/', ' ', $text);

        // Trim trailing whitespace on each line.
        $text = preg_replace('/[ \t]+\n/', "\n", $text);

        // Cap consecutive blank lines at one blank line.
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        // Remove control characters except newline/tab.
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        return trim($text);
    }

    /**
     * Count words (unicode-aware).
     *
     * @param string $text Text to count.
     * @return int
     */
    private static function count_words($text) {
        if ('' === trim($text)) {
            return 0;
        }

        if (preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}'’\-]*/u", $text, $m)) {
            return count($m[0]);
        }

        return count(preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }
}
