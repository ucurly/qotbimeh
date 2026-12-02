<?php
namespace Qotbimeh\Core;

final class FormPortal {
	public static function dispatch(): void {
		Cases::actor();Cases::allowed(!Cases::staff());
		$token=CasePortal::query('draft');$service=absint(CasePortal::query('service'));$r=$token?FormRequests::owned($token):null;
		if($r){$v=Forms::version($r->version_id);}else{$form=Forms::available($service);Cases::allowed($form);$v=Forms::version($form->published);}
		$schema=json_decode($v->schema_json,true);$errors=[];$notice='';
		if($_SERVER['REQUEST_METHOD']==='POST'){
			Cases::allowed(wp_verify_nonce(Portal::input('_wpnonce'),Portal::nonce_action().$token.':'.$service));
			$op=Portal::input('intent');$revision=absint(Portal::input('revision'));
			try{
				if($op==='start' && !$r){$r=FormRequests::start($service,Portal::input('token'));wp_safe_redirect(CasePortal::url('request',['draft'=>$r->token]),303);exit;}
				Cases::allowed($r);
				if($op==='submit'){$ref=FormRequests::submit($token,$revision);wp_safe_redirect(CasePortal::url('case',['ref'=>$ref,'saved'=>1]),303);exit;}
				Cases::allowed(in_array($op,['prev','next','save','discard'],true) && ($op!=='discard'||Portal::input('confirm')==='1'));
				$incoming=isset($_POST['answers'])&&is_array($_POST['answers'])?wp_unslash($_POST['answers']):[];
				$uploads=[];foreach($_FILES as $name=>$file){if(!str_starts_with($name,'file_')||!is_array($file['name']??null)){continue;}
					foreach(array_keys($file['name']) as $n){$uploads[substr($name,5)][]=array_map(fn($part)=>$part[$n]??null,$file);}
				}
				$errors=FormRequests::edit($token,$revision,$op,$incoming,$uploads,is_array($_POST['remove']??null)?array_filter($_POST['remove'],'is_string'):[]);
				if($op==='discard'){wp_safe_redirect(Portal::url('account'),303);exit;}
				$r=FormRequests::owned($token);$notice=$errors?'فیلدهای مشخص‌شده را بررسی کنید.':'پیش‌نویس ذخیره شد.';
			}catch(\InvalidArgumentException|\RuntimeException $e){$notice=$e->getMessage();}
		}
		if($r && $r->state==='submitted'){$ref=Cases::rows('SELECT ref FROM %i WHERE id=%d',Cases::table('cases'),$r->case_id)[0]->ref;wp_safe_redirect(CasePortal::url('case',['ref'=>$ref]),303);exit;}
		Cases::allowed(!$r || in_array($r->state,['draft','review'],true));
		$raw=$r?json_decode($r->answers,true):[];$idx=$r?(int)$r->step:0;$files=$r?FormRequests::files($r->id):[];$preview=false;
		global $wp_query;$wp_query->is_404=false;status_header(200);$template=locate_template('dynamic-request.php');if(!$template){wp_die('قالب درخواست آماده نیست.','',['response'=>503]);}include $template;exit;
	}
}
