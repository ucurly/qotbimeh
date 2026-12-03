<?php
namespace Qotbimeh\Core;

/** Dispatches external channels from committed application notifications. */
final class Messages {
	public static function mask($channel,$destination): string {
		if(!$destination){return '';}
		return $channel==='email'?mb_substr($destination,0,1).'•••@•••':'••••'.substr($destination,-3);
	}
	public static function welcome($owner): void {
		try {self::queue('welcome-'.$owner,'registration',$owner,0,[]);}
		catch (\Throwable $e) {Access::audit('notification_enqueue_failed',0,'failed');}
	}
	public static function queue($key,$event,$owner,$case,$values): void {
		$version=(int)get_option('qb_template_'.$event);
		if (!$version) {return;}
		$d=MessageTemplates::load($version);
		if(isset($values['_notice_time']) && ($d['activated']??'')>$values['_notice_time']){return;}
		unset($values['_notice_time']);
		foreach (['sms'=>$d['provider'],'email'=>!empty($d['email'])?'wp_mail':''] as $channel=>$provider) {
			if (!$provider || !self::consents($owner,$channel)) {continue;}
			global $wpdb;
			Cases::write($wpdb->query($wpdb->prepare("INSERT INTO %i (event_key,event,owner,case_id,version,provider,channel,state,context,created,updated,due) VALUES (%s,%s,%d,%d,%d,%s,%s,'queued',%s,UTC_TIMESTAMP(),UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL %d MINUTE)) ON DUPLICATE KEY UPDATE id=id",Cases::table('dispatch'),hash('sha256',$channel.'|'.$key),$event,$owner,$case,$version,$provider,$channel,wp_json_encode($values),(int)($d['delay']??0))));
		}
	}
	private static function consents($owner,$channel): bool {
		return get_user_meta($owner,'_qb_channel_'.$channel,true)==='1';
	}
	private static function collect(): void {
		global $wpdb;
		Forms::tx(static function(){
			$rows=Cases::rows('SELECT n.*,c.ref FROM %i n JOIN %i c ON n.case_id=c.id WHERE n.routed=0 ORDER BY n.id LIMIT 50 FOR UPDATE',Cases::table('notifications'),Cases::table('cases'));
			foreach($rows as $item){
				$event=$item->variant && get_option('qb_template_'.$item->variant)?$item->variant:$item->event;
				self::queue('notice-'.$item->id,$event,$item->recipient,$item->case_id,['_notice_time'=>$item->created,'case_number'=>$item->ref,'case_status'=>Cases::STATES[$item->case_status]??'','document_name'=>'مدرک پرونده']);
				Cases::update('notifications',['routed'=>1],['id'=>$item->id]);
			}
		});
		$cursor=(int)get_option('qb_deadline_cursor');
		$rows=Cases::rows("SELECT id,ref,expert,deadline FROM %i WHERE id>%d AND expert>0 AND deadline BETWEEN UTC_TIMESTAMP()-INTERVAL 1 DAY AND UTC_TIMESTAMP()+INTERVAL 1 DAY AND status NOT IN ('completed','closed','cancelled') ORDER BY id LIMIT 100",Cases::table('cases'),$cursor);
		foreach ($rows as $c) {
			$event=$c->deadline<=Cases::now()?'overdue':'deadline';
			self::queue(implode('-',[$event,$c->id,$c->expert,$c->deadline]),$event,$c->expert,$c->id,['case_number'=>$c->ref,'deadline'=>$c->deadline]);
		}
		update_option('qb_deadline_cursor',count($rows)===100?end($rows)->id:0,false);
	}
	private static function eligible($row,$user,$values): bool {
		if (!$user || Access::suspended($row->owner) || !self::consents($row->owner,$row->channel)) {return false;}
		if (!$row->case_id) {return Access::customer($user);}
		$c=Cases::rows('SELECT customer,expert,deadline,status FROM %i WHERE id=%d',Cases::table('cases'),$row->case_id)[0]??null;
		if (!$c) {return false;}
		if (in_array($row->event,['deadline','overdue'],true) && ($c->deadline!==($values['deadline']??'') || in_array($c->status,['completed','closed','cancelled'],true) || ($row->event==='overdue')!==($c->deadline<=Cases::now()))) {return false;}
		return in_array($row->event,['assigned','reassigned','reply','deadline','overdue'],true)
			? (int)$c->expert===(int)$user->ID && user_can($user,'qb_staff')
			: (int)$c->customer===(int)$user->ID && Access::customer($user);
	}
	public static function deliver($id,$mobile='',$values=[]): bool {
		global $wpdb;$t=Cases::table('dispatch');
		if(1!==$wpdb->query($wpdb->prepare("UPDATE %i SET state='processing',attempts=attempts+1,updated=UTC_TIMESTAMP() WHERE id=%d AND state='queued' AND due<=UTC_TIMESTAMP()",$t,$id))){return false;}
		$row=Cases::rows('SELECT * FROM %i WHERE id=%d',$t,$id)[0];
		$d=MessageTemplates::load($row->version);$p=$row->provider;$next=$p;$error='';$receipt='';$conn=0;
		try{
			$active=(int)get_option('qb_template_'.$row->event);
			if(!$active){throw new \RuntimeException('cancelled');}
			if($active!==(int)$row->version){
				$current=MessageTemplates::load($active);
				if($row->event==='otp'||empty($current[$row->channel==='email'?'email':'provider'])){throw new \RuntimeException('cancelled');}
			}
			if($row->event!=='otp'){
				$user=get_userdata($row->owner);$values=json_decode($row->context,true);
				if(!self::eligible($row,$user,$values)){throw new \RuntimeException('cancelled');}
				$values+=['customer_name'=>$user->first_name?:'مشتری','brand'=>get_bloginfo('name'),'portal_url'=>Portal::url('account'),'persian_date'=>PersianDate::stamp(Cases::now())];
				if($row->case_id){$case=Cases::rows('SELECT service FROM %i WHERE id=%d',Cases::table('cases'),$row->case_id)[0];$values['service_title']=get_the_title($case->service);}
				if(isset($values['deadline'])){$values['approved_deadline']=PersianDate::stamp($values['deadline']);}
				$mobile=MobileAuth::identity($row->owner)->mobile??'';
			}
			$masked=self::mask($row->channel,$row->channel==='email'?$user->user_email:$mobile);
			Cases::update('dispatch',['masked'=>$masked],['id'=>$id]);
			$body=MessageTemplates::render($d['body'],$values);
			if($row->channel==='email'){
				$from=get_option('qb_email_sender');if(!is_email($from)||!is_email($user->user_email)){throw new \RuntimeException('unconfigured');}
				if(!wp_mail($user->user_email,$d['title'],$body,['From: '.$from])){throw new \RuntimeException('unknown');}
			}else{
				$map=$d['maps'][$p];$conn=Channels::active($p);
				if(!$mobile||!$conn||$map['mode']==='pattern'&&!$map['approved']){throw new \RuntimeException('unconfigured');}
				$c=Channels::config($conn);$c['sender']=$map['sender']?:$c['sender'];
				if(($map['mode']==='normal'||$p==='ippanel')&&!$c['sender']){throw new \RuntimeException('unconfigured');}
				$vars=[];foreach($map['vars'] as $name=>$key){if(!isset($values[$key])){throw new \RuntimeException('mapping');}$vars[$name]=(string)$values[$key];}
				$receipt=SmsAdapters::run($p,$map['mode'],$c,['body'=>$body,'mobile'=>$mobile,'vars'=>$vars,'pattern'=>$map['pattern'],'ref'=>(string)$id]);
			}
			$state='accepted';
		}catch(\Throwable $e){
			$error=in_array($e->getMessage(),['auth','limited','mapping','rejected','unconfigured','cancelled'],true)?$e->getMessage():'unknown';
			$state=match($error){'unknown'=>'unknown','cancelled'=>'cancelled','rejected'=>'rejected',default=>'failed'};
			if($row->event!=='otp' && $error==='limited' && $row->attempts<=$d['retries']){$state='queued';}
			elseif($row->event!=='otp' && in_array($error,['auth','unconfigured','limited'],true) && $p===$d['provider'] && $d['fallback']){$state='queued';$next=$d['fallback'];}
		}
		if($next!==$p){Access::audit('route_'.$p.'_to_'.$next,0,$error);}
		Cases::update('dispatch',['provider'=>$next,'connection'=>$conn,'state'=>$state,'error'=>$error,'receipt'=>$receipt,'updated'=>Cases::now(),'due'=>gmdate('Y-m-d H:i:s',time()+60*(2**min(6,(int)$row->attempts-1)))],['id'=>$id]);
		Access::audit('delivery_'.$state,(int)$row->owner,$error?:'ok');return $state==='accepted';
	}
	/** An authenticated read can advance acceptance to confirmed delivery, never regress it. */
	public static function poll($id) {
		$row=Cases::rows('SELECT * FROM %i WHERE id=%d',Cases::table('dispatch'),$id)[0]??null;
		Cases::allowed($row && $row->receipt && $row->connection && $row->channel==='sms');
		$code=SmsAdapters::run($row->provider,'status',Channels::config($row->connection),['id'=>$row->receipt]);
		$state=$row->state;
		if($row->provider==='kavenegar'){
			$state=match((string)$code){'1','4'=>'pending','10'=>'delivered','11'=>'failed',default=>$state};
		}
		// Once terminal, a delayed carrier report cannot undo the decision.
		if(in_array($row->state,['accepted','pending'],true)){
			Cases::update('dispatch',['status_code'=>(string)$code,'state'=>$state,'error'=>$state==='failed'?'undelivered':''],['id'=>$id,'state'=>$row->state]);
		}
		return $code;
	}
	public static function work(): void {
		if (!Schema::ready()) {return;}
		global $wpdb;$t=Cases::table('dispatch');
		self::collect();update_option('qb_last_worker',time(),false);
		$wpdb->query($wpdb->prepare("UPDATE %i SET state='unknown',error='interrupted' WHERE state='processing' AND updated<UTC_TIMESTAMP()-INTERVAL 5 MINUTE",$t));
		foreach(Cases::rows("SELECT id FROM %i WHERE state='queued' AND event<>'otp' AND due<=UTC_TIMESTAMP() ORDER BY id LIMIT 10",$t) as $row){self::deliver($row->id);}
		foreach(Cases::rows("SELECT id FROM %i WHERE state IN ('accepted','pending') AND channel='sms' AND receipt<>'' AND created>=UTC_TIMESTAMP()-INTERVAL 1 DAY AND due<=UTC_TIMESTAMP() ORDER BY due LIMIT 4",$t) as $job){
			if(1!==$wpdb->query($wpdb->prepare("UPDATE %i SET due=UTC_TIMESTAMP()+INTERVAL 1 HOUR WHERE id=%d AND due<=UTC_TIMESTAMP() AND state IN ('accepted','pending')",$t,$job->id))){continue;}
			try{self::poll($job->id);}catch(\Throwable $e){Access::audit('notification_poll_failed',0,'failed');}
		}
		$days=min(365,max(7,(int)get_option('qb_delivery_days',90)));
		$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE state NOT IN ('processing','queued') AND updated<UTC_TIMESTAMP()-INTERVAL %d DAY LIMIT 100",$t,$days));
	}
}
