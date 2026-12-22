<?php
/**
 * Plugin Name:       Text.lk SMS Gateway
 * Plugin URI:        https://text.lk/plugins/wordpress
 * Description:       WooCommerce order SMS alerts, SMS OTP for login, registration and checkout, and bulk SMS — powered by Text.lk.
 * Version:           2.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Text.lk
 * Author URI:        https://text.lk/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       textlk
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 *
 * Copyright (c) Text.lk.
 * This program is free software; you can redistribute it and/or modify it under the
 * terms of the GNU General Public License, version 2 or (at your option) any later version.
 *
 * @package TextLK
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'TEXTLK_VERSION' ) ) {
	return; // Another copy is already loaded.
}

define( 'TEXTLK_VERSION', '2.0.0' );
define( 'TEXTLK_FILE', __FILE__ );
define( 'TEXTLK_DIR', plugin_dir_path( __FILE__ ) );
define( 'TEXTLK_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Text.lk SMS Gateway needs PHP 7.4 or newer.', 'textlk' ) . '</p></div>';
		}
	);
	return;
}

require_once TEXTLK_DIR . 'includes/class-autoloader.php';
\TextLK\Autoloader::register();

register_activation_hook( __FILE__, array( '\TextLK\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\TextLK\Installer', 'deactivate' ) );

// Declare WooCommerce HPOS + block checkout compatibility.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( '\TextLK\Plugin', 'boot' ), 20 );
