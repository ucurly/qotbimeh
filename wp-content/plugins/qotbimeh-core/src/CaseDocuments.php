<?php
namespace Qotbimeh\Core;

final class CaseDocuments {
	public const TYPES=['pdf'=>'application/pdf','jpg'=>'image/jpeg','png'=>'image/png'];
	public const STATES=['requested'=>'درخواست شده','submitted'=>'ارسال شده','review'=>'در حال بررسی','accepted'=>'پذیرفته شده','rejected'=>'نیازمند جایگزینی','archived'=>'بایگانی شده'];
	public static function slot($case,$id): object {
		$doc=Cases::rows('SELECT * FROM %i WHERE case_id=%d AND id=%d',Cases::table('documents'),$case->id,$id)[0]??null;
		Cases::allowed($doc && (Cases::staff() || in_array($doc->visibility,['request','shared'],true) && $doc->state!=='archived'));
		return $doc;
	}
	public static function validate(array $file,string $formats): array {
		$tmp=$file['tmp_name']??'';
		$name=$file['name']??'';
		if (($file['error']??-1)!==UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp) || !is_string($name) || !preg_match('/^[\pL\pN _()-]+\.(pdf|jpg|jpeg|png)$/iuD',$name,$matches) || strlen($name)>210) {
			throw new \InvalidArgumentException('نام یا نوع فایل معتبر نیست.');
		}
		$ext=strtolower($matches[1]); $ext=$ext==='jpeg'?'jpg':$ext;
		$bytes=filesize($tmp);
		$limit=(int)apply_filters('qb_private_file_limit',8*MB_IN_BYTES);
		$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
		if (!$bytes || $bytes>$limit || !in_array($ext,explode(',',$formats),true) || $mime!==self::TYPES[$ext]) { throw new \InvalidArgumentException('نوع یا حجم فایل قابل پذیرش نیست.'); }
		if ($ext==='pdf') {
			if (file_get_contents($tmp,false,null,0,5)!=='%PDF-' || !str_contains(file_get_contents($tmp,false,null,max(0,$bytes-1024)),'%%EOF')) { throw new \InvalidArgumentException('ساختار فایل معتبر نیست.'); }
		} else {
			$size=@getimagesize($tmp);
			if (!$size || ($size['mime']??'')!==$mime || $size[0]*$size[1]>40000000) { throw new \InvalidArgumentException('تصویر معتبر نیست.'); }
		}
		// PHP's private request temporary file is quarantine. Scanner must return literal true.
		try { $scan=apply_filters('qb_scan_private_upload',null,$tmp,$mime); }
		catch (\Throwable $error) { $scan=false; }
		if ($scan!==true && !($scan===null && wp_get_environment_type()==='local')) { throw new \RuntimeException('تأیید ایمنی فایل امکان‌پذیر نیست.'); }
		return [$name,$mime,$bytes,$tmp];
	}
	public static function change($case,$op,$data,$file,&$blob): string {
		$staff=Cases::staff();
		if (in_array($op,['request','share','internal'],true)) {
			Cases::allowed($staff);
			$formats=($data['format']??'') ?: 'all';
			Cases::allowed($formats==='all' || isset(self::TYPES[$formats]));
			$id=Cases::insert('documents',['case_id'=>$case->id,'title'=>Cases::text($data['title']??'',160),'instructions'=>Cases::text($data['instructions']??'',1200,false),'required'=>(int)!empty($data['required']),'formats'=>$formats==='all'?'pdf,jpg,png':$formats,'visibility'=>['request'=>'request','share'=>'shared','internal'=>'internal'][$op],'state'=>'requested','reason'=>'']);
			if ($op==='request') { return 'requested'; }
		} else { $id=(int)($data['document']??0); }
		$doc=self::slot($case,$id);
		Cases::allowed((int)$doc->revision===(int)($data['revision']??0) && $doc->state!=='archived');
		if ($op==='archive') {
			Cases::allowed(!Cases::rows('SELECT id FROM %i WHERE case_id=%d AND document=%d',Cases::table('policies'),$case->id,$id));
			Cases::allowed($staff);
			Cases::update('documents',['state'=>'archived'],['id'=>$id]);
			return '';
		}
		if ($op==='decide') {
			$state=$data['decision']??'';
			Cases::allowed($staff && $doc->visibility==='request' && in_array($doc->state,['submitted','review'],true) && in_array($state,['review','accepted','rejected'],true));
			$reason=Cases::text($data['reason']??'',800,$state==='rejected');
			Cases::update('documents',['state'=>$state,'reason'=>$reason],['id'=>$id]);
			Cases::update('versions',['state'=>$state,'reason'=>$reason],['document'=>$id,'revision'=>$doc->revision]);
			Access::audit('document_'.$state,$case->customer);
			return $state==='review'?'':$state;
		}
		Cases::allowed(in_array($op,['share','internal'],true) && $staff || $op==='upload' && !$staff && $doc->visibility==='request' && in_array($doc->state,['requested','rejected'],true));
		[$name,$mime,$bytes,$tmp]=self::validate($file,$doc->formats);
		if($doc->file_limit && $bytes>(int)$doc->file_limit){throw new \InvalidArgumentException('حجم فایل بیش از حد این مدرک است.');}
		$total=Cases::rows('SELECT COALESCE(SUM(v.bytes),0) AS bytes FROM %i v JOIN %i d ON d.id=v.document WHERE d.case_id=%d',Cases::table('versions'),Cases::table('documents'),$case->id)[0];
		if ($bytes+$total->bytes>(int)apply_filters('qb_private_case_limit',64*MB_IN_BYTES)) { throw new \RuntimeException('سهمیه فایل‌های پرونده تکمیل شده است.'); }
		try {
			$store=PrivateStorage::backend();
			$key=$store->put($tmp);
		} catch (\Throwable $error) { throw new \RuntimeException('ذخیره خصوصی فایل انجام نشد.'); }
		$blob=[$store,$key];
		$revision=1+(int)$doc->revision;
		$state=$staff?'accepted':'submitted';
		Cases::insert('versions',['document'=>$id,'revision'=>$revision,'storage_key'=>$key,'filename'=>$name,'mime'=>$mime,'bytes'=>$bytes,'state'=>$state,'reason'=>'','actor'=>get_current_user_id(),'created'=>Cases::now()]);
		Cases::update('documents',['state'=>$state,'revision'=>$revision,'reason'=>''],['id'=>$id]);
		if ($revision>1) { Access::audit('document_replaced',$case->customer); }
		return $op==='share'?'shared':'';
	}
	public static function versions($ref,$id,$page=1): array {
		$doc=self::slot(Cases::one($ref),$id);
		return Cases::rows('SELECT revision,filename,state,reason FROM %i WHERE document=%d ORDER BY revision DESC LIMIT 21 OFFSET %d',Cases::table('versions'),$doc->id,max(0,$page-1)*20);
	}
	public static function download($ref,$id,$revision): void {
		$case=Cases::one($ref);
		$doc=self::slot($case,$id);
		Cases::allowed($doc->state!=='archived');
		$v=Cases::rows('SELECT * FROM %i WHERE document=%d AND revision=%d',Cases::table('versions'),$doc->id,$revision)[0]??null;
		Cases::allowed($v && ($doc->visibility!=='shared' || $v->state==='accepted'));
		$stream=PrivateStorage::backend()->open($v->storage_key);
		Cases::write(Access::audit('document_download',$case->customer));
		nocache_headers();
		header('X-Content-Type-Options: nosniff');
		header("Content-Security-Policy: sandbox");
		header('Content-Type: '.$v->mime);
		header("Content-Disposition: attachment; filename=\"document.".array_search($v->mime,self::TYPES,true)."\"; filename*=UTF-8''".rawurlencode($v->filename));
		header('Content-Length: '.(int)$v->bytes);
		fpassthru($stream); fclose($stream); exit;
	}
}
