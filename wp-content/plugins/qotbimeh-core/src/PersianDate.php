<?php
namespace Qotbimeh\Core;

/** ICU Persian calendar. Date-only conversion always uses UTC noon. */
final class PersianDate {
	public static function latin(string $v): string {
		return strtr($v,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));
	}
	private static function formatter(string $zone,string $pattern): \IntlDateFormatter {
		if (!class_exists('IntlDateFormatter')) {throw new \RuntimeException('افزونه intl برای تقویم فارسی لازم است.');}
		if (preg_match('/^[+-]\d{2}:\d{2}$/D', $zone)) { $zone = 'GMT' . $zone; }
		$f=new \IntlDateFormatter('fa_IR@calendar=persian',-1,-1,$zone,\IntlDateFormatter::TRADITIONAL,$pattern);
		$f->setLenient(false); return $f;
	}
	public static function date(string $iso): string {
		if (!$iso) {return '';}
		return self::formatter('UTC','yyyy/MM/dd')->format(strtotime($iso.' 12:00 UTC'));
	}
	public static function stamp(string $utc): string {
		return $utc?self::formatter(wp_timezone()->getName(),'yyyy/MM/dd · HH:mm')->format(strtotime($utc.' UTC')):'—';
	}
	public static function iso(string $input): string {
		$v=str_replace('-','/',self::latin(trim($input)));
		if (preg_match('~^(1[0-9]{3})/(\d{1,2})/(\d{1,2})$~D',$v,$m)) {
			$formatted=sprintf('%04d/%02d/%02d',$m[1],$m[2],$m[3]);
			$f=self::formatter('UTC','yyyy/MM/dd'); $time=$f->parse($formatted);
			if ($time!==false && self::latin($f->format($time))===$formatted) {return gmdate('Y-m-d',$time);}
		}
		throw new \InvalidArgumentException('تاریخ شمسی معتبر وارد کنید.');
	}
}
