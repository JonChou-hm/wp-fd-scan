<?php
/**
 * The readiness scan (presentation plan 7.2): may this product get a 360,
 * and what would make it better? Local and free: it reads the store's own
 * data - how many photos, which is marked as which side, their size and file
 * type, and the corners of the 150 px thumbnail (GD) for a plain background.
 * Nothing is sent to Optimi, ever, by the scan.
 *
 * The verdict is one of three: `ready` (Ready for a 360), `look` (Look at
 * this: a heuristic or our guess of the sides; it never blocks) and `not`
 * (Not ready: the app would refuse it, or a side is missing). The numbers it
 * compares come from the last `check` (limits.photo_min_short_side,
 * limits.photos_max), the same the app uses at submit.
 *
 * What is stored is facts and codes, never words (a stored sentence would
 * freeze its language and its numbers): `_optimi_360_spin_scan` holds the
 * rows, `_optimi_360_spin_ready` the verdict alone so a list can filter on
 * it. The words are built when the rows are shown (optimi_360_spin_scan_row()).
 *
 * When it runs: once per change, never on a clock. A product saved through
 * WooCommerce is scanned only when what the verdict depends on changed (its
 * photos, marks, kind, the 360's photos: optimi_360_spin_scan_sig()); a
 * photo changed outside a save removes the product's verdict
 * (includes/jobs.php; not an image deleted from the media library, which
 * WordPress unlinks with object id 0: that product's verdict is renewed when
 * it is saved or its row is shown), and the products without a verdict - a new install,
 * new products, a new scan rule or new limits from Optimi - are scanned 50 at
 * a time when Home, the guide or the Products tab opens, then in the
 * background until none is left. Also when its sides are marked, for the
 * rows the Products tab shows, and on "Scan again".
 */

defined('ABSPATH') || exit;

const OPTIMI_360_SPIN_SCAN_META  = '_optimi_360_spin_scan';
const OPTIMI_360_SPIN_READY_META = '_optimi_360_spin_ready';   // ready | look | not | one (Not ready, one photo), for the counts and filters
const OPTIMI_360_SPIN_SCAN_HOOK  = 'optimi_360_spin_scan_more';
const OPTIMI_360_SPIN_SCAN_BATCH = 50;
const OPTIMI_360_SPIN_SCAN_VERSION = 2;                           // a new rule: every stored scan is read again (2: transparent photos on white)

function optimi_360_spin_scan_hooks(): void
{
    add_action('woocommerce_update_product', 'optimi_360_spin_scan_saved', 20);
    add_action('woocommerce_new_product', 'optimi_360_spin_scan_saved', 20);
    add_action(OPTIMI_360_SPIN_SCAN_HOOK, 'optimi_360_spin_scan_batch_run');
}

/** A product was saved: scanned again only when what the verdict depends on changed. */
function optimi_360_spin_scan_saved($productId): void
{
    $productId = optimi_360_spin_spin_product((int) $productId);
    if ($productId <= 0) {
        return;
    }
    $scan = optimi_360_spin_scan_get($productId);
    // Nothing it depends on changed and the verdict is in place: nothing to do (an import or a price sync).
    if ($scan !== null && ($scan['sig'] ?? '') === optimi_360_spin_scan_sig($productId)
        && get_post_meta($productId, OPTIMI_360_SPIN_READY_META, true) !== '') {
        return;
    }
    optimi_360_spin_scan_product($productId);
}

/** The stored scan of one product, or null when it was never scanned or a rule changed since. */
function optimi_360_spin_scan_get(int $productId): ?array
{
    $scan = get_post_meta($productId, OPTIMI_360_SPIN_SCAN_META, true);

    return is_array($scan) && isset($scan['v'], $scan['rows']) && (int) ($scan['ver'] ?? 0) === OPTIMI_360_SPIN_SCAN_VERSION ? $scan : null;
}

