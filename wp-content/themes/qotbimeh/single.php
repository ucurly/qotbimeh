<?php namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) {
	the_post();
	part( 'reading' );
	if ( ! post_password_required() ) {
		the_tags( '<p>', '، ', '</p>' );
		related( 'category', 'post' );
	}
}
get_footer();
