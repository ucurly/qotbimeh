<?php
namespace Qotbimeh\Core;

final class ProductPortal {
	public static function boot():void {
		add_action('qb_category_edit_form_fields',static function($term){
			if(!current_user_can('manage_options')){return;}
			echo '<tr><th>نمایش دسته در فهرست خدمات</th><td>';wp_nonce_field('qb_category_'.$term->term_id,'qb_category_nonce');
			echo '<label>ترتیب نمایش <input type="number" min="0" max="9999" name="category_position" value="'.esc_attr((int)get_term_meta($term->term_id,'qb_position',true)).'"></label> <label><input type="checkbox" name="category_hidden" value="1" '.checked(get_term_meta($term->term_id,'qb_hidden',true),'1',false).'> بایگانی از فهرست عمومی</label></td></tr>';
		});
		add_action('edited_qb_category',static function($id){
			if(current_user_can('manage_options')&&!Access::suspended(get_current_user_id())&&wp_verify_nonce(Portal::input('qb_category_nonce'),'qb_category_'.$id)){
				update_term_meta($id,'qb_position',min(9999,absint(Portal::input('category_position'))));update_term_meta($id,'qb_hidden',Portal::input('category_hidden')==='1'?'1':'0');Access::audit('category_changed',$id);
			}
		});
		add_action('init',static function(){
			$caps=array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','delete_posts','publish_posts','read_private_posts','create_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts'],'manage_options');
			register_post_type('qb_insurer',['label'=>'شرکت‌های بیمه','public'=>false,'show_ui'=>true,'show_in_menu'=>'qb-operations','show_in_rest'=>false,'supports'=>['title','editor','thumbnail','revisions','page-attributes'],'capabilities'=>$caps,'map_meta_cap'=>false,'rewrite'=>false]);
		});
		add_filter('pre_delete_post',static function($delete,$post){return $post->post_type==='qb_insurer'?false:$delete;},10,2);
		add_action('add_meta_boxes_qb_insurer',static function(){add_meta_box('qb_insurer_meta','اطلاعات شرکت',[self::class,'insurerFields'],'qb_insurer');});
		add_action('save_post_qb_insurer',static function($id){
			if(!current_user_can('manage_options')||Access::suspended(get_current_user_id())||!wp_verify_nonce(Portal::input('qb_company_nonce'),'qb_company_'.$id)){return;}
			foreach(['english','contact','website','notes','public'] as $key){
				$v=Portal::input($key);update_post_meta($id,'_qb_'.$key,match($key){'public'=>$v==='1'?'1':'0','website'=>esc_url_raw($v,['https','http']),default=>sanitize_textarea_field(mb_substr($v,0,2000))});
			}Access::audit('insurer_saved',$id);
		});
		add_action('qb_security_cleanup',[ProductPolicy::class,'remind']);
	}
	public static function insurerFields($post):void{
		wp_nonce_field('qb_company_'.$post->ID,'qb_company_nonce');
		foreach(['english'=>'نام انگلیسی','website'=>'وب‌سایت رسمی','contact'=>'راه ارتباط عمومی','notes'=>'یادداشت داخلی'] as $k=>$label){
			echo '<p><label>'.esc_html($label).' <input class="regular-text" name="'.esc_attr($k).'" value="'.esc_attr(get_post_meta($post->ID,'_qb_'.$k,true)).'"></label></p>';
		}echo '<label><input type="checkbox" name="public" value="1" '.checked(get_post_meta($post->ID,'_qb_public',true),'1',false).'> نمایش عمومی شرکت</label>';
	}
	public static function intake():void {
		$id=absint(CasePortal::query('product'));$version=absint(CasePortal::query('version'));$plan=CasePortal::query('plan');$d=Products::selection($id,$version,$plan);
		Cases::allowed(!Cases::staff());$action=Portal::nonce_action()."|product|$id|$version|$plan";
		if($_SERVER['REQUEST_METHOD']==='POST'){
			Cases::allowed(wp_verify_nonce(Portal::input('_wpnonce'),$action)&&Portal::input('accept')==='1');
			$token=Portal::input('token');
			if($d['form_version']){
				$r=FormRequests::start($d['service'],$token,$id,$version,$plan);$url=CasePortal::url('request',['draft'=>$r->token]);
			}else{
				$ref=Cases::mutate('','create',['token'=>$token,'service'=>$d['service'],'title'=>$d['title'],'body'=>Portal::input('body')?:$d['title']],[],static function($case)use($id,$version,$plan){Products::attach($case,$id,$version,$plan,0,[]);});
				$b=Products::binding(Cases::one($ref)->id);Cases::allowed($b&&(int)$b->version===$version&&$b->plan===$plan);$url=CasePortal::url('case',['ref'=>$ref]);
			}
			wp_safe_redirect($url,303);exit;
		}
		status_header(200);$template=locate_template('product-intake.php');Cases::allowed($template);include $template;exit;
	}
}
