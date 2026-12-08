<?php
/**
 * Which photo shows which side (presentation plan 4.3; contract 1.4): the
 * plugin's own guess at once (the featured image is the front; file-name
 * tokens in English and Dutch), the labeller's suggestion when its job is
 * done, and always the owner's confirmation. The views live ON THE PRODUCT
 * (`_optimi_360_spin_views`: attachment id -> view), never on the
 * attachment, which other products may share.
 *
 * And the readiness line: can this product get a 360 with these photos?
 * The plugin's own scan; nothing is asked of Optimi for it.
 */

defined('ABSPATH') || exit;

const OPTIMI_360_SPIN_VIEWS_META  = '_optimi_360_spin_views';
const OPTIMI_360_SPIN_LABELS_META = '_optimi_360_spin_labels';

/** The views the app knows (contract 1.4), in the order the select lists them; `skip` = not used. */
const OPTIMI_360_SPIN_VIEWS = ['front', 'back', 'left', 'right', 'front_left', 'front_right', 'back_left', 'back_right', 'skip'];

/** The owner's word for a view. */
function optimi_360_spin_view_label(string $view): string
{
    // With a context: a later "Back" button must not get the photo side's translation (native check W3).
    $labels = [
        'front'       => _x('Front', 'photo side', 'optimi-360-spin'),
        'back'        => _x('Back', 'photo side', 'optimi-360-spin'),
        'left'        => _x('Left', 'photo side', 'optimi-360-spin'),
        'right'       => _x('Right', 'photo side', 'optimi-360-spin'),
        'front_left'  => __('Front-left', 'optimi-360-spin'),
        'front_right' => __('Front-right', 'optimi-360-spin'),
        'back_left'   => __('Back-left', 'optimi-360-spin'),
        'back_right'  => __('Back-right', 'optimi-360-spin'),
        'skip'        => __('Not used', 'optimi-360-spin'),
    ];

    return $labels[$view] ?? $view;
}

