<?php
/**
 * Plugin Name: Bloom Intake Form
 * Description: New client intake form for Bloom Home Services. Saves enquiries and sends them to HubSpot.
 * Version: 1.1.0
 * Requires at least: 6.4
 * Tested up to: 7.1
 * Requires PHP: 8.1
 * Author: Previous Developer
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bloom-intake
 * Domain Path: /languages
 *
 * [ORIGINAL] The header stopped at Name / Description / Version 1.0.0 / Author.
 * Shariful [FIX #22] — added Requires at least, Tested up to, Requires PHP (8.1, so WordPress
 * refuses to activate it on older PHP instead of crashing), License + License URI (GPL, as
 * WordPress requires), Text Domain (for translations, FIX #23), and bumped Version to 1.1.0
 * to match BLOOM_INTAKE_VERSION.
 *
 * NOTE FOR CANDIDATES: This plugin was written by a previous developer and is live on the
 * Bloom website. The client says "it mostly works" but they have had complaints.
 * Your job: review it, fix it and improve it. See TASK-BRIEF in the brief document.
 */

// [ORIGINAL] No guard: the file could be requested directly at
// /wp-content/plugins/bloom-intake/bloom-intake.php, outside WordPress. It then ran top-level code
// with no WordPress loaded, crashed with a fatal error (HTTP 500), and on hosts that display errors
// it printed the server's full file path to the visitor.

// Shariful [FIX #21] START — only run inside WordPress. ABSPATH is defined by wp-load.php, so a
// direct request stops here silently, before any code runs.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Shariful [FIX #21] END

// Shariful [FIX #23] START — load translations. WordPress loads the .mo/.l10n.php files for
// "bloom-intake" from wp-content/languages/plugins/ (e.g. installed by Loco Translate) and, via
// this call, from the plugin's own /languages folder. The template is languages/bloom-intake.pot.
function bloom_intake_load_textdomain(): void {
	load_plugin_textdomain( 'bloom-intake', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'bloom_intake_load_textdomain' );
// Shariful [FIX #23] END

// HubSpot settings
// [ORIGINAL] Private app token hard-coded in the plugin (value redacted here on purpose —
// keeping it even in a comment would still leak it; it must also be revoked in HubSpot).
// $hubspot_token = 'pat-na1-…REDACTED…';

// Shariful [FIX #4] START — the token lives outside the code. Define it in wp-config.php:
//     define( 'BLOOM_HUBSPOT_TOKEN', getenv( 'HUBSPOT_ACCESS_TOKEN' ) ?: '' );
// so it comes from the server environment (locally: the git-ignored .env via docker-compose).
// Rotating it is then a config change, not a code deploy.
function bloom_intake_hubspot_token(): string {
	return defined( 'BLOOM_HUBSPOT_TOKEN' ) ? (string) BLOOM_HUBSPOT_TOKEN : '';
}
// Shariful [FIX #4] END

// [ORIGINAL] Fixed in code; a second define() elsewhere (e.g. wp-config.php) would trigger a warning.
// define( 'BLOOM_NOTIFY_EMAIL', 'intake@bloomhomeservices.example' );

// Shariful [FIX #8] START — default recipient, overridable in wp-config.php or via the
// 'bloom_intake_notify_email' filter.
if ( ! defined( 'BLOOM_NOTIFY_EMAIL' ) ) {
	define( 'BLOOM_NOTIFY_EMAIL', 'intake@bloomhomeservices.example' );
}
// Shariful [FIX #8] END


/* -------------------------------------------------------------------------
 * Database table
 * ---------------------------------------------------------------------- */

// [ORIGINAL] Generic, unprefixed name: if any other plugin or theme declares the same function, PHP stops with a fatal "Cannot redeclare" error and takes the site down.
// function create_table() {
// Shariful [FIX #20] START — prefixed name (body unchanged).
function bloom_intake_create_table() {
// Shariful [FIX #20] END
	global $wpdb;
	$table = $wpdb->prefix . 'bloom_enquiries';

	// [ORIGINAL] phone was an INTEGER column: leading zeros dropped (0412345678 → 412345678),
	// input cut at the first space (0412 345 678 → 412), +61 numbers overflowed to 2147483647.
	// $sql = "CREATE TABLE $table (
	// 	id mediumint(9) NOT NULL AUTO_INCREMENT,
	// 	name varchar(100) NOT NULL,
	// 	email varchar(100) NOT NULL,
	// 	phone int(11) NOT NULL,
	// 	postcode varchar(10),
	// 	funding_status varchar(50),
	// 	funding_type varchar(50),
	// 	call_time varchar(50),
	// 	created_at datetime DEFAULT CURRENT_TIMESTAMP,
	// 	PRIMARY KEY  (id)
	// );";

	// Shariful [FIX #12] START — phone is text. Numbers are stored normalised as +61XXXXXXXXX
	// (12 chars); varchar(20) leaves headroom. dbDelta() sees the type change and ALTERs the column.
	$sql = "CREATE TABLE $table (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		name varchar(100) NOT NULL,
		email varchar(100) NOT NULL,
		phone varchar(20) NOT NULL,
		postcode varchar(10),
		funding_status varchar(50),
		funding_type varchar(50),
		call_time varchar(50),
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id)
	);";
	// Shariful [FIX #12] END

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	// Shariful [FIX #12] START — repair what can be repaired, once, after the column is text.
	bloom_intake_migrate_legacy_phones();
	// Shariful [FIX #12] END
}

// Shariful [FIX #13] START — create/upgrade the table only when needed.

// Bump this whenever the CREATE TABLE statement in bloom_intake_create_table() changes.
define( 'BLOOM_INTAKE_DB_VERSION', '1.1.0' ); // 1.1.0: phone int(11) → varchar(20) (FIX #12).

/**
 * Create or upgrade the table and record which schema version is installed.
 */
function bloom_intake_install(): void {
	// [ORIGINAL, superseded by FIX #20] Called the old unprefixed name.
	// create_table();
	// Shariful [FIX #20] START — prefixed name.
	bloom_intake_create_table();
	// Shariful [FIX #20] END
	update_option( 'bloom_intake_db_version', BLOOM_INTAKE_DB_VERSION ); // Autoloaded: read with no extra query.
}
register_activation_hook( __FILE__, 'bloom_intake_install' );

/**
 * Activation hooks do not run when plugin files are simply replaced (FTP/git deploy, or the
 * live site upgrading from 1.0.0), so also compare the stored version on each load. That is a
 * string comparison against an autoloaded option: no query, no upgrade.php unless it differs.
 */
function bloom_intake_maybe_upgrade(): void {
	if ( get_option( 'bloom_intake_db_version' ) !== BLOOM_INTAKE_DB_VERSION ) {
		bloom_intake_install();
	}
}
add_action( 'plugins_loaded', 'bloom_intake_maybe_upgrade' );
// Shariful [FIX #13] END

// Shariful [FIX #12] START — one-off repair of phone numbers saved by the old int(11) column.

/**
 * Repair legacy phone values that can be recovered with certainty.
 *
 * A 9-digit value starting 2, 3, 4, 7 or 8 can only be an Australian number whose leading 0
 * was dropped by the integer column (0412345678 → 412345678), so it becomes +61412345678.
 * Anything else (e.g. "412" or "2147483647") lost digits for good: it is left untouched and
 * flagged in the admin list for staff to check with the client — never guessed.
 *
 * The UPDATE only matches the old 9-digit shape, so running it twice changes nothing; the
 * option just avoids repeating the query.
 */
