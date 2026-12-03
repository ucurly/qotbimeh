<?php namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) {
	the_post();
	part( 'reading' );if(!post_password_required() && !trim(get_the_content())){part('empty');}
}
get_footer();
