<?php
namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** @var array $releases Latest releases, from Welcome::get_changelog(). */

$docs_url  = tracked_url( 'https://docs.gsplugins.com/gs-team-members/', 'welcome-page' );
$demo_url  = tracked_url( 'https://team.gsplugins.com/', 'welcome-page' );
$video_id  = 'kBNRNqj0_RA';
$is_pro    = gtm_fs()->is_paying_or_trial();

// From WordPress.org on 8 Nov 2026.
$rating      = '4.7';
$num_ratings = '91';
$installs    = '2,000+';

// Quoted word for word from WordPress.org, so these are not translatable.
$reviews = [
    [
        'title'  => 'Excellent support!',
        'text'   => 'I ran into a compatibility issue with my Divi theme, and the support team – especially Sarwar – was incredibly responsive. They quickly identified and resolved the problem for me. Very professional, fast, and friendly. Highly recommended!',
        'author' => 'Val.Go',
        'date'   => 'Oct 2026',
    ],
    [
        'title'  => 'The extension is well-designed',
        'text'   => 'The extension is well-designed and a great tool for managing my team. The support team is responsive and very quick; I’m very satisfied so far.',
        'author' => 'lacodeuse',
        'date'   => 'Mar 2026',
    ],
    [
        'title'  => 'Nice Plugin & Support',
        'text'   => 'The GS Teams plugin adds a unique feature to Team pages and fit our needs nicely. Their customer support is very helpful and assisted us in a recent question.',
        'author' => 'laustin',
        'date'   => 'Feb 2026',
    ],
    [
        'title'  => 'Excellent plugin with fast and reliable support',
        'text'   => 'Presenting our club members has become much easier and clearer with this system. The ability to work with groups significantly improves structure and usability, making day-to-day organization within the club much more efficient. Overall, the application feels well thought out and practical. The support is also impressive: quick responses, friendly, and solution-oriented.',
        'author' => 'flecki',
        'date'   => 'Feb 2026',
    ],
    [
        'title'  => 'powerful plugin, stellar support!',
        'text'   => 'As the title suggests, the plugin has all the features I need (and then some!). Beautiful layouts. A question to support was promptly answered, including adding a brand new feature in response to my request!',
        'author' => 'bullarky',
        'date'   => 'Sep 2025',
    ],
    [
        'title'  => 'Very useful plugin with lots of features, great support',
        'text'   => 'Very useful plugin for displaying team members, with loads of other functionality as well. Plenty of features even with free version, very helpful technical support.',
        'author' => 'markered',
        'date'   => 'Jul 2025',
    ],
];

$doc = function( $path, $label ) {
    return '<a href="' . esc_url( tracked_url( 'https://docs.gsplugins.com/gs-team-members/' . $path, 'welcome-page' ) ) . '" target="_blank" rel="noopener">' . $label . '</a>';
};

