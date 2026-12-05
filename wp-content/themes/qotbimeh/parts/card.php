<?php namespace Qotbimeh\Theme;
$item = $args['item'];
$url = get_permalink( $item );
$title = get_the_title( $item );
$thumb = get_post_thumbnail_id( $item );
if ( 'qb_service' === $item->post_type ) : ?>
<a href="<?php echo esc_url( $url ); ?>" class="tile service-tile">
<?php image( $thumb ); ?><span class="tile-title"><strong><?php echo esc_html( $title ); ?></strong></span><?php icon( 'up' ); ?>
</a>
<?php elseif ( 'qb_campaign' === $item->post_type ) : ?>
<div class="campaign"><?php icon( 'ticket' ); ?><div><small><?php echo esc_html( campaign_label( $item->ID ) ); ?></small><h3><?php echo esc_html( $title ); ?></h3></div><?php button( $url, __( 'جزئیات کمپین', 'qotbimeh' ) ); ?></div>
<?php else : ?>
<article class="entry-card"><?php image( $thumb ); ?><div>
<?php if ( 'post' === $item->post_type ) : ?><time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $item ) ); ?>"><?php echo esc_html( public_date($item) ); ?></time> · <?php echo esc_html(reading_time($item)); endif; ?>
<h3><?php echo esc_html( $title ); ?></h3>
<?php if($item->post_type==='post'&&!post_password_required($item)){echo '<p>'.esc_html(wp_trim_words(get_the_excerpt($item),24)).'</p>';} button( $url, __( 'مطالعه مطلب', 'qotbimeh' ), 'secondary' ); ?></div></article>
<?php endif; ?>
