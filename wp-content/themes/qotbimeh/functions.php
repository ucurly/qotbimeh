<?php
namespace Qotbimeh\Theme;
defined( 'ABSPATH' ) || exit;
require __DIR__ . '/inc/brand.php';
require __DIR__ . '/inc/sections.php';
require __DIR__ . '/inc/editorial.php';

add_action( 'after_setup_theme', static function () {
	foreach ( array( 'title-tag', 'responsive-embeds', 'post-thumbnails', 'custom-logo', 'align-wide' ) as $feature ) {
		add_theme_support( $feature );
	}
	register_nav_menus( array( 'primary' => __( 'ناوبری اصلی', 'qotbimeh' ), 'mobile' => __( 'ناوبری موبایل', 'qotbimeh' ), 'footer' => __( 'پیوندهای پایین صفحه', 'qotbimeh' ), 'social' => __( 'شبکه‌های اجتماعی', 'qotbimeh' ) ) );
} );

add_action( 'wp_enqueue_scripts', static function () {
	$assets = get_template_directory_uri() . '/assets/';
	wp_enqueue_style( 'qotbimeh', get_stylesheet_uri(), array(), '0.3.0' );
	wp_enqueue_style( 'qotbimeh-system', $assets . 'system.css', array( 'qotbimeh' ), '0.3.0' );
	wp_enqueue_style( 'qotbimeh-site', $assets . 'site.css', array( 'qotbimeh-system' ), '0.5.0' );
	if(get_query_var('qb_app')) {wp_enqueue_script('qb-request',$assets.'request.js',[],'0.5.0',['strategy'=>'defer']);}
	wp_enqueue_script( 'qotbimeh-system', $assets . 'system.js', array(), '0.3.0', array( 'strategy' => 'defer' ) );
	brand_colors();
} );

function part( $name, $args = array() ) {
	get_template_part( 'parts/' . $name, null, $args );
}
function icon( $name ) {
	printf( '<span data-icon="%s" aria-hidden="true"></span>', esc_attr( $name ) );
}
function meta( $key, $id = 0 ) {
	return get_post_meta( $id ?: get_the_ID(), '_qb_' . $key, true );
}
function consultation( $id = 0 ) {
	return ( $id ? meta( 'action', $id ) : '' ) ?: get_theme_mod( 'qb_consult' ) ?: get_theme_mod( 'qb_contact' );
}
function button( $url, $label, $class = 'primary' ) {
	if ( $url && $label ) {
		printf( '<a class="btn %s" href="%s">%s ', esc_attr( $class ), esc_url( $url ), esc_html( $label ) );
		icon( 'left' );
		echo '</a>';
	}
}
function image( $id, $priority = false, $sizes = null ) {
	if ( $id ) {
		$attributes = $priority ? array( 'fetchpriority' => 'high', 'loading' => 'eager' ) : array( 'loading' => 'lazy' );
		if ( $sizes ) { $attributes['sizes'] = $sizes; }
		echo wp_get_attachment_image( $id, $sizes ? 'full' : 'large', false, $attributes );
	}
}
function related( $taxonomy, $type ) {
	$ids = wp_get_post_terms( get_the_ID(), $taxonomy, array( 'fields' => 'ids' ) );
	if ( ! $ids || is_wp_error( $ids ) ) {
		return;
	}
	$items = get_posts( array( 'post_type' => $type, 'post__not_in' => array( get_the_ID() ), 'numberposts' => 3, 'has_password' => false, 'tax_query' => array( array( 'taxonomy' => $taxonomy, 'terms' => $ids ) ) ) );
	if ( $items ) {
		part( 'collection', array( 'items' => $items, 'title' => __( 'مطالب مرتبط', 'qotbimeh' ) ) );
	}
}
add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
add_filter( 'wp_robots', static function ( $robots ) {
	if ( is_singular() && ( meta( 'fixture_key' ) || ( meta( 'kind' ) && get_option( 'page_on_front' ) == wp_get_post_parent_id( get_queried_object_id() ) ) ) ) {
		$robots['noindex'] = true;
	}
	return $robots;
} );
add_action( 'wp_head', static function () {
	if ( !defined('WPSEO_VERSION') && !defined('RANK_MATH_VERSION') && !defined('AIOSEO_VERSION') && !is_preview() && !get_query_var('qb_app') && is_singular() && ! post_password_required() && has_excerpt() ) {
		printf( '<meta property="og:title" content="%s"><meta name="description" content="%s">', esc_attr( get_the_title() ), esc_attr( wp_strip_all_tags( get_the_excerpt() ) ) );
	}
} );
add_filter( 'nav_menu_item_title', static function ( $title, $item, $args ) {
	if ( 'mobile' !== ( $args->theme_location ?? '' ) ) {
		return $title;
	}
	$icons = array( 'home','services','user','education','support','documents','layers','shield','notifications' );
	$name = 'compass';
	foreach ( $icons as $icon ) {
		if ( in_array( 'icon-' . $icon, $item->classes, true ) ) {
			$name = $icon;
			break;
		}
	}
	return '<span aria-hidden="true" data-icon="' . esc_attr( $name ) . '"></span><span>' . esc_html( wp_strip_all_tags( $title ) ) . '</span>';
}, 10, 3 );
function channels() {
	$links = array();
	foreach ( array( 'phone' => 'تماس تلفنی', 'email' => 'ایمیل', 'message' => 'پیام‌رسان', 'contact' => 'صفحه تماس', 'consult' => 'مشاوره' ) as $key => $label ) {
		$v = get_theme_mod( 'qb_' . $key );
		if(!$v && $key==='contact' && class_exists(\Qotbimeh\Core\Destinations::class)){$v=\Qotbimeh\Core\Destinations::url('contact');}
		if ( $v ) {
			$url = match ( $key ) {
				'phone' => 'tel:' . preg_replace( '/[^+0-9]/', '', $v ),
				'email' => 'mailto:' . sanitize_email( $v ),
				default => $v,
			};
			$links[ $url ] = translate( $label, 'qotbimeh' );
		}
	}
	return $links;
}
function campaign_label( $id ) {
	if(!class_exists(\Qotbimeh\Core\PublicContent::class)){return '';}
	$status = \Qotbimeh\Core\PublicContent::campaign_status( $id );
	return match ( $status ) {
		'ended' => __( 'پایان یافته', 'qotbimeh' ),
		'upcoming' => __( 'به‌زودی', 'qotbimeh' ),
		default => meta( 'label', $id ) ?: __( 'در حال برگزاری', 'qotbimeh' ),
	};
}

