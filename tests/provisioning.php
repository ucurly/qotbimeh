<?php
use Qotbimeh\Core\{Destinations as D,Provisioning as P,Schema};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){throw new RuntimeException('Disposable site required');}
function provision_ok($ok,$label){if(!$ok){throw new RuntimeException($label);}echo "$label\n";}
wp_set_current_user(get_user_by('login','foundation-test')->ID);
global $wpdb;
$counts=fn()=>$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type='page'");
provision_ok(Schema::VERSION===7 && P::compatible(),'Compatible components on schema 7');
foreach(array_keys(D::PAGES) as $key){provision_ok(D::page($key)>0,"Mapped $key");}
$n=$counts();$menus=get_nav_menu_locations();$home=get_option('page_on_front');$journal=get_option('page_for_posts');
P::run();delete_option('qb_setup_version');P::run();
provision_ok($counts()===$n && get_nav_menu_locations()===$menus,'Idempotent provisioning and menus');
$about=D::page('about');wp_update_post(['ID'=>$about,'post_title'=>'درباره مجموعه','post_content'=>'معرفی نمونه برای محیط آزمون']);
delete_option('qb_page_about');delete_option('qb_setup_version');P::run();
provision_ok(D::page('about')===$about && get_post($about)->post_content==='معرفی نمونه برای محیط آزمون','Interrupted mapping recovered without content loss');
wp_trash_post($about);P::run('about');provision_ok(D::page('about')===$about && P::state('about')==='trash','Trashed pages preserved');
wp_untrash_post($about);wp_update_post(['ID'=>$about,'post_status'=>'publish']);
$id=D::page('faq');wp_delete_post($id,true);
$conflict=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_name'=>'faq','post_title'=>'پرسش‌های خوانندگان','post_content'=>'پرسش‌ها پس از بررسی تحریریه منتشر می‌شوند.']);
P::run('faq');provision_ok(!get_post_meta($conflict,'_qb_system_page',true),'Slug conflict preserves unrelated page');
provision_ok(P::map('faq',$conflict)&&D::page('faq')===$conflict,'Explicit mapping to existing content');
provision_ok(!P::map('about',$conflict),'Duplicate mapping rejected');
$terms=D::page('terms');wp_delete_post($terms,true);P::run('terms');
provision_ok(D::page('terms')!==$terms && P::state('terms')==='draft' && !D::url('terms'),'Missing legal page recovered as unpublished');
provision_ok(get_option('page_on_front')===$home && get_option('page_for_posts')===$journal,'Reading settings preserved');
$links=D::ids();foreach(['file','verify','receipts','expert','payment-return','service'] as $required){provision_ok(in_array($required,$links,true),'Registry '.$required);}
provision_ok(!D::url('file') && !D::url('campaign'),'Context required for specific record links');
$mode=get_option('show_on_front');
update_option('show_on_front','posts');update_option('page_on_front',0);
delete_option('qb_setup_version');P::run();
provision_ok(get_option('show_on_front')==='posts' && !get_option('page_on_front'),'Preserved deliberate latest-posts homepage');
update_option('page_on_front',$home);update_option('show_on_front',$mode);
