<?php namespace Qotbimeh\Theme;
$kind = meta( 'kind' );
$label = meta( 'button' );
$url = meta( 'action' );
if ( 'hero' === $kind ) : ?>
<section class="cover"><?php image( get_post_thumbnail_id(), true, '(max-width: 767px) 1440px, (max-width: 1340px) 100vw, 1216px' ); ?><div class="cover-copy">
<?php $tag = $args['first'] ? 'h1' : 'h2'; the_title( "<$tag>", "</$tag>" ); the_content(); button( $url ?: consultation(), $label, 'glass on-image' ); ?>
</div></section>
<?php elseif ( 'trust' === $kind ) : ?>
<div class="trust" aria-label="<?php the_title_attribute(); ?>"><?php foreach ( preg_split( '/\R/u', trim( wp_strip_all_tags( preg_replace( '~</(?:li|p)>~i', "\n", get_the_content() ) ) ) ) as $line ) {
	if ( trim( $line ) ) { echo '<span>'; icon( 'shield' ); echo esc_html( trim( $line ) ) . '</span>'; }
} ?></div>
<?php else :
$types = array( 'services' => 'qb_service', 'articles' => 'post', 'campaigns' => 'qb_campaign' );
?>
<section class="site-section"><?php the_title( '<h2>', '</h2>' ); ?>
<div class="prose"><?php the_content(); ?></div>
<?php
if ( isset( $types[ $kind ] ) && post_type_exists( $types[ $kind ] ) ) {
	$query = array( 'post_type' => $types[ $kind ], 'numberposts' => 4, 'has_password' => false );
	if ( meta( 'featured' ) ) {
		$query['post__in'] = wp_parse_id_list( meta( 'featured' ) );
		$query['orderby'] = 'post__in';
	} elseif ( 'services' === $kind ) {
		$query['orderby'] = array( 'menu_order' => 'ASC', 'title' => 'ASC' );
	}
	if ( 'campaigns' === $kind ) {
		$query['meta_query'] = \Qotbimeh\Core\PublicContent::active_campaign_filter();
	}
	part( 'collection', array( 'items' => get_posts( $query ), 'type' => $types[ $kind ] ) );
} elseif ( 'contact' === $kind ) {
	part( 'channels' );
} else {
	image( get_post_thumbnail_id() );
}
button( $url, $label, 'secondary' );
?></section><?php endif; ?>
