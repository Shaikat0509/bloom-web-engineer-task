<?php
/**
 * Plugin Name: Bloom Intake Form
 * Description: New client intake form for Bloom Home Services. Saves enquiries and sends them to HubSpot.
 * Version: 1.0.0
 * Author: Previous Developer
 *
 * NOTE FOR CANDIDATES: This plugin was written by a previous developer and is live on the
 * Bloom website. The client says "it mostly works" but they have had complaints.
 * Your job: review it, fix it and improve it. See TASK-BRIEF in the brief document.
 */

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

define( 'BLOOM_NOTIFY_EMAIL', 'intake@bloomhomeservices.example' );


/* -------------------------------------------------------------------------
 * Database table
 * ---------------------------------------------------------------------- */

function create_table() {
	global $wpdb;
	$table = $wpdb->prefix . 'bloom_enquiries';

	$sql = "CREATE TABLE $table (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		name varchar(100) NOT NULL,
		email varchar(100) NOT NULL,
		phone int(11) NOT NULL,
		postcode varchar(10),
		funding_status varchar(50),
		funding_type varchar(50),
		call_time varchar(50),
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id)
	);";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}
add_action( 'init', 'create_table' );


/* -------------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------------- */

function bloom_assets() {
	wp_enqueue_script( 'jquery-cdn', 'https://code.jquery.com/jquery-1.12.4.min.js' );
	wp_enqueue_style( 'bloom-intake', plugin_dir_url( __FILE__ ) . 'bloom-intake.css' );
	wp_enqueue_script( 'bloom-intake', plugin_dir_url( __FILE__ ) . 'bloom-intake.js' );
}
add_action( 'wp_enqueue_scripts', 'bloom_assets' );


/* -------------------------------------------------------------------------
 * Shortcode: [bloom_intake]
 * ---------------------------------------------------------------------- */

function bloom_form() {
	if ( isset( $_GET['sent'] ) ) {
		echo '<div class="bloom-success">Thanks ' . $_GET['name'] . '! We will call you soon.</div>';
	}
	?>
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
	<?php
}
add_shortcode( 'bloom_intake', 'bloom_form' );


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
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce check is added in a later fix.
	if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the caller.
	return wp_unslash( $_POST[ $key ] );
}
// Shariful [FIX #1] END

function handle_form() {
	// [ORIGINAL] Pulled the hard-coded token in from a global variable.
	// global $wpdb, $hubspot_token;

	// Shariful [FIX #4] START — read the token from configuration instead of a global.
	global $wpdb;
	$hubspot_token = bloom_intake_hubspot_token();
	// Shariful [FIX #4] END

	if ( ! isset( $_POST['bloom_submit'] ) ) {
		return;
	}

	$table = $wpdb->prefix . 'bloom_enquiries';

	// [ORIGINAL] SQL injection: raw $_POST values were concatenated straight into the query.
	// $wpdb->query(
	// 	"INSERT INTO $table (name, email, phone, postcode, funding_status, funding_type, call_time)
	// 	 VALUES ('" . $_POST['name'] . "', '" . $_POST['email'] . "', '" . $_POST['phone'] . "',
	// 	 '" . $_POST['postcode'] . "', '" . $_POST['funding_status'] . "', '" . $_POST['funding_type'] . "',
	// 	 '" . $_POST['call_time'] . "')"
	// );

	// Shariful [FIX #1] START — sanitise every field, then insert with a prepared statement.
	$data = array(
		'name'           => sanitize_text_field( bloom_intake_post_string( 'name' ) ),
		'email'          => sanitize_email( bloom_intake_post_string( 'email' ) ),
		'phone'          => sanitize_text_field( bloom_intake_post_string( 'phone' ) ),
		'postcode'       => sanitize_text_field( bloom_intake_post_string( 'postcode' ) ),
		'funding_status' => sanitize_text_field( bloom_intake_post_string( 'funding_status' ) ),
		'funding_type'   => sanitize_text_field( bloom_intake_post_string( 'funding_type' ) ),
		'call_time'      => sanitize_text_field( bloom_intake_post_string( 'call_time' ) ),
	);

	// $wpdb->insert() escapes every value through prepared placeholders, so input can never
	// change the SQL statement itself.
	$wpdb->insert( $table, $data, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
	// Shariful [FIX #1] END

	// Send to HubSpot
	$response = wp_remote_post(
		'https://api.hubapi.com/crm/v3/objects/contacts',
		array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $hubspot_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => json_encode(
				array(
					'properties' => array(
						'email'     => $_POST['email'],
						'firstname' => $_POST['name'],
						'phone'     => $_POST['phone'],
					),
				)
			),
		)
	);

	if ( wp_remote_retrieve_response_code( $response ) != 201 ) {
		wp_die( 'Something went wrong. HubSpot error: ' . wp_remote_retrieve_body( $response ) );
	}

	// Notify the team
	mail( BLOOM_NOTIFY_EMAIL, 'New enquiry', 'New enquiry from ' . $_POST['name'] );

	header( 'Location: ' . $_SERVER['HTTP_REFERER'] . '?sent=1&name=' . $_POST['name'] );
	exit;
}
add_action( 'init', 'handle_form' );


