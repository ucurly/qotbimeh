<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Bills,Cases,FinancePortal as F,PaymentConnections,PersianDate};
defined('ABSPATH')||exit;
$manager=Cases::manager();$staff=Cases::staff();$admin=current_user_can('manage_options');$expert=$staff&&!$manager;
$money=static fn($amount)=>number_format_i18n((int)$amount).' ریال';
$state=static fn($s)=>F::STATES[$s]??'نیازمند بررسی';
$form=static function($op,$ref='',$extra=[]){
	echo '<form class="finance-form" method="post">';wp_nonce_field(\Qotbimeh\Core\Portal::nonce_action().'|'.$op.'|'.$ref);
	foreach(['op'=>$op,'ref'=>$ref,'token'=>wp_generate_uuid4()]+$extra as $n=>$v){echo '<input type="hidden" name="'.esc_attr($n).'" value="'.esc_attr($v).'">';}
};
$submit=static function($label,$variant='primary'){echo '<button class="btn '.esc_attr($variant).'">'.esc_html($label).'</button></form>';};
$field=static function($name,$label,$value='',$required=true){echo '<label>'.esc_html($label).'<input name="'.esc_attr($name).'" value="'.esc_attr($value).'" '.($required?'required':'').'></label>';};
$edit=static function($old=[])use($field,$b){
	$items=$old?:[(object)['label'=>'','quantity'=>1,'unit_price'=>'','discount'=>0]];
	$row=static function($i,$x)use($field){echo '<fieldset class="finance-line"><legend>ردیف هزینه</legend>';
		foreach(['label'=>'شرح','quantity'=>'تعداد','unit_price'=>'بهای واحد (ریال)','discount'=>'تخفیف کل ردیف (ریال)'] as $k=>$label){$field("lines[$i][$k]",$label,$x->$k);}echo '</fieldset>';};
	foreach($items as $i=>$x){$row($i,$x);}
	echo '<button type="button" class="btn tonal" data-add-line>افزودن ردیف</button>';
	$field('terms','شرایط پرداخت',$b->terms??'',false);
	$field('expires','آخرین روز اعتبار (شمسی)',$b?PersianDate::date(wp_date('Y-m-d',strtotime($b->expires.' UTC'))):'');
};
$pager=static function($rows)use($page){if($page>1){button(add_query_arg('pg',$page-1),'قبلی','secondary');}if(count($rows)>20){button(add_query_arg('pg',$page+1),'بعدی','secondary');}};
get_header();?>
<section class="request-shell finance-shell"><header><h1><?php echo esc_html($b?($b->kind==='quote'?'پیشنهاد مالی':'سفارش و صورتحساب'):'امور مالی');?></h1></header>
<?php if($notice):?><p role="alert"><?php echo esc_html($notice);?></p><?php endif;
if(!$b):
	if($manager):?><details class="case-panel" <?php echo $caseRef?'open':'';?>><summary>ثبت پیشنهاد یا سفارش</summary><?php
	$form('issue');$field('case','شماره پرونده',$caseRef);?><label>نوع سند<select name="kind"><option value="quote">پیشنهاد مالی</option><option value="order">سفارش مصوب</option></select></label><?php $edit();$submit('ثبت سند');?></details><?php endif;
	if(!$rows):?><p class="case-panel">سند مالی برای نمایش وجود ندارد.</p><?php endif;
	foreach(array_slice($rows,0,20) as $row):?><article class="case-row"><div><small><?php echo esc_html(($row->kind==='quote'?'پیشنهاد مالی':'سفارش').' · '.$state($row->state));?></small><h2><?php echo esc_html($row->service_title);?></h2><p><?php echo esc_html($money($row->amount));?></p></div><?php button(F::url(['ref'=>$row->ref]),'مشاهده جزئیات','secondary');?></article><?php endforeach;$pager($rows);
	if($manager):
	$totals=Cases::rows("SELECT test_mode,currency,COUNT(*) n,SUM(amount) gross FROM %i WHERE settled_bill IS NOT NULL GROUP BY test_mode,currency",Cases::table('transactions'));
	$refundTotals=Cases::rows("SELECT t.test_mode,t.currency,SUM(r.amount) returned FROM %i r JOIN %i t ON t.id=r.txn WHERE r.state='successful' GROUP BY t.test_mode,t.currency",Cases::table('refunds'),Cases::table('transactions'));
	?><section class="case-panel"><h2>گزارش دریافت‌ها</h2><?php if(!$totals):?><p>هنوز پرداخت تأییدشده‌ای ثبت نشده است.</p><?php endif;foreach($totals as $g):$returned=0;foreach($refundTotals as $r){if($r->test_mode===$g->test_mode&&$r->currency===$g->currency){$returned=$r->returned;}}?><p><?php echo esc_html(($g->test_mode?'آزمایشی':'عملیاتی').' · '.$g->n.' پرداخت · دریافتی '.$money($g->gross).' · استرداد '.$money($returned).' · خالص '.$money($g->gross-$returned));?></p><?php endforeach;?></section><?php endif;
	if($admin):?><section class="case-panel"><h2>تطبیق تراکنش‌ها</h2><?php
	$pending=Cases::rows("SELECT b.ref,t.review,t.ref txn_ref FROM %i t JOIN %i b ON b.id=t.bill WHERE t.review<>'' ORDER BY t.id DESC LIMIT 20",Cases::table('transactions'),Cases::table('bills'));
	if(!$pending){echo '<p>مغایرت بازی ثبت نشده است.</p>';}foreach($pending as $p){button(F::url(['ref'=>$p->ref]),'بررسی '.substr($p->txn_ref,-8),'secondary');}
	?></section><details class="case-panel"><summary>اتصال‌های درگاه</summary><?php
	foreach(Cases::rows('SELECT * FROM %i ORDER BY id DESC LIMIT 100',Cases::table('gateways')) as $g){echo '<p>'.esc_html($g->label.($g->test_mode?' · آزمایشی':'').' · '.($g->enabled?'فعال':'غیرفعال')).'</p>';$form('toggle','',['connection'=>$g->id,'enabled'=>$g->enabled?0:1]);$submit($g->enabled?'غیرفعال‌سازی':'فعال‌سازی','secondary');}
	$adapters=PaymentConnections::adapters();if($adapters){$form('add_gateway');?><label>نوع درگاه<select name="adapter"><?php foreach($adapters as $k=>$a):?><option value="<?php echo esc_attr($k);?>"><?php echo esc_html($a->sandbox()?'شبیه‌ساز محلی':$k);?></option><?php endforeach;?></select></label><?php $field('label','نام اتصال');$field('credential','نام متغیر محیطی اطلاعات پذیرنده','',false);$submit('افزودن اتصال');}else{echo '<p>ارائه‌دهندهٔ پرداخت پیکربندی نشده است.</p>';}?></details><?php endif;
