<?php
namespace Qotbimeh\Core;

final class PricingLookup {
	public static function inspect(array $table,array $inputs):array {
		$dims=$table['dimensions']??[];$outputs=$table['outputs']??[];$rows=$table['rows']??null;
		PricingInputs::require(!array_diff(array_keys($table),['dimensions','outputs','rows','fallback'])&&is_array($dims)&&array_is_list($dims)&&count($dims)>=1&&count($dims)<=8,'ابعاد جدول معتبر نیست.');
		PricingInputs::require(is_array($outputs)&&array_is_list($outputs)&&count($outputs)>=1&&count($outputs)<=8,'خروجی‌های جدول معتبر نیست.');
		$keys=array_merge($dims,$outputs);
		foreach($keys as $key){Premium::key($key);}
		PricingInputs::require(count(array_unique($keys))===count($keys)&&!array_diff($dims,array_keys($inputs)),'ستون تکراری یا بعد ناشناخته است.');
		PricingInputs::require(is_array($rows)&&array_is_list($rows)&&count($rows)<=1000,'حداکثر هزار ردیف جدول مجاز است.');
		if(isset($table['fallback'])){
			$f=$table['fallback'];
			PricingInputs::require(is_array($f)&&!array_diff($outputs,array_keys($f))&&!array_diff(array_keys($f),$outputs),'تمام خروجی‌های جایگزین را تعیین کنید.');
			foreach($f as $v){PricingInputs::number($v);}
		}
		$errors=[];$groups=[];
		foreach($rows as $i=>$row){
			try{
				PricingInputs::require(is_array($row)&&!array_diff($keys,array_keys($row))&&!array_diff(array_keys($row),$keys),'ستون ناقص یا ناشناخته است.');
				$categories=[];$ranges=[];
				foreach($dims as $key){
					$d=$inputs[$key];
					if(in_array($d['type'],['integer','decimal'],true)){$ranges[]=PricingInputs::interval($d,$row[$key]);}
					else{$categories[]=PricingInputs::value($d,$row[$key]);}
				}
				foreach($outputs as $key){PricingInputs::number($row[$key]);}
				$key=implode('|',$categories);
				foreach($groups[$key]??[] as $prior=>$box){
					$overlap=true;
					foreach($ranges as $axis=>[$lo,$hi]){
						if($lo>$box[$axis][1]||$hi<$box[$axis][0]){$overlap=false;break;}
					}
					PricingInputs::require(!$overlap,'هم‌پوشانی با ردیف داده '.($prior+1));
				}
				$groups[$key][$i]=$ranges;
			}catch(\InvalidArgumentException $e){$errors[$i]=$e->getMessage();}
		}
		return $errors;
	}
	public static function match(array $table,array $inputs,array $values):array {
		foreach($table['dimensions'] as $key){PricingInputs::require(isset($values[$key]),'مقدار بعد جدول لازم است: '.$inputs[$key]['label']);}
		foreach($table['rows'] as $i=>$row){
			foreach($table['dimensions'] as $key){
				$d=$inputs[$key];$v=$values[$key];
				if(in_array($d['type'],['integer','decimal'],true)){
					[$lo,$hi]=PricingInputs::interval($d,$row[$key]);
					if($v<$lo||$v>$hi){continue 2;}
				}elseif($v!==PricingInputs::value($d,$row[$key])){continue 2;}
			}
			return ['index'=>$i+1,'row'=>$row];
		}
		PricingInputs::require(isset($table['fallback']),'هیچ ردیف تعرفه منطبق نیست.');
		return ['fallback'=>true,'row'=>$table['fallback']];
	}
}
