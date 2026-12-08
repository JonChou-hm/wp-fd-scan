<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Test-only pitch shown before Connect or a portal plan.
 * Counts and a short sample only. Does not call GogoGet_Content::collect().
 */
class GogoGet_Pitch
{
    /**
     * @return array{
     *   siteName:string,
     *   store:bool,
     *   pageCount:int,
     *   postCount:int,
     *   productCount:int,
     *   samples:array<int,array{name:string,imageUrl:string,price:string,kind:string}>
     * }
     */
    public static function snapshot(): array
    {
        $pages = wp_count_posts('page');
        $posts = wp_count_posts('post');
        $page_count = isset($pages->publish) ? (int) $pages->publish : 0;
        $post_count = isset($posts->publish) ? (int) $posts->publish : 0;

        $product_count = 0;
        if (post_type_exists('product')) {
            $products = wp_count_posts('product');
            $product_count = isset($products->publish) ? (int) $products->publish : 0;
        }
        $store = class_exists('WooCommerce') && $product_count > 0;

        return [
            'siteName' => (string) (get_bloginfo('name') ?: 'your site'),
            'store' => $store,
            'pageCount' => $page_count,
            'postCount' => $post_count,
            'productCount' => $product_count,
            'samples' => $store ? self::product_samples() : self::page_samples(),
        ];
    }

    /**
     * @return array<int,array{name:string,imageUrl:string,price:string,kind:string}>
     */
    private static function product_samples(): array
    {
        if (!function_exists('wc_get_products')) {
            return [];
        }
        $products = wc_get_products([
            'status' => 'publish',
            'limit' => 10,
            'paginate' => false,
        ]);
        if (!is_array($products)) {
            return [];
        }
        $samples = [];
        foreach ($products as $product) {
            if (!is_object($product) || !method_exists($product, 'get_name')) {
                continue;
            }
            $name = trim((string) $product->get_name());
            if ($name === '') {
                continue;
            }
            $image = '';
            if (method_exists($product, 'get_image_id')) {
                $image_id = (int) $product->get_image_id();
                if ($image_id > 0) {
                    $image = (string) wp_get_attachment_url($image_id);
                }
            }
            $price = '';
            if (function_exists('wc_price') && method_exists($product, 'get_price')) {
                $raw = $product->get_price();
                if ($raw !== '' && $raw !== null) {
                    $price = trim(html_entity_decode(wp_strip_all_tags((string) wc_price($raw)), ENT_QUOTES, 'UTF-8'));
                }
            }
            $samples[] = [
                'name' => $name,
                'imageUrl' => $image,
                'price' => $price,
                'kind' => 'Product',
            ];
        }
        return $samples;
    }

