<?php
/**
 * Title: Header
 * Slug: bloom/header
 * Inserter: no
 * Description: Logo, menu and a click-to-call button that stays visible while scrolling.
 *
 * @package Bloom
 */

$b    = bloom_theme_business();
$page = home_url( '/get-started/' );
?>
<!-- wp:html -->
<div class="bl-header">
	<div class="bl-wrap bl-header__row">
		<?php echo bloom_theme_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup, escaped inside. ?>
		<nav class="bl-nav" aria-label="<?php esc_attr_e( 'Main', 'bloom' ); ?>">
			<a href="<?php echo esc_url( $page . '#how-it-works' ); ?>"><?php esc_html_e( 'How it works', 'bloom' ); ?></a>
			<a href="<?php echo esc_url( $page . '#services' ); ?>"><?php esc_html_e( 'Our services', 'bloom' ); ?></a>
			<a href="<?php echo esc_url( $page . '#questions' ); ?>"><?php esc_html_e( 'Questions', 'bloom' ); ?></a>
		</nav>
		<a class="bl-call" href="tel:<?php echo esc_attr( $b['phone_tel'] ); ?>">
			<svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M6.6 10.8a15.5 15.5 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1.02z"/></svg>
			<span><span class="bl-call__label"><?php esc_html_e( 'Call', 'bloom' ); ?> </span><?php echo esc_html( $b['phone_display'] ); ?></span>
		</a>
	</div>
</div>
<!-- /wp:html -->
