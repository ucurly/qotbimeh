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
			if(Provisioning::compatible()){wp_enqueue_style('qb-setup-font',get_template_directory_uri().'/assets/setup-font.css',[],'0.9.1');}
			wp_enqueue_style('qb-tariffs',plugins_url('../assets/tariffs.css',__FILE__),[],'0.9.1');
			wp_enqueue_script('qb-tariffs',plugins_url('../assets/tariffs.js',__FILE__),[],'0.9.1',true);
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
				case 'advanced':
					$json=$p['definition']??'';
					PricingInputs::require(is_string($json)&&strlen($json)<=1048576,'تعریف تعرفه بزرگ یا نامعتبر است.');
					$def=json_decode($json,true,16);PricingInputs::require(is_array($def)&&($def['engine']??null)===2,'ساختار نسخه دو معتبر نیست.');
					$args['id']=Tariffs::draft($p,$def,$id,$rev);break;
				case 'replace':
					Tariffs::publish($id,$rev,true,absint($p['prior']??0),absint($p['prior_revision']??0));$args['id']=$id;break;
				case 'lookup_upload':case 'lookup_preview':case 'lookup_commit':
					$args=self::lookupAction($op,$p,$id,$rev);break;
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
	private static function lookupAction(string $op,array $p,int $id,int $rev):array {
		$r=Tariffs::row($id);Cases::allowed($r->state==='draft'&&(int)$r->revision===$rev);
		$def=json_decode($r->rules,true);$name=Premium::key($p['lookup']??null);$isRules=($p['kind']??'')==='rules';
		$table=$isRules?['dimensions'=>['code','label','type'],'outputs'=>['value','input','table','output','when','tiers']]:($def['tables'][$name]??null);
		Cases::allowed(($def['engine']??0)===2&&$table!==null);$stageKey=self::stageKey().'_lookup';
		if($op==='lookup_upload'){
			$f=$_FILES['workbook']??[];
			PricingInputs::require(($f['error']??1)===UPLOAD_ERR_OK&&is_uploaded_file($f['tmp_name'])&&strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))==='xlsx','فایل XLSX لازم است.');
			$s=['id'=>$id,'rev'=>$rev,'lookup'=>$name,'is_rules'=>$isRules,'token'=>wp_generate_uuid4(),'sheets'=>TariffWorkbook::read($f['tmp_name']),'digest'=>hash_file('sha256',$f['tmp_name'])];
		}else{
			$s=get_transient($stageKey);Cases::allowed($s&&$s['id']===$id&&$s['rev']===$rev&&$s['lookup']===$name&&$s['is_rules']===$isRules&&hash_equals($s['token'],(string)($p['token']??'')));
			if($op==='lookup_commit'){
				Cases::allowed(isset($s['rows'])&&!$s['errors']);
				if($isRules){$def['rules']=$s['rows'];}else{$def['tables'][$name]['rows']=$s['rows'];}
				Tariffs::draft((array)$r,$def,$id,$rev,['token'=>$s['token'],'sheet'=>$s['sheet'],'mapping'=>Forms::json(['kind'=>$isRules?'rules':'lookup','table'=>$name,'columns'=>$s['map']]),'row_count'=>count($s['rows']),'digest'=>$s['digest']]);
				delete_transient($stageKey);return ['id'=>$id];
			}
			$sheet=$s['sheets'][$p['sheet']??'']??[];$map=$p['mapping']??[];$keys=array_merge($table['dimensions'],$table['outputs']);
			PricingInputs::require(is_array($map)&&array_keys($map)===$keys,'ستون ناشناخته است.');
			if($isRules){
				foreach($table['dimensions'] as $required){PricingInputs::require(!empty($map[$required]),'ستون الزامی نگاشت نشده است.');}
				$map=array_filter($map,static fn($col)=>$col!=='');
			}
			PricingInputs::require(count(array_unique($map))===count($map)&&!array_diff($map,array_keys($sheet[1]??[])),'نگاشت ستون‌ها معتبر نیست.');
			unset($sheet[1]);PricingInputs::require(count($sheet)>0&&(!$isRules||count($sheet)<=100),'تعداد ردیف‌های کاربرگ معتبر نیست.');$rows=[];$errors=[];$codes=[];
			foreach($sheet as $line=>$cells){
				$row=[];
				foreach($map as $key=>$col){
					$value=trim($cells[$col]??'');
					if($isRules&&$value===''){continue;}
					$row[$key]=$isRules&&in_array($key,['when','tiers'],true)?json_decode($value,true,12):$value;
					if($isRules&&$row[$key]===null){$errors[$line]='ساختار شرط یا پله باید JSON معتبر باشد.';}
				}
				if($isRules){
					try{
						$code=Premium::key($row['code']??null);PricingInputs::require(!isset($codes[$code]),'شناسه قاعده تکراری است.');$codes[$code]=true;
						$sample=$rows?[['code'=>($code==='base'?'base_other':'base'),'label'=>'پایه','type'=>'base','value'=>0],$row]:[$row];
						PremiumV2::checkRules($sample,$def['inputs'],$def['tables']);
					}catch(\InvalidArgumentException $e){$errors[$line]=$e->getMessage();}
				}
				$rows[]=$row;
			}
			if($isRules&&!$errors){
				try{PremiumV2::checkRules($rows,$def['inputs'],$def['tables']);}
				catch(\InvalidArgumentException $e){$errors[array_key_last($sheet)]=$e->getMessage();}
			}
			if(!$isRules){
				$table['rows']=$rows;$numbers=array_keys($sheet);
				foreach(PricingLookup::inspect($table,$def['inputs']) as $offset=>$error){$errors[$numbers[$offset]]=$error;}
			}
			$s['token']=wp_generate_uuid4();$s['sheet']=$p['sheet'];$s['map']=$map;$s['rows']=$rows;$s['errors']=$errors;
		}
		set_transient($stageKey,$s,15*MINUTE_IN_SECONDS);
		return ['id'=>$id,'sheet'=>$s['sheet']??''];
	}
	private static function lookupForm($r,array $def):void {
		$s=get_transient(self::stageKey().'_lookup');
		$items=[['rules',['dimensions'=>['code','label','type'],'outputs'=>['value','input','table','output','when','tiers']],true]];
		foreach($def['tables'] as $key=>$t){$items[]=[$key,$t,false];}
		foreach($items as [$name,$table,$isRules]){
			$kind=$isRules?'rules':'lookup';
			echo '<details'.($s&&$s['id']==$r->id&&$s['lookup']===$name&&$s['is_rules']===$isRules?' open':'').'><summary>'.esc_html($isRules?'ورود قواعد از اکسل':'ورود جدول از اکسل · '.$name).'</summary>';
			self::begin('lookup_upload',$r->id,$r->revision);echo '<input type="hidden" name="kind" value="'.esc_attr($kind).'">';
			echo '<input type="hidden" name="lookup" value="'.esc_attr($name).'"><label>فایل مقادیر XLSX<input name="workbook" type="file" accept=".xlsx" required></label>';self::end('بررسی کاربرگ‌ها');
			if($s && $s['id']==$r->id && $s['rev']==$r->revision && $s['lookup']===$name && $s['is_rules']===$isRules){
				foreach(array_keys($s['sheets']) as $sheet){echo '<a class="button" href="'.esc_url(self::url(['id'=>$r->id,'sheet'=>$sheet])).'">'.esc_html($sheet).'</a> ';}
				$sheet=sanitize_text_field(wp_unslash($_GET['sheet']??''));if(!isset($s['sheets'][$sheet])){$sheet=array_key_first($s['sheets']);}
				$headers=$s['sheets'][$sheet][1]??[];
				self::begin('lookup_preview',$r->id,$r->revision);
				foreach(['kind'=>$kind,'token'=>$s['token'],'lookup'=>$name,'sheet'=>$sheet] as $k=>$v){echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';}
				foreach(array_merge($table['dimensions'],$table['outputs']) as $key){
					echo '<label>'.esc_html($key).'<select '.(!$isRules||in_array($key,$table['dimensions'],true)?'required':'').' name="mapping['.esc_attr($key).']"><option value="">انتخاب ستون</option>';
					foreach($headers as $col=>$label){echo '<option value="'.esc_attr($col).'" '.selected($label,$key,false).'>'.esc_html($label).'</option>';}echo '</select></label>';
				}
				self::end('پیش‌نمایش جدول');
				if(($s['sheet']??null)===$sheet){
					foreach($s['errors'] as $line=>$error){echo '<p role="alert">'.esc_html('ردیف '.$line.' · '.$error).'</p>';}
					echo '<p>'.esc_html('تعداد ردیف: '.count($s['rows'])).'</p>';$samples=[];
					foreach(array_slice($s['rows'],0,10) as $row){
						$cells=[];foreach(array_keys($s['map']) as $key){$value=$row[$key]??'';$cells[]=is_array($value)?wp_json_encode($value,JSON_UNESCAPED_UNICODE):$value;}$samples[]=$cells;
					}
					self::table(array_keys($s['map']),$samples);
					if(!$s['errors']){self::begin('lookup_commit',$r->id,$r->revision);echo '<input type="hidden" name="kind" value="'.esc_attr($kind).'"><input name="lookup" type="hidden" value="'.esc_attr($name).'"><input name="token" type="hidden" value="'.esc_attr($s['token']).'">';self::end('جایگزینی ردیف‌های پیش‌نویس');}
				}
			}
			echo '</details>';
		}
	}
	private static function advanced($r,array $def):void {
		self::begin('advanced',$r->id??0,$r->revision??0);self::metadata($r);
		echo '<div class="qb-contract" data-contract><textarea hidden name="definition">'.esc_textarea(Forms::json($def)).'</textarea></div><noscript>ویرایشگر به جاوااسکریپت نیاز دارد.</noscript>';
		self::end('ذخیره تعرفه پیشرفته');
		if($r){self::lookupForm($r,$def);}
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
	private static function compare(array $prior,array $current):void {
		echo '<details><summary>مقایسه تعریف نسخه‌ها</summary>';
		$sections=['inputs'=>'ورودی','tables'=>'جدول','rules'=>'قاعده','rounding'=>'گردکردن'];
		$deltas=[];
		foreach($sections as $section=>$label){
			$old=$prior[$section]??[];$new=$current[$section]??[];
			if($section==='rules'){
				$old=array_column($prior['rules']??$prior,null,'code');$new=array_column($current['rules']??$current,null,'code');
				if(array_keys($old)!==array_keys($new)){$deltas[]=[$label,'ترتیب',implode('، ',array_keys($old)),implode('، ',array_keys($new))];}
			}
			foreach(array_unique(array_merge(array_keys($old),array_keys($new))) as $key){
				$a=$old[$key]??null;$b=$new[$key]??null;if($a===$b){continue;}
				if($section==='tables'){
					$rowsA=$a['rows']??[];$rowsB=$b['rows']??[];
					$count=0;
					for($i=0;$i<max(count($rowsA),count($rowsB));$i++){
						if(($rowsA[$i]??null)!==($rowsB[$i]??null)){++$count;}
					}
					if($a!==null){$a['rows']=count($rowsA);}if($b!==null){$b['rows']=count($rowsB);}
					$key.=' · '.$count.' ردیف متفاوت';
				}
				$deltas[]=[$label,$key,$a===null?'—':wp_json_encode($a,JSON_UNESCAPED_UNICODE),$b===null?'—':wp_json_encode($b,JSON_UNESCAPED_UNICODE)];
			}
		}
		if($deltas){self::table(['بخش','شناسه','نسخه قبلی','نسخه فعلی'],$deltas);}
		else{echo '<p>تعریف محاسبه یکسان است.</p>';}echo '</details>';
	}
	private static function editor($r):void{
		$id=$r->id??0;$rules=$r?json_decode($r->rules,true):[['type'=>'base']];
		$advanced=isset($rules['engine']);
		if($advanced&&$r->state==='draft'){self::advanced($r,$rules);}
		elseif($advanced){echo '<details><summary>تعریف منتشرشده</summary><pre dir="ltr">'.esc_html(wp_json_encode($rules,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></details>';}
		elseif(!$r||$r->state==='draft'){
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
		if($r->state==='draft'){
			$active=Cases::rows("SELECT id,version,revision FROM %i WHERE service=%d AND scope=%s AND state='active' AND starts<=%s AND ends>=%s AND version<%d LIMIT 2",Cases::table('tariffs'),$r->service,$r->scope,$r->ends,$r->starts,$r->version);
			if(count($active)===1){$prior=$active[0];self::begin('replace',$r->id,$r->revision);echo '<input name="prior" type="hidden" value="'.esc_attr($prior->id).'"><input name="prior_revision" type="hidden" value="'.esc_attr($prior->revision).'">';self::end('جایگزینی اتمی نسخه فعال '.$prior->version);}
		}
		echo '<h2>محاسبه آزمایشی</h2>';self::begin('simulate',$id);
		if($advanced){PricingFields::render($rules['inputs'],true);}else{foreach(array_unique(array_filter(array_column($rules,'fact'))) as $fact){self::field('facts['.$fact.']',$fact);}}self::end('محاسبه و ثبت جزئیات');
		$previous=Cases::rows('SELECT version,rules,starts,ends FROM %i WHERE service=%d AND scope=%s AND version<%d ORDER BY version DESC LIMIT 1',Cases::table('tariffs'),$r->service,$r->scope,$r->version)[0]??null;
		if($previous && ($advanced||isset(json_decode($previous->rules,true)['engine']))){
			self::compare(json_decode($previous->rules,true),$rules);
		}elseif($previous){echo '<details><summary>مقایسه با نسخه '.esc_html($previous->version).'</summary><h3>قبل</h3><p>'.esc_html(PersianDate::date($previous->starts).' – '.PersianDate::date($previous->ends)).'</p>';self::table(self::LABELS,json_decode($previous->rules,true));echo '<h3>اکنون</h3>';self::table(self::LABELS,$rules);
			echo '</details>';}
	}
	public static function screen():void{
		if(!current_user_can('manage_options')||Access::suspended(get_current_user_id())||!Schema::ready()){wp_die('دسترسی مجاز نیست.','',['response'=>403]);}
		$view=sanitize_key($_GET['view']??'list');$id=absint($_GET['id']??0);$page=max(1,min(10000,absint($_GET['pg']??1)));
		echo '<div class="wrap qb-rates" dir="rtl"><h1>تعرفه و نرخ‌گذاری</h1><nav>';
		foreach(['list'=>'نسخه‌ها','new'=>'تعرفه جدید','advanced'=>'تعرفه چندبعدی','import'=>'ورود از اکسل','history'=>'سوابق محاسبه و ورود'] as $k=>$label){echo '<a class="button" href="'.esc_url(self::url(['view'=>$k])).'">'.esc_html($label).'</a> ';}echo '</nav>';
		if($view==='advanced'){self::advanced(null,['engine'=>2,'inputs'=>[],'tables'=>[],'rules'=>[],'rounding'=>['mode'=>'half_up','quantum'=>1]]);}
		elseif($view==='import'){self::import();}
		elseif($view==='history'){
			$calc=Cases::rows('SELECT * FROM %i ORDER BY id DESC LIMIT 21 OFFSET %d',Cases::table('premium_snapshots'),20*($page-1));
			foreach(array_slice($calc,0,20) as $c){
				$v=json_decode($c->result,true);echo '<details><summary>'.esc_html($v['title'].' · '.($v['eligible']?number_format_i18n($v['amount']).' ریال':'رد درخواست').' · '.PersianDate::stamp($c->created)).'</summary><p>'.esc_html('کاربر '.$c->actor.' · نسخه '.$v['version'].' · '.($c->bill?'سند '.$c->bill:'محاسبه آزمایشی')).'</p>';
				foreach($v['facts'] as $key=>$value){echo '<p>'.esc_html($key.' = '.$value).'</p>';}
				if(($v['engine']??1)===2){foreach($v['steps'] as $step){if(isset($step['match'])||isset($step['tiers'])){echo '<p>'.esc_html($step['rule']['label']).'</p><pre dir="ltr">'.esc_html(wp_json_encode($step['match']??$step['tiers'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)).'</pre>';}}}
				self::table(['قاعده','نتیجه','قبل','بعد'],array_map(static fn($s)=>[$s['rule']['label'],$s['applied']?'اعمال شد':'اعمال نشد',$s['before'],$s['after']],$v['steps']));
			echo '</details>';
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
