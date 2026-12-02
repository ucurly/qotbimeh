<?php
use Qotbimeh\Core\{Forms,FormSchema,FormRequests,PersianDate,Cases,Schema};
if(PHP_SAPI!=='cli'||!getenv('QB_DISPOSABLE_TEST')){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){exit(1);}
function forms_ok($test,$name){if(!$test){throw new RuntimeException($name);}echo "$name\n";}
function rejects_form($fn){try{$fn();}catch(InvalidArgumentException|DomainException $e){return true;}return false;}
foreach(['۱۳۹۹/۱۲/۳۰'=>'2021-03-20','۱۴۰۰/۰۱/۰۱'=>'2021-03-21','١٤٠٢/١٢/٢٩'=>'2024-03-19','1403/01/01'=>'2024-03-20'] as $fa=>$iso){forms_ok(PersianDate::iso($fa)===$iso && PersianDate::iso(PersianDate::date($iso))===$iso,'ICU date-only round trip '.$iso);}
forms_ok(rejects_form(fn()=>PersianDate::iso('1402/12/30')),'Invalid Esfand 30');
$zone=get_option('timezone_string');update_option('timezone_string','Asia/Tehran');
forms_ok(str_starts_with(PersianDate::latin(PersianDate::stamp('2024-03-19 20:30:00')),'1403/01/01'),'Local midnight Nowruz');
update_option('timezone_string',$zone);
global $wpdb;
$before=[$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}"),$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}qb_cases"),get_option('qb_otp_length'),get_theme_mod('qb_appearance')];
// Only empty phase-005 tables may be removed from this disposable fixture.
foreach(array_keys(Forms::tables()) as $suffix){
	$table=Cases::table($suffix);
	forms_ok((int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',$table))===0,'Empty disposable fixture '.$suffix);
	$wpdb->query($wpdb->prepare('DROP TABLE %i',$table));
}
$wpdb->query($wpdb->prepare('ALTER TABLE %i DROP COLUMN file_limit',Cases::table('documents')));
$store=new \Qotbimeh\Core\PrivateStorage();$fixture=$store->put(ABSPATH.'index.php');
update_option(Schema::OPTION,4);Schema::upgrade();Schema::upgrade();
forms_ok($before===[$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}"),$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}qb_cases"),get_option('qb_otp_length'),get_theme_mod('qb_appearance')] && Schema::ready(),'Repeated schema 4 upgrade preserves identity, case and configuration data');
$stream=$store->open($fixture);
forms_ok(stream_get_contents($stream)===file_get_contents(ABSPATH.'index.php'),'Existing private object preserved by upgrade');
fclose($stream);$store->discard($fixture);
wp_set_current_user(get_user_by('login','foundation-test')->ID);
$schema=FormSchema::initial();$schema['steps'][0]['fields']=[
	['id'=>'kind','type'=>'select','label'=>'نوع','required'=>true,'options'=>['one'=>'اول','two'=>'دوم']],
	['id'=>'quantity','type'=>'integer','label'=>'تعداد','min'=>'2','max'=>'10','required'=>true,'when'=>['mode'=>'all','items'=>[['field'=>'kind','op'=>'eq','value'=>'one']]]],
	['id'=>'day','type'=>'date','label'=>'تاریخ'],
];
$good=FormSchema::clean($schema,true);
$eval=FormSchema::evaluate($good,['kind'=>'two','quantity'=>'secret','unlisted'=>'secret']);
forms_ok($eval['answers']===['kind'=>'two']&&!$eval['errors'],'Hidden and unknown answers discarded');
$eval=FormSchema::evaluate($good,['kind'=>'one','quantity'=>'۳','day'=>'۱۴۰۳/۰۱/۰۱']);
forms_ok($eval['answers']['quantity']==='3' && $eval['answers']['day']==='2024-03-20','Conditional values normalized');
forms_ok(isset(FormSchema::evaluate($good,['kind'=>'one','quantity'=>'۱'])['errors']['quantity']),'Numeric constraints');
$bad=$schema;$bad['steps'][0]['fields'][1]['when']['items'][0]['field']='quantity';
forms_ok(rejects_form(fn()=>FormSchema::clean($bad,true)),'Self and forward condition references rejected');
$service=get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID;
$id=Forms::change('new',0,0,[],0);
Forms::change('publish',$id,1,$schema,$service);$v1=Forms::get($id)->published;
$admin=get_current_user_id();$owner=get_user_by('login','case-fixture-other')->ID;
wp_set_current_user($owner);
$token=wp_generate_uuid4();$draft=FormRequests::start($service,$token);
forms_ok($draft->version_id===$v1 && !FormRequests::edit($token,1,'save',['kind'=>'two','quantity'=>'secret'],[]),'Owned draft pins version and saves');
forms_ok(json_decode(FormRequests::owned($token)->answers,true)['kind']==='two','Draft resumes saved answer');
$other=wp_insert_user(['user_login'=>'form-owner-test','user_pass'=>wp_generate_password(),'role'=>'qb_customer']);
Cases::insert('identity',['mobile'=>'+989120000088','user_id'=>$other,'verified_at'=>Cases::now()]);
wp_set_current_user($other);
forms_ok(rejects_form(fn()=>FormRequests::owned($token)) && rejects_form(fn()=>FormRequests::edit($token,2,'discard',[],[])),'Second verified customer denied draft read and write');
wp_set_current_user($admin);forms_ok(rejects_form(fn()=>FormRequests::owned($token)),'Staff cannot inspect private draft');
wp_set_current_user($owner);FormRequests::edit($token,2,'next',['kind'=>'two'],[]);
$ref=FormRequests::submit($token,3);forms_ok(FormRequests::submit($token,3)===$ref,'Duplicate final POST returns one existing case');
$oldData=FormRequests::viewData(Cases::one($ref));
forms_ok($oldData['v']->id===$v1 && $oldData['original']===['kind'=>'two'],'Submission linked to immutable definition and canonical answers');
$unfinished=FormRequests::start($service,wp_generate_uuid4());
wp_set_current_user($admin);
$schema['title']='نسخه دوم';Forms::change('save',$id,2,$schema,$service);
forms_ok(Forms::get($id)->published===$v1 && json_decode(Forms::version($v1)->schema_json,true)['title']!==$schema['title'],'Published version immutable during editing');
$copy=Forms::change('duplicate',$id,0,[],0);
forms_ok(rejects_form(fn()=>Forms::change('publish',$copy,1,$schema,$service)),'One active form per service');
Forms::change('publish',$id,3,$schema,$service);wp_set_current_user($owner);
forms_ok(rejects_form(fn()=>FormRequests::edit($unfinished->token,1,'next',['kind'=>'one'],[])),'Obsolete draft requires explicit restart');
forms_ok(FormRequests::viewData(Cases::one($ref))['original']===$oldData['original'],'New publication preserves old case answers');
wp_set_current_user($admin);Forms::change('archive',$id,4,[],0);
forms_ok(!Forms::available($service) && Forms::version($v1)->id===$v1,'Archive retains historical versions');
wp_set_current_user(0);forms_ok(rejects_form(fn()=>Forms::change('new',0,0,[],0)),'Form administration denied to anonymous user');