function bloom_intake_migrate_legacy_phones(): void {
	if ( get_option( 'bloom_intake_legacy_phones_repaired' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'bloom_enquiries';
	$wpdb->query( "UPDATE {$table} SET phone = CONCAT( '+61', phone ) WHERE phone REGEXP '^[2-478][0-9]{8}$'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- no user input; table name only.
	update_option( 'bloom_intake_legacy_phones_repaired', 1, false ); // false = don't autoload on every page.
}

/**
 * Whether a stored phone is in the normalised +61 format (false for unrepairable legacy values).
 */
function bloom_intake_phone_is_valid( string $phone ): bool {
	return 1 === preg_match( '/^\+61[2-478]\d{8}$/', $phone );
}
// Shariful [FIX #12] END

// [ORIGINAL] Ran dbDelta() on EVERY request (front end, admin, AJAX, cron): loads the large
// upgrade.php and queries the table structure (DESCRIBE / SHOW INDEX) each time.
// Replaced by bloom_intake_install() / bloom_intake_maybe_upgrade() above (FIX #13).
// add_action( 'init', 'create_table' );


/* -------------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------------- */

// [ORIGINAL] Loaded on EVERY page, form or not: jQuery 1.12.4 (2016, known XSS issues) from a
// third-party CDN, render-blocking in <head>, duplicating WordPress's own jQuery and sending
// every visitor's IP to code.jquery.com; plus bloom-intake.js, which doesn't exist (404).
// Nothing in the plugin uses jQuery. ?ver= was WordPress's version, so plugin updates
// never busted the browser cache.
// function bloom_assets() {
// 	wp_enqueue_script( 'jquery-cdn', 'https://code.jquery.com/jquery-1.12.4.min.js' );
// 	wp_enqueue_style( 'bloom-intake', plugin_dir_url( __FILE__ ) . 'bloom-intake.css' );
// 	wp_enqueue_script( 'bloom-intake', plugin_dir_url( __FILE__ ) . 'bloom-intake.js' );
// }
// add_action( 'wp_enqueue_scripts', 'bloom_assets' );

// Shariful [FIX #14] START — no jQuery, no missing file, and the stylesheet only where the form is.

// Plugin version for asset cache-busting (?ver=). Bump on every release.
define( 'BLOOM_INTAKE_VERSION', '1.1.0' );

/**
 * Register (not enqueue) the stylesheet, and enqueue it in <head> only when the current page's
 * content contains [bloom_intake]. Loading it in <head> (not later from the shortcode) avoids
 * a flash of unstyled form / layout shift.
 */
// [ORIGINAL, superseded by FIX #20] Prefix too generic ("bloom_" could be any Bloom theme/plugin).
// function bloom_assets() {
// Shariful [FIX #20] START — prefixed name (body unchanged).
function bloom_intake_enqueue_assets() {
// Shariful [FIX #20] END
	wp_register_style( 'bloom-intake', plugin_dir_url( __FILE__ ) . 'bloom-intake.css', array(), BLOOM_INTAKE_VERSION );
	// Shariful [FIX #30] START — the Funding type toggle: ~1 KB of vanilla JS, no jQuery, loaded in the
	// footer with `defer` so it never blocks rendering. Only on pages with the form (below).
	wp_register_script(
		'bloom-intake',
		plugin_dir_url( __FILE__ ) . 'bloom-intake.js',
		array(),
		BLOOM_INTAKE_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	// Shariful [FIX #30] END

	$post = get_post();
	if ( is_singular() && $post && has_shortcode( $post->post_content, 'bloom_intake' ) ) {
		wp_enqueue_style( 'bloom-intake' );
		wp_enqueue_script( 'bloom-intake' ); // Shariful [FIX #30]
	}
}
// [ORIGINAL, superseded by FIX #20] Hooked the old name.
// add_action( 'wp_enqueue_scripts', 'bloom_assets' );
// Shariful [FIX #20] START — prefixed name.
add_action( 'wp_enqueue_scripts', 'bloom_intake_enqueue_assets' );
// Shariful [FIX #20] END
// Shariful [FIX #14] END


/* -------------------------------------------------------------------------
 * Shortcode: [bloom_intake]
 * ---------------------------------------------------------------------- */

// [ORIGINAL] Prefix too generic ("bloom_" could be any Bloom theme/plugin).
// function bloom_form() {
// Shariful [FIX #20] START — prefixed name (body unchanged).
function bloom_intake_render_form() {
// Shariful [FIX #20] END
	// [ORIGINAL] Reflected XSS: ?name= from the URL was echoed unescaped, so a crafted link like
	// /get-started/?sent=1&name=<script>…</script> ran the attacker's script on Bloom's site.
	// if ( isset( $_GET['sent'] ) ) {
	// 	echo '<div class="bloom-success">Thanks ' . $_GET['name'] . '! We will call you soon.</div>';
	// }

	// Shariful [FIX #10] START — fixed, escaped text; nothing from the URL is printed. The form is
	// not shown again after a successful send, so the client can't submit twice by accident.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only switches which static message is shown.
	if ( isset( $_GET['bloom_sent'] ) ) {
		echo '<div class="bloom-success" role="status">' . esc_html__( 'Thank you! Your enquiry has been sent. We will call you soon.', 'bloom-intake' ) . '</div>';
		return;
	}
	// Shariful [FIX #10] END
	/*
	[ORIGINAL] No nonce, no way to show errors, input lost on a failed submit, options without
	values. (Kept as a PHP comment so it is not rendered.)

	<form method="post" class="bloom-form">
		<label>Full name</label>
		<input type="text" name="name">

		<label>Email</label>
		<input type="text" name="email">

		<label>Phone</label>
		<input type="text" name="phone">

		<label>Postcode</label>
		<input type="text" name="postcode">

		<label>Funding status</label>
		<select name="funding_status">
			<option>Not yet assessed</option>
			<option>Assessment booked</option>
			<option>Approved</option>
		</select>

		<!-- TODO: funding type should only show when status = Approved -->
		<label>Funding type</label>
		<select name="funding_type">
			<option>Support at Home</option>
			<option>Private</option>
			<option>Other</option>
		</select>

		<label>Best time to call</label>
		<select name="call_time">
			<option>Morning</option>
			<option>Afternoon</option>
		</select>

		<input type="checkbox" name="consent"> I agree to be contacted

		<input type="submit" name="bloom_submit" value="Send">
	</form>
	*/

	// Shariful [FIX #9] START — nonce, inline errors, and the visitor's input kept after a failed
	// submit. Every value printed back is escaped.
	$state   = bloom_intake_form_state();
	$errors  = $state['errors'];
	$values  = wp_parse_args(
		$state['values'],
		array(
			'name'           => '',
			'email'          => '',
			'phone'          => '',
			'postcode'       => '',
			'funding_status' => 'Not yet assessed',
			// [ORIGINAL, superseded by FIX #30] 'funding_type' => 'Support at Home', — every enquiry
			// was saved with "Support at Home" even when the client had no funding.
			// Shariful [FIX #30] START — nothing pre-selected; the client must choose.
			'funding_type'   => '',
			// Shariful [FIX #30] END
			'call_time'      => 'Morning',
			'consent'        => false,
		)
	);
	$choices = bloom_intake_choices();

	// [ORIGINAL, superseded by FIX #25] One generic sentence; screen-reader and keyboard users had to
	// hunt through the form to find which fields were wrong.
	// if ( $errors ) {
	// 	echo '<div class="bloom-errors" role="alert">';
	// 	echo esc_html( $errors['form'] ?? __( 'Please correct the fields marked below.', 'bloom-intake' ) );
	// 	echo '</div>';
	// }

	// Shariful [FIX #25] START — error summary: announced on load (role="alert") and listing every
	// problem as a link that jumps straight to the field (pattern from the GOV.UK Design System).
	if ( $errors ) {
		echo '<div class="bloom-errors" role="alert">';
		echo '<p>' . esc_html( $errors['form'] ?? __( 'Please correct the fields marked below.', 'bloom-intake' ) ) . '</p>';
		$field_errors = array_diff_key( $errors, array( 'form' => true ) );
		if ( $field_errors ) {
			echo '<ul>';
			foreach ( $field_errors as $field => $message ) {
				echo '<li><a href="#' . esc_attr( 'bloom-intake-' . $field ) . '">' . esc_html( $message ) . '</a></li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}
	// Shariful [FIX #25] END
	?>
	<?php
	/*
	[ORIGINAL, superseded by FIX #23] Labels, the consent text and the button were hard-coded English,
	so the form could not be translated. (Kept as a PHP comment so it is not rendered.)

	<form method="post" class="bloom-form">
		<?php wp_nonce_field( 'bloom_intake_submit', 'bloom_intake_nonce' ); ?>

		<label>Full name</label>
		<input type="text" name="bloom_name" value="<?php echo esc_attr( $values['name'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'name' ); ?>

		<label>Email</label>
		<input type="text" name="bloom_email" value="<?php echo esc_attr( $values['email'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'email' ); ?>

		<label>Phone</label>
		<input type="text" name="bloom_phone" value="<?php echo esc_attr( $values['phone'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'phone' ); ?>

		<label>Postcode</label>
		<input type="text" name="bloom_postcode" value="<?php echo esc_attr( $values['postcode'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'postcode' ); ?>

		<label>Funding status</label>
		<?php bloom_intake_select( 'bloom_funding_status', $choices['funding_status'], $values['funding_status'] ); ?>
		<?php bloom_intake_field_error( $errors, 'funding_status' ); ?>

		<!-- TODO: funding type should only show when status = Approved -->
		<label>Funding type</label>
		<?php bloom_intake_select( 'bloom_funding_type', $choices['funding_type'], $values['funding_type'] ); ?>
		<?php bloom_intake_field_error( $errors, 'funding_type' ); ?>

		<label>Best time to call</label>
		<?php bloom_intake_select( 'bloom_call_time', $choices['call_time'], $values['call_time'] ); ?>
		<?php bloom_intake_field_error( $errors, 'call_time' ); ?>

		<input type="checkbox" name="bloom_consent" value="1" <?php checked( $values['consent'] ); ?>> I agree to be contacted
		<?php bloom_intake_field_error( $errors, 'consent' ); ?>

		<input type="submit" name="bloom_submit" value="Send">
	</form>
	*/
	// Shariful [FIX #9] END

	// Shariful [FIX #23] START — same form, every visible string translatable (text domain bloom-intake).
	/*
	[ORIGINAL, superseded by FIX #25] Labels not linked to their fields, generic input types, no
	autocomplete or required, an unlabelled consent checkbox, and errors not tied to their fields.

	<form method="post" class="bloom-form">
		<?php wp_nonce_field( 'bloom_intake_submit', 'bloom_intake_nonce' ); ?>

		<label><?php esc_html_e( 'Full name', 'bloom-intake' ); ?></label>
		<input type="text" name="bloom_name" value="<?php echo esc_attr( $values['name'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'name' ); ?>

		<label><?php esc_html_e( 'Email', 'bloom-intake' ); ?></label>
		<input type="text" name="bloom_email" value="<?php echo esc_attr( $values['email'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'email' ); ?>

		<label><?php esc_html_e( 'Phone', 'bloom-intake' ); ?></label>
		<input type="text" name="bloom_phone" value="<?php echo esc_attr( $values['phone'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'phone' ); ?>

		<label><?php esc_html_e( 'Postcode', 'bloom-intake' ); ?></label>
		<input type="text" name="bloom_postcode" value="<?php echo esc_attr( $values['postcode'] ); ?>">
		<?php bloom_intake_field_error( $errors, 'postcode' ); ?>

		<label><?php esc_html_e( 'Funding status', 'bloom-intake' ); ?></label>
		<?php bloom_intake_select( 'bloom_funding_status', $choices['funding_status'], $values['funding_status'] ); ?>
		<?php bloom_intake_field_error( $errors, 'funding_status' ); ?>

		<!-- TODO: funding type should only show when status = Approved -->
		<label><?php esc_html_e( 'Funding type', 'bloom-intake' ); ?></label>
		<?php bloom_intake_select( 'bloom_funding_type', $choices['funding_type'], $values['funding_type'] ); ?>
		<?php bloom_intake_field_error( $errors, 'funding_type' ); ?>

		<label><?php esc_html_e( 'Best time to call', 'bloom-intake' ); ?></label>
		<?php bloom_intake_select( 'bloom_call_time', $choices['call_time'], $values['call_time'] ); ?>
		<?php bloom_intake_field_error( $errors, 'call_time' ); ?>

		<input type="checkbox" name="bloom_consent" value="1" <?php checked( $values['consent'] ); ?>> <?php esc_html_e( 'I agree to be contacted', 'bloom-intake' ); ?>
		<?php bloom_intake_field_error( $errors, 'consent' ); ?>

		<input type="submit" name="bloom_submit" value="<?php esc_attr_e( 'Send', 'bloom-intake' ); ?>">
	</form>
	*/
	// Shariful [FIX #23] END

	// Shariful [FIX #25] START — accessible form. Every control has a <label for> / id pair (clicking
	// the label focuses the field; screen readers read the label), the right input type and
	// autocomplete token (mobile keyboards, browser autofill — easier for older visitors), `required`,
	// and errors/hints tied to their field with aria-describedby + aria-invalid. `novalidate` turns off
	// the browser's pop-up bubbles (they vanish and aren't read reliably) so the server's inline
	// messages are the single, consistent source of errors.
	?>
	<form method="post" class="bloom-form" novalidate>
		<?php wp_nonce_field( 'bloom_intake_submit', 'bloom_intake_nonce' ); ?>

		<?php // Shariful [FIX #27] START — honeypot: invisible to people (moved off-screen, hidden from screen readers, skipped by Tab), but spam bots fill in every field they find. ?>
		<div class="bloom-hp" aria-hidden="true">
			<label for="bloom-intake-website"><?php esc_html_e( 'Leave this field empty', 'bloom-intake' ); ?></label>
			<input type="text" id="bloom-intake-website" name="bloom_website" value="" tabindex="-1" autocomplete="off">
		</div>
		<?php // Shariful [FIX #27] END ?>

		<p class="bloom-form-note"><?php esc_html_e( 'All fields are required unless marked optional.', 'bloom-intake' ); ?></p>

		<div class="bloom-field">
			<label for="bloom-intake-name"><?php esc_html_e( 'Full name', 'bloom-intake' ); ?></label>
			<input type="text" id="bloom-intake-name" name="bloom_name" value="<?php echo esc_attr( $values['name'] ); ?>" autocomplete="name" maxlength="100" required<?php bloom_intake_aria( $errors, 'name' ); ?>>
			<?php bloom_intake_field_error( $errors, 'name' ); ?>
		</div>

		<div class="bloom-field">
			<label for="bloom-intake-email"><?php esc_html_e( 'Email', 'bloom-intake' ); ?></label>
			<input type="email" id="bloom-intake-email" name="bloom_email" value="<?php echo esc_attr( $values['email'] ); ?>" autocomplete="email" maxlength="100" spellcheck="false" required<?php bloom_intake_aria( $errors, 'email' ); ?>>
			<?php bloom_intake_field_error( $errors, 'email' ); ?>
		</div>

		<div class="bloom-field">
			<label for="bloom-intake-phone"><?php esc_html_e( 'Phone', 'bloom-intake' ); ?></label>
			<p class="bloom-hint" id="bloom-intake-phone-hint"><?php esc_html_e( 'Australian mobile or landline, e.g. 0412 345 678 or 02 9876 5432', 'bloom-intake' ); ?></p>
			<input type="tel" id="bloom-intake-phone" name="bloom_phone" value="<?php echo esc_attr( $values['phone'] ); ?>" autocomplete="tel" maxlength="20" required<?php bloom_intake_aria( $errors, 'phone', 'bloom-intake-phone-hint' ); ?>>
			<?php bloom_intake_field_error( $errors, 'phone' ); ?>
		</div>

		<div class="bloom-field">
			<label for="bloom-intake-postcode"><?php esc_html_e( 'Postcode', 'bloom-intake' ); ?></label>
			<input type="text" id="bloom-intake-postcode" name="bloom_postcode" value="<?php echo esc_attr( $values['postcode'] ); ?>" class="bloom-input-short" inputmode="numeric" autocomplete="postal-code" maxlength="4" required<?php bloom_intake_aria( $errors, 'postcode' ); ?>>
			<?php bloom_intake_field_error( $errors, 'postcode' ); ?>
		</div>

		<div class="bloom-field">
			<label for="bloom-intake-funding_status"><?php esc_html_e( 'Funding status', 'bloom-intake' ); ?></label>
			<?php bloom_intake_select( 'bloom_funding_status', $choices['funding_status'], $values['funding_status'], $errors, 'funding_status' ); ?>
			<?php bloom_intake_field_error( $errors, 'funding_status' ); ?>
		</div>

		<?php
		/*
		[ORIGINAL, superseded by FIX #30] Always shown, optional, "Support at Home" pre-selected.
		<!-- TODO: funding type should only show when status = Approved -->
		<div class="bloom-field">
			<label for="bloom-intake-funding_type">Funding type (optional)</label>
			bloom_intake_select( 'bloom_funding_type', …, false )
		</div>
		*/

		// Shariful [FIX #30] START — Funding type, shown only when Funding status is "Approved".
		// Rendered visible so it still works without JavaScript (the hint explains when to use it and
		// the server ignores it for other statuses); bloom-intake.js hides and disables it until
		// "Approved" is chosen. A disabled field is not submitted at all.
		$show_type = 'Approved' === $values['funding_status'];
		?>
		<div class="bloom-field" id="bloom-intake-funding_type-field" data-bloom-show-when="Approved">
			<label for="bloom-intake-funding_type"><?php esc_html_e( 'Funding type', 'bloom-intake' ); ?></label>
			<p class="bloom-hint bloom-nojs-hint" id="bloom-intake-funding_type-hint"><?php esc_html_e( 'Only needed if your funding status is Approved.', 'bloom-intake' ); ?></p>
			<?php bloom_intake_select( 'bloom_funding_type', $choices['funding_type'], $values['funding_type'], $errors, 'funding_type', $show_type, __( 'Choose funding type', 'bloom-intake' ) ); ?>
			<?php bloom_intake_field_error( $errors, 'funding_type' ); ?>
		</div>
		<?php // Shariful [FIX #30] END ?>

		<div class="bloom-field">
			<label for="bloom-intake-call_time"><?php esc_html_e( 'Best time to call', 'bloom-intake' ); ?></label>
			<?php bloom_intake_select( 'bloom_call_time', $choices['call_time'], $values['call_time'], $errors, 'call_time' ); ?>
			<?php bloom_intake_field_error( $errors, 'call_time' ); ?>
		</div>

		<div class="bloom-field bloom-consent">
			<input type="checkbox" id="bloom-intake-consent" name="bloom_consent" value="1" <?php checked( $values['consent'] ); ?> required<?php bloom_intake_aria( $errors, 'consent' ); ?>>
			<label for="bloom-intake-consent"><?php esc_html_e( 'I agree to be contacted', 'bloom-intake' ); ?></label>
			<?php bloom_intake_field_error( $errors, 'consent' ); ?>
		</div>

		<input type="submit" class="bloom-submit" name="bloom_submit" value="<?php esc_attr_e( 'Send', 'bloom-intake' ); ?>">
	</form>
	<?php
	// Shariful [FIX #25] END
}

// Shariful [FIX #9] START — form helpers: allowed values, request state, validation.

/**
 * The only values the dropdowns may submit (stored value => visible label).
 * Stored values stay in English so existing data and HubSpot keep matching.
 */
function bloom_intake_choices(): array {
	return array(
		'funding_status' => array(
			'Not yet assessed'  => __( 'Not yet assessed', 'bloom-intake' ),
			'Assessment booked' => __( 'Assessment booked', 'bloom-intake' ),
			'Approved'          => __( 'Approved', 'bloom-intake' ),
		),
		'funding_type'   => array(
			'Support at Home' => __( 'Support at Home', 'bloom-intake' ),
			'Private'         => __( 'Private', 'bloom-intake' ),
			'Other'           => __( 'Other', 'bloom-intake' ),
		),
		'call_time'      => array(
			'Morning'   => __( 'Morning', 'bloom-intake' ),
			'Afternoon' => __( 'Afternoon', 'bloom-intake' ),
		),
	);
}

/**
 * Carries validation errors and the submitted values from the handler (runs early) to the
 * shortcode (renders later) within the same request.
 *
 * @param array|null $new Pass to store; omit to read.
 */
function bloom_intake_form_state( ?array $new = null ): array {
	static $state = array(
		'errors' => array(),
		'values' => array(),
	);
	if ( null !== $new ) {
		$state = $new;
	}
	return $state;
}

/**
 * Normalise an Australian phone number to +61 format, or return '' if it is not one.
 * Accepts mobiles and landlines written as 0412 345 678, 04-1234-5678, (02) 9876 5432,
 * +61 412 345 678 or 61412345678.
 */
function bloom_intake_normalise_phone( string $phone ): string {
	$compact = preg_replace( '/[\s\-().]/', '', $phone );
	if ( preg_match( '/^(?:\+?61|0)([2-478]\d{8})$/', (string) $compact, $m ) ) {
		return '+61' . $m[1];
	}
	return '';
}

/**
 * Server-side validation. Returns field => message; empty array means valid.
 *
 * @param array $data    Sanitised enquiry fields.
 * @param bool  $consent Whether the consent box was ticked.
 */
function bloom_intake_validate( array $data, bool $consent ): array {
	$errors  = array();
	$choices = bloom_intake_choices();

	if ( '' === $data['name'] ) {
		$errors['name'] = __( 'Please enter your full name.', 'bloom-intake' );
	} elseif ( mb_strlen( $data['name'] ) > 100 ) {
		$errors['name'] = __( 'Please shorten your name to 100 characters or fewer.', 'bloom-intake' );
	}

	if ( ! is_email( $data['email'] ) || strlen( $data['email'] ) > 100 ) {
		$errors['email'] = __( 'Please enter a valid email address, e.g. name@example.com.', 'bloom-intake' );
	}

	if ( '' === bloom_intake_normalise_phone( $data['phone'] ) ) {
		$errors['phone'] = __( 'Please enter an Australian phone number, e.g. 0412 345 678 or 02 9876 5432.', 'bloom-intake' );
	}

	if ( ! preg_match( '/^\d{4}$/', $data['postcode'] ) ) {
		$errors['postcode'] = __( 'Please enter your 4-digit postcode.', 'bloom-intake' );
	}

	foreach ( array( 'funding_status', 'call_time' ) as $field ) {
		if ( ! isset( $choices[ $field ][ $data[ $field ] ] ) ) {
			$errors[ $field ] = __( 'Please choose an option from the list.', 'bloom-intake' );
		}
	}
	// [ORIGINAL, superseded by FIX #30] Funding type was optional for every status.
	// if ( '' !== $data['funding_type'] && ! isset( $choices['funding_type'][ $data['funding_type'] ] ) ) {
	// 	$errors['funding_type'] = __( 'Please choose an option from the list.', 'bloom-intake' );
	// }

	// Shariful [FIX #30] START — required (and must be on the list) when the status is Approved;
	// must be empty otherwise (the handler clears it, this is the belt-and-braces check).
	if ( 'Approved' === $data['funding_status'] ) {
		if ( ! isset( $choices['funding_type'][ $data['funding_type'] ] ) ) {
			$errors['funding_type'] = __( 'Please choose your funding type.', 'bloom-intake' );
		}
	} elseif ( '' !== $data['funding_type'] ) {
		$errors['funding_type'] = __( 'Funding type only applies when your funding is approved.', 'bloom-intake' );
	}
	// Shariful [FIX #30] END

	if ( ! $consent ) {
		$errors['consent'] = __( 'Please tick the box so we can contact you.', 'bloom-intake' );
	}

	return $errors;
}

// [ORIGINAL, superseded by FIX #25] The dropdown had no id (so no <label for>), no `required`
// and no link to its error message; the error <p> had no id to point at.
// /**
//  * Print a dropdown whose options come from the allow-list, keeping the chosen value.
//  */
// function bloom_intake_select( string $name, array $options, string $current ): void {
// 	echo '<select name="' . esc_attr( $name ) . '">';
// 	foreach ( $options as $value => $label ) {
// 		echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
// 	}
// 	echo '</select>';
// }
//
// /**
//  * Print the error message for one field, if there is one.
//  */
// function bloom_intake_field_error( array $errors, string $field ): void {
// 	if ( isset( $errors[ $field ] ) ) {
// 		echo '<p class="bloom-field-error">' . esc_html( $errors[ $field ] ) . '</p>';
// 	}
// }
// Shariful [FIX #9] END

// Shariful [FIX #25] START — accessible versions of the form helpers.

/**
 * Print a dropdown whose options come from the allow-list, keeping the chosen value.
 * The id is "bloom-intake-{field}", matching its <label for>.
 *
 * @param string $name     Field name attribute.
 * @param array  $options  Stored value => visible label.
 * @param string $current  Selected value.
 * @param array  $errors   Validation errors (field => message).
 * @param string $field    Field key, used for the id and the error link.
 * @param bool   $required    Whether to mark the dropdown as required.
 * @param string $placeholder Optional empty first option, e.g. "Choose funding type" (FIX #30).
 */
// [ORIGINAL, superseded by FIX #30] function bloom_intake_select( string $name, array $options, string $current, array $errors = array(), string $field = '', bool $required = true ): void {
// Shariful [FIX #30] START — optional $placeholder: an empty first option ("Choose …") so nothing is pre-selected.
function bloom_intake_select( string $name, array $options, string $current, array $errors = array(), string $field = '', bool $required = true, string $placeholder = '' ): void {
// Shariful [FIX #30] END
	$field = '' !== $field ? $field : $name;
	echo '<select id="' . esc_attr( 'bloom-intake-' . $field ) . '" name="' . esc_attr( $name ) . '"' . ( $required ? ' required' : '' );
	bloom_intake_aria( $errors, $field );
	echo '>';
	// Shariful [FIX #30] START
	if ( '' !== $placeholder ) {
		echo '<option value=""' . selected( $current, '', false ) . '>' . esc_html( $placeholder ) . '</option>';
	}
	// Shariful [FIX #30] END
	foreach ( $options as $value => $label ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}

/**
 * Print aria-describedby (hint and/or error) and aria-invalid for a field, so a screen reader reads
 * the hint and the error message together with the label when the field gets focus.
 *
 * @param array  $errors  Validation errors.
 * @param string $field   Field key.
 * @param string $hint_id Optional id of a hint paragraph.
 */
function bloom_intake_aria( array $errors, string $field, string $hint_id = '' ): void {
	$describedby = array_filter( array( $hint_id, isset( $errors[ $field ] ) ? 'bloom-intake-' . $field . '-error' : '' ) );
	if ( $describedby ) {
		echo ' aria-describedby="' . esc_attr( implode( ' ', $describedby ) ) . '"';
	}
	if ( isset( $errors[ $field ] ) ) {
		echo ' aria-invalid="true"';
	}
}

/**
 * Print the error message for one field, if there is one. The id lets the field point at it.
 */
function bloom_intake_field_error( array $errors, string $field ): void {
	if ( isset( $errors[ $field ] ) ) {
		echo '<p class="bloom-field-error" id="' . esc_attr( 'bloom-intake-' . $field . '-error' ) . '">' . esc_html( $errors[ $field ] ) . '</p>';
	}
}
// Shariful [FIX #25] END
// [ORIGINAL] Shortcode callbacks must RETURN their HTML. bloom_form() echoes it, so it was printed
// the moment WordPress processed the shortcode — before the theme had output the header or the
// page heading (with block themes, before <!DOCTYPE html> itself).
// add_shortcode( 'bloom_intake', 'bloom_form' );

// Shariful [FIX #11] START — capture bloom_intake_render_form()'s output and return it, so WordPress places the
// form exactly where [bloom_intake] sits in the page content.
function bloom_intake_shortcode(): string {
	// Shariful [FIX #14] START — fallback for places bloom_intake_enqueue_assets() can't see in advance (a widget,
	// a template, another post type's field). Enqueueing twice is harmless; WordPress dedupes.
	wp_enqueue_style( 'bloom-intake' );
	// Shariful [FIX #14] END
	wp_enqueue_script( 'bloom-intake' ); // Shariful [FIX #30] — same fallback for the script (printed in the footer).

	ob_start();
	// [ORIGINAL, superseded by FIX #20] Called the old name.
	// bloom_form();
	// Shariful [FIX #20] START — prefixed name.
	bloom_intake_render_form();
	// Shariful [FIX #20] END
	return (string) ob_get_clean();
}
add_shortcode( 'bloom_intake', 'bloom_intake_shortcode' );
// Shariful [FIX #11] END


/* -------------------------------------------------------------------------
 * Handle submission
 * ---------------------------------------------------------------------- */

// Shariful [FIX #1] START — helper used by the SQL injection fix below.
/**
 * Read a single POST field as an unslashed string.
 *
 * Returns '' when the field is missing or is not a string (e.g. `name[]=x`), so the
 * sanitize_* functions never receive an array, which would raise a TypeError on PHP 8.
 */
function bloom_intake_post_string( string $key ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- bloom_intake_handle_form() verifies the nonce before using any field (FIX #9).
	if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the caller.
	return wp_unslash( $_POST[ $key ] );
}
// Shariful [FIX #1] END

// [ORIGINAL] Generic, unprefixed name: if any other plugin or theme declares the same function, PHP stops with a fatal "Cannot redeclare" error and takes the site down.
// function handle_form() {
// Shariful [FIX #20] START — prefixed name (body unchanged).
function bloom_intake_handle_form() {
// Shariful [FIX #20] END
	// [ORIGINAL] Pulled the hard-coded token in from a global variable.
	// global $wpdb, $hubspot_token;

	// Shariful [FIX #4] START — read the token from configuration instead of a global.
	global $wpdb;
	// The token is read where it is used: bloom_intake_hubspot_sync() (see FIX #7).
	// Shariful [FIX #4] END

	// [ORIGINAL] Only checked for the submit button's field, on every request.
	// if ( ! isset( $_POST['bloom_submit'] ) ) {
	// 	return;
	// }

	// Shariful [FIX #17] START — bail out immediately unless this is a POST of our form, so normal
	// page views (GET/HEAD) do no work at all.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only detects our form; the nonce is verified below (FIX #9).
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['bloom_submit'] ) ) {
		return;
	}
	// Shariful [FIX #17] END

	// Shariful [FIX #9] START — CSRF protection: only accept submissions that carry a valid nonce
	// from our own form. Checked before any input is used.
	if ( ! wp_verify_nonce( bloom_intake_post_string( 'bloom_intake_nonce' ), 'bloom_intake_submit' ) ) {
		bloom_intake_form_state(
			array(
				'errors' => array( 'form' => __( 'Your session expired. Please check your details and send the form again.', 'bloom-intake' ) ),
				'values' => array(),
			)
		);
		return;
	}
	// Shariful [FIX #9] END

	// Shariful [FIX #27] START — honeypot. A person never sees the "website" field, so any value
	// means a bot. Pretend it worked (same redirect as a real enquiry, so the bot learns nothing)
	// but save nothing, email nobody and send nothing to HubSpot.
	if ( '' !== bloom_intake_post_string( 'bloom_website' ) ) {
		/**
		 * Fires when a submission is dropped as spam (e.g. to count or log it).
		 */
		do_action( 'bloom_intake_spam_blocked' );
		wp_safe_redirect( add_query_arg( 'bloom_sent', '1', wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_safe_redirect() sanitises and validates the target.
		exit;
	}
	// Shariful [FIX #27] END

	$table = $wpdb->prefix . 'bloom_enquiries';

	// [ORIGINAL] SQL injection: raw $_POST values were concatenated straight into the query.
	// $wpdb->query(
	// 	"INSERT INTO $table (name, email, phone, postcode, funding_status, funding_type, call_time)
	// 	 VALUES ('" . $_POST['name'] . "', '" . $_POST['email'] . "', '" . $_POST['phone'] . "',
	// 	 '" . $_POST['postcode'] . "', '" . $_POST['funding_status'] . "', '" . $_POST['funding_type'] . "',
	// 	 '" . $_POST['call_time'] . "')"
	// );

	// Shariful [FIX #1] START — sanitise every field, then insert with a prepared statement.
	// (Form fields carry a "bloom_" prefix since FIX #9: a field called "name" collides with
	// WordPress's reserved "name" query var, which WP also reads from POST → 404 on re-display.)
	$data = array(
		'name'           => sanitize_text_field( bloom_intake_post_string( 'bloom_name' ) ),
		'email'          => sanitize_email( bloom_intake_post_string( 'bloom_email' ) ),
		'phone'          => sanitize_text_field( bloom_intake_post_string( 'bloom_phone' ) ),
		'postcode'       => sanitize_text_field( bloom_intake_post_string( 'bloom_postcode' ) ),
		'funding_status' => sanitize_text_field( bloom_intake_post_string( 'bloom_funding_status' ) ),
		'funding_type'   => sanitize_text_field( bloom_intake_post_string( 'bloom_funding_type' ) ),
		'call_time'      => sanitize_text_field( bloom_intake_post_string( 'bloom_call_time' ) ),
	);
	// Shariful [FIX #1] END

	// Shariful [FIX #30] START — Funding type only applies when Funding status is "Approved".
	// Whatever the browser sent (JS off, an old cached page, a forged request), it is discarded
	// for any other status, so it is never validated, saved, emailed or synced.
	if ( 'Approved' !== $data['funding_status'] ) {
		$data['funding_type'] = '';
	}
	// Shariful [FIX #30] END

	// Shariful [FIX #9] START — server-side validation. Nothing is saved, emailed or sent to
	// HubSpot unless every field passes; on failure the form is shown again with messages
	// and the visitor's input (so they don't have to retype everything).
	$consent = '' !== bloom_intake_post_string( 'bloom_consent' );
	$errors  = bloom_intake_validate( $data, $consent );
	if ( $errors ) {
		// Re-read each field with sanitize_text_field() rather than reusing $data: sanitize_email()
		// empties a mistyped address, and the visitor should see what they typed so they can fix it.
		$values = array();
		foreach ( array_keys( $data ) as $field ) {
			$values[ $field ] = sanitize_text_field( bloom_intake_post_string( 'bloom_' . $field ) );
		}
		$values['consent'] = $consent;

		bloom_intake_form_state(
			array(
				'errors' => $errors,
				'values' => $values,
			)
		);
		return;
	}
	// Shariful [FIX #9] END

	// Shariful [FIX #12] START — store one consistent format (+61XXXXXXXXX) however it was typed,
	// so the admin list, team email, CSV and HubSpot all show the same, dialable number.
	// Validation above guarantees this returns a non-empty value.
	$data['phone'] = bloom_intake_normalise_phone( $data['phone'] );
	// Shariful [FIX #12] END

	// Shariful [FIX #1] START (continued)
	// $wpdb->insert() escapes every value through prepared placeholders, so input can never
	// change the SQL statement itself.
	// [ORIGINAL, superseded by FIX #28] created_at was left to the column default (MySQL
	// CURRENT_TIMESTAMP), i.e. whatever timezone the database server happens to use.
	// $wpdb->insert( $table, $data, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
	// Shariful [FIX #1] END

	// Shariful [FIX #28] START — set the time from WordPress, in UTC, so it never depends on the
	// database server's clock settings. It is shown in the site's timezone (Settings → General)
	// by bloom_intake_format_date(). UTC is how WordPress itself stores dates (post_date_gmt), it
	// survives daylight-saving changes and timezone-setting changes, and it matches the rows saved
	// before this fix on a UTC database server.
	$wpdb->insert(
		$table,
		array_merge( $data, array( 'created_at' => current_time( 'mysql', true ) ) ),
		array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
	);
	// Shariful [FIX #28] END

	// [ORIGINAL] HubSpot was called inside the visitor's request (up to 30 s), and any non-201
	// answer killed the page with wp_die(), showing HubSpot's raw error body to the client.
	// The team email below was never reached, so nobody knew the enquiry existed.
	// // Send to HubSpot
	// $response = wp_remote_post(
	// 	'https://api.hubapi.com/crm/v3/objects/contacts',
	// 	array(
	// 		'timeout' => 30,
	// 		'headers' => array(
	// 			'Authorization' => 'Bearer ' . $hubspot_token,
	// 			'Content-Type'  => 'application/json',
	// 		),
	// 		'body'    => json_encode(
	// 			array(
	// 				'properties' => array(
	// 					'email'     => $_POST['email'],
	// 					'firstname' => $_POST['name'],
	// 					'phone'     => $_POST['phone'],
	// 				),
	// 			)
	// 		),
	// 	)
	// );
	//
	// if ( wp_remote_retrieve_response_code( $response ) != 201 ) {
	// 	wp_die( 'Something went wrong. HubSpot error: ' . wp_remote_retrieve_body( $response ) );
	// }

	// Shariful [FIX #7] START — the enquiry is already saved above. Hand HubSpot to a background
	// job, so an outage can never block, break or lose the client's submission.
	if ( $wpdb->insert_id ) {
		bloom_intake_queue_hubspot_sync( (int) $wpdb->insert_id );
	} else {
		error_log( 'Bloom Intake: enquiry could not be saved: ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	// Shariful [FIX #7] END

	// [ORIGINAL] PHP mail() goes straight to the server's sendmail and skips WordPress's mailer,
	// so SMTP plugins (which hook into wp_mail/PHPMailer) never saw these emails.
	// // Notify the team
	// mail( BLOOM_NOTIFY_EMAIL, 'New enquiry', 'New enquiry from ' . $_POST['name'] );

	// Shariful [FIX #8] START — send through wp_mail() so the site's SMTP plugin delivers it.
	bloom_intake_notify_team( $data );
	// Shariful [FIX #8] END

	// [ORIGINAL] Put the client's name in the URL (personal data in browser history, server logs
	// and analytics) and fed the reflected XSS above. "name" is also a reserved WordPress query
	// var, so the thank-you page itself returned a 404.
	// header( 'Location: ' . $_SERVER['HTTP_REFERER'] . '?sent=1&name=' . $_POST['name'] );

	// Shariful [FIX #10] START — only a flag in the URL, no personal data. (How the redirect URL is
	// built — referer handling, wp_safe_redirect — is fixed separately in FIX #15.)
	// [ORIGINAL, superseded by FIX #15] Built the target from the raw Referer header, which the
	// client controls or omits: "?" was appended even when the URL already had a query string
	// (/get-started/?utm_source=fb?bloom_sent=1), a missing Referer sent the visitor to
	// "?bloom_sent=1" with no host, and header() let a forged Referer redirect off-site.
	// header( 'Location: ' . $_SERVER['HTTP_REFERER'] . '?bloom_sent=1' );
	// Shariful [FIX #10] END

	// Shariful [FIX #15] START — the form posts back to its own page (no action attribute), so the
	// request URI IS the form page: no need to trust the Referer at all. add_query_arg() adds the
	// flag correctly whether or not a query string exists, and wp_safe_redirect() only allows
	// this site's host (anything else falls back to the admin URL) and sends a proper 302.
	wp_safe_redirect( add_query_arg( 'bloom_sent', '1', wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_safe_redirect() sanitises and validates the target.
	// Shariful [FIX #15] END
	exit;
}

// Shariful [FIX #8] START — team notification via wp_mail().

/**
 * Email the Bloom team about a new enquiry.
 *
 * Uses wp_mail(), so whatever mail setup the site has (SMTP plugin, transactional email
 * service) is respected. The recipient can be changed without editing the plugin:
 *     add_filter( 'bloom_intake_notify_email', fn() => 'team@example.com' );
 *
 * @param array $data Sanitised enquiry fields.
 * @return bool Whether WordPress accepted the email for delivery.
 */
function bloom_intake_notify_team( array $data ): bool {
	$to = apply_filters( 'bloom_intake_notify_email', BLOOM_NOTIFY_EMAIL );

	/* translators: %s: client's name. */
	$subject = sprintf( __( 'New enquiry from %s', 'bloom-intake' ), $data['name'] );

	// Plain-text body (wp_mail's default), so no HTML escaping is needed; the team gets
	// everything needed to call back without logging in.
	$body = implode(
		"\n",
		array(
			__( 'A new enquiry was submitted on the website.', 'bloom-intake' ),
			'',
			__( 'Name:', 'bloom-intake' ) . ' ' . $data['name'],
			__( 'Email:', 'bloom-intake' ) . ' ' . $data['email'],
			__( 'Phone:', 'bloom-intake' ) . ' ' . $data['phone'],
			__( 'Postcode:', 'bloom-intake' ) . ' ' . $data['postcode'],
			__( 'Funding status:', 'bloom-intake' ) . ' ' . $data['funding_status'],
			__( 'Funding type:', 'bloom-intake' ) . ' ' . $data['funding_type'],
			__( 'Best time to call:', 'bloom-intake' ) . ' ' . $data['call_time'],
			'',
			__( 'All enquiries:', 'bloom-intake' ) . ' ' . admin_url( 'admin.php?page=bloom-enquiries' ),
		)
	);

	// Reply-To lets the team answer the client directly. The address has been through
	// sanitize_email(), so it cannot carry extra header lines.
	$headers = array();
	if ( is_email( $data['email'] ) ) {
		$headers[] = 'Reply-To: ' . $data['email'];
	}

	$sent = wp_mail( $to, $subject, $body, $headers );
	if ( ! $sent ) {
		error_log( 'Bloom Intake: new-enquiry email could not be sent to ' . $to ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	return $sent;
}
// Shariful [FIX #8] END

// Shariful [FIX #16] START — HubSpot keeps first and last name separately.

/**
 * Split a full name into [ first, last ]: the last word is the surname, everything before it
 * the first name(s) — "Mary Anne Smith" → [ "Mary Anne", "Smith" ]. A single word becomes the
 * first name with an empty surname. (The form has one "Full name" field, so this is a best
 * effort; multi-word surnames like "van der Berg" can be corrected in HubSpot.)
 *
 * @return string[] Two strings: first name, last name.
 */
function bloom_intake_split_name( string $full_name ): array {
	$parts = preg_split( '/\s+/', trim( $full_name ), -1, PREG_SPLIT_NO_EMPTY );
	if ( count( $parts ) < 2 ) {
		return array( $parts[0] ?? '', '' );
	}
	$last = array_pop( $parts );
	return array( implode( ' ', $parts ), $last );
}
// Shariful [FIX #16] END

// Shariful [FIX #7] START — background HubSpot sync with retries (runs on WP-Cron).

/**
 * Schedule the HubSpot sync for a saved enquiry to run as soon as WP-Cron next fires.
 */
function bloom_intake_queue_hubspot_sync( int $enquiry_id ): void {
	wp_schedule_single_event( time(), 'bloom_intake_hubspot_sync', array( $enquiry_id, 1 ) );
}

/**
 * Send one saved enquiry to HubSpot. Temporary failures (network error, 429 rate limit,
 * 5xx outage) are retried with back-off; permanent ones (other 4xx) are logged, not retried.
 *
 * @param int $enquiry_id Row ID in the enquiries table.
 * @param int $attempt    1 for the first try.
 */
function bloom_intake_hubspot_sync( $enquiry_id, $attempt = 1 ): void {
	global $wpdb;
	$enquiry_id = (int) $enquiry_id;
	$attempt    = (int) $attempt;

	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}bloom_enquiries WHERE id = %d", $enquiry_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	);
	if ( ! $row ) {
		return; // Enquiry deleted in the meantime: nothing to sync.
	}

	$token = bloom_intake_hubspot_token();
	if ( '' === $token ) {
		error_log( "Bloom Intake: HubSpot token not configured; enquiry #{$enquiry_id} not synced." ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return;
	}

	// [ORIGINAL, superseded by FIX #16] "Create contact" only: a returning client's email already
	// exists in HubSpot, so this got 409 Conflict and their new enquiry never reached the CRM.
	// The whole name went into firstname.
	// $response = wp_remote_post(
	// 	'https://api.hubapi.com/crm/v3/objects/contacts',
	// 	array(
	// 		'timeout' => 15, // Runs in the background now, but still don't hang a cron worker.
	// 		'headers' => array(
	// 			'Authorization' => 'Bearer ' . $token,
	// 			'Content-Type'  => 'application/json',
	// 		),
	// 		'body'    => wp_json_encode(
	// 			array(
	// 				'properties' => array(
	// 					'email'     => $row->email,
	// 					'firstname' => $row->name,
	// 					'phone'     => $row->phone,
	// 				),
	// 			)
	// 		),
	// 	)
	// );
	//
	// $code = (int) wp_remote_retrieve_response_code( $response ); // 0 when the request itself failed.
	// if ( 201 === $code ) {
	// 	return; // Created.
	// }

	// Shariful [FIX #16] START — create OR update the contact, matched by email (HubSpot upsert),
	// so new and returning clients both sync. One request, no "search then create" race.
	list( $first_name, $last_name ) = bloom_intake_split_name( $row->name );

	$response = wp_remote_post(
		'https://api.hubapi.com/crm/v3/objects/contacts/batch/upsert',
		array(
			'timeout' => 15, // Runs in the background, but still don't hang a cron worker.
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'inputs' => array(
						array(
							'idProperty' => 'email',      // Match on email…
							'id'         => $row->email,  // …this one.
							'properties' => array(
								'email'     => $row->email,
								'firstname' => $first_name,
								'lastname'  => $last_name,
								'phone'     => $row->phone, // +61 format since FIX #12.
								'zip'       => (string) $row->postcode,
							),
						),
					),
				)
			),
		)
	);

	$code = (int) wp_remote_retrieve_response_code( $response ); // 0 when the request itself failed.
	if ( 200 === $code ) {
		return; // Created or updated (status COMPLETE).
	}
	// Shariful [FIX #16] END

	$reason    = is_wp_error( $response ) ? $response->get_error_message() : "HTTP {$code}";
	// Shariful [FIX #16] START — add HubSpot's own explanation to the log (e.g. invalid property),
	// so a permanent failure can be diagnosed. Only the message field, capped, not the whole body.
	if ( ! is_wp_error( $response ) ) {
		$api_error = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $api_error ) && ! empty( $api_error['message'] ) ) {
			$reason .= ': ' . substr( (string) $api_error['message'], 0, 200 );
		}
	}
	// Shariful [FIX #16] END
	$retryable = is_wp_error( $response ) || 429 === $code || $code >= 500;

	// Delay before the next attempt: 1 min, 5 min, 15 min, 1 h → 5 attempts in total.
	$backoff = array( 1 => MINUTE_IN_SECONDS, 2 => 5 * MINUTE_IN_SECONDS, 3 => 15 * MINUTE_IN_SECONDS, 4 => HOUR_IN_SECONDS );

	if ( $retryable && isset( $backoff[ $attempt ] ) ) {
		wp_schedule_single_event( time() + $backoff[ $attempt ], 'bloom_intake_hubspot_sync', array( $enquiry_id, $attempt + 1 ) );
		error_log( "Bloom Intake: HubSpot sync for enquiry #{$enquiry_id} failed on attempt {$attempt} ({$reason}); retry scheduled." ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return;
	}

	// Gave up: the enquiry is still safe in the database (and the team was emailed).
	error_log( "Bloom Intake: HubSpot sync for enquiry #{$enquiry_id} gave up after attempt {$attempt} ({$reason})." ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	/**
	 * Fires when an enquiry could not be sent to HubSpot, so a site can alert someone.
	 *
	 * @param int                     $enquiry_id Enquiry row ID.
	 * @param array|WP_Error          $response   Last HTTP response.
	 */
	do_action( 'bloom_intake_hubspot_sync_failed', $enquiry_id, $response );
}
add_action( 'bloom_intake_hubspot_sync', 'bloom_intake_hubspot_sync', 10, 2 );
// Shariful [FIX #7] END
// [ORIGINAL] Ran on `init`, i.e. on every request WordPress handles — front end, admin screens,
// AJAX, REST, cron — even though only a front-end POST of our own form needs it.
// add_action( 'init', 'handle_form' );

// Shariful [FIX #17] START — handle the form only on front-end page requests. template_redirect
// fires once per front-end page load, after the main query and before any output, so the handler
// can still redirect; it never runs for wp-admin, admin-ajax.php, the REST API or WP-Cron.
// [ORIGINAL, superseded by FIX #20] Hooked the old unprefixed name.
// add_action( 'template_redirect', 'handle_form' );
// Shariful [FIX #20] START — prefixed name.
add_action( 'template_redirect', 'bloom_intake_handle_form' );
// Shariful [FIX #20] END
// Shariful [FIX #17] END


/* -------------------------------------------------------------------------
 * Admin page: list enquiries
 * ---------------------------------------------------------------------- */

// [ORIGINAL] Prefix too generic ("bloom_" could be any Bloom theme/plugin).
// function bloom_admin_menu() {
// Shariful [FIX #20] START — prefixed name (body unchanged).
function bloom_intake_admin_menu() {
// Shariful [FIX #20] END
	// [ORIGINAL] 'read' is a capability every logged-in user has (even Subscribers), so anyone
	// with an account could open the list of clients' personal details.
	// add_menu_page( 'Enquiries', 'Enquiries', 'read', 'bloom-enquiries', 'bloom_admin_page' );

	// Shariful [FIX #5] START — only administrators (manage_options) get the menu and the page.
	// [ORIGINAL, superseded by FIX #20] Pointed at the old page callback name.
	// add_menu_page( 'Enquiries', 'Enquiries', 'manage_options', 'bloom-enquiries', 'bloom_admin_page' );
	// Shariful [FIX #20] START — prefixed name (menu slug unchanged, so admin URLs stay the same).
	// [ORIGINAL, superseded by FIX #23] Page and menu titles hard-coded in English.
	// add_menu_page( 'Enquiries', 'Enquiries', 'manage_options', 'bloom-enquiries', 'bloom_intake_admin_page' );
	// Shariful [FIX #23] START — translatable.
	add_menu_page( __( 'Enquiries', 'bloom-intake' ), __( 'Enquiries', 'bloom-intake' ), 'manage_options', 'bloom-enquiries', 'bloom_intake_admin_page' );
	// Shariful [FIX #23] END
	// Shariful [FIX #20] END
	// Shariful [FIX #5] END
}
// [ORIGINAL] Hooked the old name.
// add_action( 'admin_menu', 'bloom_admin_menu' );
// Shariful [FIX #20] START — prefixed name.
add_action( 'admin_menu', 'bloom_intake_admin_menu' );
// Shariful [FIX #20] END

// [ORIGINAL] Prefix too generic ("bloom_" could be any Bloom theme/plugin).
// function bloom_admin_page() {
// Shariful [FIX #20] START — prefixed name (body unchanged).
function bloom_intake_admin_page() {
// Shariful [FIX #20] END
	// Shariful [FIX #5] START — defence in depth: re-check inside the callback, so the data stays
	// protected even if the page is ever registered elsewhere or with a different capability.
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to view enquiries.', 'bloom-intake' ), 403 );
	}
	// Shariful [FIX #5] END

	global $wpdb;
	$table = $wpdb->prefix . 'bloom_enquiries';

	// [ORIGINAL] SQL injection: the raw ?s= value was pasted into the query.
	// $search = isset( $_GET['s'] ) ? $_GET['s'] : '';
	// $rows   = $wpdb->get_results( "SELECT * FROM $table WHERE name LIKE '%$search%' ORDER BY id DESC" );

	// Shariful [FIX #6] START — sanitise the search term and run it through a prepared statement.
	// esc_like() escapes % and _ so they are matched literally instead of acting as wildcards;
	// prepare() then quotes the whole value, so it can never change the SQL.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search on an admin screen.
	$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	// [ORIGINAL, superseded by FIX #19] Loaded every matching row in one go, with no LIMIT.
	// $rows   = $wpdb->get_results(
	// 	$wpdb->prepare(
	// 		"SELECT * FROM {$table} WHERE name LIKE %s ORDER BY id DESC",
	// 		'%' . $wpdb->esc_like( $search ) . '%'
	// 	)
	// );
	// Shariful [FIX #6] END

	// Shariful [FIX #19] START — paginate: count the matches, then fetch one page of rows only.
	$like = '%' . $wpdb->esc_like( $search ) . '%';

	/**
	 * Number of enquiries shown per admin page.
	 *
	 * @param int $per_page Default 20.
	 */
	$per_page = max( 1, (int) apply_filters( 'bloom_intake_admin_per_page', 20 ) );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix + a constant string.
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE name LIKE %s", $like ) );

	$total_pages = max( 1, (int) ceil( $total / $per_page ) );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page number.
	$paged  = min( $total_pages, max( 1, absint( $_GET['paged'] ?? 1 ) ) ); // Out-of-range pages show the last page.
	$offset = ( $paged - 1 ) * $per_page;

	// Only the columns the table shows; LIMIT/OFFSET keeps memory and query time flat as the table grows.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT name, email, phone, funding_status, funding_type, created_at FROM {$table} WHERE name LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
			$like,
			$per_page,
			$offset
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// Standard WordPress admin pagination links; add_query_arg() on the current URL keeps ?page= and ?s=.
	$pagination = paginate_links(
		array(
			'base'      => add_query_arg( 'paged', '%#%' ),
			'format'    => '',
			'current'   => $paged,
			'total'     => $total_pages,
			'prev_text' => __( '&laquo; Previous', 'bloom-intake' ),
			'next_text' => __( 'Next &raquo;', 'bloom-intake' ),
		)
	);
	/* translators: %s: number of enquiries. */
	$count_text = sprintf( _n( '%s enquiry', '%s enquiries', $total, 'bloom-intake' ), number_format_i18n( $total ) );
	$tablenav   = '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( $count_text ) . '</span> '
		. ( $pagination ? '<span class="pagination-links">' . $pagination . '</span>' : '' ) // paginate_links() escapes its URLs.
		. '</div><br class="clear"></div>';
	// Shariful [FIX #19] END

	// [ORIGINAL] Heading hard-coded in English.
	// echo '<div class="wrap"><h1>Enquiries</h1>';
	// Shariful [FIX #23] START — translatable.
	echo '<div class="wrap"><h1>' . esc_html__( 'Enquiries', 'bloom-intake' ) . '</h1>';
	// Shariful [FIX #23] END
	// [ORIGINAL] Reflected XSS: the search term was echoed back into the value attribute unescaped.
	// echo '<form><input type="hidden" name="page" value="bloom-enquiries"><input name="s" value="' . $search . '"> <button>Search</button></form>';

	// Shariful [FIX #6] START — escape the term for an HTML attribute before echoing it back.
	// [ORIGINAL, superseded by FIX #23] Button text hard-coded in English.
	// echo '<form><input type="hidden" name="page" value="bloom-enquiries"><input name="s" value="' . esc_attr( $search ) . '"> <button>Search</button></form>';
	// Shariful [FIX #23] START — translatable.
	// [ORIGINAL, superseded by FIX #25] The search box had no label (screen readers announced just "edit text").
	// echo '<form><input type="hidden" name="page" value="bloom-enquiries"><input name="s" value="' . esc_attr( $search ) . '"> <button>' . esc_html__( 'Search', 'bloom-intake' ) . '</button></form>';
	// Shariful [FIX #23] END

	// Shariful [FIX #25] START — labelled search box (label visually hidden with WP's screen-reader-text class).
	echo '<form><input type="hidden" name="page" value="bloom-enquiries">'
		. '<label class="screen-reader-text" for="bloom-intake-search">' . esc_html__( 'Search enquiries by name', 'bloom-intake' ) . '</label>'
		. '<input type="search" id="bloom-intake-search" name="s" value="' . esc_attr( $search ) . '"> <button class="button">' . esc_html__( 'Search', 'bloom-intake' ) . '</button></form>';
	// Shariful [FIX #25] END
	// Shariful [FIX #6] END
	// [ORIGINAL] Public front-end URL with no nonce — anyone could open it.
	// echo '<a href="' . home_url( '?bloom_export=1' ) . '">Export CSV</a>';

	// Shariful [FIX #2] START — link to the protected admin-post.php handler, signed with a nonce.
	$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=bloom_intake_export' ), 'bloom_intake_export' );
	// [ORIGINAL, superseded by FIX #23] Link text hard-coded in English.
	// echo '<a href="' . esc_url( $export_url ) . '">Export CSV</a>';
	// Shariful [FIX #23] START — translatable.
	echo '<a href="' . esc_url( $export_url ) . '">' . esc_html__( 'Export CSV', 'bloom-intake' ) . '</a>';
	// Shariful [FIX #23] END
	// Shariful [FIX #2] END
	// [ORIGINAL, superseded by FIX #19] Table opened with no count, pagination or empty state.
	// echo '<table class="widefat"><tr><th>Name</th><th>Email</th><th>Phone</th><th>Funding</th><th>Date</th></tr>';

	// Shariful [FIX #19] START — count + page links above and below the table, and an empty state.
	echo $tablenav; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	// [ORIGINAL, superseded by FIX #23] Column headings hard-coded in English.
	// echo '<table class="widefat striped"><tr><th>Name</th><th>Email</th><th>Phone</th><th>Funding</th><th>Date</th></tr>';
	// Shariful [FIX #23] START — translatable.
	echo '<table class="widefat striped"><tr><th>' . esc_html__( 'Name', 'bloom-intake' ) . '</th><th>' . esc_html__( 'Email', 'bloom-intake' ) . '</th><th>' . esc_html__( 'Phone', 'bloom-intake' ) . '</th><th>' . esc_html__( 'Funding', 'bloom-intake' ) . '</th><th>' . esc_html__( 'Date', 'bloom-intake' ) . '</th></tr>';
	// Shariful [FIX #23] END
	if ( ! $rows ) {
		echo '<tr><td colspan="5">' . esc_html__( 'No enquiries found.', 'bloom-intake' ) . '</td></tr>';
	}
	// Shariful [FIX #19] END
	foreach ( $rows as $row ) {
		// [ORIGINAL] Stored XSS: visitor-submitted values were printed raw into the admin screen.
		// echo '<tr><td>' . $row->name . '</td><td>' . $row->email . '</td><td>' . $row->phone . '</td><td>' . $row->funding_status . ' / ' . $row->funding_type . '</td><td>' . $row->created_at . '</td></tr>';

		// Shariful [FIX #12] START — mark phone numbers the old int column damaged beyond repair,
		// so staff know to confirm them with the client (by email) instead of dialling a wrong number.
		$phone_cell = esc_html( $row->phone );
		if ( ! bloom_intake_phone_is_valid( $row->phone ) ) {
			$phone_cell .= ' <strong style="color:#b32d2e">' . esc_html__( '(incomplete — please confirm with client)', 'bloom-intake' ) . '</strong>';
		}
		// Shariful [FIX #12] END

		// Shariful [FIX #3] START — escape every value at output time. The data comes from the public
		// form, so it must be treated as untrusted even after sanitising on input.
		echo '<tr>'
			. '<td>' . esc_html( $row->name ) . '</td>'
			. '<td>' . esc_html( $row->email ) . '</td>'
			. '<td>' . $phone_cell . '</td>' // Escaped above (FIX #12).
			// [ORIGINAL, superseded by FIX #30] Always "status / type" — showed "Not yet assessed / " or a
			// meaningless "Support at Home" on old rows (the old form always submitted the first option).
			// . '<td>' . esc_html( $row->funding_status . ' / ' . $row->funding_type ) . '</td>'
			// Shariful [FIX #30] START
			. '<td>' . esc_html( bloom_intake_funding_label( (string) $row->funding_status, (string) $row->funding_type ) ) . '</td>'
			// Shariful [FIX #30] END
			// [ORIGINAL, superseded by FIX #28] Raw database value, in the DB server's timezone.
			// . '<td>' . esc_html( $row->created_at ) . '</td>'
			// Shariful [FIX #28] START — shown in the site's timezone and date/time format.
			. '<td>' . esc_html( bloom_intake_format_date( (string) $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td>'
			// Shariful [FIX #28] END
			. '</tr>';
		// Shariful [FIX #3] END
	}
	// [ORIGINAL, superseded by FIX #19]
	// echo '</table></div>';

	// Shariful [FIX #19] START
	echo '</table>';
	echo $tablenav; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	echo '</div>';
	// Shariful [FIX #19] END
}


/* -------------------------------------------------------------------------
 * CSV export
 * ---------------------------------------------------------------------- */

// [ORIGINAL] Prefix too generic ("bloom_" could be any Bloom theme/plugin).
// function bloom_export() {
// Shariful [FIX #20] START — prefixed name (body unchanged).
function bloom_intake_export() {
// Shariful [FIX #20] END
	// [ORIGINAL] The only check was whether the query var existed — no login, no capability, no nonce.
	// if ( ! isset( $_GET['bloom_export'] ) ) {
	// 	return;
	// }

	// Shariful [FIX #2] START — only administrators, and only via a link generated for them (nonce).
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to export enquiries.', 'bloom-intake' ), 403 );
	}
	check_admin_referer( 'bloom_intake_export' ); // Verifies the nonce; dies with 403 on failure (blocks CSRF-style link tricks).
	// Shariful [FIX #2] END

	// [ORIGINAL] No header row (the team had to guess which column was which), SELECT * in no set
	// order, and values written raw: a "name" like =HYPERLINK(...) or @SUM(...) runs as a formula
	// when the file is opened in Excel/Sheets (CSV injection), on the admin's own computer.
	// global $wpdb;
	// $rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}bloom_enquiries", ARRAY_A );
	//
	// header( 'Content-Type: text/csv' );
	// header( 'Content-Disposition: attachment; filename=enquiries.csv' );
	// $out = fopen( 'php://output', 'w' );
	// foreach ( $rows as $row ) {
	// 	fputcsv( $out, $row );
	// }
	// exit;

	// Shariful [FIX #18] START — header row, fixed column order, formula-safe cells.
	global $wpdb;

	// Column => header label. The same list drives the SELECT and the header, so they can't drift apart.
	$columns = array(
		'id'             => __( 'ID', 'bloom-intake' ),
		'created_at'     => __( 'Received', 'bloom-intake' ),
		'name'           => __( 'Name', 'bloom-intake' ),
		'email'          => __( 'Email', 'bloom-intake' ),
		'phone'          => __( 'Phone', 'bloom-intake' ),
		'postcode'       => __( 'Postcode', 'bloom-intake' ),
		'funding_status' => __( 'Funding status', 'bloom-intake' ),
		'funding_type'   => __( 'Funding type', 'bloom-intake' ),
		'call_time'      => __( 'Best time to call', 'bloom-intake' ),
	);

	// Column names come from the fixed list above, never from the request.
	$rows = $wpdb->get_results( 'SELECT ' . implode( ', ', array_keys( $columns ) ) . " FROM {$wpdb->prefix}bloom_enquiries ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- no user input in the query.

	nocache_headers(); // Personal data: don't let browsers or proxies cache the file.
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="bloom-enquiries-' . wp_date( 'Y-m-d' ) . '.csv"' );
	header( 'X-Content-Type-Options: nosniff' );

	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel shows names like "Zoë" or "O’Brien" correctly.

	// Empty $escape = standard RFC 4180 quoting (and avoids the PHP 8.4 deprecation of the default).
	fputcsv( $out, array_values( $columns ), ',', '"', '' );
	foreach ( $rows as $row ) {
		// Shariful [FIX #28] START — "Received" in the site's timezone, in a sortable format.
		$row['created_at'] = bloom_intake_format_date( (string) $row['created_at'], 'Y-m-d H:i' );
		// Shariful [FIX #28] END
		// Shariful [FIX #30] START — Funding type only for Approved (legacy rows carry a meaningless default).
		if ( 'Approved' !== $row['funding_status'] ) {
			$row['funding_type'] = '';
		}
		// Shariful [FIX #30] END
		fputcsv( $out, array_map( 'bloom_intake_csv_cell', array_values( $row ) ), ',', '"', '' );
	}
	fclose( $out );
	exit;
	// Shariful [FIX #18] END
}

// Shariful [FIX #30] START — funding summary for the admin list.
/**
 * "Approved — Private", or just the status when the type doesn't apply. Legacy rows saved before
 * FIX #30 have a funding type for every status (the old form always sent the first option), so the
 * type is only shown for Approved. The stored data is not changed.
 */
function bloom_intake_funding_label( string $status, string $type ): string {
	return ( 'Approved' === $status && '' !== $type ) ? $status . ' — ' . $type : $status;
}
// Shariful [FIX #30] END

// Shariful [FIX #28] START — dates in the site's timezone.
/**
 * Format a stored UTC datetime ("Y-m-d H:i:s") in the site's timezone.
 *
 * @param string $utc    Datetime from the database, in UTC.
 * @param string $format PHP date format.
 * @return string Formatted date, or '' if the value is empty or invalid.
 */
function bloom_intake_format_date( string $utc, string $format ): string {
	if ( '' === $utc || str_starts_with( $utc, '0000-00-00' ) ) {
		return '';
	}
	$date = date_create_immutable( $utc, new DateTimeZone( 'UTC' ) );
	return $date ? wp_date( $format, $date->getTimestamp() ) : '';
}
// Shariful [FIX #28] END

// Shariful [FIX #18] START — CSV injection protection.
/**
 * Make a value safe to open in a spreadsheet.
 *
 * Excel, LibreOffice and Google Sheets treat a cell starting with = + - @ (or a tab / carriage
 * return, which some apps strip first) as a formula. Prefixing a single quote makes it plain text
 * (OWASP "CSV Injection" guidance). Plain numbers, e.g. a phone stored as +61412345678, can't run
 * anything, so they're left untouched to keep the data clean.
 *
 * @param mixed $value Raw database value.
 * @return string
 */
function bloom_intake_csv_cell( $value ): string {
	$value = (string) $value;
	if ( '' === $value || preg_match( '/^[+-]?\d+(\.\d+)?$/', $value ) ) {
		return $value;
	}
	if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		return "'" . $value;
	}
	return $value;
}
// Shariful [FIX #18] END
// [ORIGINAL] Ran on every front-end and admin request for every visitor.
// add_action( 'init', 'bloom_export' );

// Shariful [FIX #2] START — admin-post.php only fires "admin_post_{action}" for logged-in users;
// there is deliberately no "admin_post_nopriv_" hook, so logged-out visitors can never reach it.
// [ORIGINAL, superseded by FIX #20] Hooked the old name.
// add_action( 'admin_post_bloom_intake_export', 'bloom_export' );
// Shariful [FIX #20] START — prefixed name.
add_action( 'admin_post_bloom_intake_export', 'bloom_intake_export' );
// Shariful [FIX #20] END
// Shariful [FIX #2] END
