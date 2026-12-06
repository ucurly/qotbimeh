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
sms_check(denied_sms(fn()=>Channels::save('kavenegar','','','',true)),'Missing credential denied');
sms_check(denied_sms(fn()=>Channels::save('ippanel',$secret,'','',true)),'Missing IPPanel sender denied');
$reply=[];$count=0;
add_filter('pre_http_request',function($pre,$args,$url)use(&$reply,&$count){
	$count++;sms_check(str_starts_with($url,'https://')&&$args['sslverify']&&$args['redirection']===0,'HTTPS pinned transport');
	return is_wp_error($reply)?$reply:['body'=>wp_json_encode($reply),'response'=>['code'=>200]];
},10,3);
foreach(SmsAdapters::NAMES as $p=>$label){
	Channels::save($p,$secret,'fixture','100000',true);
	$c=Channels::config(Channels::active($p));sms_check($c['secret']===$secret,'Credential round trip '.$p);
	$reply=match($p){'faraz'=>['status'=>'success','data'=>123456],'kavenegar'=>['return'=>['status'=>200],'entries'=>[['messageid'=>123456]]],'melli'=>['RetStatus'=>1,'Value'=>'123456'],'smsir'=>['status'=>1,'data'=>['messageId'=>123456]],'ippanel'=>['data'=>['message_id'=>123456]]};
	sms_check(SmsAdapters::run($p,'pattern',$c,['mobile'=>'+989120000000','pattern'=>'123','vars'=>['token'=>'example']])==='123456','Pattern acceptance '.$p);
	if($p==='faraz'){sms_check(denied_sms(fn()=>SmsAdapters::run($p,'normal',$c)),'Unsupported Faraz standard send denied');continue;}
	$std=match($p){'smsir'=>['status'=>1,'data'=>['messageIds'=>[123456]]],default=>$reply};$reply=$std;
	sms_check(SmsAdapters::run($p,'normal',$c,['mobile'=>'+989120000000','body'=>'نمونه'])==='123456','Standard submission '.$p);
	$reply=match($p){'kavenegar'=>['return'=>['status'=>200],'entries'=>['remaincredit'=>12]],'melli'=>['RetStatus'=>1,'Value'=>'12'],'smsir'=>['status'=>1,'data'=>12],'ippanel'=>['data'=>['credit'=>12]]};
	sms_check((float)SmsAdapters::run($p,'balance',$c)===12.0,'Credit probe '.$p);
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
$reply=['return'=>['status'=>200],'entries'=>[['status'=>10]]];Messages::poll($last->id);Messages::poll($last->id);
$reply=['return'=>['status'=>200],'entries'=>[['status'=>1]]];Messages::poll($last->id);
sms_check(Cases::rows('SELECT state FROM %i WHERE id=%d',Cases::table('dispatch'),$last->id)[0]->state==='delivered','Repeated and older poll cannot regress confirmed delivery');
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
update_user_meta($u,'_qb_channel_sms','1');
$d['fallback']='smsir';$d['maps']['smsir']=['mode'=>'normal'];MessageTemplates::save('registration',$d,true);
function fixture_job($key,$user){Messages::queue($key,'registration',$user,0,[]);return Cases::rows('SELECT id FROM %i WHERE event_key=%s',Cases::table('dispatch'),hash('sha256','sms|'.$key))[0]->id;}
$id=fixture_job('fallback',$u);$codeHttp=401;
$http=function($pre,$args,$url)use(&$codeHttp){return ['body'=>'{}','response'=>['code'=>$codeHttp]];};add_filter('pre_http_request',$http,20,3);
Messages::deliver($id);$r=Cases::rows('SELECT * FROM %i WHERE id=%d',Cases::table('dispatch'),$id)[0];
sms_check($r->provider==='smsir'&&$r->state==='queued','Authentication rejection allows configured transactional fallback');
$codeHttp=503;$id=fixture_job('uncertain',$u);Messages::deliver($id);sms_check(Cases::rows('SELECT state FROM %i WHERE id=%d',Cases::table('dispatch'),$id)[0]->state==='unknown','Unknown outcome never falls back');remove_filter('pre_http_request',$http,20);
$d['retries']=1;$d['fallback']='';MessageTemplates::save('registration',$d,true);
$id=fixture_job('limited',$u);$codeHttp=429;add_filter('pre_http_request',$http,20,3);Messages::deliver($id);
Cases::update('dispatch',['due'=>Cases::now()],['id'=>$id]);Messages::deliver($id);remove_filter('pre_http_request',$http,20);
sms_check(Cases::rows('SELECT state FROM %i WHERE id=%d',Cases::table('dispatch'),$id)[0]->state==='failed','Bounded rate-limit retry');
$id=fixture_job('race',$u);
$script='require "/var/www/html/wp-load.php";add_filter("pre_http_request",function(){usleep(300000);return ["response"=>["code"=>200],"body"=>json_encode(["return"=>["status"=>200],"entries"=>[["messageid"=>123456]]])];});echo \Qotbimeh\Core\Messages::deliver('.(int)$id.')?"accepted":"skipped";';
$jobs=[];for($i=0;$i<2;$i++){$proc=proc_open([PHP_BINARY,'-r',$script],[1=>['pipe','w']],$pipes);$jobs[]=[$proc,$pipes[1]];}
$results=[];foreach($jobs as [$proc,$pipe]){$results[]=stream_get_contents($pipe);fclose($pipe);proc_close($proc);}sort($results);sms_check($results===['accepted','skipped'],'Concurrent PHP workers dispatch once');
$d=MessageTemplates::base('assigned');$d['email']=true;MessageTemplates::save('assigned',$d,true);
$expert=wp_insert_user(['user_login'=>'notify_expert','role'=>'qb_expert','user_email'=>'expert@example.test','user_pass'=>wp_generate_password()]);
update_user_meta($expert,'_qb_channel_email','1');update_option('qb_email_sender','sender@example.test');
$case=Cases::insert('cases',['ref'=>bin2hex(random_bytes(12)),'customer'=>$u,'service'=>1,'expert'=>$expert,'title'=>'fixture','description'=>'fixture','status'=>'review','created'=>Cases::now(),'updated'=>Cases::now()]);
$mailCount=0;add_filter('pre_wp_mail',function()use(&$mailCount){$mailCount++;return true;});
foreach(['first','revoked','suspended'] as $step){
	Messages::queue($step,'assigned',$expert,$case,['case_number'=>'fixture']);
	$job=Cases::rows('SELECT id FROM %i WHERE event_key=%s',Cases::table('dispatch'),hash('sha256','email|'.$step))[0]->id;
	if($step==='revoked'){Cases::update('cases',['expert'=>0],['id'=>$case]);}
	if($step==='suspended'){Cases::update('cases',['expert'=>$expert],['id'=>$case]);update_user_meta($expert,'_qb_status','suspended');}
	$accepted=Messages::deliver($job);sms_check($accepted===($step==='first'),'Email authorization '.$step);
}
sms_check($mailCount===1,'Only authorized mail submitted');update_option('qb_template_assigned',0);
$d=MessageTemplates::base('created');$d['provider']='kavenegar';$d['maps']=['kavenegar'=>['mode'=>'normal']];MessageTemplates::save('created',$d,true);
update_option('qb_in_app_created',0);$reply=new WP_Error('timeout');wp_set_current_user($u);
$service=get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID;
$ref=Cases::mutate('','create',['token'=>wp_generate_uuid4(),'service'=>$service,'title'=>'آزمون','body'=>'نمونه']);
Messages::work();sms_check(Cases::one($ref)->status==='submitted','Delivery failure preserves committed case');
$del=Cases::rows("SELECT state FROM %i WHERE case_id=%d AND event='created'",Cases::table('dispatch'),Cases::one($ref)->id);
sms_check(count($del)===1 && $del[0]->state==='unknown','Committed case event routed once');
sms_check(!Cases::notices(),'Independent in-app visibility');delete_option('qb_in_app_created');update_option('qb_template_created',0);
wp_set_current_user($u);sms_check(denied_sms(fn()=>Channels::save('kavenegar','secret','','',true)),'Unauthorized configuration denied');
wp_set_current_user(1);update_option('qb_template_otp',0);sms_check(!$provider->configured(),'Unavailable OTP fails closed');
foreach(array_keys(SmsAdapters::NAMES) as $p){update_option('qb_active_'.$p,0);}
update_option('qb_template_registration',0);
update_option(Schema::OPTION,5);Schema::upgrade();Schema::upgrade();sms_check(Schema::ready()&&get_userdata($u),'Repeatable upgrade preserves identity');
