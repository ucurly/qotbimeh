<?php
namespace Qotbimeh\Core;

final class Cases {
	public const STATES = ['submitted'=>'ثبت شده','unassigned'=>'در انتظار ارجاع','review'=>'در حال بررسی','documents'=>'در انتظار مدارک','received'=>'مدارک دریافت شد','response'=>'در انتظار پاسخ مشتری','completed'=>'تکمیل شده','closed'=>'بسته شده','cancelled'=>'لغو شده'];
	public const NEXT = ['submitted'=>['unassigned','review','cancelled'],'unassigned'=>['review','cancelled'],'review'=>['documents','response','completed','cancelled'],'documents'=>['received','review','cancelled'],'received'=>['review','documents'],'response'=>['review','cancelled'],'completed'=>['closed','review'],'closed'=>[],'cancelled'=>[]];
	public const EVENTS = Bills::EVENTS + ['policy_renewal'=>'نزدیک شدن پایان پوشش','policy_issued'=>'بیمه‌نامه در پرونده آماده است','correction'=>'به‌روزرسانی اصلاح پاسخ','created'=>'پرونده ثبت شد','status'=>'وضعیت پرونده تغییر کرد','requested'=>'مدرک جدید درخواست شد','accepted'=>'مدرک پذیرفته شد','rejected'=>'اصلاح مدرک لازم است','message'=>'پیام تازه دارید','shared'=>'فایل جدید آماده دریافت است'];
	public static function table($name): string { global $wpdb; return $wpdb->prefix.'qb_'.$name; }
	public static function rows($sql,...$args): array {
		global $wpdb;
		$result = $wpdb->get_results($args ? $wpdb->prepare($sql,...$args) : $sql);
		if ($wpdb->last_error) { throw new \RuntimeException('خواندن اطلاعات انجام نشد.'); }
		return $result ?: [];
	}
	public static function write($result): void {
		if (false === $result) { throw new \RuntimeException('ثبت اطلاعات انجام نشد.'); }
	}
	public static function insert($table,$data): int {
		global $wpdb;
		self::write($wpdb->insert(self::table($table),$data));
		return (int)$wpdb->insert_id;
	}
	public static function update($table,$data,$where): void {
		global $wpdb;
		self::write($wpdb->update(self::table($table),$data,$where));
	}
	public static function now(): string { return gmdate('Y-m-d H:i:s'); }
	public static function manager(): bool { return current_user_can('manage_options') || current_user_can('qb_customers') && current_user_can('qb_staff'); }
	public static function staff(): bool { return self::manager() || current_user_can('qb_staff'); }
	public static function allowed($condition): void {
		if (!$condition) { throw new \DomainException('دسترسی به این مورد امکان‌پذیر نیست.'); }
	}
	public static function actor(): int {
		$id = get_current_user_id();
		self::allowed($id && !Access::suspended($id) && (self::staff() || Access::customer(wp_get_current_user()) && MobileAuth::identity($id)));
		return $id;
	}
	public static function one($ref,$lock=false): object {
		$id = self::actor();
		$row = self::rows('SELECT * FROM %i WHERE ref=%s'.($lock?' FOR UPDATE':''),self::table('cases'),$ref)[0] ?? null;
		self::allowed($row && (self::manager() || (self::staff() ? (int)$row->expert === $id : (int)$row->customer === $id)));
		return $row;
	}
	public static function listing($status='', $page=1): array {
		$id=self::actor();
		$args=[self::table('cases')];
		$where='1=1';
		if (!self::manager()) { $where=self::staff()?'expert=%d':'customer=%d'; $args[]=$id; }
		if (isset(self::STATES[$status])) { $where.=' AND status=%s'; $args[]=$status; }
		$args[]=max(0,$page-1)*20;
		return self::rows("SELECT * FROM %i WHERE $where ORDER BY id DESC LIMIT 21 OFFSET %d",...$args);
	}
	public static function text($raw,$max,$required=true): string {
		$text=trim(sanitize_textarea_field(is_string($raw)?$raw:''));
		if (($required && ''===$text) || mb_strlen($text)>$max) { throw new \InvalidArgumentException('متن و طول فیلد را بررسی کنید.'); }
		return $text;
	}
	private static function customerEventsSql(): string {
		return "'".implode("','",array_keys(self::EVENTS))."'";
	}
	public static function notice($case,$event,$recipient,$variant='',$status=''): int {
		$enabled=(int)get_option('qb_in_app_'.($variant?:$event),1);

		return self::insert('notifications',['case_id'=>$case->id,'recipient'=>$recipient,'routed'=>0,'in_app'=>$enabled,'variant'=>$variant,'case_status'=>$status,'event'=>$event,'created'=>self::now()]);
	}
	public static function mutate(string $ref,string $op,array $data,array $file=[],?callable $onCreate=null): string {
		global $wpdb;
		$id=self::actor();
		$token=$data['token']??'';
		if (!is_string($token) || !wp_is_uuid($token,4)) { throw new \InvalidArgumentException('فرم را دوباره باز کنید.'); }
		$key=hash('sha256',$id.'|'.($onCreate ? 'form_submission' : $op).'|'.$ref.'|'.$token);
		$blob=null; $event=''; $notification=0;
		self::write($wpdb->query('START TRANSACTION'));
		try {
			$case=$op==='create'?null:self::one($ref,true);
			// A receipt and its side effects commit together. Unique key serializes retries.
			$result=$wpdb->query($wpdb->prepare('INSERT INTO %i (token,case_id,actor,created) VALUES (%s,0,%d,%s) ON DUPLICATE KEY UPDATE token=VALUES(token)',self::table('receipts'),$key,$id,self::now()));
			self::write($result);
			if (!$result) {
				$old=self::rows('SELECT c.ref FROM %i r JOIN %i c ON c.id=r.case_id WHERE r.token=%s',self::table('receipts'),self::table('cases'),$key);
				self::allowed($old && self::one($old[0]->ref));
				self::write($wpdb->query('COMMIT')); return $old[0]->ref;
			}
			if ($op==='create') {
				$customer=self::staff()?(int)($data['customer']??0):$id;
				self::allowed((!self::staff() || self::manager()) && Access::customer(get_userdata($customer)) && !Access::suspended($customer) && MobileAuth::identity($customer));
				$service_id=absint($data['service']??0);
				$service=$service_id?get_post($service_id):null;
				self::allowed($service && $service->post_type==='qb_service' && $service->post_status==='publish' && !$service->post_password);
				$ref=bin2hex(random_bytes(12));
				self::insert('cases',['ref'=>$ref,'customer'=>$customer,'service'=>$service->ID,'title'=>self::text($data['title']??'',160),'description'=>self::text($data['body']??'',3000),'status'=>'submitted','created'=>self::now(),'updated'=>self::now()]);
				$case=self::one($ref,true);
				self::history($case,'submitted','');
				if ($onCreate) { $onCreate($case); }
				$event='created';
			} elseif ($op==='assign') {
				self::allowed(self::manager() && (string)$case->expert===($data['previous']??null));
				if (!empty($data['bulk'])) {self::allowed(!(int)$case->expert && !in_array($case->status,['completed','closed','cancelled'],true));}
				$expert=filter_var($data['expert']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
				self::allowed($expert!==false && (!$expert || user_can($expert,'qb_staff') && !user_can($expert,'qb_customers') && !user_can($expert,'manage_options') && !Access::suspended($expert)));
				self::update('cases',['expert'=>$expert],['id'=>$case->id]);
				self::insert('assignments',['case_id'=>$case->id,'actor'=>$id,'expert'=>$expert,'created'=>self::now()]);
			} elseif ($op==='priority') {
				self::allowed(self::manager());
				$priority=$data['priority']??'';
				$deadline=Workspace::deadline($data['deadline']??'');
				self::allowed(isset(Workspace::PRIORITIES[$priority]) && hash_equals(Workspace::planVersion($case),$data['previous']??''));
				self::update('cases',['priority'=>$priority,'deadline'=>$deadline],['id'=>$case->id]);
			} elseif ($op==='status') {
				$next=$data['status']??'';
				self::allowed(self::staff() && $case->status===($data['previous']??null) && in_array($next,self::NEXT[$case->status],true));
				self::history($case,$next,self::text($data['reason']??'',500));
				self::update('cases',['status'=>$next,'closed'=>in_array($next,['closed','cancelled'],true)?self::now():null],['id'=>$case->id]);
				$event='status';
			} elseif ($op==='message' || $op==='note') {
				self::allowed($op==='message' || self::staff());
				self::insert('messages',['case_id'=>$case->id,'actor'=>$id,'internal'=>(int)($op==='note'),'body'=>self::text($data['body']??'',2000),'created'=>self::now()]);
				if ($op==='message' && self::staff()) { $event='message'; }
			} else {
				$event=CaseDocuments::change($case,$op,$data,$file,$blob);
			}
			self::update('cases',['updated'=>self::now()],['id'=>$case->id]);
			$detail=match($op) {
				'priority'=>$priority.'|'.$deadline,'status'=>$next,'assign'=>(string)$expert,'decide'=>$data['decision'],default=>'',
			};
			self::update('receipts',['case_id'=>$case->id,'operation'=>$op,'detail'=>$detail],['token'=>$key]);
			$recipient=$op==='assign'?$expert:(int)$case->expert;
			$staff_event=match(true) {
				$op==='assign'=>'assigned', $op==='priority'=>'planned',
				$op==='message' && !self::staff()=>'reply', $op==='upload'=>'submission', default=>'',
			};
			if ($staff_event && $recipient) {
				$staff_notice=self::notice($case,$staff_event,$recipient,$staff_event==='assigned' && (int)$case->expert?'reassigned':'');
			}
			if ($event) { $notification=self::notice($case,$event,$case->customer,$event==='status' && $next==='completed'?'completed':'',$event==='status'?$next:$case->status); }
			self::write(Access::audit('case_'.$op,$case->customer,'ok',null,$ref));
			self::write($wpdb->query('COMMIT'));
		} catch (\Throwable $e) {
			$wpdb->query('ROLLBACK');
			if ($blob) { $blob[0]->discard($blob[1]); }
			throw $e;
		}
		if (isset($staff_notice)) { do_action('qb_case_notification',$staff_notice,$staff_event,$recipient); }
		if ($notification) { do_action('qb_case_notification',$notification,$event,(int)$case->customer); }
		return $ref;
	}
	private static function history($case,$state,$reason): void {
		self::insert('history',['case_id'=>$case->id,'actor'=>get_current_user_id(),'status'=>$state,'reason'=>$reason,'created'=>self::now()]);
	}
	public static function children($ref,$table,$page=1): array {
		$case=self::one($ref);
		self::allowed(in_array($table,['documents','history','messages','assignments'],true) && ($table!=='assignments' || self::manager()));
		$filter='';
		if (!self::staff()) {
			$filter=match($table){'documents'=>" AND visibility IN ('request','shared') AND state <> 'archived'",'messages'=>' AND internal=0',default=>''};
		}
		return self::rows("SELECT * FROM %i WHERE case_id=%d$filter ORDER BY id DESC LIMIT 21 OFFSET %d",self::table($table),$case->id,max(0,$page-1)*20);
	}
	public static function dashboard(): array {
		$id=self::actor();
		$actions=self::rows("SELECT ref,title FROM %i WHERE customer=%d AND status IN ('documents','response') ORDER BY updated DESC LIMIT 4",self::table('cases'),$id);
		$summary=self::rows("SELECT COUNT(*) AS total FROM %i WHERE customer=%d AND status NOT IN ('closed','completed','cancelled')",self::table('cases'),$id)[0];
		$pending=self::rows("SELECT c.ref,d.title FROM %i d JOIN %i c ON c.id=d.case_id WHERE c.customer=%d AND d.visibility='request' AND d.state IN ('requested','rejected') ORDER BY d.id DESC LIMIT 4",self::table('documents'),self::table('cases'),$id);
		$unread=self::rows('SELECT COUNT(*) AS total FROM %i WHERE recipient=%d AND in_app=1 AND unread=1 AND event IN ('.self::customerEventsSql().')',self::table('notifications'),$id)[0];
		return [$summary,$actions,$pending,$unread];
	}
	public static function notices($page=1): array {
		return self::rows('SELECT n.*,c.ref FROM %i n JOIN %i c ON c.id=n.case_id AND c.customer=n.recipient WHERE recipient=%d AND n.in_app=1 AND n.event IN ('.self::customerEventsSql().') ORDER BY n.id DESC LIMIT 21 OFFSET %d',self::table('notifications'),self::table('cases'),self::actor(),max(0,$page-1)*20);
	}
	public static function markRead($id): void {
		self::update('notifications',['unread'=>0],['recipient'=>self::actor(),'id'=>$id]);
	}
}
