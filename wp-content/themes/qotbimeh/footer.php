<?php namespace Qotbimeh\Theme; ?>
</main>
<footer class="endnote">
<div><strong><?php bloginfo( 'name' ); ?></strong><?php if ( get_theme_mod( 'qb_footer' ) ) : ?><p><?php echo esc_html( get_theme_mod( 'qb_footer' ) ); ?></p><?php endif; ?></div>
<?php part( 'navigation', array( 'location' => 'footer' ) ); part( 'navigation', array( 'location' => 'social' ) ); ?>
</footer>
<div class="dock">
<?php part( 'navigation', array( 'location' => 'mobile' ) ); ?>
<?php if ( channels() ) : ?>
<button class="support-key" data-modal="qb-support" aria-haspopup="dialog" aria-label="<?php esc_attr_e( 'پشتیبانی', 'qotbimeh' ); ?>"><?php icon( 'support' ); ?></button>
<?php endif; ?>
</div>
<?php if ( channels() ) : ?>
<button class="support-key desktop-support" data-modal="qb-support" aria-haspopup="dialog" aria-label="<?php esc_attr_e( 'پشتیبانی', 'qotbimeh' ); ?>"><?php icon( 'support' ); ?></button>
<dialog id="qb-support" aria-labelledby="qb-support-title"><h2 id="qb-support-title"><?php esc_html_e( 'راه‌های ارتباطی', 'qotbimeh' ); ?></h2><?php part( 'channels' ); part( 'close' ); ?></dialog>
<?php endif; ?>
<dialog id="qb-search" aria-labelledby="qb-search-title"><h2 id="qb-search-title"><?php esc_html_e( 'جستجو در سایت', 'qotbimeh' ); ?></h2><?php get_search_form(); part( 'close' ); ?></dialog>
<?php wp_footer(); ?></body></html>
