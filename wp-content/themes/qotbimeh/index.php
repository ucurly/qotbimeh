<?php namespace Qotbimeh\Theme;
get_header();
$title = is_search() ? sprintf( __( 'نتایج جستجو برای «%s»', 'qotbimeh' ), get_search_query( false ) ) : ( is_archive() ? get_the_archive_title() : get_the_title( get_option( 'page_for_posts' ) ) );
echo '<h1>' . esc_html( wp_strip_all_tags( $title ) ?: __( 'مجله بیمه', 'qotbimeh' ) ) . '</h1>';
if ( is_archive() ) { the_archive_description( '<div class="prose">', '</div>' ); }
if ( is_post_type_archive( 'qb_service' ) ) {
	$terms = get_terms( array( 'taxonomy' => 'qb_category', 'hide_empty' => true ) );
	if ( $terms && ! is_wp_error( $terms ) ) {
		echo '<nav class="controls" aria-label="' . esc_attr__( 'دسته‌بندی خدمات', 'qotbimeh' ) . '">';
		foreach ( $terms as $term ) {
			button( get_term_link( $term ), $term->name, 'tonal' );
		}
		echo '</nav>';
	}
}
if ( have_posts() ) {
	global $wp_query;
	part( 'collection', array( 'items' => $wp_query->posts, 'type' => ( is_tax( 'qb_category' ) || is_post_type_archive( 'qb_service' ) ) ? 'qb_service' : 'mixed' ) );
	the_posts_pagination( array( 'prev_text' => __( 'قبلی', 'qotbimeh' ), 'next_text' => __( 'بعدی', 'qotbimeh' ) ) );
} else {
	part( 'empty' );
	if ( is_search() ) { get_search_form(); }
}
get_footer();
