<?php
/**
 * Title: Get Started FAQ
 * Slug: bloom/get-started-faq
 * Inserter: no
 * Description: Common questions, always visible (same text as the FAQPage JSON-LD), and a closing call to action.
 *
 * @package Bloom
 */

$b = bloom_theme_business();
?>
<!-- wp:html -->
<section id="questions" class="bl-faq">
	<div class="bl-wrap">
		<h2><?php esc_html_e( 'Questions people ask first', 'bloom' ); ?></h2>
		<div class="bl-faq__list">
			<?php foreach ( bloom_theme_faqs() as $faq ) : ?>
			<div><h3><?php echo esc_html( $faq['q'] ); ?></h3><p><?php echo esc_html( $faq['a'] ); ?></p></div>
			<?php endforeach; ?>
		</div>
	</div>
</section>

<section class="bl-close">
	<div class="bl-wrap bl-close__row">
		<h2><?php esc_html_e( 'Ready for a chat? The first call is free.', 'bloom' ); ?></h2>
		<p>
			<a class="bl-btn bl-btn--light" href="#enquiry"><?php esc_html_e( 'Request my free call', 'bloom' ); ?></a>
			<a class="bl-btn bl-btn--ghost" href="tel:<?php echo esc_attr( $b['phone_tel'] ); ?>"><?php /* translators: %s: phone number. */ echo esc_html( sprintf( __( 'Call %s', 'bloom' ), $b['phone_display'] ) ); ?></a>
		</p>
	</div>
</section>
<!-- /wp:html -->
