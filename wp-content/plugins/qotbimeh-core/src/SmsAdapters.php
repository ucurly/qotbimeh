<?php
namespace Qotbimeh\Core;

/** Operations return a receipt, a numeric balance/status or safe template identifiers. */
final class SmsAdapters {
	public const NAMES=['kavenegar'=>'کاوه‌نگار','melli'=>'ملی پیامک','ippanel'=>'IPPanel','smsir'=>'SMS.ir','faraz'=>'فراز پیامک'];
	public static function capabilities($provider): array {
		if (!isset(self::NAMES[$provider])) {return [];}
		return $provider==='faraz'?['pattern']:['normal','pattern','balance','status'];
	}
	public static function run(string $provider,string $op,array $config,array $p=[]){
		if(!isset(self::NAMES[$provider])){throw new \InvalidArgumentException('سرویس ناشناخته');}
		if (!in_array($op,self::capabilities($provider),true)) {throw new \InvalidArgumentException('unsupported');}
		if(isset($p['mobile'])){
			$mobile=MobileAuth::normalize($p['mobile']);if(!$mobile){throw new \InvalidArgumentException('mapping');}
			$p['mobile']=$provider==='ippanel'?$mobile:'0'.substr($mobile,3);
		}
		$result=self::$provider($op,$config,$p);
		if(in_array($op,['pattern','normal'],true)){return ProviderApi::identifier($result);}
		if($op==='status' && is_string($result) && preg_match('/^[a-zA-Z _-]{1,32}$/D',$result)){return $result;}
		if(in_array($op,['balance','status'],true) && !is_numeric($result)){throw new \RuntimeException('unknown');}
		return $result;
	}
	private static function kavenegar($op,$c,$p){
		[$path,$fields]=match($op){
			'normal'=>['sms/send',['sender'=>$c['sender'],'receptor'=>$p['mobile'],'message'=>$p['body']]],
			'pattern'=>['verify/lookup',['receptor'=>$p['mobile'],'template'=>$p['pattern']]+$p['vars']],
			'balance'=>['account/info',[]],'status'=>['sms/status',['messageid'=>$p['id']]],
			default=>throw new \InvalidArgumentException('unsupported')
		};
		$r=ProviderApi::call('https://api.kavenegar.com/v1/'.rawurlencode($c['secret']).'/'.$path.'.json/',$fields,[],'POST',true);
		if(!isset($r['return']['status'])){throw new \RuntimeException('unknown');}
		if(($r['return']['status']??0)!==200){throw new \RuntimeException('rejected');}
		$entry=$r['entries'][0]??$r['entries']??[];
		return $entry[match($op){'balance'=>'remaincredit','status'=>'status',default=>'messageid'}]??null;
	}
	private static function melli($op,$c,$p){
		[$path,$fields]=match($op){
			'normal'=>['SendSMS',['to'=>$p['mobile'],'from'=>$c['sender'],'text'=>$p['body'],'isflash'=>'false']],
			'pattern'=>['BaseServiceNumber',['to'=>$p['mobile'],'bodyId'=>$p['pattern'],'text'=>implode(';',$p['vars'])]],
			'balance'=>['GetCredit',[]],'status'=>['GetDeliveries2',['recId'=>$p['id']]],
			default=>throw new \InvalidArgumentException('unsupported')
		};
		$r=ProviderApi::call('https://rest.payamak-panel.com/api/SendSMS/'.$path,['username'=>$c['account'],'password'=>$c['secret']]+$fields,[],'POST',true);
		if(!isset($r['RetStatus'])){throw new \RuntimeException('unknown');}
		if((int)$r['RetStatus']!==1){throw new \RuntimeException('rejected');}
		if(in_array($op,['normal','pattern'],true) && !preg_match('/^[1-9][0-9]{5,}$/D',(string)($r['Value']??''))){throw new \RuntimeException('unknown');}
		return $r['Value']??null;
	}
	private static function ippanel($op,$c,$p){
		[$path,$method,$fields]=match($op){
			'normal'=>['/sms/send/webservice/single','POST',['sender'=>$c['sender'],'recipient'=>[$p['mobile']],'message'=>$p['body'],'description'=>['summary'=>'Qotbimeh','count_recipient'=>'1']]],
			'pattern'=>['/sms/pattern/normal/send','POST',['code'=>$p['pattern'],'sender'=>$c['sender'],'recipient'=>$p['mobile'],'variable'=>$p['vars']]],
			'balance'=>['/sms/accounting/credit/show','GET',[]],
			'status'=>['/sms/message/show-recipient/message-id/'.rawurlencode($p['id']),'GET',['page'=>0,'per_page'=>1]],
			default=>throw new \InvalidArgumentException('unsupported')
		};
		$r=ProviderApi::call('https://api2.ippanel.com/api/v1'.$path,$fields,['apikey'=>$c['secret']],$method);
		if(!empty($r['errorMessage'])){throw new \RuntimeException('rejected');}
		return match($op){'balance'=>$r['data']['credit']??null,'status'=>$r['data']['deliveries'][0]['status']??null,default=>$r['data']['message_id']??null};
	}
	private static function faraz($op,$c,$p){
		$r=ProviderApi::call('https://api.iranpayamak.com/ws/v1/sms/pattern',['code'=>$p['pattern'],'attributes'=>(object)$p['vars'],'recipient'=>$p['mobile'],'line_number'=>$c['sender'],'number_format'=>'english'],['Api-Key'=>$c['secret'],'Accept'=>'application/json']);
		if(($r['status']??'')!=='success'){throw new \RuntimeException('unknown');}
		return $r['data']??null;
	}
	private static function smsir($op,$c,$p){
		[$path,$method,$fields]=match($op){
			'normal'=>['send/bulk','POST',['lineNumber'=>(int)$c['sender'],'messageText'=>$p['body'],'mobiles'=>[$p['mobile']]]],
			'pattern'=>['send/verify','POST',['mobile'=>$p['mobile'],'templateId'=>(int)$p['pattern'],'parameters'=>array_map(fn($k,$v)=>['name'=>$k,'value'=>$v],array_keys($p['vars']),array_values($p['vars']))]],
			'balance'=>['credit','GET',[]],'status'=>['send/'.rawurlencode($p['id']),'GET',[]],
			default=>throw new \InvalidArgumentException('unsupported')
		};
		$r=ProviderApi::call('https://api.sms.ir/v1/'.$path,$fields,['x-api-key'=>$c['secret']],$method);
		if(!isset($r['status'])){throw new \RuntimeException('unknown');}
		if(($r['status']??0)!==1){throw new \RuntimeException('rejected');}
		return match($op){'normal'=>$r['data']['messageIds'][0]??null,'pattern'=>$r['data']['messageId']??null,'status'=>$r['data']['deliveryState']??null,default=>$r['data']??null};
	}
}
