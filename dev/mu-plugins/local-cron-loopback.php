<?php
/**
 * Plugin Name: Local dev – fix WP-Cron loopback inside Docker
 * Description: Development only. The site URL is http://localhost:8090 (the host's port), but inside
 *              the container Apache listens on port 80, so WP-Cron's self-request to :8090 fails and
 *              background jobs never run. This points the cron request at the container's own port.
 *              Not part of the deliverable plugin; production sites should use a real system cron.
 */

if ( 'local' !== wp_get_environment_type() ) {
	return;
}

add_filter(
	'cron_request',
	static function ( array $request ): array {
		$request['url'] = str_replace( home_url(), 'http://localhost', $request['url'] );
		return $request;
	}
);
