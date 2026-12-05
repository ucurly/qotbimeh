<?php
namespace Qotbimeh\Core;

/** Contract 2 values use scaled integers internally and decimal strings at the boundary. */
final class PricingInputs {
	public static function require(bool $valid,string $message):void {
		if(!$valid){throw new \InvalidArgumentException($message);}
	}
	public static function number($raw,int $precision=0,bool $signed=false):int {
		self::require(is_string($raw)||is_int($raw),'عدد را به صورت متن یا عدد صحیح وارد کنید.');
		$value=str_replace('٫','.',PersianDate::latin(trim((string)$raw)));
		$negative=$signed&&str_starts_with($value,'-');if($negative){$value=substr($value,1);}
		self::require((bool)preg_match('/^([0-9]{1,11})(?:\.([0-9]{1,4}))?$/D',$value,$parts),'قالب عدد معتبر نیست.');
		$fraction=$parts[2]??'';
		self::require(strlen($fraction)<=$precision,'تعداد ارقام اعشار بیش از دقت تعریف شده است.');
		$scaled=(int)($parts[1].str_pad($fraction,$precision,'0'));
		self::require($scaled<=Premium::LIMIT,'مقدار عددی از محدوده خارج است.');
		return $negative?-$scaled:$scaled;
	}
	public static function value(array $d,$raw){
		if(in_array($d['type'],['integer','decimal'],true)){
			$p=$d['precision']??0;$v=self::number($raw,$p,true);
			foreach(['min','max'] as $limit){
				if(isset($d[$limit])){
					$n=self::number($d[$limit],$p,true);
					self::require($limit==='min'?$v>=$n:$v<=$n,'ورودی خارج از محدوده است: '.$d['label']);
				}
			}
			return $v;
		}
		if($d['type']==='boolean'&&is_bool($raw)){$raw=$raw?'yes':'no';}
		$options=$d['type']==='boolean'?['yes','no']:$d['options'];
		self::require(in_array($raw,$options,true),'گزینه معتبر لازم است: '.$d['label']);
		return $raw;
	}
	public static function definitions(array $inputs):void {
		self::require(count($inputs)<=32,'حداکثر ۳۲ ورودی مجاز است.');
		foreach($inputs as $id=>$d){
			Premium::key($id);
			self::require(is_array($d)&&!array_diff(array_keys($d),['label','type','required','unit','help','precision','min','max','options','default','field','version']),'ساختار ورودی معتبر نیست.');
			foreach(['label','help','unit'] as $key){
				$v=$d[$key]??'';
				self::require(is_string($v)&&($key!=='label'||trim($v)!=='')&&mb_strlen($v)<=180&&strip_tags($v)===$v,'متن ورودی معتبر نیست.');
			}
			$type=$d['type']??'';
			self::require(in_array($type,['integer','decimal','boolean','enum'],true)&&is_bool($d['required']??null),'نوع و وضعیت الزامی را مشخص کنید.');
			$p=$d['precision']??0;
			self::require(is_int($p)&&($type==='decimal'?($p>=1&&$p<=4):$p===0),'دقت اعشاری معتبر نیست.');
			if(isset($d['min'])||isset($d['max'])){
				self::require(in_array($type,['decimal','integer'],true),'کران فقط برای ورودی عددی است.');
				$min=isset($d['min'])?self::number($d['min'],$p,true):-Premium::LIMIT;
				self::require(!isset($d['max'])||self::number($d['max'],$p,true)>=$min,'کران عددی نامعتبر است.');
			}
			if($type==='enum'){
				$o=$d['options']??null;self::require(is_array($o)&&array_is_list($o)&&count($o)>0&&count($o)<=64,'گزینه‌ها معتبر نیستند.');
				foreach($o as $key){Premium::key($key);}
				self::require(count(array_unique($o))===count($o),'گزینه تکراری است.');
			}
			if(isset($d['default'])){self::require(!$d['required'],'پیش‌فرض تنها برای ورودی اختیاری است.');self::value($d,$d['default']);}
			if(isset($d['field'])||isset($d['version'])){
				self::require(is_string($d['field']??null)&&preg_match('/^[a-z][a-z0-9_]{0,47}$/D',$d['field'])===1&&is_int($d['version']??null)&&$d['version']>0,'نگاشت نسخه فرم معتبر نیست.');
			}
		}
	}
	public static function mapped(array $inputs,int $service):void {
		$versions=[];
		foreach($inputs as $d){
			if(!isset($d['field'])){continue;}
			$id=$d['version'];
			self::require(!$versions||isset($versions[$id]),'ورودی‌های فرم باید به یک نسخه مشترک اشاره کنند.');
			if(!isset($versions[$id])){
				$v=Forms::version($id);
				self::require($v&&(int)$v->service===$service,'نسخه فرم متعلق به این خدمت نیست.');
				$fields=[];
				foreach(json_decode($v->schema_json,true)['steps'] as $step){$fields+=array_column($step['fields'],null,'id');}
				$versions[$id]=$fields;
			}
			$f=$versions[$id][$d['field']]??[];
			$types=['integer'=>['integer'],'decimal'=>['integer','decimal'],'boolean'=>['boolean','check'],'enum'=>['select','radio']];
			self::require(in_array($f['type']??'',$types[$d['type']],true),'نوع فیلد فرم با ورودی سازگار نیست.');
			if($d['type']==='enum'){self::require(!array_diff(array_keys($f['options']),$d['options']),'گزینه‌های فرم در تعرفه پوشش داده نشده‌اند.');}
		}
	}
	public static function resolve(array $defs,array $raw):array {
		self::require(!array_diff_key($raw,$defs),'ورودی ناشناخته است.');
		$values=[];$snapshot=[];
		foreach($defs as $id=>$d){
			$v=$raw[$id]??null;
			if($v===null||$v===''){
				self::require(!$d['required'],'ورودی الزامی است: '.$d['label']);
				if(!isset($d['default'])){continue;}
				$v=$d['default'];
			}
			$values[$id]=self::value($d,$v);$snapshot[$id]=$d['type']==='boolean'?$values[$id]:(string)$v;
		}
		return [$values,$snapshot];
	}
	/** Integer interval endpoints inclusive, after conversion to the dimension's declared precision. */
	public static function interval(array $d,$range):array {
		self::require(is_string($range)&&preg_match('/^([\[(])([^,]+),([^,]+)([\])])$/D',$range,$m)===1,'بازه را به شکل [1,5) وارد کنید.');
		$lo=self::value($d,$m[2])+($m[1]==='('?1:0);
		$hi=self::value($d,$m[3])-($m[4]===')'?1:0);
		self::require($lo<=$hi,'بازه تهی یا معکوس است.');return [$lo,$hi];
	}
}
