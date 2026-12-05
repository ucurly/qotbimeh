<?php namespace Qotbimeh\Theme;
if(is_home() && get_option('show_on_front')==='posts' && class_exists(\Qotbimeh\Core\Provisioning::class) && !get_option('qb_setup_clean')){
	require __DIR__.'/index.php';return;
}
get_header();
if ( is_page() && have_posts() ) {
	the_post();
	if ( post_password_required() ) {
		the_content();
	} else {
		$sections = get_posts( array( 'post_type' => 'page', 'post_parent' => get_the_ID(), 'meta_key' => '_qb_kind', 'has_password' => false, 'numberposts' => -1, 'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ) ) );
		if ( ! $sections || 'hero' !== meta( 'kind', $sections[0]->ID ) ) {
			the_title( '<h1>', '</h1>' );
		}
		the_content();
		if(!$sections&&!trim(get_the_content())&&class_exists(\Qotbimeh\Core\Destinations::class)){button(\Qotbimeh\Core\Destinations::url('services'),'خدمات بیمه');}
		foreach ( $sections as $index => $section ) {
			$post = $section;
			setup_postdata( $post );
			part( 'home-section', array( 'first' => 0 === $index ) );
		}
		wp_reset_postdata();
	}
} else {
	echo '<h1>' . esc_html__( 'خدمات بیمه', 'qotbimeh' ) . '</h1>';
	part( 'collection', array( 'items' => get_posts( array( 'numberposts' => 6, 'has_password' => false ) ) ) );
}
get_footer();