function home_section_ids() {
	$front = (int) get_option( 'page_on_front' );
	return $front ? get_posts( array( 'post_type' => 'page', 'post_parent' => $front, 'numberposts' => -1, 'meta_key' => '_qb_kind', 'fields' => 'ids' ) ) : array();
}
add_action( 'pre_get_posts', static function ( $query ) {
	if ( ! is_admin() && $query->is_main_query() && $query->is_search() ) {
		$query->set( 'post__not_in', array_unique( array_merge( (array) $query->get( 'post__not_in', array() ), home_section_ids() ) ) );
	}
} );
add_filter( 'wp_sitemaps_posts_query_args', static function ( $args, $type ) {
	if ( 'page' === $type ) {
		$args['post__not_in'] = array_unique( array_merge( $args['post__not_in'] ?? array(), home_section_ids() ) );
	}
	return $args;
}, 10, 2 );

function public_date($post=null): string {
	$date=get_the_date('Y-m-d',$post);
	return class_exists('IntlDateFormatter') && class_exists('Qotbimeh\Core\PersianDate')?\Qotbimeh\Core\PersianDate::date($date):get_the_date('',$post);
}

/** Support a rolling theme upgrade on the previous operational core. */
function display_day($iso): string {
	return class_exists(\Qotbimeh\Core\PersianDate::class) ? \Qotbimeh\Core\PersianDate::date($iso) : (string)$iso;
}
function display_instant($utc): string {
	if (!$utc) { return '—'; }
	return class_exists(\Qotbimeh\Core\PersianDate::class) ? \Qotbimeh\Core\PersianDate::stamp($utc) : wp_date('Y-m-d H:i', strtotime($utc.' UTC'));
}

add_action('wp_enqueue_scripts',static function(){
	if(get_query_var('qb_app')==='finance'){
		wp_enqueue_script('qb-finance',get_template_directory_uri().'/assets/finance.js',[],'0.7.0',true);
	}
});
