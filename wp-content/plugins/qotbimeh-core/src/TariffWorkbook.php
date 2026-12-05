<?php
namespace Qotbimeh\Core;

/** Reads a bounded, tabular XLSX subset from PHP upload temp storage, without extracting files. */
final class TariffWorkbook {
	private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	private const REL='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	private static function xml(\ZipArchive $zip,string $name):\SimpleXMLElement {
		$data=$zip->getFromName($name,2097153);
		if(!$data||strlen($data)>2097152||str_contains($data,"\0")||!preg_match('//u',$data)||preg_match('/<!DOCTYPE|<!ENTITY|<\?xml[^?]*encoding\s*=\s*["\x27](?!UTF-8["\x27])/i',$data)){Premium::fail('بخش XML نامعتبر یا بیش از حد بزرگ است.');}
		$x=@simplexml_load_string($data,'SimpleXMLElement',LIBXML_NONET);
		if($x===false){Premium::fail('ساختار XML معتبر نیست.');}return $x;
	}
	private static function strings($node):string {
		$text=(string)$node->t;
		foreach($node->r as $run){$text.=(string)$run->t;}
		if(mb_strlen($text)>240){Premium::fail('متن سلول بیش از حد بلند است.');}return $text;
	}
	public static function read(string $path):array {
		if(!class_exists(\ZipArchive::class)||!function_exists('simplexml_load_string')){Premium::fail('افزونه‌های ZIP و SimpleXML لازم است.');}
		if(!is_file($path)||filesize($path)>2097152){Premium::fail('حداکثر اندازه فایل دو مگابایت است.');}
		$zip=new \ZipArchive();
		if($zip->open($path,\ZipArchive::RDONLY)!==true){Premium::fail('فایل XLSX معتبر نیست.');}
		try{
			if($zip->numFiles>160){Premium::fail('تعداد اجزای فایل بیش از حد است.');}
			$total=0;$seen=[];
			for($i=0;$i<$zip->numFiles;$i++){
				$s=$zip->statIndex($i);$name=$s['name'];$total+=$s['size'];
				if(isset($seen[strtolower($name)])||str_contains($name,'..')||str_contains($name,'\\')||str_starts_with($name,'/')||$total>8388608||$s['size']>2097152||($s['encryption_method']??0)!==0||preg_match('~vbaProject|activeX|externalLinks|embeddings~i',$name)){Premium::fail('بسته اکسل پشتیبانی نمی‌شود.');}
				$seen[strtolower($name)]=true;
			}
			$types=self::xml($zip,'[Content_Types].xml');$xlsx=false;
			foreach($types->children('http://schemas.openxmlformats.org/package/2006/content-types')->Override as $part){
				$a=$part->attributes();
				if((string)$a['PartName']==='/xl/workbook.xml' && (string)$a['ContentType']==='application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'){$xlsx=true;}
			}
			if(!$xlsx){Premium::fail('قالب XLSX استاندارد لازم است.');}
			$book=self::xml($zip,'xl/workbook.xml');
			$rels=self::xml($zip,'xl/_rels/workbook.xml.rels');$paths=[];
			foreach($rels->children('http://schemas.openxmlformats.org/package/2006/relationships')->Relationship as $r){
				if((string)$r->attributes()['Type']!==self::REL.'/worksheet'){continue;}
				$target=(string)$r->attributes()['Target'];$id=(string)$r->attributes()['Id'];
				if(isset($paths[$id])||isset($r->attributes()['TargetMode'])||!preg_match('~^(?:/xl/)?worksheets/[a-zA-Z0-9_-]+\.xml$~D',$target)){Premium::fail('ارجاع کاربرگ معتبر نیست.');}
				$paths[$id]=str_starts_with($target,'/')?substr($target,1):'xl/'.$target;
			}
			$strings=[];
			if($zip->locateName('xl/sharedStrings.xml')!==false){
				foreach(self::xml($zip,'xl/sharedStrings.xml')->children(self::NS)->si as $v){$strings[]=self::strings($v);if(count($strings)>4000){Premium::fail('تعداد متن‌ها بیش از حد است.');}}
			}
			$sheets=[];$cellCount=0;
			foreach($book->children(self::NS)->sheets->sheet as $sheet){
				$name=(string)$sheet->attributes()['name'];$id=(string)$sheet->attributes(self::REL)['id'];
				if(!$name||mb_strlen($name)>31||isset($sheets[$name])||count($sheets)>=8||!isset($paths[$id])){Premium::fail('کاربرگ معتبر نیست.');}
				$xml=self::xml($zip,$paths[$id]);$rows=[];
				foreach($xml->children(self::NS)->sheetData->row as $row){
					$n=(int)$row->attributes()['r'];if($n<1||$n>1001||isset($rows[$n])){Premium::fail('شماره ردیف معتبر نیست.');}
					$cells=[];
					foreach($row->c as $cell){
						if(++$cellCount>32000){Premium::fail('بیش از ۳۲۰۰۰ سلول در کارپوشه است.');}
						if(!preg_match('/^([A-Z]|A[A-F])([1-9][0-9]*)$/D',(string)$cell->attributes()['r'],$m)||(int)$m[2]!==$n||isset($cells[$m[1]])||isset($cell->f)){Premium::fail('سلول یا فرمول غیرمجاز در ردیف '.$n);}
						$v=(string)$cell->v;
						$cells[$m[1]]=match((string)$cell->attributes()['t']){
							's'=>ctype_digit($v)&&isset($strings[(int)$v])?$strings[(int)$v]:throw new \InvalidArgumentException('ارجاع متن معتبر نیست.'),
							'inlineStr'=>self::strings($cell->is),'','n','str'=>$v,default=>throw new \InvalidArgumentException('نوع سلول پشتیبانی نمی‌شود.')
						};
						if(mb_strlen($cells[$m[1]])>240){Premium::fail('متن سلول بلند است.');}
					}
					if(array_filter($cells,'strlen')){$rows[$n]=$cells;}
				}
				ksort($rows,SORT_NUMERIC);$sheets[$name]=$rows;
			}
			if(!$sheets){Premium::fail('کاربرگی یافت نشد.');}return $sheets;
		}finally{$zip->close();}
	}
	public static function preview(array $sheet,array $map):array {
		$headers=$sheet[1]??[];
		$used=[];
		foreach(Premium::FIELDS as $field){
			$col=$map[$field]??'';
			if($col==='' && in_array($field,['fact','operator','threshold'],true)){continue;}
			if(!isset($headers[$col])||isset($used[$col])){Premium::fail('برای هر فیلد یک ستون معتبر انتخاب کنید.');}
			$used[$col]=$field;
		}
		unset($sheet[1]);$rows=[];$warnings=[];
		if(count($used)<count($headers)){$warnings[]='ستون‌های بدون نگاشت وارد نمی‌شوند.';}
		foreach($sheet as $number=>$cells){
			$row=[];$trimmed=false;
			foreach($used as $col=>$field){
				$raw=$cells[$col]??'';$row[$field]=trim($raw);
				if($row[$field]!==$raw){$trimmed=true;}
			}
			if($trimmed){$warnings[]='ردیف '.$number.' · فاصله‌های ابتدا و انتهای مقدار حذف شدند.';}
			$rows[]=$row;
		}
		$result=Premium::validate($rows);$numbers=array_keys($sheet);$errors=[];
		foreach($result['errors'] as $i=>$message){$errors[$numbers[$i]]=$message;}
		return ['rules'=>$result['rules'],'errors'=>$errors,'warnings'=>$warnings];
	}
}
