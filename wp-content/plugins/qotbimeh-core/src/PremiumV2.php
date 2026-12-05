<?php
namespace Qotbimeh\Core;

final class PremiumV2 {
	public const OPS=['base','add','subtract','discount_bp','surcharge_bp','factor_bp','minimum','maximum','reject','multiply','lookup_base','lookup_factor','lookup_add','progressive','single_bracket'];
	public static function check(array $def):void {
		PricingInputs::require(($def['engine']??0)===2&&!array_diff(array_keys($def),['engine','inputs','tables','rules','rounding']),'قرارداد محاسبه ناشناخته است.');
		$inputs=$def['inputs']??null;$tables=$def['tables']??null;$rules=$def['rules']??null;
		PricingInputs::require(is_array($inputs)&&is_array($tables)&&count($tables)<=8&&is_array($rules)&&array_is_list($rules)&&count($rules)>0&&count($rules)<=100,'ساختار تعرفه پیشرفته معتبر نیست.');
		PricingInputs::definitions($inputs);
		$round=$def['rounding']??[];
		PricingInputs::require(is_array($round)&&!array_diff(array_keys($round),['mode','quantum','precision'])&&in_array($round['precision']??0,[0,1,2,3,4],true),'دقت محاسبه معتبر نیست.');
		PricingInputs::require(in_array($round['mode']??'', ['half_up','down','up'],true)&&in_array($round['quantum']??0,[1,10,100,1000],true),'تنظیم گردکردن معتبر نیست.');
		$total=0;
		foreach($tables as $key=>$table){
			Premium::key($key);PricingInputs::require(is_array($table),'جدول معتبر نیست.');
			PricingInputs::require(is_array($table['rows']??null),'ردیف‌های جدول معتبر نیست.');$total+=count($table['rows']);PricingInputs::require($total<=2000,'مجموع ردیف‌های تعرفه بیش از حد است.');
			$errors=PricingLookup::inspect($table,$inputs);
			if($errors){Premium::fail('جدول '.$key.' · ردیف '.(array_key_first($errors)+1).' · '.reset($errors));}
		}
		self::checkRules($rules,$inputs,$tables);
	}
	public static function checkRules(array $rules,array $inputs,array $tables):void {
		$ids=[];$min=0;$max=Premium::LIMIT;
		foreach($rules as $i=>$r){
			$id=Premium::key($r['code']??null);$op=$r['type']??'';$label=$r['label']??null;
			PricingInputs::require(!isset($ids[$id])&&is_string($label)&&trim($label)!==''&&mb_strlen($label)<=120&&strip_tags($label)===$label,'شناسه یا عنوان قاعده معتبر نیست.');
			$ids[$id]=1;
			PricingInputs::require(in_array($op,self::OPS,true)&&in_array($op,['base','lookup_base'],true)===($i===0),'اولین قاعده باید تنها پایه باشد.');
			$keys=['code','label','type','when'];
			if(isset($r['when'])){
				PricingInputs::require($i>0&&is_array($r['when'])&&!in_array($op,['minimum','maximum'],true),'شرط این قاعده معتبر نیست.');
				$budget=32;PricingCondition::matches($r['when'],$inputs,[],$budget);
			}
			if(str_starts_with($op,'lookup_')){
				$keys=array_merge($keys,['table','output']);$t=$tables[Premium::key($r['table']??null)]??[];
				PricingInputs::require(in_array($r['output']??null,$t['outputs']??[],true),'خروجی جدول موجود نیست.');
			}elseif(in_array($op,['multiply','progressive','single_bracket'],true)){
				$keys[]='input';$d=$inputs[Premium::key($r['input']??null)]??[];
				PricingInputs::require(in_array($d['type']??'',['integer','decimal'],true),'ورودی عددی لازم است.');
				if($op!=='multiply'){
					$keys[]='tiers';$tiers=$r['tiers']??null;
					PricingInputs::require(is_array($tiers)&&array_is_list($tiers)&&count($tiers)>=1&&count($tiers)<=32,'پله‌ها معتبر نیستند.');
					$lo=0;
					foreach($tiers as $tier){
						PricingInputs::require(is_array($tier)&&!array_diff(array_keys($tier),['to','rate']),'ساختار پله معتبر نیست.');
						$hi=PricingInputs::number($tier['to']??null,$d['precision']??0);
						PricingInputs::require($hi>$lo,'کران پله باید صعودی باشد.');$lo=$hi;
						PricingInputs::number($tier['rate']??null);
					}
				}
			}elseif($op==='reject'){PricingInputs::require(isset($r['when']),'رد درخواست به شرط نیاز دارد.');}
			else{
				$keys[]='value';$v=PricingInputs::number($r['value']??null);
				if($op==='discount_bp'){PricingInputs::require($v<=10000,'تخفیف بیش از صد درصد است.');}
				if($op==='minimum'){$min=max($min,$v);}
				if($op==='maximum'){$max=min($max,$v);}
			}
			PricingInputs::require(!array_diff(array_keys($r),$keys)&&$min<=$max,'تنظیم اضافی یا کران ناسازگار است.');
		}
	}
	private static function product(int $a,int $b):int {
		PricingInputs::require(!$a||$b<=intdiv(PHP_INT_MAX,$a),'حاصل ضرب از ظرفیت محاسبه بیشتر است.');
		return $a*$b;
	}
	private static function rounded(int $numerator,int $denominator,string $mode):int {
		$q=intdiv($numerator,$denominator);$rem=$numerator%$denominator;
		return $q+(($mode==='up'&&$rem>0)||($mode==='half_up'&&$rem>=intdiv($denominator+1,2))?1:0);
	}
	private static function display(int $scaled,int $precision):int|string {
		if(!$precision){return $scaled;}
		$unit=10**$precision;
		return intdiv($scaled,$unit).'.'.str_pad((string)($scaled%$unit),$precision,'0',STR_PAD_LEFT);
	}
	public static function calculate(array $def,array $raw):array {
		// The stored contract was validated at draft save and publication.
		[$facts,$snapshot]=PricingInputs::resolve($def['inputs'],$raw);
		$round=$def['rounding'];$mode=$round['mode'];$precision=$round['precision']??0;$moneyScale=10**$precision;
		$balance=0;$steps=[];$eligible=true;
		$bounds=[];$normal=[];
		foreach($def['rules'] as $rule){
			if(in_array($rule['type'],['minimum','maximum'],true)){$bounds[]=$rule;}else{$normal[]=$rule;}
		}
		$cache=[];
		foreach(array_merge($normal,[['type'=>'round','label'=>'گردکردن نهایی']],$bounds) as $r){
			$budget=32;$apply=!isset($r['when'])||PricingCondition::matches($r['when'],$def['inputs'],$facts,$budget);
			$before=$balance;$extra=[];$op=$r['type'];
			if($apply){
				$v=(int)PersianDate::latin((string)($r['value']??0));
				if(str_starts_with($op,'lookup_')){
					$key=$r['table'];$cache[$key]??=PricingLookup::match($def['tables'][$key],$def['inputs'],$facts);
					$extra['match']=$cache[$key];$v=PricingInputs::number($cache[$key]['row'][$r['output']]);
				}
				switch($op){
					case 'round':$unit=$round['quantum']*$moneyScale;$balance=self::product(self::rounded($balance,$unit,$mode),$unit);break;
					case 'base':case 'lookup_base':$balance=$v*$moneyScale;break;
					case 'add':case 'lookup_add':$balance+=$v*$moneyScale;break;
					case 'subtract':$balance=max(0,$balance-$v*$moneyScale);break;
					case 'minimum':$balance=max($v*$moneyScale,$balance);break;
					case 'maximum':$balance=min($v*$moneyScale,$balance);break;
					case 'reject':$eligible=false;break;
					case 'lookup_factor':case 'factor_bp':case 'discount_bp':case 'surcharge_bp':
						$amount=self::rounded(self::product($balance,$v),10000,$mode);
						$balance=match($op){'discount_bp'=>$balance-$amount,'surcharge_bp'=>$balance+$amount,default=>$amount};break;
					case 'multiply':case 'progressive':case 'single_bracket':
						$key=$r['input'];PricingInputs::require(isset($facts[$key]),'ورودی محاسبه لازم است: '.$key);
						$n=$facts[$key];PricingInputs::require($n>=0,'ضریب یا مقدار پله باید نامنفی باشد.');$scale=10**($def['inputs'][$key]['precision']??0);
						if($op==='multiply'){$balance=self::rounded(self::product($balance,$n),$scale,$mode);break;}
						$lo=0;$sum=0;$hit=false;
						foreach($r['tiers'] as $tier){
							$hi=PricingInputs::number($tier['to'],$def['inputs'][$key]['precision']??0);
							if($op==='progressive'||$n<=$hi){
								$units=$op==='progressive'?min($n,$hi)-$lo:$n;
								$cost=self::product($units,PricingInputs::number($tier['rate'])*$moneyScale);
								PricingInputs::require($sum<=PHP_INT_MAX-$cost,'جمع پله‌ها بیش از ظرفیت است.');
								$sum+=$cost;$extra['tiers'][]=['units_scaled'=>$units,'rate'=>$tier['rate']];
							}
							if($n<=$hi){$hit=true;break;}$lo=$hi;
						}
						PricingInputs::require($hit,'ورودی بیرون از آخرین پله است.');
						$increment=self::rounded($sum,$scale,$mode);
						PricingInputs::require($increment<=Premium::LIMIT*$moneyScale,'مبلغ پله از محدوده خارج است.');$balance+=$increment;break;
				}
				PricingInputs::require($balance<=Premium::LIMIT*$moneyScale,'مبلغ از سقف مالی تجاوز می‌کند.');
			}
			$steps[]=['rule'=>$r,'before'=>self::display($before,$precision),'after'=>self::display($balance,$precision),'applied'=>$apply]+$extra;
			if(!$eligible){break;}
		}
		return ['engine'=>2,'eligible'=>$eligible,'amount'=>$eligible?intdiv($balance,$moneyScale):null,'currency'=>'IRR','rounding'=>$round,'inputs'=>$def['inputs'],'facts'=>$snapshot,'steps'=>$steps];
	}
}
