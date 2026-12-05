<?php
namespace Qotbimeh\Core;

final class TariffAdmin {
	private const LABELS=['code'=>'شناسه قاعده','label'=>'شرح','type'=>'نوع قاعده','value'=>'مقدار','fact'=>'شناسه ورودی','operator'=>'مقایسه','threshold'=>'مقدار شرط'];
	private const TYPES=['base'=>'مبلغ پایه','add'=>'افزایش ثابت','subtract'=>'کاهش ثابت','surcharge_bp'=>'افزایش نسبی','discount_bp'=>'تخفیف نسبی','factor_bp'=>'ضریب','minimum'=>'کف حق بیمه','maximum'=>'سقف حق بیمه','reject'=>'رد درخواست'];
	private const STATES=['draft'=>'پیش‌نویس','active'=>'فعال','inactive'=>'غیرفعال'];
	public static function boot():void {
		add_action('admin_menu',static function(){add_submenu_page('qb-operations','تعرفه و نرخ‌گذاری','تعرفه و نرخ‌گذاری','manage_options','qb-tariffs',[self::class,'screen']);});
		add_action('admin_post_qb_tariffs',[self::class,'save']);
		add_action('admin_enqueue_scripts',static function(){if(($_GET['page']??'')==='qb-tariffs'){
			wp_enqueue_style('qb-tariffs',plugins_url('../assets/tariffs.css',__FILE__),[],'0.9.0');
			wp_enqueue_script('qb-tariffs',plugins_url('../assets/tariffs.js',__FILE__),[],'0.9.0',true);
		}});
	}
	private static function url($args=[]):string{return add_query_arg(['page'=>'qb-tariffs']+$args,admin_url('admin.php'));}
	private static function stageKey():string{return 'qb_tariff_stage_'.get_current_user_id();}
	private static function begin($op,$id=0,$revision=0):void{
		echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';
		foreach(['action'=>'qb_tariffs','op'=>$op,'id'=>$id,'revision'=>$revision] as $k=>$v){echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';}
		wp_nonce_field('qb_tariff_'.$op.'_'.$id);
	}
	private static function end($label):void{submit_button($label,'primary','submit',false);echo '</form>';}
	private static function field($name,$label,$value='',$required=true):void{
		echo '<label>'.esc_html($label).'<input name="'.esc_attr($name).'" value="'.esc_attr($value).'" '.($required?'required':'').'></label>';
	}
	private static function metadata($row=null):void{
		self::field('service','شناسه خدمت منتشرشده',$row->service??'');self::field('scope','شناسه محدوده تعرفه (لاتین)',$row->scope??'');
		self::field('title','عنوان تعرفه',$row->title??'');
		self::field('starts','از تاریخ (شمسی)',$row?PersianDate::date($row->starts):'');self::field('ends','تا تاریخ (شمسی)',$row?PersianDate::date($row->ends):'');
	}
	public static function save():void {
		if(!current_user_can('manage_options')||Access::suspended(get_current_user_id())||!Schema::ready()){wp_die('دسترسی مجاز نیست.','',['response'=>403]);}
		$p=wp_unslash($_POST);$op=sanitize_key($p['op']??'');$id=absint($p['id']??0);$rev=absint($p['revision']??0);
		check_admin_referer('qb_tariff_'.$op.'_'.$id);$args=[];
		try{
			switch($op){
				case 'draft':
					if(($p['complete']??'')!=='1'){Premium::fail('فرم ناقص دریافت شد. محدودیت شمار ورودی PHP را بررسی کنید.');}
					$rows=$p['rules']??[];if(!is_array($rows)){Premium::fail('ردیف نامعتبر است.');}
					$args['id']=Tariffs::draft($p,array_values($rows),$id,$rev);break;
				case 'copy':
					$r=Tariffs::row($id);$args['id']=Tariffs::draft((array)$r,json_decode($r->rules,true));break;
				case 'activate':case 'deactivate':
					Tariffs::publish($id,$rev,$op==='activate');$args['id']=$id;break;
				case 'simulate':
					$r=Tariffs::row($id);$facts=$p['facts']??[];if(!is_array($facts)){Premium::fail('ورودی نامعتبر است.');}
					$result=Tariffs::compute($r,$facts,current_datetime()->format('Y-m-d'));
					Forms::tx(static function()use($result,$id){Tariffs::record($result);Cases::write(Access::audit('tariff_simulate',$id));});$args=['view'=>'history','id'=>$id];break;
				case 'upload':
					$f=$_FILES['workbook']??[];
					if(($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))!=='xlsx'){Premium::fail('فایل XLSX انتخاب کنید.');}
					$stage=['token'=>wp_generate_uuid4(),'sheets'=>TariffWorkbook::read($f['tmp_name']),'digest'=>hash_file('sha256',$f['tmp_name'])];
					set_transient(self::stageKey(),$stage,15*MINUTE_IN_SECONDS);Cases::write(Access::audit('tariff_inspect'));$args=['view'=>'import'];break;
				case 'preview':case 'commit':
					$s=get_transient(self::stageKey());Cases::allowed($s && hash_equals($s['token'],(string)($p['token']??'')));
					if($op==='preview'){
						$name=$p['sheet']??'';Cases::allowed(isset($s['sheets'][$name]));
						$map=array_intersect_key((array)($p['mapping']??[]),self::LABELS);
						$result=TariffWorkbook::preview($s['sheets'][$name],$map);
						$s['preview']=['name'=>$name,'map'=>$map,'result'=>$result];$s['token']=wp_generate_uuid4();
						set_transient(self::stageKey(),$s,15*MINUTE_IN_SECONDS);$args=['view'=>'import','sheet'=>$name];
					}else{
						$preview=$s['preview']??null;Cases::allowed($preview && !$preview['result']['errors']);
						$rules=$preview['result']['rules'];
						$id=Tariffs::draft($p,$rules,0,0,['token'=>$s['token'],'sheet'=>$preview['name'],'digest'=>$s['digest'],'mapping'=>Forms::json($preview['map']),'row_count'=>count($rules)]);
						if(!empty($p['remember'])){update_user_meta(get_current_user_id(),'qb_tariff_mapping',$preview['map']);}
						delete_transient(self::stageKey());$args['id']=$id;
					}break;
				default:Cases::allowed(false);
			}
		}catch(\InvalidArgumentException $e){wp_die(esc_html($e->getMessage()),'',['response'=>422,'back_link'=>true]);}
		catch(\DomainException $e){wp_die('دسترسی یا نسخه معتبر نیست.','',['response'=>403]);}
		catch(\Throwable $e){wp_die('ثبت انجام نشد. وضعیت و سابقه را بررسی کنید.','',['response'=>503]);}
		wp_safe_redirect(self::url($args),303);exit;
	}
	private static function table(array $headers,array $rows):void{
		echo '<div class="qb-rate-scroll"><table><thead><tr>';
		foreach($headers as $v){echo '<th scope="col">'.esc_html($v).'</th>';}echo '</tr></thead><tbody>';
		foreach($rows as $row){echo '<tr>';foreach($row as $v){echo '<td>'.esc_html((string)$v).'</td>';}echo '</tr>';}echo '</tbody></table></div>';
	}
	private static function import():void{
		self::begin('upload');echo '<label>کارپوشه اکسل (حداکثر ۲ مگابایت)<input type="file" name="workbook" accept=".xlsx" required></label>';self::end('بررسی کارپوشه');
		$s=get_transient(self::stageKey());if(!$s){return;}
		foreach(array_keys($s['sheets']) as $n){echo '<a class="button" href="'.esc_url(self::url(['view'=>'import','sheet'=>$n])).'">'.esc_html($n).'</a> ';}
		$n=sanitize_text_field(wp_unslash($_GET['sheet']??''));if(!isset($s['sheets'][$n])){$n=array_key_first($s['sheets']);}
		$sheet=$s['sheets'][$n];$headers=$sheet[1]??[];echo '<h2>'.esc_html($n).'</h2>';
		$samples=[];foreach(array_slice($sheet,1,3) as $row){$samples[]=array_map(static fn($k)=>$row[$k]??'',array_keys($headers));}self::table($headers,$samples);
		self::begin('preview');echo '<input type="hidden" name="token" value="'.esc_attr($s['token']).'"><input type="hidden" name="sheet" value="'.esc_attr($n).'">';
		$saved=get_user_meta(get_current_user_id(),'qb_tariff_mapping',true);
		foreach(self::LABELS as $field=>$label){
			echo '<label>'.esc_html($label).'<select name="mapping['.esc_attr($field).']"><option value="">انتخاب ستون</option>';
			$selected=$saved[$field]??array_search($field,$headers,true);
			foreach($headers as $col=>$name){echo '<option value="'.esc_attr($col).'" '.selected($selected,$col,false).'>'.esc_html($name).'</option>';}echo '</select></label>';
		}self::end('اعتبارسنجی و پیش‌نمایش');
		$preview=$s['preview']??null;if(!$preview||$preview['name']!==$n){return;}
		$v=$preview['result'];echo '<h2>گزارش اعتبارسنجی</h2>';
		foreach($v['errors'] as $line=>$error){echo '<p role="alert">'.esc_html('ردیف '.$line.' · '.$error).'</p>';}
		foreach($v['warnings'] as $warning){echo '<p>'.esc_html($warning).'</p>';}
		self::table(self::LABELS,$v['rules']);if($v['errors']){return;}
		self::begin('commit');echo '<input type="hidden" name="token" value="'.esc_attr($s['token']).'">';self::metadata();
		echo '<label><input type="checkbox" name="remember" value="1">ذخیره نگاشت برای ورود بعدی</label>';self::end('ثبت پیش‌نویس تعرفه');
	}
	private static function editor($r):void{
		$id=$r->id??0;$rules=$r?json_decode($r->rules,true):[['type'=>'base']];
		if(!$r||$r->state==='draft'){
			self::begin('draft',$id,$r->revision??0);self::metadata($r);
			echo '<p>مبلغ به ریال و نرخ نسبی بر حسب یک ده‌هزارم است. مقدار ۱۰۰ برای نرخ نسبی معادل یک درصد است.</p><div data-rules>';
			foreach($rules as $i=>$rule){
				echo '<fieldset><legend>قاعده '.esc_html($i+1).'</legend>';
				foreach(self::LABELS as $field=>$label){
					$name="rules[$i][$field]";$v=$rule[$field]??'';
					if($field==='type'||$field==='operator'){
						$options=$field==='type'?self::TYPES:[''=>'بدون شرط','eq'=>'برابر','ne'=>'نابرابر','lt'=>'کمتر','le'=>'کمتر یا برابر','gt'=>'بیشتر','ge'=>'بیشتر یا برابر'];
						echo '<label>'.esc_html($label).'<select name="'.esc_attr($name).'">';
						foreach($options as $key=>$text){echo '<option value="'.esc_attr($key).'" '.selected($v,$key,false).'>'.esc_html($text).'</option>';}echo '</select></label>';
					}else{self::field($name,$label,$v,!in_array($field,['fact','threshold'],true));}
				}echo '<button type="button" class="button" data-remove>حذف ردیف</button></fieldset>';
			}echo '</div><button type="button" class="button" data-add>افزودن قاعده</button><input type="hidden" name="complete" value="1"> ';self::end('ذخیره پیش‌نویس');
		}else{self::table(self::LABELS,$rules);}
		if(!$r){return;}
		foreach(['copy'=>'ساخت نسخه جدید',($r->state==='active'?'deactivate':'activate')=>($r->state==='active'?'غیرفعال‌سازی':'فعال‌سازی')] as $op=>$label){self::begin($op,$id,$r->revision);self::end($label);}
		echo '<h2>محاسبه آزمایشی</h2>';self::begin('simulate',$id);
		foreach(array_unique(array_filter(array_column($rules,'fact'))) as $fact){self::field('facts['.$fact.']',$fact);}self::end('محاسبه و ثبت جزئیات');
		$previous=Cases::rows('SELECT version,rules,starts,ends FROM %i WHERE service=%d AND scope=%s AND version<%d ORDER BY version DESC LIMIT 1',Cases::table('tariffs'),$r->service,$r->scope,$r->version)[0]??null;
		if($previous){echo '<details><summary>مقایسه با نسخه '.esc_html($previous->version).'</summary><h3>قبل</h3><p>'.esc_html(PersianDate::date($previous->starts).' – '.PersianDate::date($previous->ends)).'</p>';self::table(self::LABELS,json_decode($previous->rules,true));echo '<h3>اکنون</h3>';self::table(self::LABELS,$rules);echo '</details>';}
	}
	public static function screen():void{
		if(!current_user_can('manage_options')||Access::suspended(get_current_user_id())||!Schema::ready()){wp_die('دسترسی مجاز نیست.','',['response'=>403]);}
		$view=sanitize_key($_GET['view']??'list');$id=absint($_GET['id']??0);$page=max(1,min(10000,absint($_GET['pg']??1)));
		echo '<div class="wrap qb-rates" dir="rtl"><h1>تعرفه و نرخ‌گذاری</h1><nav>';
		foreach(['list'=>'نسخه‌ها','new'=>'تعرفه جدید','import'=>'ورود از اکسل','history'=>'سوابق محاسبه و ورود'] as $k=>$label){echo '<a class="button" href="'.esc_url(self::url(['view'=>$k])).'">'.esc_html($label).'</a> ';}echo '</nav>';
		if($view==='import'){self::import();}
		elseif($view==='history'){
			$calc=Cases::rows('SELECT * FROM %i ORDER BY id DESC LIMIT 21 OFFSET %d',Cases::table('premium_snapshots'),20*($page-1));
			foreach(array_slice($calc,0,20) as $c){
				$v=json_decode($c->result,true);echo '<details><summary>'.esc_html($v['title'].' · '.($v['eligible']?number_format_i18n($v['amount']).' ریال':'رد درخواست').' · '.PersianDate::stamp($c->created)).'</summary><p>'.esc_html('کاربر '.$c->actor.' · نسخه '.$v['version'].' · '.($c->bill?'سند '.$c->bill:'محاسبه آزمایشی')).'</p>';
				foreach($v['facts'] as $key=>$value){echo '<p>'.esc_html($key.' = '.$value).'</p>';}
				self::table(['قاعده','نتیجه','قبل','بعد'],array_map(static fn($s)=>[$s['rule']['label'],$s['applied']?'اعمال شد':'اعمال نشد',$s['before'],$s['after']],$v['steps']));echo '</details>';
			}
			$imports=Cases::rows('SELECT tariff,sheet,row_count,actor,created FROM %i ORDER BY id DESC LIMIT 21 OFFSET %d',Cases::table('tariff_imports'),20*($page-1));
			self::table(['نسخه تعرفه','کاربرگ','ردیف‌ها','کاربر','زمان'],array_map(static fn($v)=>[$v->tariff,$v->sheet,$v->row_count,$v->actor,PersianDate::stamp($v->created)],array_slice($imports,0,20)));
			$more=count($imports)>20||count($calc)>20;
		}elseif($id||$view==='new'){
			try{$r=$id?Tariffs::row($id):null;}catch(\InvalidArgumentException $e){wp_die('تعرفه یافت نشد.','',['response'=>404]);}
			if($r){echo '<h2>'.esc_html($r->title.' · نسخه '.$r->version.' · '.self::STATES[$r->state]).'</h2><p>'.esc_html($r->scope.' · '.PersianDate::date($r->starts).' – '.PersianDate::date($r->ends)).'</p>';}self::editor($r);
		}else{
			$rows=Cases::rows('SELECT id,title,scope,version,state,starts,ends FROM %i ORDER BY id DESC LIMIT 21 OFFSET %d',Cases::table('tariffs'),20*($page-1));$more=count($rows)>20;
			if(!$rows){echo '<p>هنوز تعرفه‌ای ثبت نشده است.</p>';}
			foreach(array_slice($rows,0,20) as $r){echo '<p><a href="'.esc_url(self::url(['id'=>$r->id])).'">'.esc_html($r->title.' · '.$r->scope.' · نسخه '.$r->version).'</a> · '.esc_html(self::STATES[$r->state].' · '.PersianDate::date($r->starts).' – '.PersianDate::date($r->ends)).'</p>';}
		}
		if($page>1){echo '<a class="button" href="'.esc_url(self::url(['view'=>$view,'pg'=>$page-1])).'">قبلی</a>';}if(!empty($more)){echo '<a class="button" href="'.esc_url(self::url(['view'=>$view,'pg'=>$page+1])).'">بعدی</a>';}echo '</div>';
	}
}