/** The stored scan when it still fits the product's photos and marks, else a new one. */
function optimi_360_spin_scan_fresh(int $productId): array
{
    $scan = optimi_360_spin_scan_get($productId);
    if ($scan !== null && ($scan['sig'] ?? '') === optimi_360_spin_scan_sig($productId)) {
        return $scan;
    }

    return optimi_360_spin_scan_product($productId);
}

/** What the scan depends on, in one short string: the photos, how they are marked, the kind of product, the 360's photos. */
function optimi_360_spin_scan_sig(int $productId): string
{
    $product = wc_get_product($productId);
    if (!$product instanceof WC_Product) {
        return '';
    }
    $ids    = optimi_360_spin_photo_ids($product);
    $stored = get_post_meta($productId, OPTIMI_360_SPIN_VIEWS_META, true);
    $labels = get_post_meta($productId, OPTIMI_360_SPIN_LABELS_META, true);
    $facts  = optimi_360_spin_facts($productId);
    $limits = optimi_360_spin_limit('photo_min_short_side', OPTIMI_360_SPIN_PHOTO_MIN) . '/' . optimi_360_spin_limit('photos_max', OPTIMI_360_SPIN_PHOTOS_MAX);

    return md5(wp_json_encode([$ids, $stored, is_array($labels) ? ($labels['at'] ?? 0) : 0, $product->get_type(), $facts['row']['photos'] ?? null, $limits]) ?: '');
}

/**
 * Scan one product now and store the result: ['v', 'rows', 'n' => photos,
 * 'source' => owner|labeller|guess, 'sig', 'at']. Each row is ['c' => code]
 * plus the facts its words need (view, px, min, max, type, n).
 */
function optimi_360_spin_scan_product(int $productId): array
{
    $product = wc_get_product($productId);
    $scan    = ['v' => 'not', 'rows' => [], 'n' => 0, 'source' => 'guess', 'sig' => '', 'at' => time(), 'ver' => OPTIMI_360_SPIN_SCAN_VERSION];
    if (!$product instanceof WC_Product) {
        return $scan;
    }
    $ids  = optimi_360_spin_photo_ids($product);
    $info = optimi_360_spin_views($productId, $ids);
    $scan['n']      = count($ids);
    $scan['source'] = $info['source'];
    $scan['rows']   = optimi_360_spin_scan_rows($productId, $product, $ids, $info);
    $scan['v']      = optimi_360_spin_scan_verdict($scan['rows']);
    $scan['sig']    = optimi_360_spin_scan_sig($productId);
    $oldMark = (string) get_post_meta($productId, OPTIMI_360_SPIN_READY_META, true);
    $oldScan = optimi_360_spin_scan_get($productId);
    $mark    = $scan['v'] === 'not' && (int) $scan['n'] === 1 ? 'one' : $scan['v'];
    update_post_meta($productId, OPTIMI_360_SPIN_SCAN_META, $scan);
    // The marker says "Needs a back photo" apart (`one`: Not ready with exactly one photo), so a count reads it alone.
    update_post_meta($productId, OPTIMI_360_SPIN_READY_META, $mark);
    // The kept numbers read the marker and the `changed` row: they go only when one of those differs.
    $changed = static fn (?array $s): bool => is_array($s) && in_array('changed', array_column((array) ($s['rows'] ?? []), 'c'), true);
    if ($oldMark !== $mark || $changed($oldScan) !== $changed($scan)) {
        optimi_360_spin_counts_flush();
    }

    return $scan;
}

/** Which rows block (Not ready); every other row is a "Look at this". */
function optimi_360_spin_scan_blocking(): array
{
    return ['nophoto', 'one', 'no_front', 'no_back', 'small', 'twice', 'too_many', 'mime', 'missing', 'big'];
}

function optimi_360_spin_scan_verdict(array $rows): string
{
    $v = 'ready';
    foreach ($rows as $row) {
        if (in_array($row['c'], optimi_360_spin_scan_blocking(), true)) {
            return 'not';
        }
        $v = 'look';
    }

    return $v;
}

