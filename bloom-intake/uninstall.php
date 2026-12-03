<?php
/**
 * Runs when the plugin is DELETED from Plugins → Installed Plugins (not on deactivation).
 *
 * [ORIGINAL] There was no uninstall routine: deleting the plugin left the enquiries table (clients'
 * names, emails, phones, funding details), its options and any queued HubSpot jobs behind forever.
 *
 * @package BloomIntake
 */

// Shariful [FIX #24] START — remove everything the plugin stored.

// WordPress defines WP_UNINSTALL_PLUGIN only when it is uninstalling this plugin, so the file does
// nothing if it is requested directly or included by mistake.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Safety valve: to delete the plugin but KEEP the enquiries (e.g. while switching to another form
// plugin), add this to wp-config.php first:  define( 'BLOOM_INTAKE_KEEP_DATA', true );
if ( defined( 'BLOOM_INTAKE_KEEP_DATA' ) && BLOOM_INTAKE_KEEP_DATA ) {
	return;
}

/**
 * Remove the plugin's data from the current site.
 */
function bloom_intake_uninstall_site(): void {
	global $wpdb;

	// The enquiries table. The name is $wpdb->prefix + a constant, so there is no user input here.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bloom_enquiries" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange

	// Options (FIX #13 schema version, FIX #12 one-off phone repair flag).
	delete_option( 'bloom_intake_db_version' );
	delete_option( 'bloom_intake_legacy_phones_repaired' );

	// Queued / retrying HubSpot sync jobs (FIX #7) — they would point at rows that no longer exist.
	wp_unschedule_hook( 'bloom_intake_hubspot_sync' );
}

if ( is_multisite() ) {
	// Network-wide delete: each site has its own table and options.
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
		switch_to_blog( $site_id );
		bloom_intake_uninstall_site();
		restore_current_blog();
	}
} else {
	bloom_intake_uninstall_site();
}
// Shariful [FIX #24] END
