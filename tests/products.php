<?php
use Qotbimeh\Core\{Products,ProductConfig,ProductPackage,Cases,Schema};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){exit(1);}
function product_assert($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
function product_denied(callable $f){try{$f();}catch(DomainException|InvalidArgumentException $expected){return;}throw new RuntimeException('Unexpected authorization');}
$admin=get_users(['role'=>'administrator','number'=>1])[0];wp_set_current_user($admin->ID);
$insurer=wp_insert_post(['post_type'=>'qb_insurer','post_title'=>'شرکت نمونه آزمون','post_status'=>'publish']);update_post_meta($insurer,'_qb_public','1');
$service=get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID;
$package=ProductPackage::parse(file_get_contents(WP_PLUGIN_DIR.'/qotbimeh-core/resources/example.qbplan'));
$id=ProductPackage::commit($package,$service,$insurer,0);
product_assert(ProductPackage::commit($package,$service,$insurer,0)===$id,'Duplicate import');
$raw=json_decode(Products::get($id)->draft,true);product_denied(fn()=>Products::change('publish',$id,1,$raw));product_assert(!Products::get($id)->published,'Unresolved questions published');
$export=ProductPackage::export($id);product_assert(!isset($export['product']['service'])&&$export['questions']===$package['questions'],'Export lost provenance');
product_denied(fn()=>ProductPackage::parse(json_encode(array_merge($package,['version'=>80]))));
$product=Products::change('new',0,0);$raw['terms']='شرایط مصنوعی آزمون';$raw['approved']=$raw['visible']=$raw['available']=true;
$raw['plans']=[['key'=>'test','label'=>'طرح آزمون','available'=>true]];
Products::change('publish',$product,1,$raw);$v=(int)Products::get($product)->published;
product_assert(Products::selection($product,$v,'test')['terms']===$raw['terms'],'Selection');
product_denied(fn()=>Products::selection($product,$v,'other'));product_denied(fn()=>Products::change('archive',$product,1));
$raw['terms']='نسخه دوم';Products::change('publish',$product,2,$raw);
product_assert(Products::version($v)['terms']!==$raw['terms'],'Historical terms overwritten');
product_denied(fn()=>Products::selection($product,$v,'test'));
wp_set_current_user(0);product_denied(fn()=>Products::change('new',0,0));product_denied(fn()=>ProductPackage::export($product));
echo "Product publication, pinned versions, import, repeat import, blockers, export, optimistic concurrency and authorization passed.\n";
