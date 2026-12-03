<?php
/**
 * Plugin Name: Local dev – route wp_mail() to Mailpit
 * Description: Development only. Sends all wp_mail() through the Mailpit container so emails
 *              can be inspected at http://localhost:8035. Not part of the deliverable plugin.
 */

if ( 'local' !== wp_get_environment_type() ) {
	return;
}

add_action(
	'phpmailer_init',
	static function ( $phpmailer ) {
		$phpmailer->isSMTP();
		$phpmailer->Host     = 'mailpit';
		$phpmailer->Port     = 1025;
		$phpmailer->SMTPAuth = false;
	}
);

// WordPress's default sender is wordpress@<site host>. Locally the host is "localhost", and
// "wordpress@localhost" fails WordPress's email validation (no dot in the domain), so every
// wp_mail() call is rejected. A real site has a proper domain (or its SMTP plugin sets From).
add_filter(
	'wp_mail_from',
	static function ( string $from ): string {
		return 'wordpress@localhost' === $from ? 'wordpress@bloom.test' : $from;
	}
);
