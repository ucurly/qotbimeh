<?php
namespace Qotbimeh\Core;

final class ProductAdmin {
	private static function url(array $args=[]):string{return add_query_arg(['page'=>'qb-products']+$args,admin_url('admin.php'));}
	public static function boot():void {
		add_action('admin_menu',static function(){add_submenu_page('qb-operations','محصولات بیمه','محصولات بیمه','manage_options','qb-products',[self::class,'screen']);});
		add_action('admin_post_qb_products',[self::class,'handle']);
		add_action('wp_ajax_qb_products',[self::class,'handle']);
		add_action('admin_enqueue_scripts',static function(){
			if(($_GET['page']??'')!=='qb-products'){return;}
			wp_enqueue_style('qb-products',plugins_url('../assets/products.css',__FILE__),[],'0.10.0');
			wp_enqueue_script('qb-products',plugins_url('../assets/products.js',__FILE__),[],'0.10.0',true);
			if(Provisioning::compatible()){wp_enqueue_style('qb-setup-font',get_template_directory_uri().'/assets/setup-font.css',[],'0.10.0');}
		});
	}
	public static function form(int $id=0):void{
		echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="qb_products"><input type="hidden" name="id" value="'.esc_attr($id).'">';wp_nonce_field('qb_product_'.$id);
	}
	public static function button(string $op,string $label):void{echo '<button class="button button-primary" name="op" value="'.esc_attr($op).'">'.esc_html($label).'</button> ';}
	private static function choices(array $draft=[]):array{
		$options=[];foreach(['service'=>'qb_service','insurer'=>'qb_insurer'] as $k=>$type){
			$options[$k]=[''=>'انتخاب کنید'];foreach(get_posts(['post_type'=>$type,'post_status'=>['publish','draft'],'posts_per_page'=>200,'orderby'=>'title','order'=>'ASC']) as $p){$options[$k][$p->ID]=$p->post_title;}
		}
		$options['form_version']=[''=>'انتخاب کنید'];foreach(Cases::rows('SELECT published,title FROM %i WHERE published>0 AND archived=0 ORDER BY title LIMIT 200',Cases::table('forms')) as $r){$options['form_version'][$r->published]=$r->title;}
		$options['scope']=[''=>'بدون تعرفه'];foreach(Cases::rows('SELECT scope,title FROM %i WHERE state=%s ORDER BY id DESC LIMIT 200',Cases::table('tariffs'),'active') as $r){$options['scope'][$r->scope]=$r->title.' ('.$r->scope.')';}
		$options['field']=[''=>'بدون شرط فیلد'];$v=($draft['form']??'basic')==='service'?(Forms::available($draft['service']??0)->published??0):($draft['form_version']??0);
		if($v){foreach(json_decode(Forms::version($v)->schema_json,true)['steps'] as $step){foreach($step['fields'] as $field){if(in_array($field['type'],['integer','boolean','check','radio','select'],true)){$options['field'][$field['id']]=$field['label'];}}}}
		$options['image']=[''=>'بدون تصویر'];foreach(get_posts(['post_type'=>'attachment','post_status'=>'inherit','post_mime_type'=>'image','numberposts'=>100]) as $image){$options['image'][$image->ID]=$image->post_title;}
		return $options;
	}
	public static function select($key,$label,$choices):void{echo '<label>'.esc_html($label).'<select name="'.esc_attr($key).'">';foreach($choices as $v=>$l){echo '<option value="'.esc_attr($v).'">'.esc_html($l).'</option>';}echo '</select></label>';}
	public static function handle():void{
		$id=absint($_POST['id']??0);$op=Portal::input('op');$args=[];
		try{
			Forms::admin();check_admin_referer('qb_product_'.$id);$rev=absint($_POST['revision']??0);
			switch($op){
				case 'link_form':ProductPackage::linkForm($id,$rev);break;
				case 'coverage_upload':$args['workbook']=ProductWorkbook::upload($id,$rev);break;
				case 'coverage_preview':$args['workbook']=Portal::input('stage');ProductWorkbook::preview($id,$args['workbook'],Portal::input('sheet'),wp_unslash($_POST['column']??[]));break;
				case 'coverage_commit':ProductWorkbook::commit($id,Portal::input('stage'));break;
				case 'export':
					$p=ProductPackage::export($id);nocache_headers();header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="product-'.$id.'.qbplan"');echo Forms::json($p);exit;
				case 'inspect':
					$file=$_FILES['package']??[];Cases::allowed(($file['error']??1)===UPLOAD_ERR_OK&&is_uploaded_file($file['tmp_name'])&&filesize($file['tmp_name'])<=1048576);
					$p=ProductPackage::parse(file_get_contents($file['tmp_name']));$token=wp_generate_uuid4();set_transient('qb_pkg_'.get_current_user_id().$token,$p,900);$args=['inspect'=>$token];break;
				case 'import':
					$p=get_transient('qb_pkg_'.get_current_user_id().Portal::input('stage'));Cases::allowed(is_array($p));
					$map=wp_unslash($_POST['tariff_map']??[]);$p=ProductPackage::map($p,$map);
					$id=ProductPackage::commit($p,absint($_POST['service']??0),absint($_POST['insurer']??0),absint($_POST['form_version']??0));break;
				case 'new':case 'duplicate':case 'archive':
					$id=Products::change($op,$id,$rev);if($op==='archive'){$id=0;}break;
				case 'save':case 'publish':
					$raw=wp_unslash($_POST['definition']??'');Cases::allowed(is_string($raw)&&strlen($raw)<=524288);
					$d=json_decode($raw,true,48,JSON_THROW_ON_ERROR);
					Products::change($op,$id,$rev,$d);update_user_meta(get_current_user_id(),'qb_product_step_'.$id,min(9,absint($_POST['step']??0)));
					if(wp_doing_ajax()){wp_send_json_success(['revision'=>$rev+1]);}break;
				default:Cases::allowed(false);
			}
		}catch(\Throwable $e){
			$msg=$e instanceof \InvalidArgumentException?$e->getMessage():'عملیات انجام نشد. دسترسی، نسخه پیش‌نویس و اطلاعات ارسالی را بررسی کنید.';
			if(wp_doing_ajax()){wp_send_json_error(['message'=>$msg],409);}
			set_transient('qb_product_error_'.get_current_user_id(),$msg,90);
		}
		if($id){$args['product']=$id;}wp_safe_redirect(self::url($args),303);exit;
	}
	public static function screen():void{
		Forms::admin();$id=absint($_GET['product']??0);$token=sanitize_text_field(wp_unslash($_GET['inspect']??''));
		echo '<div class="wrap qb-products" dir="rtl"><h1>مدیریت محصولات بیمه</h1>';
		$key='qb_product_error_'.get_current_user_id();if($e=get_transient($key)){echo '<p role="alert">'.esc_html($e).'</p>';delete_transient($key);}
		if($token){
			$p=get_transient('qb_pkg_'.get_current_user_id().$token);if($p){
				echo '<h2>بررسی بسته · '.esc_html($p['product']['title']).'</h2>';
				foreach(['references'=>'ارجاع‌های مبدأ','sources'=>'منابع','questions'=>'پرسش‌های باز'] as $k=>$label){echo '<p>'.esc_html($label.' · '.implode('، ',$p[$k])).'</p>';}
				echo '<p>'.esc_html(sprintf('%d طرح، %d پوشش، %d تعرفه و %d نمونه محاسبه',count($p['product']['plans']??[]),count($p['product']['coverage']??[]),count($p['tariffs']),count($p['examples']))).'</p>';
				foreach(ProductPackage::findings($p) as $issue){echo '<p role="alert">'.esc_html($issue).'</p>';}
				self::form();echo '<input type="hidden" name="stage" value="'.esc_attr($token).'">';
				$o=self::choices();foreach(['insurer'=>'شرکت متناظر','service'=>'خدمت متناظر','form_version'=>'فرم متناظر'] as $k=>$label){self::select($k,$label,$o[$k]);}
				foreach($p['tariffs'] as $scope=>$_){self::select('tariff_map['.$scope.']','تعرفه متناظر · '.$scope,[$scope=>'حفظ محدوده بسته']+array_filter($o['scope'],static fn($k)=>$k!=='',ARRAY_FILTER_USE_KEY));}
				self::button('import','ثبت پیش‌نویس جدید');echo '</form>';
			}else{echo '<p>مهلت بررسی پایان یافته است. بسته را دوباره بارگذاری کنید.</p>';}
		}elseif($id){
			$r=Products::get($id);if(!empty($_GET['workbook'])){ProductWorkbook::screen($id,sanitize_text_field(wp_unslash($_GET['workbook'])));}
			self::form($id);echo '<input type="hidden" name="revision" value="'.esc_attr($r->revision).'">';
			$state=['draft'=>json_decode($r->draft,true),'choices'=>self::choices(json_decode($r->draft,true)),'step'=>(int)get_user_meta(get_current_user_id(),'qb_product_step_'.$id,true),'advanced'=>isset($_GET['advanced'])];
			echo '<div id="qb-product-editor" data-state="'.esc_attr(Forms::json($state)).'"></div><p aria-live="polite" id="qb-product-status"></p>';
			if(!$r->archived){self::button('save','ذخیره پیش‌نویس');self::button('publish','انتشار نسخه');self::button('archive','بایگانی');}
			self::button('duplicate','ساخت رونوشت');self::button('export','دریافت بسته');echo '</form>';
			echo '<p><a href="'.esc_url(self::url(['product'=>$id,'advanced'=>1])).'">تنظیمات پیشرفته</a></p>';
			if(!$r->archived&&$state['draft']['form_version']&&Cases::rows('SELECT product FROM %i WHERE product=%d',Cases::table('product_imports'),$id)){self::form($id);echo '<input type="hidden" name="revision" value="'.esc_attr($r->revision).'">';self::button('link_form','ساخت تعرفه‌های بسته برای فرم انتخابی');echo '</form>';}
			if(!$r->archived){self::form($id);echo '<input type="hidden" name="revision" value="'.esc_attr($r->revision).'"><label>کارپوشه پوشش‌ها (XLSX)<input required type="file" name="workbook" accept=".xlsx"></label>';self::button('coverage_upload','بررسی اکسل پوشش‌ها');echo '</form>';}
			$d=ProductConfig::clean($state['draft']);echo '<section><h2>بررسی آمادگی</h2>';
			try{ProductPackage::publication($id,$d);ProductConfig::ready($d);echo '<p>پیکربندی معتبر است. فعال‌سازی پذیرش به تأیید مدیر نیاز دارد.</p>';}catch(\Throwable $e){echo '<p>'.esc_html($e instanceof \InvalidArgumentException?$e->getMessage():'تنظیمات فرم و دسترسی خدمت را بررسی کنید.').'</p>';}
			if($d['pricing']==='tariff'){foreach(array_keys($d['plans'])?:[''] as $plan){try{$rate=Products::tariff($d,$plan);echo '<a class="button" href="'.esc_url(add_query_arg(['page'=>'qb-tariffs','id'=>$rate->id],admin_url('admin.php'))).'">'.esc_html('محاسبه آزمایشی · '.$rate->title).'</a>';}catch(\InvalidArgumentException $e){echo '<p>'.esc_html($e->getMessage()).'</p>';}}}
			echo '</section>';
			foreach(Cases::rows('SELECT id,revision,created FROM %i WHERE product=%d ORDER BY id DESC LIMIT 20',Cases::table('product_versions'),$id) as $v){
				echo '<p><a href="'.esc_url(self::url(['product'=>$id,'compare'=>$v->id])).'">'.esc_html('مقایسه پیش‌نویس با نسخه '.$v->revision.' · '.PersianDate::stamp($v->created)).'</a></p>';
				if((int)($_GET['compare']??0)===(int)$v->id){$old=Products::version($v->id);foreach($d as $k=>$value){if(($old[$k]??null)===$value){continue;}echo '<details><summary>'.esc_html($k).'</summary>'.wp_kses_post(wp_text_diff(Forms::json($old[$k]??null),Forms::json($value))).'</details>';}}
			}
		}else{
			self::form();self::button('new','ساخت محصول با راهنما');echo '</form><p><a class="button" href="'.esc_url(admin_url('admin.php?page=qb-tariffs')).'">ورود تعرفه از اکسل و شبیه‌سازی</a> <a class="button" href="'.esc_url(admin_url('edit.php?post_type=qb_insurer')).'">شرکت‌های بیمه</a></p>';
			global $wpdb;$search=sanitize_text_field(wp_unslash($_GET['search']??''));$filter=sanitize_key($_GET['state']??'');
			echo '<form method="get"><input type="hidden" name="page" value="qb-products"><label>نام محصول<input type="search" name="search" value="'.esc_attr($search).'"></label>';self::select('state','وضعیت',[''=>'همه','archived'=>'بایگانی','published'=>'منتشرشده','draft'=>'پیش‌نویس']);echo '<button class="button">جستجو</button></form>';
			$where=['archived'=>'archived=1','published'=>'published>0 AND archived=0','draft'=>'published=0 AND archived=0'][$filter]??'1=1';
			$page=max(1,min(10000,absint($_GET['paged']??1)));$rows=Cases::rows("SELECT id,title,archived,published FROM %i WHERE $where AND title LIKE %s ORDER BY id DESC LIMIT 21 OFFSET %d",Cases::table('products'),'%'.$wpdb->esc_like($search).'%',20*($page-1));
			foreach(array_slice($rows,0,20) as $row){echo '<section><a href="'.esc_url(self::url(['product'=>$row->id])).'">'.esc_html($row->title).'</a> · '.esc_html($row->archived?'بایگانی':($row->published?'منتشرشده':'پیش‌نویس')).'</section>';}
			if(count($rows)>20){echo '<a href="'.esc_url(self::url(['paged'=>$page+1,'search'=>$search,'state'=>$filter])).'">صفحه بعد</a>';}
			echo '<section><h2>ساخت محصول با کمک هوش مصنوعی</h2><p>منابع مجاز شرکت را همراه با دستور زیر به ChatGPT، Gemini یا Claude بدهید. بسته دریافتی را برای بررسی بارگذاری کنید.</p>';
			foreach(['ai-fa.txt'=>'دستور آماده','product.schema.json'=>'مشخصات بسته','example.qbplan'=>'نمونه آموزشی','example-pricing.qbplan'=>'نمونه محاسبه آزمایشی'] as $f=>$label){echo '<a class="button" download href="'.esc_url(plugins_url('../resources/'.$f,__FILE__)).'">'.esc_html($label).'</a> ';}
			echo '<details><summary>متن قابل کپی</summary><textarea readonly>'.esc_textarea(file_get_contents(dirname(__DIR__).'/resources/ai-fa.txt')).'</textarea></details>';
			self::form();echo '<label>بسته محصول<input type="file" required name="package" accept=".qbplan,application/json"></label>';self::button('inspect','بررسی و نگاشت');echo '</form></section>';
		}echo '</div>';
	}
}
