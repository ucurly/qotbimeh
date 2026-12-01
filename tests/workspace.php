<?php
use Qotbimeh\Core\{Workspace,Cases,Schema};
if (PHP_SAPI!=='cli' || !getenv('QB_DISPOSABLE_TEST')) {exit(1);}
require '/var/www/html/wp-load.php';
if (wp_get_environment_type()!=='local' || get_option('blog_public')) {exit(1);}
function expect_metric($truth,$name) {if (!$truth) {throw new RuntimeException($name);} echo "$name\n";}
wp_set_current_user(get_user_by('login','foundation-test')->ID);
global $wpdb;
$wpdb->query('START TRANSACTION');
try {
	$ref=bin2hex(random_bytes(12)); $id=get_current_user_id();
	$service=get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID;
	$case=Cases::insert('cases',['ref'=>$ref,'customer'=>$id,'service'=>$service,'expert'=>$id,'title'=>'fixture','description'=>'fixture','status'=>'completed','created'=>'2019-01-03 12:00:00','updated'=>'2019-01-04 12:00:00']);
	Cases::insert('history',['case_id'=>$case,'actor'=>$id,'status'=>'completed','reason'=>'fixture','created'=>'2019-01-04 12:00:00']);
	Cases::insert('assignments',['case_id'=>$case,'actor'=>$id,'expert'=>$id,'created'=>'2019-01-03 15:00:00']);
	Cases::insert('messages',['case_id'=>$case,'actor'=>$id,'internal'=>0,'body'=>'fixture','created'=>'2019-01-03 14:00:00']);
	$ws=new Workspace(['from'=>'2019-01-01','to'=>'2019-01-05','service'=>(string)$service]);
	$overview=$ws->overview();$reports=$ws->reports();
	expect_metric((int)$overview->total===1 && (int)$overview->active===0 && (int)$overview->completed===1,'Case cohort counts');
	$measures=array_column($reports['شاخص‌های دوره'],'value','label');
	expect_metric((float)$measures['تا نخستین ارجاع (ساعت)']===3.0 && (float)$measures['تا نخستین تکمیل (ساعت)']===24.0,'First assignment and completion hours');
	expect_metric($measures['سن پرونده فعال (ساعت)']===null && (int)$measures['پیام‌های مشتری']===1,'Insufficient pending-age observations and reply volume');
	expect_metric((int)$reports['تعداد ارجاع به کارشناس'][0]->value===1 && !$reports['پرونده فعال هر کارشناس'],'Assignment volume and workload');
	foreach (['=1+1','  @text',"+label","-label","\ttext","\xEF\xBB\xBF=SUM(1)"] as $cell) {expect_metric(str_starts_with(Workspace::csvCell($cell),"'"),'CSV neutralization');}
	expect_metric(Workspace::csvCell('بیمه')==='بیمه','Persian CSV preservation');
	$late=false; try {new Workspace(['from'=>'2018-01-01','to'=>'2020-01-01']);} catch (InvalidArgumentException $e) {$late=true;}
	expect_metric($late,'Oversized period rejected');
} finally {$wpdb->query('ROLLBACK');}
