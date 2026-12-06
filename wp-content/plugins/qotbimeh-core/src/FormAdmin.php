<?php
namespace Qotbimeh\Core;

final class FormAdmin {
	private static function url($id=0): string {return add_query_arg(['page'=>'qb-forms','id'=>$id],admin_url('admin.php'));}
	private static function action($op,$id=0,$revision=0): void {
		echo '<form method="post" class="qb-inline" action="'.esc_url(admin_url('admin-post.php')).'">';
		foreach(['action'=>'qb_forms','op'=>$op,'id'=>$id,'revision'=>$revision] as $k=>$v){echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';}wp_nonce_field('qb_forms_'.$id,'_wpnonce',false);
	}
	public static function save(): void {
		try{
			Forms::admin();$id=absint(Portal::input('id'));check_admin_referer('qb_forms_'.$id);$op=Portal::input('op');$raw=Portal::input('schema');
			if(strlen($raw)>230000){FormSchema::fail('فرم بزرگ‌تر از حد مجاز است.');}
			$data=$raw!==''?json_decode($raw,true):[];
			if(!is_array($data)){FormSchema::fail('ساختار فرم معتبر نیست.');}
			if($op==='preview'){
				$schema=FormSchema::clean($data);$raw=[];$errors=[];$files=[];$preview=true;$idx=0;
				$template=locate_template('parts/form-fields.php');if(!$template){wp_die('قالب فرم در دسترس نیست.','',['response'=>503]);}
				echo '<div data-prior="{}" data-form-definition="'.esc_attr(Forms::json($schema)).'">';
				include $template;echo '</div>';exit;
			}
			$id=Forms::change($op,$id,absint(Portal::input('revision')),$data,absint(Portal::input('service')));
			wp_safe_redirect(self::url($id),303);exit;
		}catch(\DomainException $e){wp_die('دسترسی مجاز نیست یا نسخه تغییر کرده است.','',['response'=>403]);}
		catch(\InvalidArgumentException|\RuntimeException $e){wp_die(esc_html($e->getMessage()),'',['response'=>400,'back_link'=>true]);}
	}
	public static function screen(): void {
		Forms::admin();$id=absint($_GET['id']??0);
		$styles=[];
		if(is_file(get_theme_file_path('assets/system.css'))){
			wp_enqueue_style('qb-form-system',get_theme_file_uri('assets/system.css'),[],'0.5.0');
			wp_add_inline_style('qb-form-system',"@font-face{font-family:Vazirmatn;src:url('".esc_url(get_theme_file_uri('assets/fonts/Vazirmatn.woff2'))."') format('woff2');font-weight:100 900;font-display:swap}");
			$styles[]='qb-form-system';
		}
		wp_enqueue_style('qb-builder',plugins_url('../assets/form-builder.css',__FILE__),$styles,'0.5.0');
		echo '<div class="wrap qb edition qb-builder" dir="rtl"><h1>فرم‌های خدمات</h1>';
		if(!$id){
			self::action('new');echo '<button class="button button-primary">ساخت فرم</button></form>';
			$q=sanitize_text_field(wp_unslash($_GET['s']??''));$filter=sanitize_key($_GET['status']??'');$pg=max(1,absint($_GET['paged']??1));
			$where=match($filter){'archived'=>'archived=1','active'=>'(active_service IS NOT NULL OR product_only=1)','draft'=>'archived=0 AND active_service IS NULL AND product_only=0',default=>'1=1'};
			echo '<form method="get"><input type="hidden" name="page" value="qb-forms"><label>عنوان <input name="s" value="'.esc_attr($q).'"></label> <label>وضعیت <select name="status">';
			foreach([''=>'همه','draft'=>'پیش‌نویس','active'=>'منتشرشده','archived'=>'بایگانی'] as $k=>$v){echo '<option value="'.esc_attr($k).'" '.selected($k,$filter,false).'>'.esc_html($v).'</option>';}
			echo '</select></label> <button class="button">جستجو</button></form>';
			$rows=Cases::rows("SELECT id,title,archived,active_service,product_only FROM %i WHERE $where AND title LIKE %s ORDER BY id DESC LIMIT 21 OFFSET %d",Cases::table('forms'),'%'.$GLOBALS['wpdb']->esc_like($q).'%',20*($pg-1));
			foreach(array_slice($rows,0,20) as $row){echo '<p><a class="button" href="'.esc_url(self::url($row->id)).'">'.esc_html($row->title).'</a> '.esc_html($row->archived?'بایگانی':(($row->active_service||$row->product_only)?'منتشرشده':'پیش‌نویس')).'</p>';}
			foreach([$pg-1=>'قبلی',$pg+1=>'بعدی'] as $n=>$label){if($n>0 && ($n<$pg || count($rows)>20)){echo '<a class="button" href="'.esc_url(add_query_arg('paged',$n)).'">'.esc_html($label).'</a>';}}
		}else{
			$f=Forms::get($id);$schema=json_decode($f->draft,true);
			echo '<p><a href="'.esc_url(self::url()).'">فهرست فرم‌ها</a> · '.esc_html($f->archived?'بایگانی':(($f->active_service||$f->product_only)?'نسخه منتشرشده فعال است':'در دست ویرایش')).'</p>';
			if(!$f->archived){
				if(is_file(get_theme_file_path('assets/request.js'))){wp_enqueue_script('qb-preview',get_theme_file_uri('assets/request.js'),[],'0.5.0',true);}
				wp_enqueue_script('qb-builder',plugins_url('../assets/form-builder.js',__FILE__),[],'0.5.0',true);
				self::action('save',$id,$f->revision);
				echo '<input type="hidden" name="schema" value="'.esc_attr(Forms::json($schema)).'"><div id="qb-editor" data-types="'.esc_attr(Forms::json(FormSchema::TYPES)).'"></div><label>خدمت مرتبط <select name="service"><option value="0">انتخاب خدمت</option>';
				foreach(get_posts(['post_type'=>'qb_service','post_status'=>'publish','numberposts'=>-1,'has_password'=>false]) as $p){echo '<option value="'.absint($p->ID).'" '.selected($f->service,$p->ID,false).'>'.esc_html($p->post_title).'</option>';}
				echo '</select></label><p><button class="button" name="op" value="save">ذخیره پیش‌نویس</button> <button class="button button-primary" name="op" value="publish">انتشار نسخه جدید</button> <button class="button" name="op" value="product_publish">انتشار برای محصول اختصاصی</button></p></form>';
				foreach(['unpublish'=>'خروج از انتشار','archive'=>'بایگانی فرم'] as $op=>$label){self::action($op,$id,$f->revision);echo '<button class="button" data-confirm>'.esc_html($label).'</button></form> ';}
			}
			self::action('duplicate',$id);echo '<button class="button">ساخت رونوشت</button></form><h2>نسخه‌های منتشرشده</h2>';
			$pg=max(1,absint($_GET['paged']??1));$rows=Cases::rows('SELECT id,created FROM %i WHERE form_id=%d ORDER BY id DESC LIMIT 21 OFFSET %d',Cases::table('form_versions'),$id,20*($pg-1));
			foreach(array_slice($rows,0,20) as $v){echo '<details><summary>نسخه '.absint($v->id).' · '.esc_html(PersianDate::stamp($v->created)).'</summary>';
				if(absint($_GET['version']??0)===(int)$v->id){$schema=json_decode(Forms::version($v->id)->schema_json,true);$preview=true;$raw=$files=$errors=[];$idx=0;include locate_template('parts/form-fields.php');}
				else{echo '<a class="button" href="'.esc_url(add_query_arg('version',$v->id)).'">نمایش نسخه</a>';}echo '</details>';
			}if($pg>1){echo '<a href="'.esc_url(add_query_arg('paged',$pg-1)).'">قبلی</a>';}if(count($rows)>20){echo '<a href="'.esc_url(add_query_arg('paged',$pg+1)).'">بعدی</a>';}
		}echo '</div>';
	}
}
