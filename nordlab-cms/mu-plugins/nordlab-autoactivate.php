<?php
/**
 * Plugin Name: NordLab · Activació automàtica
 * Description: Garanteix que el plugin NordLab Sentiment de la imatge Docker estigui sempre activat.
 *
 * Els "must-use plugins" (wp-content/mu-plugins) WordPress els carrega sempre, sense activar-los.
 * Ens serveix perquè la imatge surti amb el plugin preinstal·lat I activat,
 * encara que la base de dades sigui nova (l'estat "actiu" es guarda a la BBDD, no als fitxers).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	$plugin = 'nordlab-sentiment/nordlab-sentiment.php';

	// Abans d'instal·lar WordPress (pantalla install.php) no fem res.
	if ( ! is_blog_installed() || ! file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) {
		return;
	}

	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	if ( ! is_plugin_active( $plugin ) ) {
		activate_plugin( $plugin ); // Executa també el register_activation_hook (crea la taula).
	}
} );
