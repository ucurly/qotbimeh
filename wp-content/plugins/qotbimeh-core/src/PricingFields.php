<?php
namespace Qotbimeh\Core;

final class PricingFields {
	public static function render(array $defs,bool $simulation=false):void {
		foreach($defs as $id=>$d){
			if(isset($d['field'])&&!$simulation){continue;}
			$label=$d['label'].(empty($d['unit'])?'':' ('.$d['unit'].')');
			$attr=' name="'.esc_attr("facts[$id]").'" '.($d['required']?'required':'');
			echo '<label>'.esc_html($label);
			if(in_array($d['type'],['enum','boolean'],true)){
				$opts=$d['type']==='enum'?array_combine($d['options'],$d['options']):['yes'=>'بله','no'=>'خیر'];
				echo '<select'.$attr.'><option value="">انتخاب کنید</option>';
				foreach($opts as $k=>$v){echo '<option value="'.esc_attr($k).'">'.esc_html($v).'</option>';}echo '</select>';
			}else{echo '<input inputmode="'.($d['type']==='decimal'?'decimal':'numeric').'"'.$attr.'>';}
			if(!empty($d['help'])){echo '<small>'.esc_html($d['help']).'</small>';}echo '</label>';
		}
	}
}
