<?php
// S'executa només quan s'esborra el plugin des de l'administració (no en desactivar-lo).
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'nls_sentiment' ); // phpcs:ignore
delete_option( 'nls_settings' );
delete_option( 'nls_db_version' );
