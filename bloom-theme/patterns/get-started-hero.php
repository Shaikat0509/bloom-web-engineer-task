<?php
/**
 * Title: Get Started hero
 * Slug: bloom/get-started-hero
 * Categories: banner
 * Description: The page's only H1, a 2-sentence answer to "How do I get started with Bloom?", two big actions and the hero image.
 *
 * @package Bloom
 */

$b   = bloom_theme_business();
$img = static fn( string $file ): string => esc_url( get_theme_file_uri( 'assets/images/' . $file ) );
// Responsive sources: the browser downloads only the size it needs (480 px on a phone, up to
// 1600 px on a large high-density screen), in the smallest format it supports (AVIF → WebP → JPEG).
$widths = array( 480, 800, 1200, 1600 );
$srcset = static fn( string $ext ): string => implode( ', ', array_map( static fn( int $w ): string => get_theme_file_uri( "assets/images/hero-{$w}.{$ext}" ) . " {$w}w", $widths ) );
// Phone: full width minus padding. Desktop: the image column is about half of the 1120 px wide layout.
$sizes = '(min-width: 782px) 540px, calc(100vw - 2rem)';
?>
<!-- wp:group {"tagName":"section","className":"bloom-hero","backgroundColor":"soft","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<section class="wp-block-group bloom-hero has-soft-background-color has-background" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">
	<!-- wp:columns {"align":"wide","verticalAlignment":"center","style":{"spacing":{"blockGap":{"left":"var:preset|spacing|50","top":"var:preset|spacing|40"}}}} -->
	<div class="wp-block-columns alignwide are-vertically-aligned-center">
		<!-- wp:column {"verticalAlignment":"center"} -->
		<div class="wp-block-column is-vertically-aligned-center">
			<!-- wp:heading {"level":1} -->
			<h1 class="wp-block-heading"><?php esc_html_e( 'Get started with Bloom Home Services', 'bloom' ); ?></h1>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"fontSize":"large"} -->
			<p class="has-large-font-size"><?php
				/* translators: %s: phone number. */
				echo esc_html( sprintf( __( 'Getting started is simple: fill in the short form below or call %s to book a free 20-minute intro call.', 'bloom' ), $b['phone_display'] ) );
			?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph -->
			<p><?php esc_html_e( 'A Care Adviser checks your needs and funding, you agree a care plan together, and services usually start within 1–2 weeks.', 'bloom' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:buttons -->
			<div class="wp-block-buttons">
				<!-- wp:button -->
				<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#enquiry"><?php esc_html_e( 'Request a free call back', 'bloom' ); ?></a></div>
				<!-- /wp:button -->
				<!-- wp:button {"className":"is-style-outline"} -->
				<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="tel:<?php echo esc_attr( $b['phone_tel'] ); ?>"><?php /* translators: %s: phone number. */ echo esc_html( sprintf( __( 'Call %s', 'bloom' ), $b['phone_display'] ) ); ?></a></div>
				<!-- /wp:button -->
			</div>
			<!-- /wp:buttons -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column {"verticalAlignment":"center"} -->
		<div class="wp-block-column is-vertically-aligned-center">
			<!-- wp:html -->
			<picture class="bloom-hero-media">
				<source type="image/avif" srcset="<?php echo esc_attr( $srcset( 'avif' ) ); ?>" sizes="<?php echo esc_attr( $sizes ); ?>">
				<source type="image/webp" srcset="<?php echo esc_attr( $srcset( 'webp' ) ); ?>" sizes="<?php echo esc_attr( $sizes ); ?>">
				<img src="<?php echo $img( 'hero-800.jpg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $img(). ?>"
					width="1600" height="1200"
					alt="<?php esc_attr_e( 'A family home with a flowering garden at sunrise', 'bloom' ); ?>"
					fetchpriority="high" decoding="async">
			</picture>
			<!-- /wp:html -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</section>
<!-- /wp:group -->
