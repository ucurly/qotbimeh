<?php
// CLI integration check for the dedicated, disposable CI installation only.
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST']   = '127.0.0.1:3000';
$_SERVER['REQUEST_URI'] = '/';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( is_blog_installed() ) {
	throw new RuntimeException( 'The smoke test requires an unused database.' );
}
wp_install( 'قطبیمه', 'foundation-test', 'test@example.invalid', false, '', wp_generate_password( 40 ), 'fa_IR' );
update_option( 'siteurl', 'http://127.0.0.1:3000' );
update_option( 'home', 'http://127.0.0.1:3000' );
$plugin = 'qotbimeh-core/qotbimeh-core.php';
for ( $cycle = 0; $cycle < 2; ++$cycle ) {
	$result = activate_plugin( $plugin );
	if ( is_wp_error( $result ) || ! is_plugin_active( $plugin ) || \Qotbimeh\Core\Schema::VERSION !== (int) get_option( 'qotbimeh_schema_version' ) ) {
		throw new RuntimeException( 'Plugin activation or migration failed.' );
	}
	deactivate_plugins( $plugin );
	if ( is_plugin_active( $plugin ) || \Qotbimeh\Core\Schema::VERSION !== (int) get_option( 'qotbimeh_schema_version' ) ) {
		throw new RuntimeException( 'Deactivation failed to preserve state.' );
	}
}
activate_plugin( $plugin );
switch_theme( 'qotbimeh' );
if ( 'qotbimeh' !== get_stylesheet() || wp_get_theme()->errors() ) {
	throw new RuntimeException( 'Theme activation failed.' );
}
