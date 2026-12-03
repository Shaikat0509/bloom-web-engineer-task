<?php
/**
 * Title: Footer
 * Slug: bloom/footer
 * Inserter: no
 * Description: Business name, address, phone and hours (the same details as the JSON-LD).
 *
 * @package Bloom
 */

$b = bloom_theme_business();
?>
<!-- wp:group {"backgroundColor":"primary-dark","textColor":"base","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}},"elements":{"link":{"color":{"text":"var:preset|color|base"}}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group has-base-color has-primary-dark-background-color has-text-color has-background has-link-color" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">
	<!-- wp:group {"align":"wide","layout":{"type":"default"}} -->
	<div class="wp-block-group alignwide">
		<!-- wp:paragraph {"style":{"typography":{"fontWeight":"700"}},"fontSize":"large"} -->
		<p class="has-large-font-size" style="font-weight:700"><?php echo esc_html( $b['name'] ); ?></p>
		<!-- /wp:paragraph -->

		<!-- wp:html -->
		<address style="font-style:normal">
			<?php echo esc_html( $b['street'] ); ?><br>
			<?php echo esc_html( $b['locality'] . ' ' . $b['region'] . ' ' . $b['postcode'] ); ?><br>
			<?php esc_html_e( 'Phone:', 'bloom' ); ?> <a href="tel:<?php echo esc_attr( $b['phone_tel'] ); ?>"><strong><?php echo esc_html( $b['phone_display'] ); ?></strong></a>
		</address>
		<!-- /wp:html -->

		<!-- wp:paragraph -->
		<p><?php echo esc_html( $b['hours_display'] ); ?></p>
		<!-- /wp:paragraph -->

		<!-- wp:paragraph -->
		<p><strong><?php esc_html_e( 'In an emergency, call 000.', 'bloom' ); ?></strong> <?php esc_html_e( 'Bloom is not an emergency service.', 'bloom' ); ?></p>
		<!-- /wp:paragraph -->

		<!-- wp:paragraph {"fontSize":"small"} -->
		<p class="has-small-font-size">© <?php echo esc_html( wp_date( 'Y' ) . ' ' . $b['name'] ); ?>. <?php esc_html_e( 'Bloom Home Services is a fictional company created for a technical test.', 'bloom' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
