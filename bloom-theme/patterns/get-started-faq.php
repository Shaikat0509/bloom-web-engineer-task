<?php
/**
 * Title: Get Started FAQ
 * Slug: bloom/get-started-faq
 * Categories: text
 * Description: Common questions, always visible (no accordion to open). Same text as the FAQPage JSON-LD.
 *
 * @package Bloom
 */

?>
<!-- wp:group {"tagName":"section","anchor":"questions","className":"bloom-faq","backgroundColor":"soft","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<section id="questions" class="wp-block-group bloom-faq has-soft-background-color has-background" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">
	<!-- wp:heading -->
	<h2 class="wp-block-heading"><?php esc_html_e( 'Common questions', 'bloom' ); ?></h2>
	<!-- /wp:heading -->
	<?php foreach ( bloom_theme_faqs() as $faq ) : ?>
	<!-- wp:heading {"level":3} -->
	<h3 class="wp-block-heading"><?php echo esc_html( $faq['q'] ); ?></h3>
	<!-- /wp:heading -->
	<!-- wp:paragraph -->
	<p><?php echo esc_html( $faq['a'] ); ?></p>
	<!-- /wp:paragraph -->
	<?php endforeach; ?>
</section>
<!-- /wp:group -->
