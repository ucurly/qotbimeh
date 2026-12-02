<?php
use Qotbimeh\Core\{Access,Cases,ChannelAdmin,Channels,Delivery,MessageOtp,Messages,MessageTemplates,ProviderApi,Schema,SmsAdapters};
if(PHP_SAPI!=='cli'||!getenv('QB_DISPOSABLE_TEST')){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){exit(1);}
function sms_check($ok,$label){if(!$ok){throw new RuntimeException($label);}echo "$label\n";}
function denied_sms($fn){try{$fn();}catch(Throwable $e){return true;}return false;}
global $wpdb;
wp_set_current_user(get_user_by('login','foundation-test')->ID);
putenv('QB_PROVIDER_KEY='.base64_encode(random_bytes(32)));
$secret=bin2hex(random_bytes(16));
$reply=[];$count=0;
add_filter('pre_http_request',function($pre,$args,$url)use(&$reply,&$count){
	$count++;sms_check(str_starts_with($url,'https://')&&$args['sslverify']&&$args['redirection']===0,'HTTPS pinned transport');
	return is_wp_error($reply)?$reply:['body'=>wp_json_encode($reply),'response'=>['code'=>200]];
},10,3);
foreach(SmsAdapters::NAMES as $p=>$label){
	Channels::save($p,$secret,'fixture','100000',true);
	$c=Channels::config(Channels::active($p));sms_check($c['secret']===$secret,'Credential round trip '.$p);
	$reply=match($p){'kavenegar'=>['return'=>['status'=>200],'entries'=>[['messageid'=>123456]]],'melli'=>['RetStatus'=>1,'Value'=>'123456'],'smsir'=>['status'=>1,'data'=>['messageId'=>123456]],'ippanel'=>['data'=>['message_id'=>123456]]};
	sms_check(SmsAdapters::run($p,'pattern',$c,['mobile'=>'+989120000000','pattern'=>'123','vars'=>['token'=>'example']])==='123456','Pattern acceptance '.$p);
	sms_check(denied_sms(fn()=>SmsAdapters::run($p,'callback',$c)),'Unsupported operation denied');
}
sms_check(denied_sms(fn()=>ProviderApi::call('http://localhost/')),'Arbitrary endpoint denied');
$row=Cases::rows('SELECT secret FROM %i LIMIT 1',Cases::table('connections'))[0];sms_check(!str_contains($row->secret,$secret),'Credential encrypted');
$d=MessageTemplates::base('otp');$d['provider']='kavenegar';$d['maps']=['kavenegar'=>['approved'=>1,'pattern'=>'sample','mode'=>'pattern','vars'=>['token'=>'otp']]];
MessageTemplates::save('otp',$d,true);
$reply=['return'=>['status'=>200],'entries'=>[['messageid'=>123456]]];
$provider=new MessageOtp();$code=(string)random_int(10000000,99999999);
sms_check($provider->configured()&&$provider->deliver('+989120000000',$code),'Synchronous OTP acceptance');
$last=Cases::rows('SELECT * FROM %i ORDER BY id DESC LIMIT 1',Cases::table('dispatch'))[0];
sms_check(!str_contains(json_encode($last),$code)&&$last->state==='accepted','No OTP persisted');
$reply=new WP_Error('timeout');$before=$count;
sms_check(!$provider->deliver('+989120000000',$code)&&$count===$before+1,'Ambiguous OTP fails without fallback');
$u=wp_insert_user(['user_login'=>'notify_fixture','user_pass'=>wp_generate_password(),'role'=>'qb_customer']);
Cases::insert('identity',['user_id'=>$u,'mobile'=>'+989129999998','verified_at'=>Cases::now()]);
update_user_meta($u,'_qb_channel_sms','1');
$d=MessageTemplates::base('registration');$d['provider']='kavenegar';$d['maps']=['kavenegar'=>['mode'=>'normal']];MessageTemplates::save('registration',$d,true);
Messages::welcome($u);Messages::welcome($u);$rows=Cases::rows('SELECT * FROM %i WHERE owner=%d',Cases::table('dispatch'),$u);
sms_check(count($rows)===1,'Delivery idempotency');$id=$rows[0]->id;
update_user_meta($u,'_qb_channel_sms','0');$before=$count;
sms_check(!Messages::deliver($id)&&$before===$count,'Pending delivery respects withdrawn consent');
Cases::update('dispatch',['state'=>'processing','updated'=>'2020-01-01 00:00:00'],['id'=>$id]);
Messages::work();sms_check((Cases::rows('SELECT state FROM %i WHERE id=%d',Cases::table('dispatch'),$id)[0]->state??'unknown')==='unknown','Interrupted delivery not retried');
wp_set_current_user($u);sms_check(denied_sms(fn()=>Channels::save('kavenegar','secret','','',true)),'Unauthorized configuration denied');
wp_set_current_user(1);update_option('qb_template_otp',0);sms_check(!$provider->configured(),'Unavailable OTP fails closed');
foreach(array_keys(SmsAdapters::NAMES) as $p){update_option('qb_active_'.$p,0);}
update_option('qb_template_registration',0);
update_option(Schema::OPTION,5);Schema::upgrade();Schema::upgrade();sms_check(Schema::ready()&&get_userdata($u),'Repeatable upgrade preserves identity');
