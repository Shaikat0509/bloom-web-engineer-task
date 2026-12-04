<?php
/**
 * Title: Get Started hero
 * Slug: bloom/get-started-hero
 * Inserter: no
 * Description: The promise, the answer to "How do I get started with Bloom?", a photo, and the form beside them.
 *
 * @package Bloom
 */

$b = bloom_theme_business();
?>
<!-- wp:group {"tagName":"section","className":"bl-hero","layout":{"type":"default"}} -->
<section class="wp-block-group bl-hero">
	<!-- wp:group {"className":"bl-wrap bl-hero__grid","layout":{"type":"default"}} -->
	<div class="wp-block-group bl-wrap bl-hero__grid">
		<!-- wp:html -->
		<div class="bl-hero__pitch">
			<h1><?php esc_html_e( 'Help at home starts with one free call', 'bloom' ); ?></h1>
			<p class="bl-hero__lead"><?php esc_html_e( 'To get started with Bloom, book a free 20-minute intro call. A Care Adviser checks your needs and funding, then we agree a care plan together. Services usually start within 1–2 weeks.', 'bloom' ); ?></p>
			<p class="bl-hero__actions">
				<a class="bl-btn" href="#enquiry"><?php esc_html_e( 'Request my free call', 'bloom' ); ?></a>
				<a class="bl-btn bl-btn--ghost" href="tel:<?php echo esc_attr( $b['phone_tel'] ); ?>"><?php /* translators: %s: phone number. */ echo esc_html( sprintf( __( 'Call %s', 'bloom' ), $b['phone_display'] ) ); ?></a>
			</p>
			<?php echo bloom_theme_picture( 'hero', __( 'A smiling older woman holding a cup of tea, chatting with a visitor at her table', 'bloom' ), '(min-width: 1000px) 620px, 100vw', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
		</div>
		<!-- /wp:html -->

		<!-- wp:group {"anchor":"enquiry","className":"bl-card","layout":{"type":"default"}} -->
		<div id="enquiry" class="wp-block-group bl-card">
			<!-- wp:html -->
			<h2><?php esc_html_e( 'Request your free intro call', 'bloom' ); ?></h2>
			<!-- /wp:html -->
			<!-- wp:post-content {"layout":{"type":"default"}} /-->
		</div>
		<!-- /wp:group -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
