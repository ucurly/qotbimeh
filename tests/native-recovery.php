<?php
use Qotbimeh\Core\{Destinations as D,Provisioning as P,Schema};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){throw new RuntimeException('Disposable site required');}
function provision_ok($ok,$label){if(!$ok){throw new RuntimeException($label);}echo "$label\n";}
wp_set_current_user(get_user_by('login','foundation-test')->ID);
// Exercise the actual WP deletion hooks, then model installations retaining the deleted ID.
foreach(D::NATIVE_OPTIONS as $key=>$option){
	foreach([false,true] as $stale){
		$old=D::page($key);
		provision_ok($old>0,"Existing $key page");
		update_option($option,$old);
		if($key==='home'){update_option('show_on_front','page');}
		$others=array_diff_key(D::NATIVE_OPTIONS,[$key=>true]);
		$snapshot=static fn()=>array_map('get_option',$others);
		$before=$snapshot();
		$mode=get_option('show_on_front');
		$otherPages=array_diff(array_keys(D::PAGES),[$key]);
		$pagesBefore=array_map([D::class,'page'],$otherPages);
		wp_delete_post($old,true);
		update_option($option,$stale?$old:0);
		provision_ok(D::page($key)!==$old && P::state($key)==='missing',"Deleted $key is repairable");
		P::run($key);
		$id=D::page($key);
		provision_ok($id && $id!==$old && $id===(int)get_option($option) && $id===(int)get_option('qb_page_'.$key),"Native and registry mappings recovered for $key");
		provision_ok($before===$snapshot(),"Repair of $key preserves other native options");
		provision_ok(array_map([D::class,'page'],$otherPages)===$pagesBefore && ($key==='home'||get_option('show_on_front')===$mode),'Unrelated registry mappings and reading mode unchanged');
		if($key==='privacy'){
			provision_ok(P::state($key)==='draft' && get_post_status($id)==='draft' && D::url($key)==='','Private legal draft has no public URL');
			wp_publish_post($id);
			provision_ok(P::state($key)==='ok' && get_privacy_policy_url()===D::url($key),'Explicit publication exposes the repaired privacy URL');
		}else{
			provision_ok(P::state($key)==='ok' && D::url($key)===get_permalink($id),'Published native destination resolves');
			if($key==='home'){provision_ok(get_option('show_on_front')==='page' && D::url($key)===home_url('/'),'Repaired static front page');}
			else{$query=new WP_Query(['page_id'=>$id]);provision_ok($query->is_home() && $query->is_posts_page,'WordPress serves posts at the repaired journal');}
		}
		P::run($key);provision_ok(D::page($key)===$id,'Repeat repair preserves ID');
	}
}

$selected=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Selected homepage','post_content'=>'Preserved content']);
update_option('page_on_front',$selected);
P::run('home');
provision_ok(D::page('home')===$selected && get_post_field('post_content',$selected)==='Preserved content','Existing native selection and content retained');
$missing=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Retired selection']);
wp_delete_post($missing,true);
update_option('page_on_front',$missing);
update_option('qb_page_home',$selected);
provision_ok(D::page('home')===$selected && P::state('home')==='missing','Valid local page available for interrupted native mapping repair');
P::run('home');
provision_ok((int)get_option('page_on_front')===$selected && P::state('home')==='ok','Interrupted recovery reuses selected page');
