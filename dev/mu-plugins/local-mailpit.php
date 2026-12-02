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
