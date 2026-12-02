<?php
namespace Qotbimeh\Core;

final class MessageOtp implements OtpProvider {
	public function id(): string {return 'qb-pattern';}
	public function configured(): bool {
		$v=get_option('qb_template_otp');if(!$v){return false;}
		$d=MessageTemplates::load($v);$p=$d['provider'];if(empty($d['maps'][$p]['approved'])||!Channels::active($p)){return false;}
		try{Channels::config(Channels::active($p));return true;}catch(\Throwable $e){return false;}
	}
	public function deliver(string $mobile,string $code): bool {
		$v=(int)get_option('qb_template_otp');$d=MessageTemplates::load($v);$now=Cases::now();
		$id=Cases::insert('dispatch',['event_key'=>bin2hex(random_bytes(32)),'event'=>'otp','owner'=>0,'version'=>$v,'provider'=>$d['provider'],'state'=>'queued','context'=>'{}','created'=>$now,'updated'=>$now,'due'=>$now]);
		return Messages::deliver($id,$mobile,['otp'=>$code,'expiry_minutes'=>(string)ceil(MobileAuth::ttl()/60)]);
	}
}

