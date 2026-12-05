<?php
/* Template Name: مجله بیمه */
namespace Qotbimeh\Theme;
get_header();the_title('<h1>','</h1>');
$page=max(1,(int)get_query_var('paged'),(int)get_query_var('page'));
$q=new \WP_Query(['post_type'=>'post','post_status'=>'publish','has_password'=>false,'paged'=>$page]);
part('editorial-filters');
if($q->posts){part('collection',['items'=>$q->posts]);echo wp_kses_post(paginate_links(['current'=>$page,'total'=>$q->max_num_pages]));}else{part('empty');}
get_footer();
