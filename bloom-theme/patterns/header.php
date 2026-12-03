<?php
/**
 * Title: Header
 * Slug: bloom/header
 * Inserter: no
 * Description: Site name and a click-to-call button, visible on every screen size.
 *
 * @package Bloom
 */

$b = bloom_theme_business();
?>
<!-- wp:group {"className":"bloom-header","style":{"spacing":{"padding":{"top":"var:preset|spacing|20","bottom":"var:preset|spacing|20"}},"border":{"bottom":{"color":"#dfe6e0","width":"1px"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group bloom-header" style="border-bottom-color:#dfe6e0;border-bottom-width:1px;padding-top:var(--wp--preset--spacing--20);padding-bottom:var(--wp--preset--spacing--20)">
	<!-- wp:group {"align":"wide","layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
	<div class="wp-block-group alignwide">
		<!-- wp:site-title {"level":0} /-->
		<!-- wp:buttons -->
		<div class="wp-block-buttons">
			<!-- wp:button {"className":"bloom-call"} -->
			<div class="wp-block-button bloom-call"><a class="wp-block-button__link wp-element-button" href="tel:<?php echo esc_attr( $b['phone_tel'] ); ?>"><?php /* translators: %s: phone number. */ echo esc_html( sprintf( __( 'Call %s', 'bloom' ), $b['phone_display'] ) ); ?></a></div>
			<!-- /wp:button -->
		</div>
		<!-- /wp:buttons -->
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
