<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{FormSchema,MobileAuth};
defined('ABSPATH')||exit;
foreach($schema['steps'] as $i=>$section):
	if(!$preview && $schema['mode']==='steps' && $idx!==$i){continue;} ?>
<fieldset class="request-section" data-section="<?php echo esc_attr($section['id']); ?>"><legend><?php echo esc_html($section['label']); ?></legend>
<?php if($section['description']): ?><p><?php echo esc_html($section['description']); ?></p><?php endif; ?><div class="request-grid">
<?php foreach($section['fields'] as $f):
$id=$f['id'];$name='answers['.$id.']';$t=$f['type'];$value=$raw[$id]??$f['default'];$error=$errors[$id]??'';$inputId='field-'.$id;
if($t==='profile'){$u=wp_get_current_user();$value=$preview?'اطلاعات حساب مشتری':($f['profile']==='mobile'?(MobileAuth::identity($u->ID)->mobile??''):$u->{$f['profile']});}
?>
<div class="request-field <?php echo $f['half']?'half':''; ?>" data-field="<?php echo esc_attr($id); ?>">
<?php if($t==='heading'): ?><h3><?php echo esc_html($f['label']); ?></h3>
<?php elseif($t==='info'): ?><p><?php echo esc_html($f['label']); ?></p>
<?php else: ?><label id="<?php echo esc_attr($inputId.'-label'); ?>" for="<?php echo esc_attr($inputId); ?>"><?php echo esc_html($f['label']); ?> <span data-required><?php echo $f['required']?'(الزامی)':''; ?></span></label>
<?php
$attrs=' id="'.esc_attr($inputId).'" aria-describedby="'.esc_attr($inputId.'-hint '.$inputId.'-error').'"'.($error?' aria-invalid="true"':'');
if($t==='long'): ?><textarea name="<?php echo esc_attr($name); ?>" placeholder="<?php echo esc_attr($f['placeholder']); ?>" <?php echo $attrs; ?>><?php echo esc_textarea(is_string($value)?$value:''); ?></textarea>
<?php elseif(in_array($t,['select','multi','boolean'],true)): $multiple=$t==='multi'; ?>
<select <?php echo $attrs; ?> name="<?php echo esc_attr($name.($multiple?'[]':'')); ?>" <?php echo $multiple?'multiple':''; ?>><?php if(!$multiple): ?><option value="">انتخاب کنید</option><?php endif;
foreach($t==='boolean'?['yes'=>'بله','no'=>'خیر']:$f['options'] as $k=>$label): ?><option value="<?php echo esc_attr($k); ?>" <?php selected(in_array($k,(array)$value,true)); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select>
<?php elseif(in_array($t,['checks','radio','check'],true)): ?><div role="group" aria-labelledby="<?php echo esc_attr($inputId.'-label'); ?>">
<?php $n=0;foreach($t==='check'?['yes'=>'تأیید می‌کنم']:$f['options'] as $k=>$label): ?><label class="choice"><input id="<?php echo esc_attr($inputId.($n++?'-'.$n:'')); ?>" type="<?php echo $t==='radio'?'radio':'checkbox'; ?>" name="<?php echo esc_attr($name.($t==='checks'?'[]':'')); ?>" value="<?php echo esc_attr($k); ?>" <?php checked(in_array($k,(array)$value,true)); ?>> <?php echo esc_html($label); ?></label><?php endforeach; ?></div>
<?php elseif($t==='range'): foreach(['start'=>'از تاریخ','end'=>'تا تاریخ'] as $part=>$label): ?><label><?php echo esc_html($label); ?><input data-jalali dir="ltr" type="text" name="<?php echo esc_attr($name.'['.$part.']'); ?>" value="<?php echo esc_attr(is_array($value)?($value[$part]??''):''); ?>" placeholder="۱۴۰۵/۰۱/۰۱"></label><?php endforeach;
elseif($t==='file'): ?><input <?php echo $attrs; ?> name="<?php echo esc_attr('file_'.$id.'[]'); ?>" type="file" accept="<?php echo esc_attr('.'.implode(',.',$f['formats'])); ?>" <?php echo $f['files']>1?'multiple':''; ?>><small>حداکثر <?php echo (int)$f['files']; ?> فایل، هر فایل <?php echo (int)$f['mb']; ?> مگابایت</small><?php foreach($files[$id]??[] as $file): ?><label class="choice"><input type="checkbox" name="remove[]" value="<?php echo absint($file->id); ?>"> حذف <?php echo esc_html($file->filename); ?></label><?php endforeach;
else: ?><input <?php echo $attrs; ?> name="<?php echo esc_attr($name); ?>" type="<?php echo $t==='email'?'email':(in_array($t,['mobile','tel'],true)?'tel':'text'); ?>" <?php echo $t==='date'?'data-jalali dir="ltr"':''; ?> <?php echo in_array($t,['integer','decimal'],true)?'inputmode="decimal"':''; ?> <?php echo $t==='profile'?'readonly':''; ?> value="<?php echo esc_attr(is_string($value)?$value:''); ?>" placeholder="<?php echo esc_attr($f['placeholder']); ?>">
<?php endif; endif; ?>
<small id="<?php echo esc_attr($inputId.'-hint'); ?>"><?php echo esc_html($f['description']); ?></small><span class="field-error" id="<?php echo esc_attr($inputId.'-error'); ?>"><?php echo esc_html($error); ?></span></div>
<?php endforeach; ?></div></fieldset><?php endforeach; ?>