/** The product's photos: the featured image first, then the gallery, each once. */
function optimi_360_spin_photo_ids(WC_Product $product): array
{
    $ids = [];
    foreach (array_merge([(int) $product->get_image_id()], array_map('intval', $product->get_gallery_image_ids())) as $id) {
        if ($id > 0 && !in_array($id, $ids, true) && wp_attachment_is_image($id)) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/** Width and height of an attachment's full size (the -scaled one when WordPress scaled it). */
function optimi_360_spin_photo_size(int $id): array
{
    $meta = wp_get_attachment_metadata($id);

    return [is_array($meta) ? (int) ($meta['width'] ?? 0) : 0, is_array($meta) ? (int) ($meta['height'] ?? 0) : 0];
}

/**
 * What Optimi's fetch would find wrong with a photo, known here before
 * anything is sent: null, or ['c' => 'mime' (type), 'missing', 'big' (mb,
 * max) or 'small' (px)]. The host turns each of these into photo_invalid or
 * fetch_failed only after its three attempts (about five minutes), so the
 * box says it at the press instead. 'small' reads the file itself, so a
 * replaced file with old sizes in its metadata is caught too. A photo whose
 * address is not in this site's uploads (an offload plugin) is never called
 * missing.
 */
function optimi_360_spin_photo_problem(int $id, int $min): ?array
{
    $mime = (string) get_post_mime_type($id);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return ['c' => 'mime', 'type' => strtoupper((string) preg_replace('#^image/#', '', $mime))];
    }
    $file = (string) get_attached_file($id);
    $url  = (string) wp_get_attachment_url($id);
    $base = (string) (wp_get_upload_dir()['baseurl'] ?? '');
    if ($file === '' || !is_readable($file)) {
        return $base !== '' && strpos($url, $base) === 0 ? ['c' => 'missing'] : null;
    }
    $max = optimi_360_spin_limit('photo_max_mb', OPTIMI_360_SPIN_PHOTO_MAX_MB);
    if ((int) filesize($file) > $max * 1048576) {
        return ['c' => 'big', 'mb' => (int) ceil(filesize($file) / 1048576), 'max' => $max];
    }
    $size = @getimagesize($file);
    if (is_array($size) && (int) $size[0] > 0 && (int) $size[1] > 0 && min((int) $size[0], (int) $size[1]) < $min) {
        return ['c' => 'small', 'px' => min((int) $size[0], (int) $size[1])];
    }

    return null;
}

/** The views stored on the product, cleaned: only its own photos, only known views. */
function optimi_360_spin_views_stored(int $productId): array
{
    $stored = get_post_meta($productId, OPTIMI_360_SPIN_VIEWS_META, true);
    $out    = [];
    if (is_array($stored)) {
        foreach ($stored as $id => $view) {
            if ((int) $id > 0 && in_array($view, OPTIMI_360_SPIN_VIEWS, true)) {
                $out[(int) $id] = (string) $view;
            }
        }
    }

    return $out;
}

/**
 * The plugin's own guess, for photos with no stored view: the featured image
 * is the front; a file name with back/achter/rug is the back, side/zij/
 * links/rechts/left/right a side; with two photos and no back named, the
 * second is the back. Everything else is not used.
 */
function optimi_360_spin_views_guess(array $ids): array
{
    $guess = [];
    foreach ($ids as $i => $id) {
        $name = strtolower((string) wp_basename((string) get_attached_file($id)));
        $view = 'skip';
        if (preg_match('/(^|[^a-z])(back|achter|achterkant|rug|rear)([^a-z]|$)/', $name)) {
            $view = 'back';
        } elseif (preg_match('/(^|[^a-z])(left|links)([^a-z]|$)/', $name)) {
            $view = 'left';
        } elseif (preg_match('/(^|[^a-z])(right|rechts)([^a-z]|$)/', $name)) {
            $view = 'right';
        } elseif (preg_match('/(^|[^a-z])(side|zij|zijkant)([^a-z]|$)/', $name)) {
            $view = 'right';
        } elseif ($i === 0 || preg_match('/(^|[^a-z])(front|voor|voorkant)([^a-z]|$)/', $name)) {
            $view = 'front';
        }
        $guess[$id] = $view;
    }
    if (!in_array('front', $guess, true) && $ids !== []) {
        $guess[$ids[0]] = 'front';
    }
    if (!in_array('back', $guess, true) && count($ids) >= 2) {
        foreach ($ids as $id) {
            if ($guess[$id] === 'skip') {
                $guess[$id] = 'back';
                break;
            }
        }
    }
    // One photo per view: a second "front" or "right" is not used.
    $seen = [];
    foreach ($guess as $id => $view) {
        if ($view !== 'skip' && isset($seen[$view])) {
            $guess[$id] = 'skip';
        }
        $seen[$view] = true;
    }

    return $guess;
}

/**
 * The views the screen shows for each photo, and where each came from:
 * ['views' => id => view, 'source' => owner|labeller|guess]. The owner's
 * stored choice wins; then the labeller's done suggestion; then the guess.
 */
function optimi_360_spin_views(int $productId, array $ids): array
{
    $stored = optimi_360_spin_views_stored($productId);
    if ($stored !== [] && array_diff($ids, array_keys($stored)) === []) {
        return ['views' => array_intersect_key($stored, array_flip($ids)), 'source' => 'owner'];
    }
    $labels = get_post_meta($productId, OPTIMI_360_SPIN_LABELS_META, true);
    $guess  = optimi_360_spin_views_guess($ids);
    $source = 'guess';
    if (is_array($labels) && is_array($labels['photos'] ?? null)) {
        foreach ($labels['photos'] as $row) {
            $id = (int) ($row['attachment_id'] ?? 0);
            if (isset($guess[$id]) && in_array($row['view'] ?? null, OPTIMI_360_SPIN_VIEWS, true)) {
                $guess[$id] = (string) $row['view'];
                $source     = 'labeller';
            }
        }
    }
    // A photo the owner already set keeps it; a new photo gets the suggestion.
    foreach ($stored as $id => $view) {
        if (isset($guess[$id])) {
            $guess[$id] = $view;
        }
    }

    return ['views' => $guess, 'source' => $source];
}

/**
 * Store the owner's views (from the metabox), only for the product's own
 * photos. A photo the request does not name keeps its current view (the
 * stored owner map, else what the box shows now); a named photo with an
 * unknown view is not used (0.4.4: a partial request no longer sets the
 * other photos to Not used).
 */
function optimi_360_spin_views_save(int $productId, array $posted, array $ids): array
{
    $stored  = optimi_360_spin_views_stored($productId);
    $current = null;
    $views   = [];
    foreach ($ids as $id) {
        if (!array_key_exists($id, $posted)) {
            // Keep the stored view only when it is one the app knows; else what the box shows now.
            $kept = isset($stored[$id]) && in_array($stored[$id], OPTIMI_360_SPIN_VIEWS, true) ? $stored[$id] : null;
            if ($kept === null && $current === null) {
                $current = optimi_360_spin_views($productId, $ids)['views'];
            }
            $view       = $kept ?? ($current[$id] ?? 'skip');
            $views[$id] = in_array($view, OPTIMI_360_SPIN_VIEWS, true) ? $view : 'skip';
            continue;
        }
        $view = is_scalar($posted[$id]) ? sanitize_key((string) $posted[$id]) : 'skip';
        $views[$id] = in_array($view, OPTIMI_360_SPIN_VIEWS, true) ? $view : 'skip';
    }
    update_post_meta($productId, OPTIMI_360_SPIN_VIEWS_META, $views);

    return $views;
}

/**
 * The readiness line: ['ok' => bool, 'text' => the one line]. A front and a
 * back, each at least photo_min_short_side on its short side, at most
 * photos_max photos used, no view twice.
 */
function optimi_360_spin_readiness(array $views): array
{
    $min   = optimi_360_spin_limit('photo_min_short_side', OPTIMI_360_SPIN_PHOTO_MIN);
    $max   = optimi_360_spin_limit('photos_max', OPTIMI_360_SPIN_PHOTOS_MAX);
    $used  = array_filter($views, static fn (string $v): bool => $v !== 'skip');
    $count = array_count_values($used);

    foreach ($count as $view => $n) {
        if ($n > 1) {
            /* translators: %s: a side, e.g. Front */
            return ['ok' => false, 'text' => sprintf(__('Two photos are marked %s. Choose one.', 'optimi-360-spin'), optimi_360_spin_view_label((string) $view))];
        }
    }
    if (!isset($count['front'])) {
        return ['ok' => false, 'text' => __('Mark one photo as the front.', 'optimi-360-spin')];
    }
    if (!isset($count['back'])) {
        // Where to add it, not only that it is missing (walk W3); with two or more photos, one is marked Back.
        return ['ok' => false, 'text' => count($used) < 2 && count($views) < 2
            ? __('Add a back photo under Product gallery.', 'optimi-360-spin')
            : __('Mark one photo as the back.', 'optimi-360-spin')];
    }
    if (count($used) > $max) {
        /* translators: %s: the most photos a 360 uses, "8" */
        return ['ok' => false, 'text' => sprintf(__('A 360 uses at most %s photos. Mark the others as Not used.', 'optimi-360-spin'), optimi_360_spin_number($max))];
    }
    foreach ($used as $id => $view) {
        $side    = mb_strtolower(optimi_360_spin_view_label($view));
        [$w, $h] = optimi_360_spin_photo_size((int) $id);
        $problem = optimi_360_spin_photo_problem((int) $id, $min);
        if (min($w, $h) < $min || ($problem['c'] ?? '') === 'small') {
            return ['ok' => false, 'text' => sprintf(
                /* translators: 1: a side, e.g. Back, 2: the smallest short side in pixels, "800" */
                __('The %1$s photo is too small: at least %2$s px on its short side.', 'optimi-360-spin'),
                $side, optimi_360_spin_number($min))];
        }
        // What Optimi would refuse after its fetch, said now (the fetch and its retries take minutes).
        if (($problem['c'] ?? '') === 'mime') {
            /* translators: %s: a side, e.g. back */
            return ['ok' => false, 'text' => sprintf(__('The %s photo is not a JPG, PNG or WebP. Replace it with one.', 'optimi-360-spin'), $side)];
        }
        if (($problem['c'] ?? '') === 'missing') {
            /* translators: %s: a side, e.g. back */
            return ['ok' => false, 'text' => sprintf(__('The %s photo is missing from your uploads. Upload it again.', 'optimi-360-spin'), $side)];
        }
        if (($problem['c'] ?? '') === 'big') {
            return ['ok' => false, 'text' => sprintf(
                /* translators: 1: a side, e.g. back, 2: megabytes, "10" */
                __('The %1$s photo is larger than %2$s MB. Replace it with a smaller file.', 'optimi-360-spin'), $side, optimi_360_spin_number((int) $problem['max']))];
        }
    }

    return ['ok' => true, 'text' => __('Ready for a 360.', 'optimi-360-spin')];
}

/** The photo entries of a spin or take (contract 1.5): the full size WordPress serves, never a thumbnail. */
function optimi_360_spin_spin_photos(array $views): array
{
    $photos = [];
    foreach ($views as $id => $view) {
        if ($view === 'skip') {
            continue;
        }
        $url = wp_get_attachment_url((int) $id);
        [$w, $h] = optimi_360_spin_photo_size((int) $id);
        if (!is_string($url) || $url === '') {
            continue;
        }
        $photos[] = ['view' => $view, 'attachment_id' => (int) $id, 'url' => $url, 'width' => $w, 'height' => $h];
    }

    return $photos;
}

/** The photo entries of a label job (contract 1.4): an intermediate size of at least 384 px, never the 150 px thumbnail. */
function optimi_360_spin_label_photos(array $ids): array
{
    $photos = [];
    foreach (array_slice($ids, 0, optimi_360_spin_limit('photos_max', OPTIMI_360_SPIN_PHOTOS_MAX)) as $id) {
        $pick = null;
        foreach (['medium_large', 'large', 'full'] as $size) {
            $src = wp_get_attachment_image_src((int) $id, $size);
            if (is_array($src) && min((int) $src[1], (int) $src[2]) >= OPTIMI_360_SPIN_LABEL_MIN) {
                $pick = $src;
                break;
            }
        }
        if ($pick !== null) {
            $photos[] = ['attachment_id' => (int) $id, 'url' => (string) $pick[0], 'width' => (int) $pick[1], 'height' => (int) $pick[2]];
        }
    }

    return $photos;
}

/**
 * Record a done label job's labels.json on the product: the suggestions
 * replace the guess - and the owner's earlier choice for those photos, since
 * the owner asked Optimi for them ("Let Optimi find the sides"; walk W3: the
 * stored views won, so the answer never showed). A photo the answer does not
 * name keeps the owner's choice.
 */
function optimi_360_spin_labels_store(int $productId, array $labels): void
{
    $rows = [];
    foreach ((array) ($labels['photos'] ?? []) as $row) {
        if (is_array($row) && (int) ($row['attachment_id'] ?? 0) > 0 && in_array($row['view'] ?? null, OPTIMI_360_SPIN_VIEWS, true)) {
            $rows[] = ['attachment_id' => (int) $row['attachment_id'], 'view' => (string) $row['view'],
                       'confidence' => max(0, min(100, (int) ($row['confidence'] ?? 0)))];
        }
    }
    update_post_meta($productId, OPTIMI_360_SPIN_LABELS_META, [
        'photos' => $rows,
        'sure'   => !empty($labels['set']['sure']),
        'at'     => time(),
    ]);
    $stored = optimi_360_spin_views_stored($productId);
    if ($stored !== [] && $rows !== []) {
        foreach ($rows as $row) {
            unset($stored[$row['attachment_id']]);
        }
        if ($stored === []) {
            delete_post_meta($productId, OPTIMI_360_SPIN_VIEWS_META);
        } else {
            update_post_meta($productId, OPTIMI_360_SPIN_VIEWS_META, $stored);
        }
    }
}

