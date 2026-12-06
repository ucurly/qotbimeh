<?php
namespace Qotbimeh\Core;

/** Server-to-server contracts. A connection has one provider, merchant and currency. */
final class MerchantGateway implements PaymentAdapter {
	public function __construct(private string $provider,private bool $test=false){}
	public function sandbox():bool{return $this->test;}
	public function hosts():array{return match($this->provider){
		'zarinpal'=>[$this->test?'sandbox.zarinpal.com':'payment.zarinpal.com'],
		'zibal'=>['gateway.zibal.ir'],'idpay'=>['idpay.ir'],'nextpay'=>['nextpay.org']
	};}
	private function secret(object $connection):string {
		$name=$connection->credential;
		if(!is_string($name)||!preg_match('/^QB_PAY_[A-Z0-9_]{1,56}$/D',$name)){return '';}
		return (string)(defined($name)?constant($name):getenv($name));
	}
	public function configured(object $connection):bool{
		$key=$this->secret($connection);
		return in_array($this->provider,['zarinpal','nextpay'],true)?(bool)preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$key):($key!==''&&strlen($key)<=256&&!preg_match('/[\s\x00-\x1f]/',$key)&&($this->provider!=='zibal'||$key!=='zibal'));
	}
	private function call(object $c,string $operation,array $body):array {
		Cases::allowed($this->configured($c));$key=$this->secret($c);$headers=[];
		switch($this->provider){
			case 'zarinpal':$url='https://'.$this->hosts()[0].'/pg/v4/payment/'.$operation.'.json';$body['merchant_id']=$key;break;
			case 'nextpay':$url='https://nextpay.org/nx/gateway/'.$operation;$body['api_key']=$key;break;
			case 'zibal':$url='https://gateway.zibal.ir/v1/'.$operation;$body['merchant']=$key;break;
			case 'idpay':$url='https://api.idpay.ir/v1.1/payment'.($operation==='request'?'':'/'.$operation);$headers=['X-API-KEY'=>$key,'X-SANDBOX'=>$this->test?'1':'0'];break;
		}
		return ProviderApi::call($url,$body,$headers,'POST',$this->provider==='nextpay');
	}
	public function initialize(object $c,object $t,string $callback):array{
		Cases::allowed($t->currency==='IRR'&&(int)$t->amount>0&&wp_parse_url($callback,PHP_URL_SCHEME)==='https');
		$amount=(int)$t->amount;
		switch($this->provider){
			case 'zarinpal':
				$r=$this->call($c,'request',['amount'=>$amount,'currency'=>'IRR','callback_url'=>$callback,'description'=>'سفارش '.$t->order_ref]);
				if(($r['data']['code']??null)!==100){throw new \RuntimeException('init_unknown');}
				$ticket=ProviderApi::identifier($r['data']['authority']??null);$url='https://'.$this->hosts()[0].'/pg/StartPay/'.$ticket;break;
			case 'zibal':
				$r=$this->call($c,'request',['amount'=>$amount,'callbackUrl'=>$callback,'description'=>$t->order_ref]);
				if(in_array($r['result']??null,[102,103,104,105,106],true)){return ['state'=>'rejected'];}
				Cases::allowed(($r['result']??null)===100);$ticket=ProviderApi::identifier($r['trackId']??null);$url='https://gateway.zibal.ir/start/'.$ticket;break;
			case 'nextpay':
				if($amount%10!==0){return ['state'=>'rejected'];}
				$r=$this->call($c,'token',['amount'=>intdiv($amount,10),'currency'=>'IRT','order_id'=>$t->ref,'callback_uri'=>$callback]);
				Cases::allowed(($r['code']??null)===-1);$ticket=ProviderApi::identifier($r['trans_id']??null);$url='https://nextpay.org/nx/gateway/payment/'.$ticket;break;
			case 'idpay':
				$r=$this->call($c,'request',['amount'=>$amount,'order_id'=>$t->ref,'callback'=>$callback]);$ticket=ProviderApi::identifier($r['id']??null);$url=$r['link']??'';break;
		}
		return ['ticket'=>$ticket,'redirect'=>PaymentConnections::redirect($url,$this,$callback)];
	}
	public function verify(object $c,object $t):array{
		Cases::allowed($t->currency==='IRR');$ticket=ProviderApi::identifier($t->ticket);
		// Ledger bound this provider ticket to this attempt under a unique index during initialization.
		$result=['order'=>$t->order_ref,'currency'=>'IRR','amount'=>(string)$t->amount,'ticket'=>$ticket];
		switch($this->provider){
			case 'zarinpal':
				$r=$this->call($c,'verify',['amount'=>(int)$t->amount,'authority'=>$ticket]);$data=$r['data']??[];
				Cases::allowed(in_array($data['code']??null,[100,101],true)&&($data['authority']??$ticket)===$ticket);
				$receipt=$data['ref_id']??null;break;
			case 'zibal':
				$r=$this->call($c,'verify',['trackId'=>$ticket]);
				Cases::allowed(in_array($r['result']??null,[100,201],true)&&($r['status']??null)===1&&(string)($r['amount']??'')===(string)$t->amount&&($r['paidAt']??'')!=='');
				$receipt=$r['refNumber']??$ticket;break;
			case 'nextpay':
				Cases::allowed(((int)$t->amount)%10===0);$amount=intdiv((int)$t->amount,10);
				$r=$this->call($c,'verify',['trans_id'=>$ticket,'amount'=>$amount,'currency'=>'IRT']);
				Cases::allowed(($r['code']??null)===0&&(string)($r['amount']??'')===(string)$amount&&($r['order_id']??null)===$t->ref);$receipt=$r['Shaparak_Ref_Id']??null;break;
			case 'idpay':
				$body=['id'=>$ticket,'order_id'=>$t->ref];$r=$this->call($c,'inquiry',$body);
				if((string)($r['status']??'')==='10'){$r=$this->call($c,'verify',$body);}
				Cases::allowed(in_array((string)($r['status']??''),['100','101'],true)&&($r['id']??'')===$ticket&&(string)($r['order_id']??'')===$t->ref&&(string)($r['amount']??'')===(string)$t->amount);
				$receipt=$r['track_id']??null;break;
		}return $result+['state'=>'successful','confirmation'=>ProviderApi::identifier($receipt)];
	}
	public function supportsRefunds():bool{return $this->provider==='nextpay';}
	public function refund(object $connection,object $transaction,object $refund):array{
		if(!$this->supportsRefunds()){return ['state'=>'unsupported'];}
		$base=['refund'=>$refund->ref,'ticket'=>$transaction->ticket,'currency'=>'IRR','amount'=>$refund->amount];
		if($transaction->currency!=='IRR'||(string)$refund->amount!==(string)$transaction->amount||(int)$refund->amount%10!==0){return $base+['state'=>'failed'];}
		$r=$this->call($connection,'verify',['trans_id'=>ProviderApi::identifier($transaction->ticket),'amount'=>intdiv((int)$refund->amount,10),'refund_request'=>'yes_money_back']);
		return $base+(($r['code']??null)===-90?['state'=>'successful','receipt'=>$transaction->ticket]:['state'=>'unknown']);
	}
	public function lookupRefund(object $connection,object $transaction,object $refund):array{return ['state'=>'unsupported'];}
}