/** The rules of 7.2, in the plan's order; the first blocking one is enough to say Not ready, the rest are kept too. */
function optimi_360_spin_scan_rows(int $productId, WC_Product $product, array $ids, array $info): array
{
    $rows = [];
    $n    = count($ids);
    if ($n === 0) {
        return [['c' => 'nophoto']];
    }
    if ($n === 1) {
        return [['c' => 'one']];
    }
    $min   = optimi_360_spin_limit('photo_min_short_side', OPTIMI_360_SPIN_PHOTO_MIN);
    $max   = optimi_360_spin_limit('photos_max', OPTIMI_360_SPIN_PHOTOS_MAX);
    $views = $info['views'];
    $used  = array_filter($views, static fn (string $v): bool => $v !== 'skip');
    $count = array_count_values($used);

    foreach ($count as $view => $times) {
        if ($times > 1) {
            $rows[] = ['c' => 'twice', 'view' => (string) $view];
        }
    }
    if (!isset($count['front'])) {
        $rows[] = ['c' => 'no_front'];
    }
    if (!isset($count['back'])) {
        $rows[] = ['c' => 'no_back'];
    }
    if (count($used) > $max) {
        $rows[] = ['c' => 'too_many', 'n' => count($used), 'max' => $max];
    }
    // The sides are our guess or Optimi's suggestion, not the owner's: look at it (it never blocks on its own).
    if ($info['source'] !== 'owner' && isset($count['front'], $count['back'])) {
        $rows[] = ['c' => 'guessed', 'n' => $n, 'by' => $info['source']];
    }
    $corners = [];
    foreach ($used as $id => $view) {
        // What Optimi's fetch would refuse, known from the file here (views.php): a type, a missing file, a size.
        $problem = optimi_360_spin_photo_problem((int) $id, $min);
        if ($problem !== null && $problem['c'] !== 'small') {
            $rows[] = $problem + ['view' => $view];
            continue;
        }
        [$w, $h] = optimi_360_spin_photo_size((int) $id);
        $short   = $problem !== null ? min((int) $problem['px'], min($w, $h)) : min($w, $h);
        if ($short > 0 && $short < $min) {
            $rows[] = ['c' => 'small', 'view' => $view, 'px' => $short, 'min' => $min];
        } elseif ($short > 0 && $short < 1024) {
            $rows[] = ['c' => 'soft', 'view' => $view, 'px' => $short, 'min' => $min];
        }
        if (in_array($view, ['front', 'back'], true)) {
            $corners[$view] = optimi_360_spin_corners((int) $id);
            if ($corners[$view] !== null && $corners[$view]['busy']) {
                $rows[] = ['c' => 'busy', 'view' => $view];
            }
        }
    }
    if (($corners['front'] ?? null) !== null && ($corners['back'] ?? null) !== null
        && !$corners['front']['busy'] && !$corners['back']['busy']
        && optimi_360_spin_colour_distance($corners['front']['rgb'], $corners['back']['rgb']) > 60) {
        $rows[] = ['c' => 'bgdiff'];
    }
    if ($product->is_type('variable')) {
        $rows[] = ['c' => 'variable'];
    }
    if (optimi_360_spin_scan_changed($productId, $used)) {
        $rows[] = ['c' => 'changed'];
    }

    return $rows;
}

/**
 * The four corners of a photo's small size (the 150 px thumbnail, else the
 * medium size), with GD: ['busy' => bool, 'rgb' => [r, g, b]] or null when
 * there is no GD or no small file. Busy: a corner with a large spread of
 * light and dark, or corners that differ strongly (a gradient or a room).
 */
