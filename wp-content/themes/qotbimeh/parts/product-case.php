<?php namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Products,ProductPolicy,PersianDate,Cases,CasePortal};
defined('ABSPATH')||exit;$link=Products::binding($c->id);if(!$link){return;}$d=Products::version($link->version);$policy=ProductPolicy::record($c);?>
<section class="case-panel"><h2><?php echo esc_html($d['title']);?></h2><p><?php echo esc_html($d['company'].' · '.($d['plans'][$link->plan]['label']??$d['service_title']).' · نسخه '.$link->version);?></p>
<?php if($staff){foreach(json_decode($link->evaluation,true) as $key=>$effect){echo '<p>'.esc_html($d['conditions'][$key]['label']).'</p>';}
if(!$link->reviewer){$form('product_review');$submit('تأیید بررسی محصول');}}
if($policy){?><h3>بیمه‌نامه صادرشده</h3><p><?php echo esc_html($policy->number.' · '.PersianDate::date($policy->starts).' — '.PersianDate::date($policy->ends));?></p><?php button(CasePortal::url('file',['ref'=>$ref,'document'=>$policy->document,'revision'=>$policy->doc_revision]),'دریافت بیمه‌نامه');}
elseif($staff&&(Cases::manager()||current_user_can('qb_issue_policy'))){?><details><summary>ثبت صدور دستی بیمه‌نامه</summary><p>ابتدا فایل نهایی را از بخش مدارک برای مشتری بارگذاری کنید.</p><?php $docs=Cases::rows("SELECT id,title FROM %i WHERE case_id=%d AND visibility='shared' AND state='accepted' ORDER BY id DESC LIMIT 100",Cases::table('documents'),$c->id);
if($docs){$form('product_issue');$select('فایل نهایی','document',array_column($docs,'title','id'));foreach(['number'=>'شماره بیمه‌نامه','issued'=>'تاریخ صدور (شمسی)','starts'=>'آغاز پوشش (شمسی)','ends'=>'پایان پوشش (شمسی)'] as $key=>$label){$field($label,$key);}$submit('ثبت قطعی صدور دستی');}?></details><?php }?></section>
