<?php namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) {
	the_post();
	part( 'reading' );
}
get_footer();
