<?php
namespace Qotbimeh\Theme;

use Qotbimeh\Core\Destinations;

function reading_time($post):string{
	$text=wp_strip_all_tags(strip_shortcodes(get_post_field('post_content',$post)));
	return number_format_i18n(max(1,(int)ceil(count(preg_split('/\s+/u',trim($text),-1,PREG_SPLIT_NO_EMPTY))/200))).' دقیقه مطالعه';
}
function default_navigation($location):void{
	if(!class_exists(Destinations::class)||!get_theme_mod('qb_default_nav',true)){return;}
	$menus=['primary'=>['services','journal','about','contact'],'mobile'=>['home','services','journal','account'],'footer'=>['about','contact','faq','privacy','terms','payment-terms','refund-policy']];
	if(empty($menus[$location])){return;}
	$icons=['home'=>'home','services'=>'services','journal'=>'education','account'=>'user'];
	$labels=Destinations::PAGES+['account'=>'حساب','services'=>'خدمات بیمه'];$labels['journal']='مجله';
	$classes=['primary'=>'nav-island island','mobile'=>'dock-pill','footer'=>'footer-nav'];
	echo '<nav aria-label="'.esc_attr(get_registered_nav_menus()[$location]).'" class="'.esc_attr($classes[$location]).'"><ul>';
	foreach($menus[$location] as $key){
		$url=Destinations::url($key==='account'&&(current_user_can('qb_staff')||current_user_can('manage_options'))?'staff':$key);
		if(!$url){continue;}echo '<li><a href="'.esc_url($url).'">';if($location==='mobile'){icon($icons[$key]);}echo '<span>'.esc_html($labels[$key]).'</span></a></li>';
	}echo '</ul></nav>';
}
add_action('after_setup_theme',static function(){add_theme_support('editor-styles');add_editor_style('assets/editorial.css');add_post_type_support('page','excerpt');});
add_action('wp_enqueue_scripts',static function(){
	wp_enqueue_style('qb-editorial',get_template_directory_uri().'/assets/editorial.css',['qotbimeh-site'],'0.8.0');
	if(is_singular('post')){wp_enqueue_script('qb-article',get_template_directory_uri().'/assets/article.js',[],'0.8.0',true);}
});
add_action('admin_notices',static function(){
	if(current_user_can('manage_options')&&!class_exists(\Qotbimeh\Core\Provisioning::class)){echo '<div class="notice notice-warning"><p>برای راه‌اندازی صفحه‌ها و حساب‌ها افزونه هسته قطبیمه نسخه ۰٫۸ را نصب و فعال کنید.</p></div>';}
});
add_action('customize_register',static function($manager){
	foreach(['default_nav'=>'نمایش ناوبری پیشنهادی برای جایگاه‌های خالی','article_author'=>'نمایش نام نویسنده نوشته‌ها','article_toc'=>'نمایش فهرست سرفصل‌های نوشته‌های بلند'] as $key=>$label){
		$manager->add_setting('qb_'.$key,['default'=>$key!=='article_author','sanitize_callback'=>'rest_sanitize_boolean']);
		$manager->add_control('qb_'.$key,['section'=>'qb_brand','type'=>'checkbox','label'=>$label]);
	}
});
add_action('pre_get_posts',static function($q){
	if(!is_admin() && $q->is_main_query() && ($q->is_home()||$q->is_archive()||$q->is_search())){
		$q->set('post_status','publish');$q->set('has_password',false);
	}
});