function optimi_360_spin_corners(int $id): ?array
{
    if (!function_exists('imagecreatefromstring')) {
        return null;
    }
    $meta = wp_get_attachment_metadata($id);
    $file = (string) get_attached_file($id);
    if (!is_array($meta) || $file === '') {
        return null;
    }
    $small = '';
    foreach (['thumbnail', 'medium'] as $size) {
        if (!empty($meta['sizes'][$size]['file'])) {
            $small = trailingslashit(dirname($file)) . $meta['sizes'][$size]['file'];
            break;
        }
    }
    if ($small === '' || !is_readable($small) || (int) filesize($small) > 2 * 1024 * 1024) {
        return null;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small image file of this website's own uploads.
    $img = @imagecreatefromstring((string) file_get_contents($small));
    if ($img === false) {
        return null;
    }
    $w     = imagesx($img);
    $h     = imagesy($img);
    $patch = max(3, (int) round(min($w, $h) * 0.08));
    $means = [];
    $spread = 0.0;
    foreach ([[0, 0], [$w - $patch, 0], [0, $h - $patch], [$w - $patch, $h - $patch]] as [$x0, $y0]) {
        $sum = [0, 0, 0];
        $lum = [];
        for ($x = $x0; $x < $x0 + $patch; $x++) {
            for ($y = $y0; $y < $y0 + $patch; $y++) {
                $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));
                // A transparent PNG is flattened onto white first, as a store shows it (gate 0.4.2, POLISH 5):
                // GD's colour under alpha 127 is arbitrary and read as a busy background.
                $a = max(0, min(127, (int) ($c['alpha'] ?? 0))) / 127;
                if ($a > 0) {
                    foreach (['red', 'green', 'blue'] as $ch) {
                        $c[$ch] = (int) round($c[$ch] * (1 - $a) + 255 * $a);
                    }
                }
                $sum[0] += $c['red'];
                $sum[1] += $c['green'];
                $sum[2] += $c['blue'];
                $lum[]   = 0.299 * $c['red'] + 0.587 * $c['green'] + 0.114 * $c['blue'];
            }
        }
        $k       = max(1, count($lum));
        $means[] = [$sum[0] / $k, $sum[1] / $k, $sum[2] / $k];
        $avg     = array_sum($lum) / $k;
        $var     = array_sum(array_map(static fn (float $l): float => ($l - $avg) ** 2, $lum)) / $k;
        $spread  = max($spread, sqrt($var));
    }
    imagedestroy($img);
    $lums  = array_map(static fn (array $m): float => 0.299 * $m[0] + 0.587 * $m[1] + 0.114 * $m[2], $means);
    $rgb   = [array_sum(array_column($means, 0)) / 4, array_sum(array_column($means, 1)) / 4, array_sum(array_column($means, 2)) / 4];

    return ['busy' => $spread > 22 || max($lums) - min($lums) > 45, 'rgb' => $rgb];
}

function optimi_360_spin_colour_distance(array $a, array $b): float
{
    return sqrt(($a[0] - $b[0]) ** 2 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2);
}

/** Row 11: the product has a 360 and its marked photos differ from the ones the 360 was made from (the app's own record). */
function optimi_360_spin_scan_changed(int $productId, array $used): bool
{
    if (optimi_360_spin_live($productId) === null) {
        return false;
    }
    $facts = optimi_360_spin_facts($productId);
    $then  = [];
    foreach ((array) ($facts['row']['photos'] ?? []) as $p) {
        if (is_array($p) && is_string($p['view'] ?? null)) {
            $then[$p['view']] = (int) ($p['attachment_id'] ?? 0);
        }
    }
    if ($then === []) {
        return false;
    }
    $now = [];
    foreach ($used as $id => $view) {
        $now[$view] = (int) $id;
    }
    ksort($then);
    ksort($now);

    return $then !== $now;
}

// -- the words, built when shown ------------------------------------------------------------

/** The verdict's words. */
function optimi_360_spin_scan_verdict_label(string $v): string
{
    return ['ready' => __('Ready for a 360', 'optimi-360-spin'), 'look' => __('Look at this', 'optimi-360-spin'), 'not' => __('Not ready', 'optimi-360-spin')][$v] ?? '';
}

