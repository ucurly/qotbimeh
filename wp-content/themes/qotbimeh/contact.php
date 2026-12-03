<?php
/* Template Name: تماس و مشاوره */
namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) {
	the_post();
	part( 'reading' );
	if ( ! post_password_required() ) { part( 'channels' );foreach(['address'=>'نشانی','hours'=>'ساعت پاسخ‌گویی'] as $key=>$label){if($v=get_theme_mod('qb_'.$key)){echo '<p>'.esc_html($label.' · '.$v).'</p>';}} }
}
get_footer();
