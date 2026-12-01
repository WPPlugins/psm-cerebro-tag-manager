<?php
/**
 * Uninstall: ask Google to forget a connection made with the owner's own
 * keys, then remove everything PSM Cerebro stored. A Connect Google sign in
 * is only deleted, never revoked (see PSMTM_Google::disconnect()).
 * Deactivating keeps it all; deleting removes it.
 *
 * Nothing in your Tag Manager container is touched. Tags a build created stay
 * there, named Cerebro, for you to keep or remove in Tag Manager.
 *
 * @package PSMTagManager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-psmtm-settings.php';
require_once __DIR__ . '/includes/class-psmtm-google.php';

/* Best effort, and never blocking: a network hiccup must not stop removal. */
PSMTM_Google::revoke();

delete_option( 'psmtm_settings' );
delete_transient( 'psmtm_live' );
delete_transient( 'psmtm_containers' );
delete_transient( 'psmtm_pods_google' );