/**
 * One row of the scan as the owner reads it: three lines (what happened,
 * what it means, what to do) and one button [label, url].
 */
function optimi_360_spin_scan_row(int $productId, array $row): array
{
    $edit  = admin_url('post.php?post=' . $productId . '&action=edit') . '#optimi-360-spin';
    $mark  = optimi_360_spin_tab_url('guide', ['step' => 'photos', 'product' => $productId]);
    $open  = [__('Open the product', 'optimi-360-spin'), $edit];
    $marks = [__('Mark your photos', 'optimi-360-spin'), $mark];
    $side  = static fn (string $v): string => mb_strtolower(optimi_360_spin_view_label($v));
    switch ($row['c']) {
        case 'nophoto':
            return [__('No photo.', 'optimi-360-spin'), __('A 360 needs at least a front and a back photo.', 'optimi-360-spin'), __('Add a front and a back photo to this product.', 'optimi-360-spin'), $open];
        case 'one':
            return [__('1 photo.', 'optimi-360-spin'), __('A 360 needs at least a front and a back photo.', 'optimi-360-spin'), __('Add a back photo to this product and mark it Back.', 'optimi-360-spin'), $open];
        case 'no_front':
            return [__('No photo is marked Front.', 'optimi-360-spin'), __('We need to know which photo is the front.', 'optimi-360-spin'), __('Mark the front photo.', 'optimi-360-spin'), $marks];
        case 'no_back':
            return [__('No back photo.', 'optimi-360-spin'), __('Without the back we would have to invent it. We don\'t.', 'optimi-360-spin'), __('Add a back photo and mark it Back.', 'optimi-360-spin'), $marks];
        case 'guessed':
            return [
                /* translators: %s: number of photos */
                sprintf(_n('%s photo, not marked by you yet.', '%s photos, not marked by you yet.', (int) $row['n'], 'optimi-360-spin'), optimi_360_spin_number((int) $row['n'])),
                ($row['by'] ?? '') === 'labeller' ? __('Optimi suggested which is the front and which is the back.', 'optimi-360-spin') : __('We guessed which is the front and which is the back.', 'optimi-360-spin'),
                __('Check it, or make the 360 and judge it.', 'optimi-360-spin'),
                $marks,
            ];
        case 'small':
            return [
                /* translators: 1: a side, "back", 2: pixels */
                sprintf(__('The %1$s photo is %2$s px.', 'optimi-360-spin'), $side((string) $row['view']), optimi_360_spin_number((int) $row['px'])),
                /* translators: %s: pixels, "800" */
                sprintf(__('A 360 needs photos of at least %s px on the short side.', 'optimi-360-spin'), optimi_360_spin_number((int) $row['min'])),
                __('Replace it with a larger photo. 1024 px or more looks best.', 'optimi-360-spin'),
                $open,
            ];
        case 'soft':
            return [
                /* translators: 1: a side, "back", 2: pixels */
                sprintf(__('The %1$s photo is %2$s px.', 'optimi-360-spin'), $side((string) $row['view']), optimi_360_spin_number((int) $row['px'])),
                /* translators: %s: pixels, "800" */
                sprintf(__('Between %s and 1024 px the 360 can look soft.', 'optimi-360-spin'), optimi_360_spin_number((int) $row['min'])),
                __('Use a larger photo, or make the 360 and judge it.', 'optimi-360-spin'),
                $open,
            ];
        case 'twice':
            return [
                /* translators: %s: a side, "Front-left" */
                sprintf(__('Two photos are marked %s.', 'optimi-360-spin'), optimi_360_spin_view_label((string) $row['view'])),
                __('Each side can be used once.', 'optimi-360-spin'),
                __('Mark one of them differently.', 'optimi-360-spin'),
                $marks,
            ];
        case 'too_many':
            return [
                /* translators: %s: number of photos */
                sprintf(__('%s photos are marked.', 'optimi-360-spin'), optimi_360_spin_number((int) $row['n'])),
                /* translators: %s: the most photos a 360 uses, "8" */
                sprintf(__('A 360 uses at most %s photos.', 'optimi-360-spin'), optimi_360_spin_number((int) $row['max'])),
                __('Mark the others as Not used.', 'optimi-360-spin'),
                $marks,
            ];
        case 'busy':
            return [
                /* translators: %s: a side, "front" */
                sprintf(__('The %s photo has a busy background.', 'optimi-360-spin'), $side((string) $row['view'])),
                __('360s turn best on a plain, even background. A busy one can show seams.', 'optimi-360-spin'),
                __('Use photos on a plain background, or make the 360 and judge it.', 'optimi-360-spin'),
                $open,
            ];
        case 'bgdiff':
            return [__('The front and back photos have different backgrounds.', 'optimi-360-spin'), __('The turn can jump where the two meet.', 'optimi-360-spin'),
                __('Use photos from the same shoot, or make the 360 and judge it.', 'optimi-360-spin'), $open];
        case 'mime':
            return [
                /* translators: %s: a file type, "GIF" */
                sprintf(__('A photo is a %s file.', 'optimi-360-spin'), (string) $row['type']),
                __('We can only work from JPG, PNG or WebP.', 'optimi-360-spin'),
                __('Replace it with a JPG, PNG or WebP.', 'optimi-360-spin'),
                $open,
            ];
        case 'missing':
            return [
                /* translators: %s: a side, "back" */
                sprintf(__('The %s photo is missing from your uploads.', 'optimi-360-spin'), $side((string) $row['view'])),
                __('Optimi fetches each photo from your store, so the file must be there.', 'optimi-360-spin'),
                __('Upload it again and add it to this product.', 'optimi-360-spin'),
                $open,
            ];
        case 'big':
            return [
                /* translators: 1: a side, "back", 2: megabytes */
                sprintf(__('The %1$s photo is %2$s MB.', 'optimi-360-spin'), $side((string) $row['view']), optimi_360_spin_number((int) $row['mb'])),
                /* translators: %s: megabytes, "10" */
                sprintf(__('Optimi takes photos of up to %s MB.', 'optimi-360-spin'), optimi_360_spin_number((int) $row['max'])),
                __('Replace it with a smaller file.', 'optimi-360-spin'),
                $open,
            ];
        case 'variable':
            return [__('This is a variable product.', 'optimi-360-spin'), __('One 360 per product in this version. It shows for every variation.', 'optimi-360-spin'),
                __('Mark the photos of the main color.', 'optimi-360-spin'), $marks];
        case 'changed':
            return [__('The photos changed since the 360 was made.', 'optimi-360-spin'), __('The 360 still shows the old photos.', 'optimi-360-spin'),
                __('Make it again, or keep it.', 'optimi-360-spin'), $open];
    }

    return ['', '', '', null];
}

