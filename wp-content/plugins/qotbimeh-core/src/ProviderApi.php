<?php
namespace Qotbimeh\Core;

/** Shared outbound transport; adapters own URL construction and result interpretation. */
final class ProviderApi {
	public static function call(string $url, array $data=[], array $headers=[], string $method='POST', bool $form=false): array {
		$hosts=['api.kavenegar.com','rest.payamak-panel.com','api2.ippanel.com','api.sms.ir','api.iranpayamak.com','payment.zarinpal.com','sandbox.zarinpal.com','gateway.zibal.ir','api.idpay.ir','nextpay.org'];
		if (wp_parse_url($url,PHP_URL_SCHEME)!=='https' || !in_array(wp_parse_url($url,PHP_URL_HOST),$hosts,true)) {throw new \InvalidArgumentException('unsupported');}
		$options=['method'=>$method,'timeout'=>8,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>262144,'headers'=>$headers];
		if($method==='GET'){
			if($data){$url.='?'.http_build_query($data,'','&',PHP_QUERY_RFC3986);}
		}else{
			$options['headers']['Content-Type']=$form?'application/x-www-form-urlencoded':'application/json';
			$options['body']=$form?http_build_query($data):wp_json_encode($data);
		}
		global $wp_filter;
		$debug=$wp_filter['http_api_debug']??null;
		unset($wp_filter['http_api_debug']);
		try {$response=wp_safe_remote_request($url,$options);}
		finally {if($debug){$wp_filter['http_api_debug']=$debug;}}

		if(is_wp_error($response)){throw new \RuntimeException('unknown');}
		$status=wp_remote_retrieve_response_code($response);
		if($status===429){throw new \RuntimeException('limited');}
		if(in_array($status,[401,403],true)){throw new \RuntimeException('auth');}
		if($status<200 || $status>=300){throw new \RuntimeException('unknown');}
		$json=json_decode(wp_remote_retrieve_body($response),true);
		if(!is_array($json)){throw new \RuntimeException('unknown');}
		return $json;
	}
	public static function identifier($value): string {
		if((!is_string($value)&&!is_int($value)) || !preg_match('/^[A-Za-z0-9_-]{1,96}$/D',(string)$value) || (string)$value==='0'){throw new \RuntimeException('unknown');}
		return (string)$value;
	}
}