else:
	$open=$b->state==='open'&&$b->expires>Cases::now();
	?><article class="case-panel"><h2><?php echo esc_html($b->service_title);?></h2><p><bdi><?php echo esc_html($b->ref);?></bdi></p><strong><?php echo esc_html($money($snapshot->amount).' · '.$state($b->state==='open'&&!$open?'expired':$b->state));?></strong><p><?php echo esc_html('ثبت '.PersianDate::stamp($snapshot->created).' · اعتبار تا '.PersianDate::stamp($snapshot->expires));?></p>
	<?php if(!$expert):?><dl><?php foreach($items as $i):?><dt><?php echo esc_html($i->label);?></dt><dd><?php echo esc_html($i->quantity.' × '.$money($i->unit_price).' · تخفیف '.$money($i->discount).' · جمع '.$money($i->amount));?></dd><?php endforeach;?></dl><p><?php echo nl2br(esc_html($snapshot->terms));?></p><?php endif;
	if($version>1){button(F::url(['ref'=>$ref,'revision'=>$version-1]),'نسخه قبلی','secondary');}if($version<$b->revision){button(F::url(['ref'=>$ref]),'نسخه فعلی','secondary');}?></article><?php
	if($b->kind==='quote' && $open && $version==$b->revision){
		if(!$staff){$form('approve_quote',$ref,['version'=>$version]);$submit('پذیرش پیشنهاد و ایجاد سفارش');$form('reject_quote',$ref,['version'=>$version]);$submit('رد پیشنهاد','secondary');}
		elseif($manager){echo '<details class="case-panel"><summary>صدور نسخه جدید</summary>';$form('revise',$ref,['version'=>$version]);$edit($items);$submit('ثبت نسخه جدید');echo '</details>';}
	}
	if($b->kind==='order' && $open && !$expert && !Cases::rows('SELECT id FROM %i WHERE active_bill=%d',Cases::table('transactions'),$b->id)){
		if(!$staff){
			$connections=Cases::rows('SELECT id,label,test_mode FROM %i WHERE enabled=1 ORDER BY id LIMIT 100',Cases::table('gateways'));
			if($connections){$form('pay',$ref);?><label>درگاه پرداخت<select name="connection"><?php foreach($connections as $g):?><option value="<?php echo esc_attr($g->id);?>"><?php echo esc_html($g->label.($g->test_mode?' · آزمایشی':''));?></option><?php endforeach;?></select></label><?php $submit('پرداخت سفارش');}else{echo '<p>درگاه پرداخت در دسترس نیست.</p>';}
		}
		$form('cancel',$ref);$submit('لغو سفارش','secondary');
	}
	foreach(array_slice($txns,0,20) as $t):?><article class="case-panel"><h2><?php echo esc_html($state($t->state).($t->test_mode?' · آزمایشی':''));?></h2><p><?php echo esc_html($money($t->amount).' · '.PersianDate::stamp($t->updated));?></p><?php if(!$expert):?><p>شناسه تراکنش <bdi><?php echo esc_html($t->ref);?></bdi></p><?php if($t->confirmation):?><p>شماره رسید <bdi><?php echo esc_html($t->confirmation);?></bdi></p><?php endif;
	if($t->review){echo '<p role="status">نتیجه پرداخت نیازمند تطبیق است.</p>';}if($admin && !$t->settled_bill){$form('verify',$ref,['txn'=>$t->ref]);$submit('استعلام از درگاه','secondary');}
	if($t->settled_bill && $t->state!=='refunded'){echo '<details><summary>درخواست استرداد</summary>';$form('refund',$ref,['txn'=>$t->ref]);$field('amount','مبلغ استرداد (ریال)');$field('reason','دلیل درخواست');$submit('ثبت درخواست');echo '</details>';}
	foreach(Cases::rows('SELECT * FROM %i WHERE txn=%d ORDER BY id DESC LIMIT 50',Cases::table('refunds'),$t->id) as $r){echo '<p>'.esc_html('استرداد '.$money($r->amount).' · '.$state($r->state).' · '.$r->reason).'</p>';
		if($admin){$ops=$r->state==='requested'?['approve'=>'تأیید استرداد','reject'=>'رد درخواست']:(in_array($r->state,['review','processing'],true)?['reconcile'=>'استعلام استرداد']:[]);foreach($ops as $op=>$label){$form($op,$ref,['txn'=>$t->ref,'refund'=>$r->ref]);$submit($label,'secondary');}}
	}endif;?></article><?php endforeach;$pager($txns);
	if($manager){echo '<details class="case-panel"><summary>تاریخچه سند</summary>';foreach(Cases::rows('SELECT event,actor,created FROM %i WHERE bill=%d ORDER BY id DESC LIMIT 100',Cases::table('finance_events'),$b->id) as $e){echo '<p>'.esc_html((Bills::EVENTS[$e->event]??$e->event).' · '.PersianDate::stamp($e->created).' · #'.$e->actor).'</p>';}echo '</details>';}
	button(F::url(),'بازگشت به امور مالی','secondary');endif;?></section>
<?php get_footer();?>