/** The first row that matters most: a blocking one first, then the others in the plan's order. */
function optimi_360_spin_scan_first(array $scan): ?array
{
    foreach ($scan['rows'] as $row) {
        if (in_array($row['c'], optimi_360_spin_scan_blocking(), true)) {
            return $row;
        }
    }

    return $scan['rows'][0] ?? null;
}

// -- running it over the store ----------------------------------------------------------------

const OPTIMI_360_SPIN_SCAN_RULES_OPTION = 'optimi_360_spin_scan_rules';   // the rules the stored verdicts were made by
const OPTIMI_360_SPIN_SCAN_TODO_OPTION  = 'optimi_360_spin_scan_todo';    // '1' while some product may lack a verdict

/** The rules a verdict depends on beside the product itself: the scan's version and the three limits it compares. */
function optimi_360_spin_scan_rules_now(): string
{
    return OPTIMI_360_SPIN_SCAN_VERSION
        . '/' . optimi_360_spin_limit('photo_min_short_side', OPTIMI_360_SPIN_PHOTO_MIN)
        . '/' . optimi_360_spin_limit('photos_max', OPTIMI_360_SPIN_PHOTOS_MAX)
        . '/' . optimi_360_spin_limit('photo_max_mb', OPTIMI_360_SPIN_PHOTO_MAX_MB);
}