$faqs = [
    [
        'q' => __( 'How do I add a team member?', 'gsteam' ),
        'a' => '<p>' . __( 'Go to <b>GS Team &gt; Add New Member</b>. Enter the name as the title, add a short bio and job title, set the photo as the featured image, add social links and choose a group. Then publish.', 'gsteam' ) . '</p>'
            . '<p>' . sprintf(
                /* translators: %s: documentation link */
                __( 'See %s for every field.', 'gsteam' ),
                $doc( 'manage-gs-team-member/add-new-member/', __( 'Add a new member', 'gsteam' ) )
            ) . '</p>',
    ],
    [
        'q' => __( 'How many team members can I add?', 'gsteam' ),
        'a' => '<p>' . __( 'As many as you need. There is no limit in the free version.', 'gsteam' ) . '</p>',
    ],
    [
        'q' => __( 'What size should profile photos be?', 'gsteam' ),
        'a' => '<p>' . __( '400 × 400 pixels works well. Use the same size and framing for everyone so the cards line up. WordPress creates smaller sizes automatically, and you can pick thumbnail, medium or large in the shortcode settings.', 'gsteam' ) . '</p>',
    ],
    [
        'q' => __( 'Can each member have their own profile page?', 'gsteam' ),
        'a' => '<p>' . __( 'Yes. Link members to a single profile page or open their details in a popup. Pro adds side panels, drawers and custom URLs.', 'gsteam' ) . '</p>',
    ],
    [
        'q' => __( 'Can I group members by department?', 'gsteam' ),
        'a' => '<p>' . __( 'Yes. Put members into groups such as Management, Sales or Support, then show one or several groups per shortcode or exclude groups you don\'t want.', 'gsteam' ) . '</p>',
    ],
    [
        'q' => __( 'How do I show members in a custom order?', 'gsteam' ),
        'a' => '<p>' . __( 'Go to <b>GS Team &gt; Sort Order</b>, drag members into the order you want, then set <b>Order By</b> to <b>Custom Order</b> in the shortcode\'s Query tab.', 'gsteam' ) . '</p>',
    ],
    [
        'q' => __( 'Can I build a searchable staff directory?', 'gsteam' ),
        'a' => '<p>' . __( 'Yes, with Pro. Filter layouts add live search by name, company or ZIP code, and filters by group, location, language, gender and specialty.', 'gsteam' ) . '</p>',
    ],
    [
        'q' => __( 'Does it work with Elementor, Divi and other page builders?', 'gsteam' ),
        'a' => '<p>' . __( 'Yes. It has Gutenberg blocks and native widgets or modules for Elementor, Divi (including Divi 5), WPBakery, Beaver Builder, Oxygen and the Newspaper theme. In Flatsome UX Builder or any other builder, paste the shortcode into an HTML or shortcode element.', 'gsteam' ) . '</p>',
    ],
    [
        'q' => __( 'How do I use the shortcode in a theme template?', 'gsteam' ),
        'a' => '<p>' . __( 'Use this code and replace 1 with your shortcode\'s ID:', 'gsteam' ) . '</p>'
            . '<p><code>' . esc_html( "<?php echo do_shortcode( '[gsteam id=1]' ); ?>" ) . '</code></p>',
    ],
    [
        'q' => __( 'How do I change the templates?', 'gsteam' ),
        'a' => '<p>' . __( 'Copy any file from the plugin\'s <code>templates</code> folder to a <code>gs-team</code> folder in your child theme and edit it there.', 'gsteam' ) . '</p>'
            . '<p>' . sprintf(
                /* translators: %s: documentation link */
                __( 'See %s for the full steps.', 'gsteam' ),
                $doc( 'template-override/', __( 'Template override', 'gsteam' ) )
            ) . '</p>',
    ],
    [
        'q' => __( 'Can I use it on a multilingual site?', 'gsteam' ),
        'a' => '<p>' . __( 'Yes. Turn on multilingual mode under Preferences. It works with WPML and Loco Translate, and every front-end label can be renamed.', 'gsteam' ) . '</p>',
    ],
];

$tag_classes = [ 'added', 'improved', 'fixed', 'updated', 'removed' ];

