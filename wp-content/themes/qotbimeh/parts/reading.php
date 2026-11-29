<?php namespace Qotbimeh\Theme; ?>
<article class="reading-page">
<?php the_title( '<h1>', '</h1>' ); ?>
<?php if ( ! post_password_required() ) : ?>
<?php if ( is_singular( 'post' ) ) : ?><p class="byline"><time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time> · <?php the_category( '، ' ); ?></p><?php endif; ?>
<?php image( get_post_thumbnail_id(), true ); endif; ?>
<div class="prose"><?php the_content(); wp_link_pages(); ?></div></article>
