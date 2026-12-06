<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Products,Portal};
defined('ABSPATH')||exit;
if(!class_exists(Products::class)||!\Qotbimeh\Core\Schema::ready()){return;}
$service=is_singular('qb_service')?get_the_ID():0;
$base=$service?get_permalink($service):get_post_type_archive_link('qb_service');
$company=absint($_GET['company']??0);$pg=max(1,absint($_GET['product_page']??1));
$items=Products::catalog($service,$company,$pg);
$ids=array_slice(array_unique(array_map('absint',(array)($_GET['compare']??[]))),0,3);
$selected=[];$detail=absint($_GET['product_ref']??0);
foreach($detail?[$detail]:$ids as $id){
	try{$row=Products::get($id);$def=Products::selection($id,$row->published,'',false);if((!$service||$def['service']===$service)&&(!$selected||$def['service']===reset($selected)[1]['service'])){$selected[$id]=[$row,$def];}}catch(\DomainException $e){}
}
if($detail){
	if(!$selected){echo '<p>اطلاعات محصول در دسترس نیست.</p>';return;}
	[$row,$d]=reset($selected);echo '<article class="reading-page"><h1>'.esc_html($d['title']).'</h1><p>'.esc_html($d['company']).'</p>';
	if(has_post_thumbnail($d['insurer'])){echo get_the_post_thumbnail($d['insurer'],'thumbnail');}
	$official=get_post_meta($d['insurer'],'_qb_website',true);if($official){echo '<a href="'.esc_url($official).'">وب‌سایت شرکت بیمه</a>';}
	if($d['image']){echo wp_get_attachment_image($d['image'],'large');}
	foreach(['description'=>'معرفی','highlights'=>'مزایا','eligibility'=>'شرایط پذیرش','exclusions'=>'استثناها','terms'=>'شرایط درخواست','faq'=>'پرسش‌های متداول'] as $k=>$label){if($d[$k]){echo '<h3>'.esc_html($label).'</h3><p>'.nl2br(esc_html($d[$k])).'</p>';}}
	foreach(['coverage'=>'پوشش‌ها','documents'=>'مدارک درخواست'] as $k=>$label){if($d[$k]){echo '<h3>'.esc_html($label).'</h3><dl>';foreach($d[$k] as $entry){echo '<dt>'.esc_html($entry['label']).'</dt><dd>'.esc_html($entry['help']).'</dd>';}echo '</dl>';}}
	$today=current_datetime()->format('Y-m-d');
	foreach($d['plans']?:[['key'=>'','label'=>'','available'=>true]] as $plan){
		if($plan['label']){echo '<h3>'.esc_html($plan['label']).'</h3>';}
		if($row->available&&$plan['available']&&(!$d['starts']||$d['starts']<=$today)&&(!$d['ends']||$d['ends']>=$today)){button(add_query_arg(['product'=>$row->id,'version'=>$row->published,'plan'=>$plan['key']],Portal::url('intake')),'درخواست '.($plan['label']?:$d['title']));}
	}
	echo '</article>';return;
}
if(!$items&&!$company&&!$ids){return;}
?>
<section class="reading-page"><h2>محصولات بیمه</h2>
<?php if($company){button($base,'همه شرکت‌ها','tonal');}?>
<form action="<?php echo esc_url($base);?>" method="get">
<?php if(!get_option('permalink_structure')){if($service){echo '<input type="hidden" name="p" value="'.esc_attr($service).'">';}echo '<input type="hidden" name="post_type" value="qb_service">';}?>
<?php foreach(array_slice($items,0,16) as $row){$d=json_decode($row->config,true);?>
<article><h3><a href="<?php echo esc_url(add_query_arg('product_ref',$row->id,get_permalink($row->service)));?>"><?php echo esc_html($d['title']);?></a></h3><a href="<?php echo esc_url(add_query_arg('company',$row->insurer,$base));?>"><?php echo esc_html($d['company']);?></a>
<p><?php echo esc_html($d['summary']);?></p><?php if($d['plans']){?><label>طرح برای مقایسه<select name="plan[<?php echo esc_attr($row->id);?>]"><?php foreach($d['plans'] as $key=>$plan){?><option value="<?php echo esc_attr($key);?>"><?php echo esc_html($plan['label']);?></option><?php }?></select></label><?php }?><label><input type="checkbox" name="compare[]" value="<?php echo esc_attr($row->id);?>" <?php checked(in_array((int)$row->id,$ids,true));?>> افزودن به مقایسه</label></article>
<?php } if($items){?><button class="btn tonal">مقایسه تا سه محصول</button><?php }?></form>
<?php if(count($items)>16){button(add_query_arg(['product_page'=>$pg+1,'company'=>$company],$base),'صفحه بعد','tonal');}
if($pg>1){button(add_query_arg(['product_page'=>$pg-1,'company'=>$company],$base),'صفحه قبل','tonal');}
if($selected){
	echo '<div class="prose" tabindex="0" role="region" aria-label="جدول مقایسه" style="overflow-x:auto"><table><caption>مقایسه پوشش‌های اعلام‌شده</caption><thead><tr><th>پوشش</th>';
	$planIds=[];foreach($selected as $pid=>[$r,$d]){$given=sanitize_key(is_array($_GET['plan']??null)?($_GET['plan'][$pid]??''):'');$planIds[$pid]=isset($d['plans'][$given])?$given:array_key_first($d['plans']);}
	$keys=[];foreach($selected as [$r,$d]){echo '<th scope="col">'.esc_html($d['title']).'</th>';foreach($d['coverage'] as $key=>$v){$keys[$key]=$v['label'];}}echo '</tr></thead><tbody>';
	foreach(['company'=>'شرکت','plan'=>'طرح','exclusions'=>'استثناها','eligibility'=>'شرایط پذیرش','available'=>'وضعیت پذیرش'] as $k=>$name){
		echo '<tr><th>'.esc_html($name).'</th>';foreach($selected as $pid=>[$r,$d]){$plan=$d['plans'][$planIds[$pid]]??[];$value=match($k){'plan'=>$plan['label']??'بدون طرح','available'=>$r->available&&($plan['available']??true)&&(!$d['starts']||$d['starts']<=current_datetime()->format('Y-m-d'))&&(!$d['ends']||$d['ends']>=current_datetime()->format('Y-m-d'))?'باز':'بسته',default=>$d[$k]};echo '<td>'.esc_html($value?:'اعلام نشده').'</td>';}echo '</tr>';
	}
	foreach($keys as $key=>$label){echo '<tr><th scope="row">'.esc_html($label).'</th>';foreach($selected as $pid=>[$r,$d]){
		$v=$d['coverage'][$key]??null;$summary=[];if($v&&(!$v['plan']||$v['plan']===$planIds[$pid])){$summary[]=['included'=>'شامل','optional'=>'اختیاری','excluded'=>'مستثنی'][$v['inclusion']];foreach(['limit'=>'سقف','person'=>'هر نفر','event'=>'هر حادثه','aggregate'=>'تجمعی','deductible'=>'فرانشیز','percent'=>'فرانشیز (صدم درصد)'] as $k=>$l){if($v[$k]!==''){$summary[]=$l.' · '.(['unlimited'=>'نامحدود','na'=>'نامرتبط'][$v[$k]]??$v[$k].($k==='percent'?'':' ریال'));}}}
		echo '<td>'.esc_html(implode('، ',$summary)?:'اعلام نشده').'</td>';}echo '</tr>';
	}echo '</tbody></table></div>';
}?></section>
