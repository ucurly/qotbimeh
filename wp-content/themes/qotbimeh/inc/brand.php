<?php
namespace Qotbimeh\Theme;
defined( 'ABSPATH' ) || exit;

function brand_fields() {
	return array(
		'accent' => array( 'color', 'رنگ تأکیدی روشن', '#465a45' ),
		'dark_accent' => array( 'color', 'رنگ تأکیدی تاریک', '#c0d0ae' ),
		'appearance' => array( 'select', 'حالت آغازین', 'auto' ),
		'dark_logo' => array( 'media', 'نشان در حالت تاریک', 0 ),
		'phone' => array( 'tel', 'شماره تماس', '' ),
		'email' => array( 'email', 'ایمیل پشتیبانی', '' ),
		'message' => array( 'url', 'پیوند پیام‌رسان', '' ),
		'contact' => array( 'url', 'نشانی صفحه تماس', '' ),
		'consult' => array( 'url', 'نشانی مشاوره', '' ),
		'account' => array( 'url', 'نشانی حساب مشتری (اختیاری)', '' ),
		'address'=>array('text','نشانی کسب‌وکار',''),
		'hours'=>array('text','ساعت پاسخ‌گویی',''),
		'footer' => array( 'textarea', 'متن پایین صفحه', '' ),
	);
}
function luminance( $hex ) {
	$rgb = array_map( static function ( $pair ) {
		$v = hexdec( $pair ) / 255;
		return $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
	}, str_split( substr( $hex, 1 ), 2 ) );
	return $rgb[0] * .2126 + $rgb[1] * .7152 + $rgb[2] * .0722;
}
function safe_accent( $color, $dark ) {
	$default = $dark ? '#c0d0ae' : '#465a45';
	if ( ! is_string( $color ) || ! preg_match( '/^#[0-9a-f]{6}$/iD', $color ) ) {
		return $default;
	}
	// Accent is also used for small text on the tonal surface.
	$l = luminance( $color );
	$surface = luminance( $dark ? '#353e30' : '#e4e9de' );
	return ( $dark ? ( $l + .05 ) / ( $surface + .05 ) : ( $surface + .05 ) / ( $l + .05 ) ) >= 4.5 ? $color : $default;
}
function brand_colors() {
	$light = safe_accent( get_theme_mod( 'qb_accent' ), false );
	$dark = safe_accent( get_theme_mod( 'qb_dark_accent' ), true );
	wp_add_inline_style( 'qotbimeh-site', ".qb.edition{--accent:$light;--on-accent:#fff}.qb.edition[data-theme=dark]{--accent:$dark;--on-accent:#101510}" );
}
add_action( 'customize_register', static function ( $manager ) {
	$manager->add_section( 'qb_brand', array( 'title' => __( 'هویت بصری و راه‌های ارتباطی', 'qotbimeh' ), 'priority' => 22 ) );
	foreach ( brand_fields() as $key => list( $type, $label, $default ) ) {
		$id = 'qb_' . $key;
		$manager->add_setting( $id, array( 'default' => $default, 'sanitize_callback' => static function ( $raw ) use ( $type, $key ) {
			return match ( $type ) {
				'color' => safe_accent( $raw, 'dark_accent' === $key ),
				'email' => sanitize_email( $raw ),
				'url' => esc_url_raw( $raw, array( 'http', 'https' ) ),
				'media' => wp_attachment_is_image( absint( $raw ) ) ? absint( $raw ) : 0,
				'tel' => preg_match( '/^\+?[0-9 ()-]{4,25}$/D', $raw ) ? $raw : '',
				'select' => in_array( $raw, array( 'auto', 'light', 'dark' ), true ) ? $raw : 'auto',
				default => sanitize_textarea_field( $raw ),
			};
		} ) );
		$args = array( 'section' => 'qb_brand', 'label' => translate( $label, 'qotbimeh' ), 'type' => $type );
		if ( 'color' === $type ) {
			$manager->add_control( new \WP_Customize_Color_Control( $manager, $id, $args ) );
		} elseif ( 'media' === $type ) {
			$manager->add_control( new \WP_Customize_Media_Control( $manager, $id, $args + array( 'mime_type' => 'image' ) ) );
		} else {
			$manager->add_control( $id, $args + array( 'choices' => array( 'auto' => __( 'سیستم', 'qotbimeh' ), 'light' => __( 'روشن', 'qotbimeh' ), 'dark' => __( 'تاریک', 'qotbimeh' ) ) ) );
		}
	}
} );

// A separate nonce-protected reset keeps normal Customizer saves reversible.
add_action( 'admin_menu', static function () {
	add_theme_page( __( 'تنظیمات قطبیمه', 'qotbimeh' ), __( 'تنظیمات قطبیمه', 'qotbimeh' ), 'edit_theme_options', 'qb-brand', static function () {
		echo '<div class="wrap"><h1>' . esc_html__( 'تنظیمات قطبیمه', 'qotbimeh' ) . '</h1><p>';
		$destination = add_query_arg( 'autofocus[section]', 'qb_brand', admin_url( 'customize.php' ) );
		printf( '<a class="button button-primary" href="%s">%s</a></p>', esc_url( $destination ), esc_html__( 'ویرایش ظاهر و راه‌های ارتباطی', 'qotbimeh' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="qb_brand_reset">';
		wp_nonce_field( 'qb_brand_reset' );
		submit_button( __( 'بازگردانی تنظیمات ظاهر و تماس به پیش‌فرض', 'qotbimeh' ), 'secondary' );
		echo '</form></div>';
	} );
} );
add_action( 'admin_post_qb_brand_reset', static function () {
	if ( ! current_user_can( 'edit_theme_options' ) ) { wp_die( '', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'qb_brand_reset' );
	foreach ( array_keys( brand_fields() ) as $key ) { remove_theme_mod( 'qb_' . $key ); }
	wp_safe_redirect( admin_url( 'themes.php?page=qb-brand' ) );
	exit;
} );
