<?php namespace Qotbimeh\Theme; ?>
<article class="reading-page">
<?php the_title( '<h1>', '</h1>' ); ?>
<?php if ( ! post_password_required() ) : ?>
<?php if ( is_singular( 'post' ) ) : ?><p class="byline"><time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( public_date() ); ?></time> · <?php echo esc_html(reading_time(get_post())); ?> · <?php the_category( '، ' ); ?></p><?php endif; ?>
<?php if(is_singular('post')){
	if(get_theme_mod('qb_article_author')){echo '<p>'.esc_html(get_the_author()).'</p>';}
	if(get_the_modified_date('Y-m-d')!==get_the_date('Y-m-d')){echo '<p>به‌روزرسانی '.esc_html(display_day(get_the_modified_date('Y-m-d'))).'</p>';}
	if(get_theme_mod('qb_article_toc',true)){echo '<details hidden data-article-toc><summary>فهرست سرفصل‌ها</summary></details>';}
} image( get_post_thumbnail_id(), true ); endif; ?>
<div class="prose"><?php the_content(); wp_link_pages(); ?></div></article>
