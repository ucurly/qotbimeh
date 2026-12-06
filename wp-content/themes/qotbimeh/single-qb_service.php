<?php namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) : the_post();
if ( post_password_required() ) { part( 'reading' ); continue; }
if(isset($_GET['product_ref'])&&class_exists(\Qotbimeh\Core\Products::class)){part('products');continue;}
?>
<section class="spread"><div><?php the_title( '<h1>', '</h1>' ); ?>
<p class="deck"><?php echo esc_html( get_the_excerpt() ); ?></p>
<?php button( class_exists('Qotbimeh\Core\CasePortal') ? add_query_arg('service',get_the_ID(),\Qotbimeh\Core\Portal::url('intake')) : consultation( get_the_ID() ), meta( 'button' ) ?: __( 'درخواست مشاوره', 'qotbimeh' ) ); ?></div>
<?php if ( meta( 'art' ) || has_post_thumbnail() ) : ?><figure><?php image( meta( 'art' ) ?: get_post_thumbnail_id(), true ); ?></figure><?php endif; ?>
</section>
<article class="reading-page"><div class="prose"><?php the_content(); ?></div>
<?php foreach ( array( 'coverage' => 'پوشش‌ها', 'benefits' => 'مزایا', 'exclusions' => 'استثناها', 'documents' => 'مدارک لازم' ) as $key => $label ) {
	if ( meta( $key ) ) { part( 'accordion', array( 'title' => translate( $label, 'qotbimeh' ), 'text' => meta( $key ) ) ); }
} ?></article>
<?php part('products'); ?>
<?php related( 'qb_category', 'qb_service' ); endwhile; get_footer(); ?>
