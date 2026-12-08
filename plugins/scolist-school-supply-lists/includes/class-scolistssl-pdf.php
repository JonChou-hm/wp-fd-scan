<?php
/**
 * Compact PDF renderer for Scolist – School Supply Lists.
 *
 * @package ScolistSchoolSupplyLists
 */
/**
 * Générateur PDF autonome pour les fiches de fournitures scolaires.
 * Il utilise les polices PDF standard (Helvetica) et ne dépend d'aucune
 * bibliothèque externe ni d'aucune extension PHP particulière.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class SCOLISTSSL_PDF_Document {
    private const PAGE_WIDTH = 210.0;
    private const PAGE_HEIGHT = 297.0;
    private const PT_PER_MM = 72 / 25.4;

    /** @var string[] */
    private array $pages = [];
    private string $content = '';
    private int $page_number = 0;
    private float $y = 0.0;
    private float $left = 10.0;
    private float $right = 10.0;
    private float $top = 10.0;
    private float $bottom = 12.0;
    private string $class_label;
    private string $year;
    private string $updated_date;
    private string $establishment_name;

    public function __construct(string $class_label, string $year, string $updated_date = '', string $establishment_name = '') {
        $this->class_label = $class_label;
        $this->year = $year;
        $this->updated_date = $updated_date;
        $this->establishment_name = trim($establishment_name) !== '' ? trim($establishment_name) : __( 'School', 'scolist-school-supply-lists' );
        $this->add_page(true);
    }

    public function build(array $snapshot): string {
        $this->draw_title_block();

        $intro = $this->plain_text((string) ($snapshot['intro'] ?? ''));
        if ($intro !== '') {
            $this->draw_text_box($intro);
        }

        $common = preg_split('/\R+/', (string) ($snapshot['common'] ?? '')) ?: [];
        $common = array_values(array_filter(array_map('trim', $common), static fn(string $line): bool => $line !== ''));
        if ($common) {
            $this->draw_section_title(__( 'Common supplies', 'scolist-school-supply-lists' ));
            $this->draw_bullet_list($common);
            $this->y += 2.0;
        }

        $disciplines = is_array($snapshot['data'] ?? null) ? $snapshot['data'] : [];
        if ($disciplines) {
            $this->draw_section_title(__( 'Supplies by subject', 'scolist-school-supply-lists' ));
            $this->draw_table_header();
            foreach ($disciplines as $discipline) {
                if (!is_array($discipline)) {
                    continue;
                }
                $name = trim((string) ($discipline['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $items = is_array($discipline['items'] ?? null) ? $discipline['items'] : [];
                $this->draw_discipline($name, $items);
            }
        }

        $notes = $this->plain_text((string) ($snapshot['notes'] ?? ''));
        if ($notes !== '') {
            $this->draw_section_title(__( 'Additional information', 'scolist-school-supply-lists' ));
            $this->draw_text_box($notes);
        }

        $this->close_page();
        return $this->compile_pdf();
    }

    private function draw_title_block(): void {
        $this->set_text_color(47, 111, 190);
        $this->text($this->left, $this->y, __( 'SCHOOL SUPPLIES', 'scolist-school-supply-lists' ), 8.0, true);
        $this->y += 4.5;

        $this->set_text_color(33, 53, 71);
        $title_lines = $this->wrap_text($this->class_label, $this->usable_width(), 15.0, true);
        $this->draw_lines($title_lines, $this->left, $this->y, $this->usable_width(), 15.0, true, 'L', 6.0);
        $this->y += count($title_lines) * 6.0 + 0.5;

        $this->text(
            $this->left,
            $this->y,
            sprintf(
                /* translators: %s: school year. */
                __( 'School year %s', 'scolist-school-supply-lists' ),
                $this->year
            ),
            9.5,
            false
        );
        $this->y += 5.0;
        $this->set_draw_color(47, 111, 190);
        $this->line($this->left, $this->y, self::PAGE_WIDTH - $this->right, $this->y, 0.6);
        $this->y += 4.0;
    }

    private function draw_text_box(string $text): void {
        $lines = $this->wrap_text($text, $this->usable_width() - 6.0, 8.2, false);
        $height = max(8.0, count($lines) * 3.8 + 4.0);
        $this->ensure_space($height + 2.0);

        $this->set_fill_color(245, 248, 252);
        $this->set_draw_color(217, 226, 236);
        $this->rect($this->left, $this->y, $this->usable_width(), $height, true, true, 0.2);
        $this->set_text_color(33, 53, 71);
        $this->draw_lines($lines, $this->left + 3.0, $this->y + 2.4, $this->usable_width() - 6.0, 8.2, false, 'L', 3.8);
        $this->y += $height + 2.0;
    }

    private function draw_section_title(string $title): void {
        $this->ensure_space(9.0);
        $this->set_text_color(33, 53, 71);
        $this->text($this->left, $this->y + 0.5, $title, 10.5, true);
        $this->y += 5.5;
        $this->set_draw_color(47, 111, 190);
        $this->line($this->left, $this->y, self::PAGE_WIDTH - $this->right, $this->y, 0.35);
        $this->y += 2.5;
    }

    /** @param string[] $items */
    private function draw_bullet_list(array $items): void {
        $gap = 6.0;
        $column_width = ($this->usable_width() - $gap) / 2.0;
        $split = (int) ceil(count($items) / 2);
        $columns = [array_slice($items, 0, $split), array_slice($items, $split)];
        $prepared = [];
        $heights = [];

        foreach ($columns as $column) {
            $column_items = [];
            $column_height = 0.0;
            foreach ($column as $item) {
                $lines = $this->wrap_text('• ' . $this->plain_text($item), $column_width - 1.5, 7.8, false);
                $height = max(3.5, count($lines) * 3.5) + 0.35;
                $column_items[] = ['lines' => $lines, 'height' => $height];
                $column_height += $height;
            }
            $prepared[] = $column_items;
            $heights[] = $column_height;
        }

        $total_height = max($heights ?: [0.0]);
        $this->ensure_space($total_height + 1.0);
        $start_y = $this->y;

        foreach ($prepared as $column_index => $column_items) {
            $x = $this->left + $column_index * ($column_width + $gap);
            $local_y = $start_y;
            foreach ($column_items as $item) {
                $this->set_text_color(33, 53, 71);
                $this->draw_lines($item['lines'], $x, $local_y, $column_width, 7.8, false, 'L', 3.5);
                $local_y += $item['height'];
            }
        }

        $this->y += $total_height + 0.8;
    }

    private function draw_discipline(string $name, array $items): void {
        if (!$items) {
            $items = [[
                'quantity' => '',
                'designation' => __( 'No supply specified', 'scolist-school-supply-lists' ),
                'details' => '',
                'type' => 'differer',
                'reference' => '',
            ]];
        }

        $first_row = null;
        foreach ($items as $candidate) {
            if (is_array($candidate)) {
                $first_row = $this->prepare_row($candidate);
                break;
            }
        }
        $required = 6.5 + ($first_row['height'] ?? 7.0);
        if (!$this->has_space($required)) {
            $this->add_page(false);
            $this->draw_table_header();
        }

        $this->draw_discipline_title($name);

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $row = $this->prepare_row($item);
            if (!$this->has_space($row['height'])) {
                $this->add_page(false);
                $this->draw_table_header();
                $this->draw_discipline_title(
                    sprintf(
                        /* translators: %s: subject name. */
                        __( '%s (continued)', 'scolist-school-supply-lists' ),
                        $name
                    )
                );
            }
            $this->draw_table_row($row);
        }
        $this->y += 1.5;
    }

    private function draw_discipline_title(string $name): void {
        $lines = $this->wrap_text($name, $this->usable_width() - 5.0, 8.6, true);
        $height = max(5.8, count($lines) * 3.7 + 2.0);
        $this->ensure_space($height);
        $this->set_fill_color(33, 53, 71);
        $this->rect($this->left, $this->y, $this->usable_width(), $height, true, false);
        $this->set_text_color(255, 255, 255);
        $this->draw_lines($lines, $this->left + 2.5, $this->y + 1.3, $this->usable_width() - 5.0, 8.6, true, 'L', 3.7);
        $this->set_text_color(33, 53, 71);
        $this->y += $height;
    }

    private function draw_table_header(): void {
        $widths = $this->table_widths();
        $height = 6.2;
        $labels = [__( 'Qty', 'scolist-school-supply-lists' ), __( 'Supply', 'scolist-school-supply-lists' ), __( 'Details', 'scolist-school-supply-lists' ), __( 'Status', 'scolist-school-supply-lists' )];
        $x = $this->left;
        $this->set_fill_color(238, 243, 248);
        $this->set_draw_color(184, 198, 211);
        foreach ($labels as $index => $label) {
            $this->rect($x, $this->y, $widths[$index], $height, true, true, 0.2);
            $this->set_text_color(33, 53, 71);
            $this->text_in_cell($x, $this->y, $widths[$index], $height, $label, 7.0, true, $index === 0 ? 'C' : 'L');
            $x += $widths[$index];
        }
        $this->y += $height;
    }

    private function prepare_row(array $item): array {
        $widths = $this->table_widths();
        $quantity = $this->plain_text((string) ($item['quantity'] ?? ''));
        $designation = $this->plain_text((string) ($item['designation'] ?? ''));
        $details = $this->plain_text((string) ($item['details'] ?? ''));
        $reference = $this->plain_text((string) ($item['reference'] ?? ''));
        $status_map = [
            'obligatoire' => __( 'Required', 'scolist-school-supply-lists' ),
            'conseille' => __( 'Recommended', 'scolist-school-supply-lists' ),
            'fourni' => __( 'Provided', 'scolist-school-supply-lists' ),
            'differer' => __( 'Buy later', 'scolist-school-supply-lists' ),
        ];
        $status = $status_map[(string) ($item['type'] ?? 'obligatoire')] ?? __( 'Required', 'scolist-school-supply-lists' );

        $qty_lines = $this->wrap_text($quantity, $widths[0] - 2.4, 7.0, false);
        $designation_lines = $this->wrap_text($designation, $widths[1] - 3.2, 7.4, true);
        $reference_lines = $reference !== ''
            ? $this->wrap_text(
                sprintf(
                    /* translators: %s: item reference. */
                    __( 'Ref: %s', 'scolist-school-supply-lists' ),
                    $reference
                ),
                $widths[1] - 3.2,
                6.2,
                false
            )
            : [];
        $detail_lines = $this->wrap_text($details, $widths[2] - 3.2, 7.2, false);
        $status_lines = $this->wrap_text($status, $widths[3] - 2.4, 6.7, true);

        $designation_height = count($designation_lines) * 3.25 + count($reference_lines) * 2.85;
        $height = max(
            6.5,
            count($qty_lines) * 3.1 + 2.2,
            $designation_height + 2.2,
            count($detail_lines) * 3.15 + 2.2,
            count($status_lines) * 3.0 + 2.2
        );

        return compact('qty_lines', 'designation_lines', 'reference_lines', 'detail_lines', 'status_lines', 'height');
    }

    private function draw_table_row(array $row): void {
        $widths = $this->table_widths();
        $height = (float) $row['height'];
        $x = $this->left;
        $this->set_draw_color(200, 211, 222);
        foreach ($widths as $width) {
            $this->rect($x, $this->y, $width, $height, false, true, 0.18);
            $x += $width;
        }

        $x = $this->left;
        $this->set_text_color(33, 53, 71);
        $this->draw_lines($row['qty_lines'], $x + 1.2, $this->y + 1.25, $widths[0] - 2.4, 7.0, false, 'C', 3.1);
        $x += $widths[0];
        $this->draw_lines($row['designation_lines'], $x + 1.6, $this->y + 1.25, $widths[1] - 3.2, 7.4, true, 'L', 3.25);
        $designation_offset = count($row['designation_lines']) * 3.25;
        if ($row['reference_lines']) {
            $this->set_text_color(92, 107, 120);
            $this->draw_lines($row['reference_lines'], $x + 1.6, $this->y + 1.25 + $designation_offset, $widths[1] - 3.2, 6.2, false, 'L', 2.85);
            $this->set_text_color(33, 53, 71);
        }
        $x += $widths[1];
        $this->draw_lines($row['detail_lines'], $x + 1.6, $this->y + 1.25, $widths[2] - 3.2, 7.2, false, 'L', 3.15);
        $x += $widths[2];
        $this->draw_lines($row['status_lines'], $x + 1.2, $this->y + 1.25, $widths[3] - 2.4, 6.7, true, 'C', 3.0);
        $this->y += $height;
    }

    /** @return float[] */
    private function table_widths(): array {
        return [14.0, 55.0, 88.0, 33.0];
    }

    private function add_page(bool $first): void {
        if ($this->page_number > 0) {
            $this->close_page();
        }
        $this->page_number++;
        $this->content = '';
        $this->y = $this->top;
        $this->set_text_color(33, 53, 71);

        if (!$first) {
            $this->text(
                $this->left,
                $this->y,
                sprintf(
                    /* translators: %s: class label. */
                    __( 'School supply lists – %s', 'scolist-school-supply-lists' ),
                    $this->class_label
                ),
                8.0,
                true
            );
            $this->text(
                self::PAGE_WIDTH - $this->right,
                $this->y,
                sprintf(
                    /* translators: %s: school year. */
                    __( 'School year %s', 'scolist-school-supply-lists' ),
                    $this->year
                ),
                7.5,
                false,
                'R'
            );
            $this->y += 4.0;
            $this->set_draw_color(217, 226, 236);
            $this->line($this->left, $this->y, self::PAGE_WIDTH - $this->right, $this->y, 0.3);
            $this->y += 4.0;
        }
    }

    private function close_page(): void {
        if ($this->content === '') {
            return;
        }
        $footer_y = self::PAGE_HEIGHT - 6.0;
        $this->set_draw_color(217, 226, 236);
        $this->line($this->left, $footer_y - 3.0, self::PAGE_WIDTH - $this->right, $footer_y - 3.0, 0.2);
        $this->set_text_color(110, 120, 130);
        $footer_left = $this->establishment_name;
        if ($this->updated_date !== '') {
            $footer_left = sprintf(
                /* translators: 1: school name, 2: last update date. */
                __( '%1$s · Updated: %2$s', 'scolist-school-supply-lists' ),
                $this->establishment_name,
                $this->updated_date
            );
        }
        $this->text($this->left, $footer_y, $footer_left, 6.5, false);
        $this->text(
            self::PAGE_WIDTH - $this->right,
            $footer_y,
            sprintf(
                /* translators: %s: page number. */
                __( 'Page %s', 'scolist-school-supply-lists' ),
                $this->page_number
            ),
            6.5,
            false,
            'R'
        );
        $this->pages[] = $this->content;
        $this->content = '';
    }

    private function ensure_space(float $height): void {
        if (!$this->has_space($height)) {
            $this->add_page(false);
        }
    }

    private function has_space(float $height): bool {
        return ($this->y + $height) <= (self::PAGE_HEIGHT - $this->bottom - 4.0);
    }

    private function usable_width(): float {
        return self::PAGE_WIDTH - $this->left - $this->right;
    }

    private function plain_text(string $text): string {
        $text = preg_replace('/<(br\s*\/?|\/p|\/div|\/li)>/i', "\n", $text) ?? $text;
        $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\t ]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        return trim($text);
    }

    /** @return string[] */
    private function wrap_text(string $text, float $max_width, float $font_size, bool $bold): array {
        $text = $this->plain_text($text);
        if ($text === '') {
            return [''];
        }
        $result = [];
        $paragraphs = explode("\n", $text);
        foreach ($paragraphs as $paragraph_index => $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                if ($paragraph_index < count($paragraphs) - 1) {
                    $result[] = '';
                }
                continue;
            }
            $words = preg_split('/\s+/u', $paragraph) ?: [];
            $line = '';
            foreach ($words as $word) {
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if ($this->text_width($candidate, $font_size, $bold) <= $max_width) {
                    $line = $candidate;
                    continue;
                }
                if ($line !== '') {
                    $result[] = $line;
                    $line = '';
                }
                if ($this->text_width($word, $font_size, $bold) <= $max_width) {
                    $line = $word;
                    continue;
                }
                $fragment = '';
                $characters = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                foreach ($characters as $character) {
                    $test = $fragment . $character;
                    if ($fragment !== '' && $this->text_width($test, $font_size, $bold) > $max_width) {
                        $result[] = $fragment;
                        $fragment = $character;
                    } else {
                        $fragment = $test;
                    }
                }
                $line = $fragment;
            }
            if ($line !== '') {
                $result[] = $line;
            }
        }
        return $result ?: [''];
    }

    private function text_width(string $text, float $font_size, bool $bold): float {
        $encoded = $this->encode($text);
        $units = 0.0;
        $length = strlen($encoded);
        for ($i = 0; $i < $length; $i++) {
            $character = $encoded[$i];
            if ($character === ' ') {
                $units += 0.28;
            } elseif (str_contains("ilI.,'`:;!|", $character)) {
                $units += 0.26;
            } elseif (str_contains('MW@%&#', $character)) {
                $units += 0.88;
            } elseif (ctype_upper($character)) {
                $units += 0.64;
            } elseif (ctype_digit($character)) {
                $units += 0.55;
            } else {
                $units += 0.52;
            }
        }
        if ($bold) {
            $units *= 1.035;
        }
        return $units * $font_size * 25.4 / 72.0;
    }

    /** @param string[] $lines */
    private function draw_lines(array $lines, float $x, float $y, float $width, float $font_size, bool $bold, string $align, float $line_height): void {
        foreach ($lines as $index => $line) {
            $this->text($x, $y + $index * $line_height, $line, $font_size, $bold, $align, $width);
        }
    }

    private function text_in_cell(float $x, float $y, float $width, float $height, string $text, float $font_size, bool $bold, string $align): void {
        $text_y = $y + ($height - ($font_size * 25.4 / 72.0)) / 2.0 + 0.8;
        $this->text($x + 2.0, $text_y, $text, $font_size, $bold, $align, $width - 4.0);
    }

    private function text(float $x, float $y, string $text, float $font_size, bool $bold = false, string $align = 'L', float $box_width = 0.0): void {
        $encoded = $this->encode($text);
        $text_width = $this->text_width($text, $font_size, $bold);
        if ($align === 'R') {
            $x -= $text_width;
        } elseif ($align === 'C' && $box_width > 0.0) {
            $x += max(0.0, ($box_width - $text_width) / 2.0);
        }
        $font = $bold ? 'F2' : 'F1';
        $rgb = $this->current_text_rgb ?? [0.129, 0.208, 0.278];
        $this->content .= sprintf(
            "BT /%s %.2F Tf %.3F %.3F Td %.3F %.3F %.3F rg (%s) Tj ET\n",
            $font,
            $font_size,
            $this->pt($x),
            $this->pt(self::PAGE_HEIGHT - $y - ($font_size * 0.3528)),
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $this->escape_pdf_text($encoded)
        );
    }

    private ?array $current_text_rgb = null;
    private ?array $current_fill_rgb = null;
    private ?array $current_draw_rgb = null;

    private function set_text_color(int $red, int $green, int $blue): void {
        $this->current_text_rgb = [$red / 255, $green / 255, $blue / 255];
    }

    private function set_fill_color(int $red, int $green, int $blue): void {
        $this->current_fill_rgb = [$red / 255, $green / 255, $blue / 255];
    }

    private function set_draw_color(int $red, int $green, int $blue): void {
        $this->current_draw_rgb = [$red / 255, $green / 255, $blue / 255];
    }

    private function rect(float $x, float $y, float $width, float $height, bool $fill, bool $stroke, float $line_width = 0.2): void {
        $commands = '';
        if ($this->current_fill_rgb !== null) {
            $commands .= sprintf('%.3F %.3F %.3F rg ', $this->current_fill_rgb[0], $this->current_fill_rgb[1], $this->current_fill_rgb[2]);
        }
        if ($this->current_draw_rgb !== null) {
            $commands .= sprintf('%.3F %.3F %.3F RG ', $this->current_draw_rgb[0], $this->current_draw_rgb[1], $this->current_draw_rgb[2]);
        }
        $commands .= sprintf('%.3F w ', $this->pt($line_width));
        $commands .= sprintf(
            '%.3F %.3F %.3F %.3F re %s',
            $this->pt($x),
            $this->pt(self::PAGE_HEIGHT - $y - $height),
            $this->pt($width),
            $this->pt($height),
            $fill && $stroke ? 'B' : ($fill ? 'f' : 'S')
        );
        $this->content .= $commands . "\n";
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $line_width = 0.2): void {
        $rgb = $this->current_draw_rgb ?? [0.0, 0.0, 0.0];
        $this->content .= sprintf(
            "%.3F %.3F %.3F RG %.3F w %.3F %.3F m %.3F %.3F l S\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $this->pt($line_width),
            $this->pt($x1),
            $this->pt(self::PAGE_HEIGHT - $y1),
            $this->pt($x2),
            $this->pt(self::PAGE_HEIGHT - $y2)
        );
    }

    private function encode(string $text): string {
        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                return $converted;
            }
        }
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
    }

    private function escape_pdf_text(string $text): string {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', '\\n'], $text);
    }

    private function pt(float $millimetres): float {
        return $millimetres * self::PT_PER_MM;
    }

    private function compile_pdf(): string {
        $objects = [];
        $page_count = count($this->pages);
        $font_normal_id = 3;
        $font_bold_id = 4;
        $first_content_id = 5;
        $page_ids = [];

        for ($i = 0; $i < $page_count; $i++) {
            $content_id = $first_content_id + ($i * 2);
            $page_id = $content_id + 1;
            $page_ids[] = $page_id;
            $stream = $this->pages[$i];
            $objects[$content_id] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
            $objects[$page_id] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>',
                $this->pt(self::PAGE_WIDTH),
                $this->pt(self::PAGE_HEIGHT),
                $font_normal_id,
                $font_bold_id,
                $content_id
            );
        }

        $kids = implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $page_ids));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . $page_count . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref_offset = strlen($pdf);
        $max_id = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($max_id + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $max_id; $id++) {
            $offset = $offsets[$id] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . ($max_id + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xref_offset . "\n%%EOF";
        return $pdf;
    }
}
