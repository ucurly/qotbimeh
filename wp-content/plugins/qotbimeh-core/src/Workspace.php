<?php
namespace Qotbimeh\Core;

/** Staff-only reads. Each instance derives its authority from the active WordPress user. */
final class Workspace {
	public const PRIORITIES=['normal'=>'عادی','important'=>'مهم','urgent'=>'فوری'];
	public const QUEUES=['active'=>'فعال','all'=>'همه پرونده‌ها','unassigned'=>'بدون کارشناس','action'=>'نیازمند بررسی','review'=>'مدارک آماده بررسی','customer'=>'در انتظار مشتری','recent'=>'ارجاع هفت روز اخیر','finished'=>'تکمیل هفت روز اخیر','overdue'=>'گذشته از موعد داخلی','upcoming'=>'موعد هفت روز آینده'];
	public const STAFF_EVENTS=['assigned'=>'ارجاع پرونده','planned'=>'تغییر اولویت یا موعد','reply'=>'پاسخ مشتری','submission'=>'دریافت مدرک'];
	public const OPS=['create'=>'ثبت پرونده','assign'=>'تغییر ارجاع','priority'=>'برنامه‌ریزی','status'=>'تغییر وضعیت','message'=>'پیام پرونده','note'=>'یادداشت داخلی','request'=>'درخواست مدرک','upload'=>'بارگذاری مشتری','decide'=>'بررسی مدرک','share'=>'اشتراک با مشتری','internal'=>'فایل داخلی','archive'=>'بایگانی'];
	private const ACTIVE="c.status NOT IN ('completed','closed','cancelled')";
	private string $where;
	private array $args=[];
	private array $period;
	public array $filters;
	public int $actor;
	public static function deadline($raw): ?string {
		if ($raw==='') {return null;}
		$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,wp_timezone());
		if (!$date || $date->format('Y-m-d\TH:i')!==$raw) {throw new \InvalidArgumentException('زمان واردشده معتبر نیست.');}
		return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}
	public static function planVersion($case): string {return hash('sha256',$case->priority.'|'.$case->deadline);}
	public function __construct(array $input=[],bool $allDates=false) {
		$this->actor=Cases::actor(); Cases::allowed(Cases::staff());
		$f=[];
		foreach (['from','to','status','service','expert','customer','query','queue','sort','active_since','product','insurer','plan'] as $name) {
			$f[$name]=is_string($input[$name]??null)?mb_substr(sanitize_text_field($input[$name]),0,100):'';
		}
		$today=new \DateTimeImmutable('today',wp_timezone());
		$undated=$allDates && !$f['from'] && !$f['to'];
		$f['from']=$f['from'] ?: $today->modify('-29 days')->format('Y-m-d');
		$f['to']=$f['to'] ?: $today->format('Y-m-d');
		$this->where='c.created >= %s AND c.created < %s';
		foreach (['from','to'] as $key) {
			$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$f[$key],wp_timezone());
			if (!$date || $date->format('Y-m-d')!==$f[$key]) {throw new \InvalidArgumentException('بازه زمانی معتبر نیست.');}
			$this->args[]=($key==='to'?$date->modify('+1 day'):$date)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
		}
		$span=strtotime($this->args[1].' UTC')-strtotime($this->args[0].' UTC');
		if ($span<=0 || $span>367*DAY_IN_SECONDS) {throw new \InvalidArgumentException('بازه زمانی باید حداکثر یک سال باشد.');}
		$this->period=$this->args;
		if ($undated) { $this->where='1=1';$this->args=[];$f['from']='';$f['to']=''; }
		if (!Cases::manager()) {
			Cases::allowed(!$f['customer'] && !$f['expert']);
			$this->condition('c.expert=%d',$this->actor);
		}
		foreach (['service','expert','customer'] as $key) {if ($f[$key]!=='') {$this->condition("c.$key=%d",absint($f[$key]));}}
		foreach(['product','insurer','plan'] as $key){
			if($f[$key]!==''){Cases::allowed(Cases::manager());$this->condition("EXISTS (SELECT 1 FROM %i pc WHERE pc.case_id=c.id AND pc.$key=%s)",Cases::table('product_cases'),$f[$key]);}
		}
		if ($f['status']) {Cases::allowed(isset(Cases::STATES[$f['status']])); $this->condition('c.status=%s',$f['status']);}
		if ($f['active_since']) {$this->condition('c.updated >= %s',self::deadline($f['active_since'].'T00:00'));}
		if ($f['query']!=='') {
			global $wpdb;
			$q=$f['query']; $prefix=$wpdb->esc_like($q).'%';
			if (!Cases::manager()) {$this->condition('c.ref LIKE %s',$prefix);}
			else {
				$this->condition("(c.ref LIKE %s OR c.customer IN (SELECT user_id FROM %i WHERE mobile=%s) OR c.customer IN (SELECT user_id FROM %i WHERE meta_key IN ('first_name','last_name') AND meta_value LIKE %s))",$prefix,Cases::table('identity'),MobileAuth::normalize($q)?:'',$wpdb->usermeta,$prefix);
			}
		}
		$this->filters=$f;
		$queue=$f['queue']?:'all';
		Cases::allowed(isset(self::QUEUES[$queue]));
		$this->where.=' AND '.$this->queueCondition($queue);
	}
	private function condition($clause,...$args): void {$this->where.=' AND '.$clause; array_push($this->args,...$args);}
	private function queueCondition($queue): string {
		$documents=Cases::table('documents'); $assign=Cases::table('assignments');
		return match($queue) {
			'active'=>self::ACTIVE,'unassigned'=>'c.expert=0 AND '.self::ACTIVE,'customer'=>"c.status IN ('response','documents')",
			'action'=>"c.status IN ('submitted','unassigned','review','received') AND c.expert<>0",
			'review'=>"EXISTS (SELECT 1 FROM $documents d WHERE d.case_id=c.id AND d.state IN ('submitted','review'))",
			'overdue'=>'c.deadline<UTC_TIMESTAMP() AND '.self::ACTIVE,
			'upcoming'=>'c.deadline BETWEEN UTC_TIMESTAMP() AND UTC_TIMESTAMP()+INTERVAL 7 DAY AND '.self::ACTIVE,
			'finished'=>"c.status IN ('completed','closed') AND EXISTS (SELECT 1 FROM ".Cases::table('history')." h WHERE h.case_id=c.id AND h.status='completed' AND h.created>=UTC_TIMESTAMP()-INTERVAL 7 DAY)",
			'recent'=>"c.expert<>0 AND EXISTS (SELECT 1 FROM $assign a WHERE a.case_id=c.id AND a.expert=c.expert AND a.created>=UTC_TIMESTAMP()-INTERVAL 7 DAY)",
			default=>'1=1',
		};
	}
	private function query($columns,$tail='',$joins=''): array {
		$table=Cases::table('cases');
		return Cases::rows("SELECT $columns FROM $table c $joins WHERE $this->where $tail",...$this->args);
	}
	public function queue(int $page): array {
		global $wpdb;
		$sort=match($this->filters['sort']) {'oldest'=>'c.created ASC','deadline'=>'c.deadline IS NULL,c.deadline ASC','priority'=>"FIELD(c.priority,'urgent','important','normal')",default=>'c.updated DESC'};
		$offset=min(10000,max(0,$page-1))*20;
		$joins="LEFT JOIN $wpdb->posts p ON p.ID=c.service LEFT JOIN $wpdb->users e ON e.ID=c.expert";
		$review=$this->queueCondition('review');
		$rows=$this->query("c.*,p.post_title AS service_name,e.display_name AS expert_name, ($review) AS needs_review","ORDER BY $sort,c.id DESC LIMIT 21 OFFSET $offset",$joins);
		if ($rows) {cache_users(array_unique(array_column($rows,'customer')));}
		return $rows;
	}
	public function overview(): object {
		$review=$this->queueCondition('review'); $late=$this->queueCondition('overdue');
		return $this->query("COUNT(*) total,SUM(".self::ACTIVE.") active,SUM(c.expert=0 AND ".self::ACTIVE.") unassigned,SUM(c.status='submitted') fresh,SUM(c.status IN ('documents','response')) waiting,SUM($review) review,SUM($late) overdue,SUM(c.status IN ('completed','closed')) completed,SUM(c.status='cancelled') cancelled")[0];
	}
	public function reports(): array {
		Cases::allowed(Cases::manager());
		global $wpdb;
		$res=[];
		// All rows describe the same creation cohort. History durations use first milestones.
		$res['ماه میلادی ثبت (UTC)']=$this->query("LEFT(c.created,7) label,COUNT(*) value",'GROUP BY label ORDER BY label');
		$res['خدمت بیمه']=$this->query("COALESCE(p.post_title,'—') label,COUNT(*) value",'GROUP BY c.service,p.post_title ORDER BY value DESC,c.service LIMIT 100',"LEFT JOIN $wpdb->posts p ON p.ID=c.service");
		$res['وضعیت فعلی']=$this->query('c.status label,COUNT(*) value','GROUP BY c.status');
		foreach ($res['وضعیت فعلی'] as $row) {$row->label=Cases::STATES[$row->label]??'—';}
		$res['پرونده فعال هر کارشناس']=$this->query("COALESCE(u.display_name,'بدون کارشناس') label,SUM(".self::ACTIVE.") value",'GROUP BY c.expert,u.display_name HAVING value>0 ORDER BY value DESC,c.expert LIMIT 100',"LEFT JOIN $wpdb->users u ON u.ID=c.expert");
		$h=Cases::table('history');$a=Cases::table('assignments');$d=Cases::table('documents');$m=Cases::table('messages');
		$metrics=$this->query("ROUND(AVG(TIMESTAMPDIFF(MINUTE,c.created,(SELECT MIN(a.created) FROM $a a WHERE a.case_id=c.id AND a.expert<>0)))/60,1) assignment,
			ROUND(AVG(TIMESTAMPDIFF(MINUTE,c.created,(SELECT MIN(h.created) FROM $h h WHERE h.case_id=c.id AND h.status='completed')))/60,1) completion,
			ROUND(AVG(IF(".self::ACTIVE.",TIMESTAMPDIFF(MINUTE,c.created,UTC_TIMESTAMP()),NULL))/60,1) pending,
			SUM((SELECT COUNT(*) FROM $m m WHERE m.case_id=c.id AND m.actor=c.customer AND m.internal=0)) replies,
			SUM((SELECT COUNT(*) FROM $d d JOIN ".Cases::table('versions')." v ON v.document=d.id WHERE d.case_id=c.id AND d.visibility='request' AND v.state IN ('accepted','rejected'))) reviews")[0];
		foreach (['assignment'=>'تا نخستین ارجاع (ساعت)','completion'=>'تا نخستین تکمیل (ساعت)','pending'=>'سن پرونده فعال (ساعت)','reviews'=>'نسخه‌های بررسی‌شده','replies'=>'پیام‌های مشتری'] as $k=>$label) {$res['شاخص‌های دوره'][]=(object)['label'=>$label,'value'=>$metrics->$k];}
		$res['تعداد ارجاع به کارشناس']=$this->query('u.display_name label,COUNT(*) value','GROUP BY a.expert,u.display_name ORDER BY value DESC,a.expert LIMIT 100',"JOIN $a a ON a.case_id=c.id AND a.expert<>0 LEFT JOIN $wpdb->users u ON u.ID=a.expert");
		return $res;
	}
	public function activity(int $page,array $filters): array {
		// History and assignment rows also cover cases that predate typed receipts.
		[$start,$end]=$this->period;
		$source="SELECT id AS seq,case_id,actor,created,IF(status='submitted','create','status') operation,status detail FROM %i WHERE created>=%s AND created<%s
			UNION ALL SELECT id,case_id,actor,created,'assign',CAST(expert AS CHAR) FROM %i WHERE created>=%s AND created<%s
			UNION ALL SELECT 0,case_id,actor,created,operation,detail FROM %i WHERE created>=%s AND created<%s AND operation NOT IN ('','assign','create','status')";
		$args=[Cases::table('history'),$start,$end,Cases::table('assignments'),$start,$end,Cases::table('receipts'),$start,$end,Cases::table('cases')];
		$where='1=1';
		if (!Cases::manager()) {$where.=' AND c.expert=%d';$args[]=$this->actor;}
		foreach (['event'=>'r.operation','actor'=>'r.actor','ref'=>'c.ref','customer'=>'c.customer'] as $k=>$col) {
			if (!empty($filters[$k])) {$where.=" AND $col=%s";$args[]=$filters[$k];}
		}
		$args[]=20*min(10000,max(0,$page-1));
		return Cases::rows("SELECT r.operation,r.detail,r.actor,r.created,c.ref,c.title,c.customer FROM ($source) r JOIN %i c ON c.id=r.case_id WHERE $where ORDER BY r.created DESC,r.case_id DESC,r.operation,r.seq DESC,r.detail LIMIT 21 OFFSET %d",...$args);
	}
	public function notices(bool $count=false,int $page=1): array {
		$cols=$count?'COUNT(*) total':'n.id,n.event,n.created,n.unread,c.ref,c.priority,c.title';
		return Cases::rows("SELECT $cols FROM %i n JOIN %i c ON c.id=n.case_id AND c.expert=n.recipient WHERE n.recipient=%d AND n.in_app=1 AND n.event IN ('assigned','planned','reply','submission')".($count?' AND unread=1':' ORDER BY n.id DESC LIMIT 21 OFFSET '.(20*min(10000,max(0,$page-1)))),Cases::table('notifications'),Cases::table('cases'),$this->actor);
	}
	public function readNotice(int $id,int $read): void {
		global $wpdb;
		Cases::write($wpdb->query($wpdb->prepare("UPDATE %i n JOIN %i c ON c.id=n.case_id AND c.expert=n.recipient SET n.unread=%d WHERE n.id=%d AND n.recipient=%d AND n.event IN ('assigned','planned','reply','submission')",Cases::table('notifications'),Cases::table('cases'),$read?0:1,$id,$this->actor)));
	}
	public static function csvCell($value): string {
		$text=(string)$value;
		return preg_match('/^(?:[\x00-\x20\p{Z}\x{FEFF}]*[=+@-]|[\t\r\n])/u',$text) ? "'".$text : $text;
	}
}
