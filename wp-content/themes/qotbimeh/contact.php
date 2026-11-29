<?php
/* Template Name: تماس و مشاوره */
namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) {
	the_post();
	part( 'reading' );
	if ( ! post_password_required() ) { part( 'channels' ); }
}
get_footer();