    /**
     * @return array<int,array{name:string,imageUrl:string,price:string,kind:string}>
     */
    private static function page_samples(): array
    {
        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => 'publish',
            'numberposts' => 8,
            'suppress_filters' => false,
            'ignore_sticky_posts' => true,
        ]);
        $samples = [];
        foreach ($pages as $page) {
            if (!$page instanceof WP_Post) {
                continue;
            }
            $name = trim(html_entity_decode(get_the_title($page), ENT_QUOTES, 'UTF-8'));
            if ($name === '') {
                continue;
            }
            $samples[] = [
                'name' => $name,
                'imageUrl' => '',
                'price' => '',
                'kind' => 'Page',
            ];
        }
        return $samples;
    }

    public static function render(bool $connected): void
    {
        $snap = self::snapshot();
        $samples = $snap['samples'];
        $store = !empty($snap['store']) && $samples !== [];
        if ($store) {
            foreach (array_slice(self::page_samples(), 0, 4) as $page) {
                $samples[] = $page;
            }
        } elseif (!empty($snap['store'])) {
            $samples = self::page_samples();
        }
        $example = false;
        if (!$store && $samples === []) {
            $example = true;
            $samples = [
                ['name' => 'Contact', 'imageUrl' => '', 'price' => '', 'kind' => 'Example'],
                ['name' => 'Help', 'imageUrl' => '', 'price' => '', 'kind' => 'Example'],
            ];
        }
        $signup = GogoGet_Connect::build_connect_url('signup');
        $login = GogoGet_Connect::build_connect_url('login');
        $plan = GogoGet_Env::portal_origin() . '/registration/subscription';
        $trial_url = $connected ? $plan : $signup;
        $account_url = $connected ? GogoGet_Env::portal_origin() . '/account/billing' : $login;
        $site_name = (string) $snap['siteName'];
        $headline = 'Welcome to your AI-powered search for ' . $site_name . '.';
        $welcome = self::welcome_line($snap);
        $points = $store
            ? [
                'AI mode — ask in plain language',
                'AI Keyword Recommendations',
                'AI Page Descriptions',
                'Live Search Metrics',
                'Product search cards with the photo and the price',
                'Floating search, or a search bar on the page.',
            ]
            : [
                'AI mode — ask in plain language',
                'AI Keyword Recommendations',
                'AI Page Descriptions',
                'Live Search Metrics',
                'Floating search, or a search bar on the page.',
            ];
        $outcomes = $store
            ? [
                ['2.5×', 'Searchers buy at 2.5× the rate of people who only browse.'],
                ['44%', 'Of store revenue comes from the visitors who search.'],
                ['92%', 'Buy the item after a search that finds it.'],
            ]
            : [
                ['3×', 'As likely to find what they need, and to become a lead, as people who only browse.'],
                ['43%', 'Of visitors go straight to the search bar.'],
                ['216%', 'More likely to convert than visitors who never search.'],
            ];
        ?>
        <div class="gogoget-card gogoget-site-pitch" id="gogoget-site-pitch"
             data-store="<?php echo $store ? '1' : '0'; ?>"
             data-example="<?php echo $example ? '1' : '0'; ?>">
            <div class="gogoget-pitch-banner">
                <strong>30-day free trial, then $7/mo (Base, 100 pages) or $17/mo (Premium, 700 pages)</strong>
                <p>Next you'll confirm a plan. You won't be charged for 30 days.</p>
            </div>
            <h2><?php echo esc_html($headline); ?></h2>
            <p class="gogoget-muted"><?php echo esc_html($welcome); ?></p>
            <div class="gogoget-pitch-outcomes">
                <?php foreach ($outcomes as $outcome) : ?>
                    <div>
                        <strong><?php echo esc_html($outcome[0]); ?></strong>
                        <p><?php echo esc_html($outcome[1]); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="gogoget-grid gogoget-pitch-grid">
                <div class="gogoget-pitch-sample">
                    <h3>Example of your search</h3>
                    <div class="gogoget-pitch-ask">
                        <input type="search" data-pitch-query="1" class="regular-text" placeholder="Search"
                               aria-label="<?php echo $store ? 'Search these products' : 'Search these pages'; ?>" />
                        <button type="button" class="button" data-pitch-ask="1" hidden>Ask</button>
                    </div>
                    <p class="gogoget-muted" data-pitch-thinking="1" hidden>Thinking...</p>
                    <div class="gogoget-pitch-summary" data-pitch-summary="1" hidden>
                        <strong>AI summary</strong>
                        <p data-pitch-answer="1"></p>
                    </div>
                    <p class="gogoget-muted" data-pitch-count="1" hidden></p>
                    <p class="gogoget-muted" data-pitch-hint="1" hidden>Press Ask to answer this question.</p>
                    <p class="gogoget-pitch-empty" data-pitch-empty="1" hidden></p>
                    <ul class="gogoget-pitch-results" data-pitch-results="1">
                        <?php foreach ($samples as $sample) : ?>
                            <li data-pitch-item="1"
                                data-name="<?php echo esc_attr(strtolower($sample['name'])); ?>"
                                data-price="<?php echo esc_attr($sample['price']); ?>">
                                <div class="gogoget-pitch-row">
                                    <?php if ($sample['imageUrl'] !== '') : ?>
                                        <img src="<?php echo esc_url($sample['imageUrl']); ?>" alt="" width="48" height="48" />
                                    <?php elseif (!$example) : ?>
                                        <span class="gogoget-pitch-thumb" aria-hidden="true"></span>
                                    <?php endif; ?>
                                    <span>
                                        <strong><?php echo esc_html($sample['name']); ?></strong>
                                        <em><?php echo esc_html($sample['kind'] ?? 'Page'); ?></em>
                                    </span>
                                    <?php if ($store && $sample['price'] !== '') : ?>
                                        <em class="gogoget-pitch-price"><?php echo esc_html($sample['price']); ?></em>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="gogoget-pitch-side">
                    <ul class="gogoget-pitch-points">
                        <?php foreach ($points as $point) : ?>
                            <li><?php echo esc_html($point); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="gogoget-muted">Nothing is added to your site until you finish setup.</p>
                    <div class="gogoget-actions">
                        <a class="button button-primary" data-pitch-trial="1" href="<?php echo esc_url($trial_url); ?>">Start 30-day trial</a>
                        <a class="button button-link" href="<?php echo esc_url($account_url); ?>">I already have an account</a>
                    </div>
                </div>
            </div>
        </div>

        <?php
    }

    /**
     * @param array{pageCount:int,postCount:int,productCount:int,store:bool} $snap
     */
    private static function welcome_line(array $snap): string
    {
        $parts = [];
        $pages = (int) $snap['pageCount'];
        $posts = (int) $snap['postCount'];
        $products = !empty($snap['store']) ? (int) $snap['productCount'] : 0;
        if ($pages > 0) {
            $parts[] = $pages === 1 ? '1 page' : $pages . ' pages';
        }
        if ($posts > 0) {
            $parts[] = $posts === 1 ? '1 post' : $posts . ' posts';
        }
        if ($products > 0) {
            $parts[] = $products === 1 ? '1 product' : $products . ' products';
        }
        $why = "Here's why you should give us a shot:";
        if ($parts === []) {
            return $why;
        }
        $found = count($parts) === 1
            ? $parts[0]
            : (count($parts) === 2
                ? $parts[0] . ' and ' . $parts[1]
                : $parts[0] . ', ' . $parts[1] . ', and ' . $parts[2]);
        return 'We did a preliminary scan of your site and found ' . $found . '. ' . $why;
    }
}
