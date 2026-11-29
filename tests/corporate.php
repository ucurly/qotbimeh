<?php
// Exercise content lifecycle against only the disposable, explicitly seeded site.
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
require '/var/www/html/wp-load.php';
if ( 'local' !== wp_get_environment_type() || get_option( 'blog_public' ) || ! getenv( 'QB_DISPOSABLE_TEST' ) ) {
	throw new RuntimeException( 'Disposable local fixture installation required.' );
}
function check_result( $condition, $label ) {
	if ( ! $condition ) { throw new RuntimeException( $label ); }
}
function fixture( $key, $type ) {
	$found = get_posts( array( 'post_type' => $type, 'meta_key' => '_qb_fixture_key', 'meta_value' => $key, 'numberposts' => 1 ) );
	check_result( 1 === count( $found ), 'Missing ' . $key );
	return $found[0];
}
function render_section( $section ) {
	global $post;
	$post = $section;
	setup_postdata( $post );
	ob_start();
	Qotbimeh\Theme\part( 'home-section', array( 'first' => false ) );
	$html = ob_get_clean();
	wp_reset_postdata();
	return $html;
}
$campaign = fixture( 'qb-demo-renewal', 'qb_campaign' );
$section = fixture( 'qb-demo-section-campaigns', 'page' );
$service = fixture( 'qb-demo-car', 'qb_service' );
check_result( 'active' === Qotbimeh\Core\PublicContent::campaign_status( $campaign->ID ), 'Initial status' );
check_result( str_contains( render_section( $section ), get_permalink( $campaign ) ), 'Featured campaign' );
foreach ( array( 'start' => array( '2999-01-01', 'upcoming' ), 'end' => array( '2000-01-01', 'ended' ) ) as $key => list( $date, $status ) ) {
	update_post_meta( $campaign->ID, '_qb_' . $key, $date );
	try {
		check_result( $status === Qotbimeh\Core\PublicContent::campaign_status( $campaign->ID ), 'Date boundary' );
		check_result( ! str_contains( render_section( $section ), get_permalink( $campaign ) ), 'Campaign eligibility' );
	} finally {
		delete_post_meta( $campaign->ID, '_qb_' . $key );
	}
}
check_result( ! empty( get_post_thumbnail_id( $service ) ), 'Editable service media' );
check_result( '#465a45' === Qotbimeh\Theme\safe_accent( '#ffffff', false ), 'Light contrast fallback' );
check_result( '#c0d0ae' === Qotbimeh\Theme\safe_accent( '#000000', true ), 'Dark contrast fallback' );
check_result( 'draft' === get_post_status( get_page_by_path( 'qb-demo-terms' ) ), 'Legal draft' );
echo "Corporate content checks passed.\n";
