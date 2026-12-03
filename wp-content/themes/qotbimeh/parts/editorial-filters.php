<?php namespace Qotbimeh\Theme;
$categories=get_categories(['number'=>24,'hide_empty'=>true]);
if($categories){echo '<nav class="controls" aria-label="موضوع نوشته‌ها">';foreach($categories as $cat){button(get_category_link($cat),$cat->name,'tonal');}echo '</nav>';}
get_search_form();
