<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="site-search">
<label><?php esc_html_e( 'عبارت جستجو', 'qotbimeh' ); ?><input type="search" required name="s" value="<?php echo esc_attr( get_search_query( false ) ); ?>"></label>
<button class="btn primary"><?php esc_html_e( 'جستجو', 'qotbimeh' ); ?></button>
</form>
