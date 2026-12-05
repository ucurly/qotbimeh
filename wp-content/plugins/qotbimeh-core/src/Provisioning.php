<?php
namespace Qotbimeh\Core;

final class Provisioning {
	public const VERSION=1;
	public static function compatible():bool {
		return get_template()==='qotbimeh' && version_compare(wp_get_theme('qotbimeh')->get('Version'),'0.8.0','>=');
	}
	public static function boot():void {
		add_action('wp_loaded',static function(){
			if(self::compatible() && (int)get_option('qb_setup_version')<self::VERSION && !wp_installing()){self::run();}
		},30);
		// WordPress may clear Reading/Privacy settings when it trashes or deletes the selected page.
		foreach(['wp_trash_post','before_delete_post'] as $hook){
			add_action($hook,[self::class,'rememberNativePage'],1);
		}
		// A new administrator selection supersedes any previous deletion.
		foreach(Destinations::NATIVE_OPTIONS as $key=>$option){
			add_action('update_option_'.$option,static function($old,$new) use ($key){
				if($new && get_post_type((int)$new)==='page'){delete_option('qb_deleted_native_'.$key);}
			},10,2);
		}
		SetupAdmin::boot();
	}
	public static function rememberNativePage($id):void {
		if(get_post_type($id)!=='page'){return;}
		foreach(Destinations::NATIVE_OPTIONS as $key=>$option){
			if((int)get_option($option)===$id && ($key!=='home'||get_option('show_on_front')==='page')){
				update_option('qb_deleted_native_'.$key,$id,false);
			}
		}
	}
	private static function nativeNeedsRepair($key):bool {
		$option=Destinations::NATIVE_OPTIONS[$key]??null;
		if(!$option){return false;}
		$id=(int)get_option($option);
		return $id ? get_post_type($id)!=='page' : (bool)get_option('qb_deleted_native_'.$key);
	}
	private static function restoreNative($key,$id):void {
		if(!self::nativeNeedsRepair($key)){return;}
		$option=Destinations::NATIVE_OPTIONS[$key];
		$deleted=(int)get_option('qb_deleted_native_'.$key);
		$prior=(int)get_option($option);
		update_option($option,$id);
		if($key==='home' && $deleted && (!$prior || $deleted===$prior)){
			update_option('show_on_front','page');
		}
		delete_option('qb_deleted_native_'.$key);
	}
	public static function template($key):string {
		return ['contact'=>'contact.php','journal'=>'journal.php'][$key]??'default';
	}
	public static function state($key):string {
		$id=Destinations::page($key);
		if(!$id){
			$existing=get_page_by_path($key);
			return $existing && get_post_meta($existing->ID,'_qb_system_page',true)!==$key ? 'conflict' : 'missing';
		}
		$p=get_post($id);
		if($p->post_status==='trash'){return 'trash';}
		if(self::nativeNeedsRepair($key)){return 'missing';}
		if(!in_array($p->post_status,['publish','draft','pending'],true)||$p->post_password){return 'private';}
		if($p->post_status!=='publish'){return 'draft';}
		if(self::template($key)!=='default' && (get_page_template_slug($id)?:'default')!==self::template($key) && !($key==='journal'&&$id==(int)get_option('page_for_posts'))){return 'template';}
		return 'ok';
	}
	private static function fresh():bool {
		global $wpdb;
		if(!get_option('qb_setup_new_core') || !get_option('fresh_site') || get_option('page_on_front') || get_option('page_for_posts') || get_option('show_on_front')!=='posts' || wp_get_nav_menus()){
			return false;
		}
		// Respect sites using the latest-posts homepage, even with very little content.
		$posts=$wpdb->get_results($wpdb->prepare("SELECT post_type,post_title,post_date_gmt,post_modified_gmt FROM %i WHERE post_type IN ('page','post','attachment') AND ID<>%d LIMIT 3",$wpdb->posts,(int)get_option('wp_page_for_privacy_policy')));
		if(count($posts)>2){return false;}
		foreach($posts as $post){
			$starter=match($post->post_type){'page'=>[__('Sample Page'),'Sample Page'],'post'=>[__('Hello world!'),'Hello world!'],default=>[]};
			if(!in_array($post->post_title,$starter,true)||$post->post_date_gmt!==$post->post_modified_gmt){return false;}
		}
		return true;
	}
	public static function run(string $repair=''):void {
		global $wpdb;
		if(!self::compatible() || ($repair!=='' && !isset(Destinations::PAGES[$repair]))){return;}
		$lock='qb_setup_'.md5(DB_NAME.$wpdb->prefix);
		if(!(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$lock))){return;}
		try{
			if(!$repair && (int)get_option('qb_setup_version')>=self::VERSION){return;}
			if(!$repair){add_option('qb_setup_clean',(int)self::fresh(),'','no');}
			foreach($repair?[$repair]:array_keys(Destinations::PAGES) as $key){
				$id=Destinations::page($key);
				if($id){
					if(get_post_status($id)!=='trash'){self::restoreNative($key,$id);}
					continue;
				}
				if(!$repair && $key==='refund-policy' && get_option('qb_page_'.$key)){continue;}
				// Recover a page whose insert committed before its option was saved.
				$owned=get_posts(['post_type'=>'page','post_status'=>array_keys(get_post_stati()),'meta_key'=>'_qb_system_page','meta_value'=>$key,'fields'=>'ids','numberposts'=>1]);
				if($owned){$id=(int)$owned[0];}
				else{
					if(get_page_by_path($key)){continue;}
					$draft=in_array($key,Destinations::LEGAL,true);
					$id=wp_insert_post(['post_type'=>'page','post_status'=>$draft?'draft':'publish','post_title'=>Destinations::PAGES[$key],'post_name'=>$key,
						'meta_input'=>['_qb_system_page'=>$key,'_wp_page_template'=>self::template($key)]],true);
					if(is_wp_error($id)){return;}
				}
				update_option('qb_page_'.$key,$id);
				if(get_post_status($id)!=='trash'){self::restoreNative($key,$id);}
			}
			if(!$repair && !get_option('qb_setup_reading_done') && get_option('qb_setup_clean') && get_option('show_on_front')==='posts' && !get_option('page_on_front') && self::state('home')==='ok'){
				update_option('page_on_front',Destinations::page('home'));update_option('show_on_front','page');
			}
			if(!$repair && !get_option('qb_setup_reading_done') && get_option('qb_setup_clean') && !get_option('page_for_posts') && Destinations::page('journal')){update_option('page_for_posts',Destinations::page('journal'));}
			if(!$repair){add_option('qb_setup_reading_done',1,'','no');update_option('qb_setup_version',self::VERSION);}
		}finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
	}
	public static function map($key,$id):bool {
		$p=get_post($id);
		if(!isset(Destinations::PAGES[$key])||!$id||!$p||$p->post_type!=='page'||$p->post_password||!current_user_can('edit_post',$id)){return false;}
		if(!in_array($p->post_status,in_array($key,Destinations::LEGAL,true)?['publish','draft','pending']:['publish'],true)){return false;}
		foreach(array_keys(Destinations::PAGES) as $other){if($other!==$key && Destinations::page($other)===$id){return false;}}
		if($key==='contact' && (get_page_template_slug($id)?:'default')!=='contact.php'){return false;}
		if($key==='journal' && get_option('show_on_front')==='posts' && get_page_template_slug($id)!=='journal.php'){return false;}
		update_option('qb_page_'.$key,$id);
		if($key==='home'){update_option('page_on_front',$id);update_option('show_on_front','page');}
		if($key==='journal' && get_option('show_on_front')==='page'){update_option('page_for_posts',$id);}
		if($key==='privacy'){update_option('wp_page_for_privacy_policy',$id);}
		delete_option('qb_deleted_native_'.$key);
		return true;
	}
}
