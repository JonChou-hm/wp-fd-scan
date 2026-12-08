<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<nav class="sp-nav sp-nav--grouped" aria-label="Main navigation">
<?php foreach ( $groups as $sitepilot_key => $sitepilot_group ) : ?>
<a class="sp-nav__link<?php echo $sitepilot_key === $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->navigation_url( $sitepilot_group[2][0] ) ); ?>"<?php if ( $sitepilot_key === $active ) : ?> aria-current="true"<?php endif; ?>><span class="dashicons <?php echo esc_attr( $sitepilot_group[1] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $sitepilot_group[0] ); ?></span></a>
<?php endforeach; ?>
</nav>
<?php if ( count( $groups[$active][2] ) > 1 ) : ?>
<nav class="sp-subnav" aria-label="<?php echo esc_attr( $groups[$active][0] . ' sections' ); ?>">
<?php foreach ( $groups[$active][2] as $sitepilot_slug ) : ?>
<a class="sp-subnav__link<?php echo $current === $sitepilot_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->navigation_url( $sitepilot_slug ) ); ?>"<?php if ( $current === $sitepilot_slug ) : ?> aria-current="page"<?php endif; ?>><?php echo esc_html( 'overview' === $sitepilot_slug ? 'Summary' : $tabs[$sitepilot_slug][1] ); ?></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
