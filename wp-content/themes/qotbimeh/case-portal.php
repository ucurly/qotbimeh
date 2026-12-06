<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Cases,CaseDocuments,CasePortal,Portal};
defined('ABSPATH') || exit;
$route=Portal::$route;
$c=CasePortal::$case;
$ref=$c->ref??'';
$page=max(1,min(100000,(int)CasePortal::query('pg')));
$section=CasePortal::query('section');
$form=static function($intent,$extra=[]) use ($ref) {
	echo '<form class="case-form" method="post"'.(in_array($intent,['upload','internal','share'],true)?' enctype="multipart/form-data"':'').'>';
	wp_nonce_field(Portal::nonce_action().$ref,'_wpnonce',false);
	foreach (['intent'=>$intent,'token'=>wp_generate_uuid4()]+$extra as $key=>$value) { echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">'; }
};
$submit=static function($label) { echo '<button class="btn primary">'.esc_html($label).'</button></form>'; };
$field=static function($label,$name,$type='text',$required=true) {
	echo '<label>'.esc_html($label);
	if ($type==='textarea') { echo '<textarea rows="3" name="'.esc_attr($name).'"'.($required?' required':'').'></textarea>'; }
	else { echo '<input type="'.esc_attr($type).'" name="'.esc_attr($name).'"'.($type==='file'?' accept=".pdf,.jpg,.jpeg,.png"':'').($required?' required':'').'>'; }
	echo '</label>';
};
$select=static function($label,$name,$options,$current='') {
	echo '<label>'.esc_html($label).'<select name="'.esc_attr($name).'">';
	foreach ($options as $key=>$value) { echo '<option value="'.esc_attr($key).'" '.selected((string)$key,(string)$current,false).'>'.esc_html($value).'</option>'; }
	echo '</select></label>';
};
$pager=static function($rows,$group='') use($route,$ref,$page,$section) {
	$current=$section===$group?$page:1;
	$docpage=$section==='documents'?$page:max(1,(int)CasePortal::query('docpage'));
	foreach ([$current-1=>'قبلی',$current+1=>'بعدی'] as $n=>$label) {
		if ($n>0 && ($n<$current || count($rows)>20)) { button(CasePortal::url($route,['ref'=>$ref,'pg'=>$n,'section'=>$group,'docpage'=>$docpage,'filter'=>CasePortal::query('filter')]).($group?'#'.$group:''),$label,'outline'); }
	}
};
$time=static fn($utc)=>display_instant($utc);
$staff=Cases::staff();
$title=['cases'=>'پرونده‌ها','case'=>$c->title??'پرونده','intake'=>'ثبت درخواست مشاوره','alerts'=>'اعلان‌های من'][$route];
wp_enqueue_script('qb-account',get_template_directory_uri().'/assets/account.js',[],'0.4.1',['strategy'=>'defer']);
get_header(); ?>
<div class="case-workspace"><header class="case-heading"><div><h1><?php echo esc_html($title); ?></h1>
<?php if ($c): ?><small>شناسه پیگیری <bdi><?php echo esc_html($ref); ?></bdi></small><?php endif; ?></div><div class="controls">
<?php if ($staff) { button(Portal::url('staff'),'میز کار','glass'); }
if ($route!=='cases') { button(CasePortal::url('cases'),'فهرست پرونده‌ها','secondary'); }
if ($route==='cases' && (!$staff || Cases::manager())) { button(CasePortal::url('intake'),'ثبت پرونده'); }
if (!$staff) { button(Portal::url('account'),'حساب من','glass'); } ?></div></header>
<?php if (Portal::$notice): ?><p class="notice error" role="alert"><?php echo esc_html(Portal::$notice); ?></p>
<?php elseif (CasePortal::query('saved')): ?><p class="notice" role="status">تغییرات ثبت شد.</p><?php endif;
if ($route==='intake'):
	$form('create');
	$services=[];
	foreach (get_posts(['post_type'=>'qb_service','numberposts'=>-1,'post_status'=>'publish','has_password'=>false]) as $service) { $services[$service->ID]=$service->post_title; }
	$select('خدمت بیمه','service',$services,CasePortal::query('service'));
	if ($staff) {
		$target=get_userdata(absint(CasePortal::query('customer')));
		if ($target && \Qotbimeh\Core\Access::customer($target)) {
			echo '<p>مشتری · '.esc_html(trim($target->first_name.' '.$target->last_name)).'</p><input type="hidden" name="customer" value="'.absint($target->ID).'">';
		} else { $field('شناسه مشتری تأییدشده','customer','number'); }
	}
	$field('موضوع','title'); $field('شرح درخواست','body','textarea'); $submit('ثبت درخواست');
elseif ($route==='cases'):
	$filter=CasePortal::query('filter'); ?>
<form method="get" class="controls"><input type="hidden" name="qb_app" value="cases"><?php $select('وضعیت پرونده','filter',[''=>'همه وضعیت‌ها']+Cases::STATES,$filter); ?><button class="btn secondary">اعمال فیلتر</button></form>
<?php $rows=Cases::listing($filter,$page); if (!$rows): ?><p class="case-panel">پرونده‌ای برای نمایش وجود ندارد.</p><?php endif;
	foreach (array_slice($rows,0,20) as $row): ?><article class="case-row"><div><small><?php echo esc_html(Cases::STATES[$row->status]); ?></small><h2><?php echo esc_html($row->title); ?></h2></div><?php button(CasePortal::url('case',['ref'=>$row->ref]),'مشاهده پرونده','secondary'); ?></article><?php endforeach; $pager($rows);
elseif ($route==='alerts'):
	button(CasePortal::url('settings'),'تنظیم کانال‌های اطلاع‌رسانی','secondary');
	$rows=Cases::notices($page); if (!$rows): ?><p>اعلانی ندارید.</p><?php endif;
	foreach (array_slice($rows,0,20) as $row): ?><article class="case-row"><div><small><?php echo esc_html(($row->unread?'خوانده‌نشده':'خوانده‌شده').' · '.$time($row->created)); ?></small><h2><?php echo esc_html(Cases::EVENTS[$row->event]); ?></h2></div><?php button(CasePortal::url('case',['ref'=>$row->ref]),'مشاهده','secondary'); if ($row->unread) { $form('read',['notification'=>$row->id]); $submit('خواندم'); } ?></article><?php endforeach; $pager($rows);
elseif ($c): button(CasePortal::url('finance',['case'=>$c->ref]),'امور مالی پرونده','secondary'); ?>
<div class="case-columns"><section class="case-panel"><small><?php echo esc_html(get_the_title($c->service)); ?></small><h2><?php echo esc_html(Cases::STATES[$c->status]); ?></h2><p><?php echo nl2br(esc_html($c->description)); ?></p>
<?php if ($staff): $owner=get_userdata($c->customer); ?><p>مشتری · <?php echo esc_html($owner?trim($owner->first_name.' '.$owner->last_name):'—'); ?></p><?php elseif ($c->expert): $assigned=get_userdata($c->expert); ?><p>کارشناس پرونده · <?php echo esc_html($assigned?(trim($assigned->first_name.' '.$assigned->last_name) ?: 'کارشناس بیمه'):'—'); ?></p><?php endif;
if (Cases::manager()): ?><details><summary>اولویت و موعد داخلی</summary><?php
$form('priority',['previous'=>\Qotbimeh\Core\Workspace::planVersion($c)]); $select('اولویت','priority',\Qotbimeh\Core\Workspace::PRIORITIES,$c->priority);
if(!class_exists(\Qotbimeh\Core\PersianDate::class)){
	echo '<label>موعد داخلی<input type="datetime-local" name="deadline" value="'.esc_attr($c->deadline?wp_date('Y-m-d\TH:i',strtotime($c->deadline.' UTC')):'').'"></label>';
}else{ ?><label>موعد داخلی (<?php echo esc_html(wp_timezone_string()); ?>)<input type="text" data-jalali name="fa_deadline" dir="ltr" value="<?php echo esc_attr($c->deadline?\Qotbimeh\Core\PersianDate::date(wp_date('Y-m-d',strtotime($c->deadline.' UTC'))):''); ?>"></label><label>ساعت محلی<input type="time" name="fa_clock" value="<?php echo esc_attr($c->deadline?wp_date('H:i',strtotime($c->deadline.' UTC')):'09:00'); ?>"></label><?php } $submit('ذخیره برنامه'); ?></details><?php endif;
if ($staff && Cases::NEXT[$c->status]): ?><details><summary>تغییر وضعیت</summary><?php $form('status',['previous'=>$c->status]); $select('وضعیت بعدی','status',array_intersect_key(Cases::STATES,array_flip(Cases::NEXT[$c->status]))); $field('توضیح برای مشتری','reason'); $submit('ثبت وضعیت'); ?></details><?php endif; ?></section>
<?php if(class_exists(\x27Qotbimeh\\Core\\Products\x27)){include __DIR__.\x27/parts/product-case.php\x27;}?>
<section class="case-panel" id="history"><h2>روند پرونده</h2><ol class="case-timeline">
<?php $rows=Cases::children($ref,'history',$section==='history'?$page:1); foreach (array_slice($rows,0,20) as $row): ?><li><strong><?php echo esc_html(Cases::STATES[$row->status]); ?></strong> <small><?php echo esc_html($time($row->created)); ?></small><p><?php echo esc_html($row->reason); ?></p></li><?php endforeach; ?></ol><?php $pager($rows,'history'); ?></section></div>
<?php if (Cases::manager()): ?><section class="case-panel" id="assignments"><h2>ارجاع پرونده</h2><?php
	?><form method="get" class="controls"><input type="hidden" name="qb_app" value="case"><input type="hidden" name="ref" value="<?php echo esc_attr($ref); ?>"><label>جستجوی کارشناس <input type="search" name="staff_search" value="<?php echo esc_attr(CasePortal::query('staff_search')); ?>"></label><button class="btn secondary">جستجو</button></form><?php
	$form('assign',['previous'=>$c->expert]); $options=[0=>'بدون کارشناس'];
	[$available]=\Qotbimeh\Core\ControlCenter::directory(1,CasePortal::query('staff_search'),'qb_expert','active');
	if ($c->expert && ($current=get_userdata($c->expert))) {$options[$current->ID]=$current->display_name;}
	foreach (array_slice($available,0,20) as $expert) {$options[$expert->ID]=$expert->display_name;}
	$select('کارشناس','expert',$options,$c->expert); $submit('ثبت ارجاع');
	$rows=Cases::children($ref,'assignments',$section==='assignments'?$page:1); foreach (array_slice($rows,0,20) as $row): ?><p><?php echo esc_html(($options[$row->expert]??'کارشناس پیشین').' · '.$time($row->created)); ?></p><?php endforeach; $pager($rows,'assignments'); ?></section><?php endif; ?>
<section class="case-panel" id="documents"><h2>مدارک پرونده</h2>
<?php if ($staff): foreach (['request'=>'درخواست مدرک','share'=>'ارسال فایل برای مشتری','internal'=>'افزودن فایل داخلی'] as $intent=>$label): ?><details><summary><?php echo esc_html($label); ?></summary><?php $form($intent); $field('عنوان مدرک','title');
	if ($intent==='request') { $field('راهنما','instructions','textarea',false); $select('فرمت مجاز','format',['all'=>'PDF، JPEG، PNG','pdf'=>'PDF','jpg'=>'JPEG','png'=>'PNG']); echo '<label><input type="checkbox" name="required" value="1"> الزامی</label>'; }
	else { $field('فایل','file','file'); } $submit($label); ?></details><?php endforeach; endif;
$rows=Cases::children($ref,'documents',$section==='documents'?$page:max(1,(int)CasePortal::query('docpage'))); if (!$rows): ?><p>هنوز مدرکی ثبت نشده است.</p><?php endif;
foreach (array_slice($rows,0,20) as $doc): ?><article class="case-item"><h3><?php echo esc_html($doc->title); ?></h3><small><?php echo esc_html(['internal'=>'ویژه کارکنان','shared'=>'ارسالی کارشناس','request'=>$doc->required?'مدرک الزامی':'مدرک اختیاری'][$doc->visibility].' · '.CaseDocuments::STATES[$doc->state]); ?></small>
<p><?php echo esc_html($doc->instructions); ?></p><?php if ($doc->reason): ?><p class="notice"><?php echo esc_html($doc->reason); ?></p><?php endif;
$extra=['document'=>$doc->id,'revision'=>$doc->revision];
if (!$staff && $doc->visibility==='request' && in_array($doc->state,['requested','rejected'],true)) {
	$form('upload',$extra); $field('انتخاب فایل ('.strtoupper($doc->formats).')','file','file'); $submit($doc->revision?'ارسال جایگزین':'ارسال مدرک');
}
if ($doc->revision && $doc->state!=='archived') {
	$group='v'.$doc->id; $versions=CaseDocuments::versions($ref,$doc->id,$section===$group?$page:1);
	foreach (array_slice($versions,0,20) as $v) { echo '<div class="case-version"><small>'.esc_html(CaseDocuments::STATES[$v->state].($v->reason?' · '.$v->reason:'')).'</small>'; button(CasePortal::url('file',['ref'=>$ref,'document'=>$doc->id,'revision'=>$v->revision]),'دریافت نسخه '.number_format_i18n($v->revision).' · '.$v->filename,'secondary'); echo '</div>'; }
	$pager($versions,$group);
}
if ($staff && in_array($doc->state,['submitted','review'],true)): ?><details><summary>بررسی مدرک</summary><?php $form('decide',$extra); $select('نتیجه','decision',['review'=>'در حال بررسی','accepted'=>'پذیرش','rejected'=>'درخواست جایگزین']); $field('توضیح تصمیم','reason','text',false); $submit('ثبت نتیجه'); ?></details><?php endif;
if ($staff && $doc->state!=='archived'): ?><details><summary>بایگانی</summary><?php $form('archive',$extra); $submit('بایگانی مدرک'); ?></details><?php endif; ?></article><?php endforeach; $pager($rows,'documents'); ?></section>
<section class="case-panel" id="messages"><h2>پیام‌های پرونده</h2><?php $form('message'); $field('پیام برای '.($staff?'مشتری':'کارشناس'),'body','textarea'); $submit('ارسال پیام');
if ($staff): ?><details><summary>یادداشت داخلی کارکنان</summary><?php $form('note'); $field('یادداشت خصوصی','body','textarea'); $submit('ثبت یادداشت داخلی'); ?></details><?php endif;
$rows=Cases::children($ref,'messages',$section==='messages'?$page:1); foreach (array_slice($rows,0,20) as $msg): ?><article class="case-item"><small><?php echo esc_html(($msg->internal?'داخلی':((int)$msg->actor===(int)$c->customer?'مشتری':'کارشناس')).' · '.$time($msg->created)); ?></small><p><?php echo nl2br(esc_html($msg->body)); ?></p></article><?php endforeach; $pager($rows,'messages'); ?></section>
<?php include __DIR__.'/parts/submitted-answers.php'; endif; ?></div><?php get_footer(); ?>
