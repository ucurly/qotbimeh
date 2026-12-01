<?php namespace Qotbimeh\Theme; ?>
<!doctype html>
<html lang="fa-IR" dir="rtl" data-today="<?php echo esc_attr(current_datetime()->format('Y-m-d')); ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'qb edition corporate' ); ?> data-appearance="<?php echo esc_attr( get_theme_mod( 'qb_appearance', 'auto' ) ); ?>">
<?php wp_body_open(); ?>
<a class="skip" href="#content"><?php esc_html_e( 'رفتن به محتوا', 'qotbimeh' ); ?></a>
<header class="islands">
<a class="wordmark island" href="<?php echo esc_url( home_url( '/' ) ); ?>">
<?php
$logo = get_theme_mod( 'custom_logo' );
$dark = get_theme_mod( 'qb_dark_logo' );
if ( $logo ) {
	echo wp_get_attachment_image( $logo, 'thumbnail', false, array( 'class' => $dark ? 'brand-light' : 'brand-image', 'alt' => '' ) );
	if ( $dark ) {
		echo wp_get_attachment_image( $dark, 'thumbnail', false, array( 'class' => 'brand-dark', 'alt' => '' ) );
	}
} else {
	icon( 'compass' );
}
echo esc_html( get_bloginfo( 'name' ) );
?>
</a>
<?php part( 'navigation', array( 'location' => 'primary' ) ); ?>
<div class="utility">
<button class="island circle" data-modal="qb-search" aria-haspopup="dialog" aria-label="<?php esc_attr_e( 'جستجو', 'qotbimeh' ); ?>"><?php icon( 'search' ); ?></button>
<button class="island circle theme" aria-label="<?php esc_attr_e( 'حالت تاریک', 'qotbimeh' ); ?>"></button>
<?php $account = get_theme_mod( 'qb_account' );
if ( ! $account && class_exists( '\Qotbimeh\Core\Portal' ) ) {
	$account = \Qotbimeh\Core\Portal::url( current_user_can( 'qb_staff' ) || current_user_can( 'manage_options' ) ? 'staff' : 'account' );
}
if ( $account ) : ?>
<a class="island circle" href="<?php echo esc_url( $account ); ?>" aria-label="<?php esc_attr_e( 'حساب مشتری', 'qotbimeh' ); ?>"><?php icon( 'user' ); ?></a>
<?php endif; ?>
</div>
</header>
<main id="content" class="canvas">
