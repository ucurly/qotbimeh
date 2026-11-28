<!doctype html>
<html lang="fa-IR" dir="rtl">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header>
<a href="<?php echo esc_url( home_url( '/' ) ); ?>">قطبیمه</a>
<?php wp_nav_menu( array( 'theme_location' => 'primary', 'container' => 'nav', 'fallback_cb' => false ) ); ?>
</header>
<main>
<?php if ( is_home() || is_front_page() ) : ?>
<h1>خدمات بیمه</h1>
<?php elseif ( have_posts() ) : ?>
	<?php while ( have_posts() ) : the_post(); ?>
	<article><h1><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h1>
	<?php the_content(); ?></article>
	<?php endwhile; ?>
<?php else : ?>
<p>محتوایی یافت نشد.</p>
<?php endif; ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
