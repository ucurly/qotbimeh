<?php
/**
 * Plugin Name: Qotbimeh Core
 * Description: زیرساخت خدمات قطبیمه
 * Version: 0.1.0
 * Requires PHP: 8.3
 * Requires at least: 6.9
 * Text Domain: qotbimeh-core
 */

namespace Qotbimeh\Core;

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( str_starts_with( $class, $prefix ) ) {
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_file( $file ) ) {
				require_once $file;
			}
		}
	}
);

register_activation_hook( __FILE__, array( Schema::class, 'upgrade' ) );
add_action( 'plugins_loaded', array( Schema::class, 'upgrade' ) );
// Deactivation needs no cleanup until this plugin owns scheduled work.
