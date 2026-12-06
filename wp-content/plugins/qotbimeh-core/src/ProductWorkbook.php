<?php
namespace Qotbimeh\Core;

/** Stage only parsed cells and generated declarations, scoped to one administrator and product revision. */
final class ProductWorkbook {
	private const FIELDS=['label'=>'نام پوشش','key'=>'شناسه مشترک پوشش','help'=>'توضیح','limit'=>'سقف تعهد (ریال)','person'=>'سقف هر نفر','event'=>'سقف هر رویداد','aggregate'=>'سقف تجمعی','deductible'=>'فرانشیز ثابت','percent'=>'فرانشیز (صدم درصد)'];
	private static function cache($token):string{return 'qb_coverage_'.get_current_user_id().$token;}
	public static function upload($id,$rev):string{
		$f=$_FILES['workbook']??[];Cases::allowed(($f['error']??1)===UPLOAD_ERR_OK&&is_uploaded_file($f['tmp_name']));
		$sheets=TariffWorkbook::read($f['tmp_name']);$token=wp_generate_uuid4();
		set_transient(self::cache($token),compact('id','rev','sheets'),900);return $token;
	}
	public static function preview($id,$token,$sheet,$mapping):void{
		$v=get_transient(self::cache($token));Cases::allowed($v&&(int)$v['id']===$id&&isset($v['sheets'][$sheet])&&is_array($mapping));
		$rows=$v['sheets'][$sheet];$headers=$rows[1]??[];unset($rows[1]);PricingInputs::require(count($rows)>0&&count($rows)<=40,'بین یک تا چهل پوشش در هر محصول مجاز است.');
		$cols=array_filter(array_intersect_key($mapping,self::FIELDS),'strlen');PricingInputs::require(isset($cols['label'])&&count(array_unique($cols))===count($cols)&&!array_diff($cols,array_keys($headers)),'برای نام پوشش یک ستون مشخص کنید. هر ستون یک بار قابل انتخاب است.');
		$r=Products::get($id);Cases::allowed((int)$r->revision===$v['rev']);$d=json_decode($r->draft,true);
		$proposed=[];$issues=[];
		foreach($rows as $i=>$cells){$row=[];foreach($cols as $key=>$col){$row[$key]=$cells[$col]??'';}
			$row['key']=$row['key']??'c_'.substr(hash('sha256',$row['label']),0,26);
			try{PricingInputs::require(!isset($d['coverage'][$row['key']]),'شناسه پوشش تکراری است.');$next=$d;$next['coverage'][$row['key']]=$row;ProductConfig::clean($next);$d=$next;$proposed[]=$row;}
			catch(\InvalidArgumentException $e){$issues[]='ردیف '.$i.' · '.$e->getMessage();}
		}
		$v['proposed']=$proposed;$v['issues']=$issues;$v['draft']=$d;set_transient(self::cache($token),$v,900);
	}
	public static function commit($id,$token):void{
		$v=get_transient(self::cache($token));Cases::allowed($v&&(int)$v['id']===$id&&isset($v['draft'])&&!$v['issues']);
		Products::change('save',$id,$v['rev'],$v['draft']);delete_transient(self::cache($token));
	}
	public static function screen($id,$token):void{
		$v=get_transient(self::cache($token));Cases::allowed($v&&(int)$v['id']===$id);
		echo '<section><h2>ورود پوشش از اکسل</h2>';
		if(isset($v['proposed'])){
			foreach($v['issues'] as $msg){echo '<p role="alert">'.esc_html($msg).'</p>';}foreach($v['proposed'] as $row){echo '<p>'.esc_html(implode(' · ',$row)).'</p>';}
			if(!$v['issues']){ProductAdmin::form($id);echo '<input type="hidden" name="stage" value="'.esc_attr($token).'">';ProductAdmin::button('coverage_commit','افزودن به پیش‌نویس');echo '</form>';}
		}
		foreach($v['sheets'] as $sheet=>$rows){
			echo '<details><summary>'.esc_html($sheet).'</summary>';ProductAdmin::form($id);echo '<input type="hidden" name="stage" value="'.esc_attr($token).'"><input type="hidden" name="sheet" value="'.esc_attr($sheet).'">';
			foreach(self::FIELDS as $key=>$label){ProductAdmin::select('column['.$key.']',$label,[''=>'انتخاب ستون']+($rows[1]??[]));}
			ProductAdmin::button('coverage_preview','اعتبارسنجی و پیش‌نمایش');echo '</form></details>';
		}echo '</section>';
	}
}
