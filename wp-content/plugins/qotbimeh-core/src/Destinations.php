<?php
namespace Qotbimeh\Core;

final class Destinations {
	public const PAGES = [
		'home'=>'خانه','journal'=>'مجله بیمه','about'=>'درباره ما','contact'=>'تماس با ما','faq'=>'پرسش‌های متداول',
		'privacy'=>'حریم خصوصی','terms'=>'شرایط استفاده','payment-terms'=>'شرایط خرید و پرداخت','refund-policy'=>'لغو و استرداد'
	];
	public const LEGAL=['privacy','terms','payment-terms','refund-policy'];
	public const ALIASES=[
		'registration'=>['login'],'profile'=>['settings'],'drafts'=>['account'],'document-requests'=>['case','#documents'],
		'messages'=>['case','#messages'],'quotations'=>['finance'],'orders'=>['finance'],'receipts'=>['finance'],
		'payment-initiation'=>['finance'],'payment-result'=>['finance'],'administrator'=>['staff','system'],'manager'=>['staff','overview'],
		'expert'=>['staff','overview'],'assigned-cases'=>['staff','queue'],'document-review'=>['staff','review'],'reports'=>['staff','reports']
	];
	public static function ids():array {
		return array_unique(array_merge(array_keys(self::PAGES),Portal::ROUTES,array_keys(self::ALIASES),['services','service','campaigns','campaign','article','education','news','search','404','empty','unavailable','payment-return']));
	}
	public const NATIVE_OPTIONS = [
		'home' => 'page_on_front',
		'journal' => 'page_for_posts',
		'privacy' => 'wp_page_for_privacy_policy',
	];
	public static function page($key):int {
		$option=self::NATIVE_OPTIONS[$key]??null;
		if($option && ($key!=='home' || get_option('show_on_front')==='page')){
			$id=(int)get_option($option);
			if($id && get_post_type($id)==='page'){return $id;}
		}
		$id=(int)get_option('qb_page_'.$key);
		return $id && get_post_type($id)==='page' ? $id : 0;
	}
	public static function url(string $key,array $args=[]):string {
		if($key==='home'){return home_url('/');}
		if(isset(self::PAGES[$key])){
			$id=self::page($key);return $id && get_post_status($id)==='publish' && !get_post_field('post_password',$id)?(string)get_permalink($id):'';
		}
		if($key==='services'||$key==='campaigns'){return (string)get_post_type_archive_link($key==='services'?'qb_service':'qb_campaign');}
		$types=['service'=>'qb_service','campaign'=>'qb_campaign','article'=>'post'];
		if(isset($types[$key])){
			$post=get_post(absint($args['id']??0));return !empty($args['id']) && $post && $post->post_type===$types[$key] && $post->post_status==='publish' && !$post->post_password?get_permalink($post):'';
		}
		if($key==='education'||$key==='news'){
			$id=(int)get_option('qb_category_'.$key);$term=$id?get_term($id,'category'):null;
			return $term instanceof \WP_Term?(string)get_category_link($id):'';
		}
		if($key==='search'){return add_query_arg('s',$args['s']??'',home_url('/'));}
		[$route,$view]=array_pad(self::ALIASES[$key]??[$key],2,'');
		if(!in_array($route,Portal::ROUTES,true)){return '';}
		if(($route==='case'||$route==='file') && empty($args['ref'])){return '';}
		if($route==='file' && (empty($args['document'])||empty($args['revision']))){return '';}
		$params=array_intersect_key($args,array_flip(['ref','document','revision','draft','service']));
		if($route==='staff'&&$view){$params['view']=$view;}
		return add_query_arg($params,Portal::url($route)).(str_starts_with($view,'#')?$view:'');
	}
}