?>
<div class="gsteam-welcome">

    <header class="gsteam-welcome__head">
        <div class="gsteam-welcome__head-inner">
            <img class="gsteam-welcome__logo" src="<?php echo esc_url( GSTEAM_PLUGIN_URI . '/assets/img/icon.svg' ); ?>" width="40" height="40" alt="<?php esc_attr_e( 'GS Team Members', 'gsteam' ); ?>">
            <h1><?php esc_html_e( 'Welcome to GS Team Members', 'gsteam' ); ?></h1>
            <span class="gsteam-welcome__ver">v<?php echo esc_html( GSTEAM_VERSION ); ?></span>
            <?php if ( gtm_fs()->is_trial() ) : ?>
                <span class="gsteam-welcome__ver is-pro"><?php esc_html_e( 'Pro trial', 'gsteam' ); ?></span>
            <?php elseif ( $is_pro ) : ?>
                <span class="gsteam-welcome__ver is-pro"><?php esc_html_e( 'Pro', 'gsteam' ); ?></span>
            <?php endif; ?>
        </div>
    </header>

    <nav class="gsteam-welcome__tabs" aria-label="<?php esc_attr_e( 'Welcome page sections', 'gsteam' ); ?>">
        <div class="tabs">
            <a class="tab current" href="#overview" aria-current="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
                <?php esc_html_e( 'Overview', 'gsteam' ); ?>
            </a>
            <a class="tab" href="#usage">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/></svg>
                <?php esc_html_e( 'Usage', 'gsteam' ); ?>
            </a>
            <a class="tab" href="#faq">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6"/><path d="M12 17h.01"/></svg>
                <?php esc_html_e( 'FAQ', 'gsteam' ); ?>
            </a>
            <a class="tab" href="#reviews">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.8l2.8 5.8 6.4.8-4.7 4.4 1.2 6.3L12 17l-5.7 3.1 1.2-6.3-4.7-4.4 6.4-.8z"/></svg>
                <?php esc_html_e( 'Reviews', 'gsteam' ); ?>
            </a>
            <a class="tab" href="#changelog">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                <?php esc_html_e( 'Changelog', 'gsteam' ); ?>
            </a>
            <span class="tabs-indicator"></span>
        </div>
    </nav>

    <div class="gsteam-welcome__content">

        <section id="overview" class="welcome-hero">
            <div class="welcome-copy">
                <p class="kicker"><?php esc_html_e( 'Thanks for choosing GS Team Members', 'gsteam' ); ?></p>
                <h2><?php esc_html_e( 'Put faces to your business with a team page visitors trust.', 'gsteam' ); ?></h2>
                <p><?php esc_html_e( 'Add each person once with their photo, job title, bio and social links, then show your team as a grid, circle, card, list or slider. Build each layout in the shortcode builder with a live preview, and drop it into any page or page builder.', 'gsteam' ); ?></p>
                <div class="welcome-stats">
                    <div><b><?php echo esc_html( $installs ); ?></b><?php esc_html_e( 'active installs', 'gsteam' ); ?></div>
                    <div><b><?php echo esc_html( $rating ); ?> / 5</b><?php echo esc_html( sprintf( __( 'from %s reviews', 'gsteam' ), $num_ratings ) ); ?></div>
                    <div><b><?php echo $is_pro ? 61 : 15; ?></b><?php esc_html_e( 'designs included', 'gsteam' ); ?></div>
                </div>
                <div class="welcome-ctas">
                    <a class="btn btn-brand" href="#usage"><?php esc_html_e( 'Get started', 'gsteam' ); ?></a>
                    <a class="btn btn-outline" href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Read the docs', 'gsteam' ); ?></a>
                    <a class="btn btn-outline" href="<?php echo esc_url( $demo_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See live demo', 'gsteam' ); ?></a>
                </div>
            </div>

            <div class="video-frame" style="--gsteam-video-thumb: url('<?php echo esc_url( 'https://img.youtube.com/vi/' . $video_id . '/hqdefault.jpg' ); ?>');">
                <div class="browser-chrome"><span></span><span></span><span></span></div>
                <button type="button" class="play-btn" aria-label="<?php esc_attr_e( 'Play video', 'gsteam' ); ?>" data-video="<?php echo esc_attr( $video_id ); ?>" data-title="<?php esc_attr_e( 'GS Team Members video tutorial', 'gsteam' ); ?>"></button>
                <div class="frame-title"><?php esc_html_e( 'Import or delete the demo data', 'gsteam' ); ?></div>
                <div class="frame-sub"><?php esc_html_e( 'Video tutorial · GS Plugins Tutorials', 'gsteam' ); ?></div>
                <a class="yt-watch" href="<?php echo esc_url( 'https://www.youtube.com/watch?v=' . $video_id ); ?>" target="_blank" rel="noopener">▶ <?php esc_html_e( 'Watch on YouTube', 'gsteam' ); ?></a>
            </div>
        </section>

        <section id="usage" class="block">
            <div class="block-head">
                <p class="kicker"><?php esc_html_e( 'Usage', 'gsteam' ); ?></p>
                <h3><?php esc_html_e( 'Your first team page in four steps', 'gsteam' ); ?></h3>
                <p><?php echo wp_kses_post( __( 'Everything lives under <b>GS Team</b> in your dashboard menu. Come back here anytime you need a refresher.', 'gsteam' ) ); ?></p>
            </div>
            <div class="usage-steps">
                <div class="usage-step">
                    <div class="num">1</div>
                    <h4><?php esc_html_e( 'Add your team', 'gsteam' ); ?></h4>
                    <p><?php echo wp_kses_post( sprintf(
                        /* translators: %s: "GS Team → Add New Member" link */
                        __( 'Go to %s and add the name, photo, job title, bio and social links. Want to try things first? Use <b>Install Demo</b>.', 'gsteam' ),
                        '<a href="' . esc_url( admin_url( 'post-new.php?post_type=gs_team' ) ) . '">' . __( 'GS Team → Add New Member', 'gsteam' ) . '</a>'
                    ) ); ?></p>
                </div>
                <div class="usage-step">
                    <div class="num">2</div>
                    <h4><?php esc_html_e( 'Create a shortcode', 'gsteam' ); ?></h4>
                    <p><?php echo wp_kses_post( sprintf(
                        /* translators: %s: "GS Team → Team Shortcode" link */
                        __( 'Open %s, click <b>Create New</b> and pick a design. The live preview updates as you change settings.', 'gsteam' ),
                        '<a href="' . esc_url( admin_url( 'edit.php?post_type=gs_team&page=gs-team-shortcode' ) ) . '">' . __( 'GS Team → Team Shortcode', 'gsteam' ) . '</a>'
                    ) ); ?></p>
                </div>
                <div class="usage-step">
                    <div class="num">3</div>
                    <h4><?php esc_html_e( 'Fine-tune and save', 'gsteam' ); ?></h4>
                    <p><?php echo wp_kses_post( __( 'Set columns per device in <b>General</b>, fonts and colors in <b>Style</b>, and groups and order in <b>Query</b>, then save to get a shortcode like <code>[gsteam id=1]</code>.', 'gsteam' ) ); ?></p>
                </div>
                <div class="usage-step">
                    <div class="num">4</div>
                    <h4><?php esc_html_e( 'Place it anywhere', 'gsteam' ); ?></h4>
                    <p><?php echo wp_kses_post( __( 'Paste the shortcode into any page or post, or use the GS Team block, the Elementor widget or the Divi module.', 'gsteam' ) ); ?></p>
                </div>
            </div>
        </section>

        <section id="faq" class="block">
            <div class="block-head">
                <p class="kicker"><?php esc_html_e( 'FAQ', 'gsteam' ); ?></p>
                <h3><?php esc_html_e( 'Before you write in to support', 'gsteam' ); ?></h3>
                <p><?php esc_html_e( 'Answers to the questions we hear most often.', 'gsteam' ); ?></p>
            </div>
            <div class="faq">
                <?php foreach ( $faqs as $index => $faq ) : ?>
                    <div class="faq-item<?php echo 0 === $index ? ' open' : ''; ?>">
                        <button type="button" class="faq-q" aria-expanded="<?php echo 0 === $index ? 'true' : 'false'; ?>">
                            <span><?php echo esc_html( $faq['q'] ); ?></span><span class="chev" aria-hidden="true">▾</span>
                        </button>
                        <div class="faq-a"><?php echo wp_kses_post( $faq['a'] ); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="docs-band">
                <div>
                    <h4><?php esc_html_e( 'Didn\'t find your answer?', 'gsteam' ); ?></h4>
                    <p><?php esc_html_e( 'The full documentation covers every setting, template override and page-builder integration.', 'gsteam' ); ?></p>
                </div>
                <a class="btn btn-brand" href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open full documentation', 'gsteam' ); ?> ↗</a>
            </div>
        </section>

        <section id="reviews" class="block">
            <div class="block-head">
                <p class="kicker"><?php esc_html_e( 'Reviews', 'gsteam' ); ?></p>
                <h3><?php esc_html_e( 'Loved by thousands of WordPress users', 'gsteam' ); ?></h3>
                <p><?php echo esc_html( sprintf( __( 'Rated %1$s out of 5 from %2$s reviews on WordPress.org.', 'gsteam' ), $rating, $num_ratings ) ); ?></p>
            </div>
            <div class="reviews">
                <?php foreach ( $reviews as $review ) : ?>
                    <figure class="review">
                        <div class="review-stars" role="img" aria-label="<?php esc_attr_e( '5 out of 5 stars', 'gsteam' ); ?>">★★★★★</div>
                        <h4><?php echo esc_html( $review['title'] ); ?></h4>
                        <blockquote><?php echo esc_html( $review['text'] ); ?></blockquote>
                        <figcaption>
                            <span class="review-avatar" aria-hidden="true"><?php echo esc_html( strtoupper( substr( $review['author'], 0, 1 ) ) ); ?></span>
                            <span><b><?php echo esc_html( $review['author'] ); ?></b><time><?php echo esc_html( $review['date'] ); ?></time></span>
                        </figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
            <div class="reviews-actions">
                <a class="btn btn-outline" href="https://wordpress.org/support/plugin/gs-team-members/reviews/" target="_blank" rel="noopener"><?php esc_html_e( 'Read all reviews on WordPress.org', 'gsteam' ); ?> ↗</a>
                <a class="btn btn-brand" href="<?php echo esc_url( Review::REVIEW_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'gsteam' ); ?> ↗</a>
                <a class="btn btn-outline" href="<?php echo esc_url( tracked_url( 'https://www.gsplugins.com/contact/', 'welcome-page' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Request a feature', 'gsteam' ); ?> ↗</a>
            </div>
        </section>

        <section id="changelog" class="block">
            <div class="block-head">
                <p class="kicker"><?php esc_html_e( 'Changelog', 'gsteam' ); ?></p>
                <h3><?php esc_html_e( 'What\'s new in GS Team Members', 'gsteam' ); ?></h3>
                <p><?php esc_html_e( 'The latest releases at a glance.', 'gsteam' ); ?></p>
            </div>
            <div class="changelog">
                <?php foreach ( $releases as $index => $release ) : ?>
                    <article class="release">
                        <div class="release-head">
                            <h4><?php echo esc_html( sprintf( __( 'Version %s', 'gsteam' ), $release['version'] ) ); ?></h4>
                            <?php if ( 0 === $index ) : ?>
                                <span class="latest"><?php esc_html_e( 'Latest', 'gsteam' ); ?></span>
                            <?php endif; ?>
                            <?php if ( $release['date'] ) : ?>
                                <time><?php echo esc_html( $release['date'] ); ?></time>
                            <?php endif; ?>
                        </div>
                        <ul>
                            <?php foreach ( $release['items'] as $item ) :
                                $tag_class = strtolower( $item['tag'] );
                                $tag_class = in_array( $tag_class, $tag_classes, true ) ? $tag_class : 'other';
                                ?>
                                <li>
                                    <?php if ( $item['tag'] ) : ?>
                                        <span class="tag <?php echo esc_attr( $tag_class ); ?>"><?php echo esc_html( $item['tag'] ); ?></span>
                                    <?php endif; ?>
                                    <span><?php echo wp_kses_post( Welcome::format_changelog_text( $item['text'] ) ); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="changelog-more"><a href="https://wordpress.org/plugins/gs-team-members/#developers" target="_blank" rel="noopener"><?php esc_html_e( 'View full changelog', 'gsteam' ); ?> ↗</a></p>
        </section>

    </div>
</div>
