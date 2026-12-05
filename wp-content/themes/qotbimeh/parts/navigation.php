<?php
namespace Qotbimeh\Theme;
$location = $args['location'];
if ( ! has_nav_menu( $location ) ) {
	default_navigation($location);
	return;
}
$classes = array( 'primary' => 'nav-island island', 'mobile' => 'dock-pill', 'footer' => 'footer-nav', 'social' => 'footer-nav' );
$locations = get_registered_nav_menus();
wp_nav_menu( array(
	'theme_location' => $location, 'container' => 'nav', 'container_class' => $classes[ $location ],
	'container_aria_label' => $locations[ $location ], 'depth' => 1, 'fallback_cb' => false,
) );
