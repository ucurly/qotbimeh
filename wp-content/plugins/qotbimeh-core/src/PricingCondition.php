<?php
namespace Qotbimeh\Core;

final class PricingCondition {
	/** Validation walks every branch, including branches that cannot match the supplied facts. */
	public static function matches(array $node,array $inputs,array $values,int &$budget,int $depth=1):bool {
		PricingInputs::require(--$budget>=0&&$depth<=4,'شرط بیش از حد پیچیده است.');
		if(isset($node['mode'])){
			$mode=$node['mode'];$items=$node['items']??null;
			PricingInputs::require(!array_diff(array_keys($node),['mode','items'])&&in_array($mode,['all','any'],true)&&is_array($items)&&array_is_list($items)&&count($items)>=1&&count($items)<=8,'گروه شرط معتبر نیست.');
			$result=$mode==='all';
			foreach($items as $item){
				PricingInputs::require(is_array($item),'شرط معتبر نیست.');
				$match=self::matches($item,$inputs,$values,$budget,$depth+1);
				$result=$mode==='all'?($result&&$match):($result||$match);
			}
			return $result;
		}
		$id=Premium::key($node['input']??null);$op=$node['op']??'';$d=$inputs[$id]??null;
		PricingInputs::require($d&&!array_diff(array_keys($node),['input','op','value']),'شناسه ورودی شرط معتبر نیست.');
		$actual=$values[$id]??null;$raw=$node['value']??null;
		if($op==='in'){
			PricingInputs::require($d['type']==='enum'&&is_array($raw)&&count($raw)>0&&count($raw)<=64,'مجموعه گزینه‌ها معتبر نیست.');
			foreach($raw as $v){PricingInputs::value($d,$v);}return in_array($actual,$raw,true);
		}
		$numeric=in_array($d['type'],['integer','decimal'],true);
		if($op==='range'){
			PricingInputs::require($numeric,'بازه به ورودی عددی نیاز دارد.');
			[$lo,$hi]=PricingInputs::interval($d,$raw);return $actual!==null&&$actual>=$lo&&$actual<=$hi;
		}
		PricingInputs::require(in_array($op,$numeric?['eq','ne','lt','le','gt','ge']:['eq','ne'],true),'عملگر شرط معتبر نیست.');
		$v=PricingInputs::value($d,$raw);
		return $actual!==null&&match($op){'eq'=>$actual===$v,'ne'=>$actual!==$v,'lt'=>$actual<$v,'le'=>$actual<=$v,'gt'=>$actual>$v,'ge'=>$actual>=$v};
	}
}
