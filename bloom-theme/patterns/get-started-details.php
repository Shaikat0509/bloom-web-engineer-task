<?php
/**
 * Title: Get Started details
 * Slug: bloom/get-started-details
 * Inserter: no
 * Description: How it works (4 steps) and services. Every fact comes from ai-agent/knowledge.md.
 *
 * @package Bloom
 */

$steps = array(
	array( __( 'Book a free call', 'bloom' ), __( 'It takes 20 minutes. Use the form or ring us, whichever is easier.', 'bloom' ) ),
	array( __( 'Talk it through', 'bloom' ), __( 'A Care Adviser checks your needs and funding, and explains the costs.', 'bloom' ) ),
	array( __( 'Agree your plan', 'bloom' ), __( 'You and your Care Adviser agree a care plan together.', 'bloom' ) ),
	array( __( 'Help begins', 'bloom' ), __( 'Services usually start within 1–2 weeks.', 'bloom' ) ),
);
$services = array(
	array( __( 'Around the house', 'bloom' ), __( 'Cleaning, laundry and shopping', 'bloom' ) ),
	array( __( 'Personal care', 'bloom' ), __( 'Showering, dressing and grooming', 'bloom' ) ),
	array( __( 'Meals', 'bloom' ), __( 'Meal preparation and delivered meals', 'bloom' ) ),
	array( __( 'Getting out', 'bloom' ), __( 'Transport to appointments', 'bloom' ) ),
	array( __( 'Home and garden', 'bloom' ), __( 'Light maintenance jobs', 'bloom' ) ),
);
?>
<!-- wp:html -->
<section id="how-it-works" class="bl-steps">
	<div class="bl-wrap">
		<h2><?php esc_html_e( 'From first call to first visit', 'bloom' ); ?></h2>
		<ol>
			<?php foreach ( $steps as $step ) : ?>
			<li><h3><?php echo esc_html( $step[0] ); ?></h3><p><?php echo esc_html( $step[1] ); ?></p></li>
			<?php endforeach; ?>
		</ol>
	</div>
</section>

<section id="services" class="bl-services">
	<div class="bl-wrap bl-services__grid">
		<?php echo bloom_theme_picture( 'kitchen', __( 'An older woman washing vegetables in her own kitchen', 'bloom' ), '(min-width: 1000px) 560px, 100vw', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
		<div>
			<h2><?php esc_html_e( 'A hand where you need it, in your own home', 'bloom' ); ?></h2>
			<dl>
				<?php foreach ( $services as $service ) : ?>
				<div><dt><?php echo esc_html( $service[0] ); ?></dt><dd><?php echo esc_html( $service[1] ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
			<p><a class="bl-btn" href="#enquiry"><?php esc_html_e( 'Request my free call', 'bloom' ); ?></a></p>
		</div>
	</div>
</section>
<!-- /wp:html -->
