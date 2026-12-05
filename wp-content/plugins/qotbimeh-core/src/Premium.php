<?php
namespace Qotbimeh\Core;

/** Ordered, integer-only premium arithmetic. No WordPress data access. */
final class Premium {
	public const TYPES=['base','add','subtract','surcharge_bp','discount_bp','factor_bp','minimum','maximum','reject'];
	public const FIELDS=['code','label','type','value','fact','operator','threshold'];
	public const LIMIT=10000000000; // Existing single financial line limit, IRR.
	public static function fail(string $message):never {throw new \InvalidArgumentException($message);}
	private static function integer($v,int $limit):int {
		if(!is_scalar($v)||is_bool($v)){self::fail('عدد صحیح لازم است.');}
		$s=PersianDate::latin(trim((string)$v));
		if(!preg_match('/^[0-9]{1,12}$/D',$s)||(int)$s>$limit){self::fail('عدد خارج از محدوده است.');}
		return (int)$s;
	}
	public static function key($v):string {
		if(!is_string($v)||!preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$v)){self::fail('شناسه لاتین معتبر لازم است.');}
		return $v;
	}
	public static function validate(array $rows):array {
		$rules=[];$errors=[];$codes=[];$floor=0;$cap=self::LIMIT;
		if(!$rows||count($rows)>200){self::fail('تعداد ردیف باید بین یک و دویست باشد.');}
		foreach($rows as $i=>$row){
			try{
				$code=self::key($row['code']??null);$type=$row['type']??'';$label=$row['label']??'';
				if(isset($codes[$code])){self::fail('شناسه تکراری است.');}
				if(!is_string($label)||trim($label)===''||mb_strlen($label)>120||$label!==strip_tags($label)){self::fail('عنوان معتبر لازم است.');}
				if(!in_array($type,self::TYPES,true)){self::fail('عملگر قیمت ناشناخته است.');}
				$value=self::integer($row['value']??'',match($type){'discount_bp'=>10000,'factor_bp','surcharge_bp'=>100000,'reject'=>0,default=>self::LIMIT});
				$fact=$row['fact']??'';$operator=$row['operator']??'';$threshold=$row['threshold']??'';
				if($fact!==''){
					self::key($fact);
					if(!in_array($operator,['eq','ne','lt','le','gt','ge'],true)){self::fail('عملگر شرط معتبر نیست.');}
					$threshold=self::integer($threshold,self::LIMIT);
				}elseif($operator!==''||$threshold!==''||$type==='reject'){self::fail('شرط ناقص است.');}
				if(($type==='base')!==($i===0)||($type==='base'&&$fact!=='')){self::fail('ردیف اول باید تنها پایه و بدون شرط باشد.');}
				if($type==='minimum'||$type==='maximum'){
					if($fact!==''){self::fail('کران‌ها باید بدون شرط باشند.');}
					if($type==='minimum'){$floor=max($floor,$value);}else{$cap=min($cap,$value);}
					if($cap<$floor){self::fail('بیشینه از کمینه کمتر است.');}
				}
				$codes[$code]=true;
				$rules[]=compact('code','label','type','value','fact','operator','threshold');
			}catch(\InvalidArgumentException $e){$errors[$i]=$e->getMessage();}
		}
		return ['rules'=>$rules,'errors'=>$errors];
	}
	public static function calculate(array $rows,array $inputs):array {
		$validated=self::validate($rows);
		if($validated['errors']){self::fail('تعریف تعرفه معتبر نیست.');}
		$balance=0;$steps=[];$facts=[];
		// Bounds apply to the final result, retaining source order within each group.
		$bounds=static fn($r)=>in_array($r['type'],['minimum','maximum'],true);
		$rows=$validated['rules'];
		$ordered=array_merge(array_filter($rows,static fn($r)=>!$bounds($r)),array_filter($rows,$bounds));
		foreach($ordered as $r){
			$before=$balance;$apply=true;$v=(int)$r['value'];$key=$r['fact'];
			if($key!==''){
				$n=self::integer($inputs[$key]??null,self::LIMIT);$facts[$key]=$n;$t=(int)$r['threshold'];
				$apply=match($r['operator']){'eq'=>$n===$t,'ne'=>$n!==$t,'lt'=>$n<$t,'le'=>$n<=$t,'gt'=>$n>$t,'ge'=>$n>=$t};
			}
			if($apply){
				$balance=match($r['type']){
					'base'=>$v,'add'=>$balance+$v,'subtract'=>max(0,$balance-$v),
					'surcharge_bp'=>$balance+intdiv($balance*$v+5000,10000),
					'discount_bp'=>$balance-intdiv($balance*$v+5000,10000),
					'factor_bp'=>intdiv($balance*$v+5000,10000),'minimum'=>max($balance,$v),'maximum'=>min($balance,$v),
					'reject'=>$balance
				};
				if($balance>self::LIMIT){self::fail('مبلغ از سقف ردیف مالی بیشتر است.');}
			}
			$steps[]=['rule'=>$r,'applied'=>$apply,'before'=>$before,'after'=>$balance];
			if($apply && $r['type']==='reject'){return ['eligible'=>false,'amount'=>null,'facts'=>$facts,'steps'=>$steps];}
		}
		return ['eligible'=>true,'amount'=>$balance,'currency'=>'IRR','facts'=>$facts,'steps'=>$steps];
	}
}
