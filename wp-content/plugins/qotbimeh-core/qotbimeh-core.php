<?php
/**
 * Plugin Name: Qotbimeh Core
 * Description: زیرساخت خدمات قطبیمه
 * Version: 0.10.0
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

register_activation_hook(__FILE__,static function(){
	if(!get_option(Schema::OPTION)){add_option('qb_setup_new_core',1,'','no');}
});
register_activation_hook( __FILE__, array( Schema::class, 'upgrade' ) );
add_action( 'plugins_loaded', array( Schema::class, 'ensure' ) );
add_action( 'admin_notices', static function () {
	if ( current_user_can( 'manage_options' ) && ! Schema::ready() ) {
		echo '<div class="notice notice-error"><p>ساختار حساب‌های قطبیمه آماده نیست. دسترسی پایگاه داده و تداخل نقش‌ها را بررسی کنید.</p></div>';
	}
} );


PublicContent::boot();
register_activation_hook( __FILE__, static function () {
	PublicContent::register();
	Portal::rewrite();
	flush_rewrite_rules( false );
} );

// Existing active installations also need the public content permalinks once.
add_action( 'wp_loaded', static function () {
	if ( get_option( 'qotbimeh_public_routes' ) !== '7' ) {
		flush_rewrite_rules( false );
		update_option( 'qotbimeh_public_routes', '7' );
	}
} );

Access::boot();
Portal::boot();
Operations::boot();
ControlCenter::boot();
Forms::boot();
Channels::boot();
FinancePortal::boot();
TariffAdmin::boot();
Provisioning::boot();
register_deactivation_hook( __FILE__, static function () {
	wp_clear_scheduled_hook( 'qb_security_cleanup' );
	wp_clear_scheduled_hook('qb_message_tick');
	delete_option( 'rewrite_rules' );
} );

ProductPortal::boot();
ProductAdmin::boot();
