<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{FormRequests,Forms};
defined('ABSPATH')||exit;
if(!class_exists(FormRequests::class)){return;}
$data=FormRequests::viewData($c);if(!$data){return;}
?>
<section class="case-panel" id="answers"><h2>پاسخ‌های فرم</h2><p><?php echo esc_html($data['schema']['title'].' · نسخه '.$data['v']->id); ?></p>
<?php foreach($data['original'] as $key=>$original):$f=$data['fields'][$key]; ?>
<div class="answer-row"><strong><?php echo esc_html($f['label']); ?></strong><span><?php echo esc_html(FormRequests::display($f,$data['effective'][$key])); ?></span></div>
<?php endforeach; ?>
<details><summary>فرم و پاسخ‌های اولیه</summary><?php foreach($data['schema']['steps'] as $s): ?><h3><?php echo esc_html($s['label']); ?></h3><?php foreach($s['fields'] as $f): ?><p><?php echo esc_html($f['label'].' · '.(isset($data['original'][$f['id']])?FormRequests::display($f,$data['original'][$f['id']]):'—')); ?></p><?php endforeach;endforeach; ?></details>
<?php $open=[];foreach($data['rows'] as $correction):$key=$correction->field_id;$f=$data['fields'][$key];if($correction->state!=='approved'){$open[$key]=true;} ?>
<article class="case-item"><h3><?php echo esc_html($f['label']); ?></h3><p><?php echo esc_html($correction->instruction); ?></p><small><?php echo esc_html(['requested'=>'در انتظار اصلاح مشتری','replied'=>'در انتظار بررسی','approved'=>'اصلاح تأیید شد'][$correction->state]); ?></small>
<?php if($correction->state!=='requested'): ?><p><?php echo esc_html(FormRequests::display($f,json_decode($correction->answer,true))); ?></p><?php endif;
if(!$staff && $correction->state==='requested'){
	$form('correct_reply',['field'=>$key,'correction'=>$correction->id]);$single=$f;$single['when']=$single['requireIf']=[];$schema=['mode'=>'single','steps'=>[['id'=>'edit','label'=>'پاسخ اصلاحی','description'=>'','fields'=>[$single]]]];$preview=false;$idx=0;$raw=$errors=$files=[];include __DIR__.'/form-fields.php';$submit('ارسال اصلاح');
}elseif($staff && $correction->state==='replied'){$form('correct_approve',['field'=>$key,'correction'=>$correction->id]);$submit('تأیید اصلاح');} ?></article>
<?php endforeach;if($staff):$options=[];foreach($data['original'] as $key=>$answer){$f=$data['fields'][$key];if(!isset($open[$key])&&!in_array($f['type'],['file','profile'],true)){$options[$key]=$f['label'];}}
if($options && !$open): ?><details><summary>درخواست اصلاح پاسخ</summary><?php $form('correct_request');$select('فیلد','field',$options);$field('راهنمای اصلاح','reason','textarea');$submit('ارسال درخواست اصلاح'); ?></details><?php endif;endif; ?></section>
