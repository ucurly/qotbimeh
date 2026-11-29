<?php namespace Qotbimeh\Theme; ?>
<div class="controls">
<?php foreach ( channels() as $url => $label ) {
	if ( ! is_page() || get_permalink() !== $url ) {
		button( $url, $label, 'tonal' );
	}
} ?>
</div>