/** A real rule change (scan version, new limits): every verdict goes once and the batches scan again. */
function optimi_360_spin_scan_rules(): void
{
    $kept = get_option(OPTIMI_360_SPIN_SCAN_RULES_OPTION);   // with no limits answered by Optimi now, the rules made by its last answer stand
    if (optimi_360_spin_state()['check'] === null && is_string($kept) && explode('/', $kept, 2)[0] === (string) OPTIMI_360_SPIN_SCAN_VERSION) {
        return;
    }
    $now = optimi_360_spin_scan_rules_now();
    if (get_option(OPTIMI_360_SPIN_SCAN_RULES_OPTION) === $now) {
        return;
    }
    update_option(OPTIMI_360_SPIN_SCAN_RULES_OPTION, $now, false);
    delete_post_meta_by_key(OPTIMI_360_SPIN_READY_META);
    optimi_360_spin_counts_flush();
    optimi_360_spin_scan_todo_set();
}

/** Some product may lack a verdict: the next Home, guide or Products tab looks once. */
function optimi_360_spin_scan_todo_set(): void
{
    update_option(OPTIMI_360_SPIN_SCAN_TODO_OPTION, '1', false);
}

/** The products without a verdict (at most $limit, newest first). */
function optimi_360_spin_scan_todo(int $limit): array
{
    $query = new WP_Query([
        'post_type'              => 'product',
        'post_status'            => ['publish', 'private', 'draft', 'pending', 'future'],
        'posts_per_page'         => $limit,
        'fields'                 => 'ids',
        'orderby'                => 'ID',
        'order'                  => 'DESC',
        'post_parent'            => 0,
        'meta_query'             => [['key' => OPTIMI_360_SPIN_READY_META, 'compare' => 'NOT EXISTS']],
        'no_found_rows'          => true,
        'update_post_term_cache' => false,
    ]);

    return array_map('intval', $query->posts);
}

/** Scan up to one batch of products without a verdict now; book the next run when more are left. Answers how many it scanned. */
function optimi_360_spin_scan_batch_run(): int
{
    $ids = optimi_360_spin_scan_todo(OPTIMI_360_SPIN_SCAN_BATCH);
    optimi_360_spin_prime_photos($ids);
    foreach ($ids as $id) {
        optimi_360_spin_scan_product($id);
    }
    if (count($ids) >= OPTIMI_360_SPIN_SCAN_BATCH) {
        optimi_360_spin_scan_book();
    } else {
        delete_option(OPTIMI_360_SPIN_SCAN_TODO_OPTION);   // every product has its verdict: the pages stop looking
    }

    return count($ids);
}

/** The next batch of the scan, one pending Action Scheduler action 30 s out. Never a remote call. */
function optimi_360_spin_scan_book(): void
{
    // Action Scheduler only (WooCommerce ships it). Pending only: inside a running batch Action Scheduler counts that
    // batch as scheduled, and the chain stopped.
    if (as_get_scheduled_actions(['hook' => OPTIMI_360_SPIN_SCAN_HOOK, 'group' => OPTIMI_360_SPIN_AS_GROUP,
        'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 1], 'ids') === []) {
        as_schedule_single_action(time() + 30, OPTIMI_360_SPIN_SCAN_HOOK, [], OPTIMI_360_SPIN_AS_GROUP);
    }
}

/** "Scan again" for some products, now. */
function optimi_360_spin_scan_again(array $ids): int
{
    $n = 0;
    foreach ($ids as $id) {
        $id = optimi_360_spin_spin_product((int) $id);
        if ($id > 0 && current_user_can('edit_product', $id)) {
            optimi_360_spin_scan_product($id);
            $n++;
        }
    }

    return $n;
}
