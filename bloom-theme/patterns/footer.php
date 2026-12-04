<?php
/**
 * Title: Footer
 * Slug: bloom/footer
 * Inserter: no
 * Description: Name, address, phone, hours and areas (the same details as the JSON-LD).
 *
 * @package Bloom
 */

$b    = bloom_theme_business();
$page = home_url( '/get-started/' );
?>
<!-- wp:html -->
<div class="bl-footer">
	<div class="bl-wrap bl-footer__grid">
		<div>
			<?php echo bloom_theme_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup, escaped inside. ?>
			<p><?php esc_html_e( 'Helping older people live safely and independently at home.', 'bloom' ); ?></p>
		</div>
		<div>
			<h2><?php esc_html_e( 'Talk to us', 'bloom' ); ?></h2>
			<p><a class="bl-footer__phone" href="tel:<?php echo esc_attr( $b['phone_tel'] ); ?>"><?php echo esc_html( $b['phone_display'] ); ?></a></p>
			<p><?php echo esc_html( $b['hours_display'] ); ?></p>
		</div>
		<div>
			<h2><?php esc_html_e( 'Find us', 'bloom' ); ?></h2>
			<address><?php echo esc_html( $b['name'] ); ?><br><?php echo esc_html( $b['street'] ); ?><br><?php echo esc_html( $b['locality'] . ' ' . $b['region'] . ' ' . $b['postcode'] ); ?></address>
			<?php /* translators: %s: list of suburbs. */ ?>
			<p><?php echo esc_html( sprintf( __( 'We visit homes in %s.', 'bloom' ), wp_sprintf_l( '%l', $b['areas'] ) ) ); ?></p>
		</div>
		<nav aria-label="<?php esc_attr_e( 'Footer', 'bloom' ); ?>">
			<h2><?php esc_html_e( 'On this site', 'bloom' ); ?></h2>
			<ul>
				<li><a href="<?php echo esc_url( $page ); ?>"><?php esc_html_e( 'Get started', 'bloom' ); ?></a></li>
				<li><a href="<?php echo esc_url( $page . '#how-it-works' ); ?>"><?php esc_html_e( 'How it works', 'bloom' ); ?></a></li>
				<li><a href="<?php echo esc_url( $page . '#services' ); ?>"><?php esc_html_e( 'Our services', 'bloom' ); ?></a></li>
				<li><a href="<?php echo esc_url( $page . '#questions' ); ?>"><?php esc_html_e( 'Questions', 'bloom' ); ?></a></li>
			</ul>
		</nav>
	</div>
	<div class="bl-footer__base">
		<div class="bl-wrap">
			<p><strong><?php esc_html_e( 'In an emergency, call 000.', 'bloom' ); ?></strong> <?php esc_html_e( 'Bloom is not an emergency service.', 'bloom' ); ?></p>
			<p>© <?php echo esc_html( wp_date( 'Y' ) . ' ' . $b['name'] ); ?>. <?php esc_html_e( 'A fictional company created for a technical test.', 'bloom' ); ?></p>
		</div>
	</div>
</div>
<!-- /wp:html -->
