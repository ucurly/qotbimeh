<?php namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) : the_post();
part( 'reading' );
if ( post_password_required() ) { continue; }
?>
<section class="campaign"><div><strong><?php echo esc_html( campaign_label( get_the_ID() ) ); ?></strong>
<?php foreach ( array( 'start' => 'آغاز', 'end' => 'پایان' ) as $key => $label ) {
	$date = meta( $key );
	if ( $date ) {
		printf( '<p>%s <time datetime="%s">%s</time></p>', esc_html( translate( $label, 'qotbimeh' ) ), esc_attr( $date ), esc_html( wp_date( get_option( 'date_format' ), ( new \DateTimeImmutable( $date, wp_timezone() ) )->getTimestamp() ) ) );
	}
} ?></div>
<?php if ( 'active' === \Qotbimeh\Core\PublicContent::campaign_status( get_the_ID() ) ) {
	button( consultation( get_the_ID() ), meta( 'button' ) ?: __( 'درخواست مشاوره', 'qotbimeh' ) );
} ?></section>
<?php if ( meta( 'terms' ) ) { part( 'accordion', array( 'title' => __( 'شرایط کمپین', 'qotbimeh' ), 'text' => meta( 'terms' ) ) ); }
$service = absint( meta( 'service' ) );
if ( $service && 'qb_service' === get_post_type( $service ) && 'publish' === get_post_status( $service ) ) {
	button( get_permalink( $service ), get_the_title( $service ), 'secondary' );
}
endwhile; get_footer();