/* -------------------------------------------------------------------------
 * Admin page: list enquiries
 * ---------------------------------------------------------------------- */

function bloom_admin_menu() {
	// [ORIGINAL] 'read' is a capability every logged-in user has (even Subscribers), so anyone
	// with an account could open the list of clients' personal details.
	// add_menu_page( 'Enquiries', 'Enquiries', 'read', 'bloom-enquiries', 'bloom_admin_page' );

	// Shariful [FIX #5] START — only administrators (manage_options) get the menu and the page.
	add_menu_page( 'Enquiries', 'Enquiries', 'manage_options', 'bloom-enquiries', 'bloom_admin_page' );
	// Shariful [FIX #5] END
}
add_action( 'admin_menu', 'bloom_admin_menu' );

function bloom_admin_page() {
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
	$rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE name LIKE %s ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is $wpdb->prefix + a constant string.
			'%' . $wpdb->esc_like( $search ) . '%'
		)
	);
	// Shariful [FIX #6] END

	echo '<div class="wrap"><h1>Enquiries</h1>';
	// [ORIGINAL] Reflected XSS: the search term was echoed back into the value attribute unescaped.
	// echo '<form><input type="hidden" name="page" value="bloom-enquiries"><input name="s" value="' . $search . '"> <button>Search</button></form>';

	// Shariful [FIX #6] START — escape the term for an HTML attribute before echoing it back.
	echo '<form><input type="hidden" name="page" value="bloom-enquiries"><input name="s" value="' . esc_attr( $search ) . '"> <button>Search</button></form>';
	// Shariful [FIX #6] END
	// [ORIGINAL] Public front-end URL with no nonce — anyone could open it.
	// echo '<a href="' . home_url( '?bloom_export=1' ) . '">Export CSV</a>';

	// Shariful [FIX #2] START — link to the protected admin-post.php handler, signed with a nonce.
	$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=bloom_intake_export' ), 'bloom_intake_export' );
	echo '<a href="' . esc_url( $export_url ) . '">Export CSV</a>';
	// Shariful [FIX #2] END
	echo '<table class="widefat"><tr><th>Name</th><th>Email</th><th>Phone</th><th>Funding</th><th>Date</th></tr>';
	foreach ( $rows as $row ) {
		// [ORIGINAL] Stored XSS: visitor-submitted values were printed raw into the admin screen.
		// echo '<tr><td>' . $row->name . '</td><td>' . $row->email . '</td><td>' . $row->phone . '</td><td>' . $row->funding_status . ' / ' . $row->funding_type . '</td><td>' . $row->created_at . '</td></tr>';

		// Shariful [FIX #3] START — escape every value at output time. The data comes from the public
		// form, so it must be treated as untrusted even after sanitising on input.
		echo '<tr>'
			. '<td>' . esc_html( $row->name ) . '</td>'
			. '<td>' . esc_html( $row->email ) . '</td>'
			. '<td>' . esc_html( $row->phone ) . '</td>'
			. '<td>' . esc_html( $row->funding_status . ' / ' . $row->funding_type ) . '</td>'
			. '<td>' . esc_html( $row->created_at ) . '</td>'
			. '</tr>';
		// Shariful [FIX #3] END
	}
	echo '</table></div>';
}


/* -------------------------------------------------------------------------
 * CSV export
 * ---------------------------------------------------------------------- */

function bloom_export() {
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

	global $wpdb;
	$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}bloom_enquiries", ARRAY_A );

	header( 'Content-Type: text/csv' );
	header( 'Content-Disposition: attachment; filename=enquiries.csv' );
	$out = fopen( 'php://output', 'w' );
	foreach ( $rows as $row ) {
		fputcsv( $out, $row );
	}
	exit;
}
// [ORIGINAL] Ran on every front-end and admin request for every visitor.
// add_action( 'init', 'bloom_export' );

// Shariful [FIX #2] START — admin-post.php only fires "admin_post_{action}" for logged-in users;
// there is deliberately no "admin_post_nopriv_" hook, so logged-out visitors can never reach it.
add_action( 'admin_post_bloom_intake_export', 'bloom_export' );
// Shariful [FIX #2] END
