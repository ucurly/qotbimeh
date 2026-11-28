<?php
namespace Qotbimeh\Theme;

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'title-tag' );
		add_theme_support( 'responsive-embeds' );
		register_nav_menu( 'primary', 'ناوبری اصلی' );
	}
);
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_enqueue_style( 'qotbimeh', get_stylesheet_uri(), array(), '0.1.0' );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		$assets = get_template_directory_uri() . '/assets/';
		wp_register_style( 'qotbimeh-system', $assets . 'system.css', array( 'qotbimeh' ), '0.2.0' );
		wp_register_script( 'qotbimeh-system', $assets . 'system.js', array(), '0.2.0', array( 'strategy' => 'defer' ) );
	}
);
