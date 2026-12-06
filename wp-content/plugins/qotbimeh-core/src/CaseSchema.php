<?php
namespace Qotbimeh\Core;

final class CaseSchema {
	public static function verify(): void {
		global $wpdb;
		$required=['cases'=>['ref'=>['ref']],'versions'=>['document'=>['document','revision'],'storage_key'=>['storage_key']],'receipts'=>['PRIMARY'=>['token']]];
		$required += ['forms'=>['active_service'=>['active_service']], 'requests'=>['token'=>['token'],'case_id'=>['case_id']], 'form_files'=>['storage_key'=>['storage_key']]];
		$required += ['dispatch'=>['event_key'=>['event_key']]];
		$required += ['bills'=>['issue_key'=>['issue_key'],'quote_id'=>['quote_id']],'bill_revisions'=>['revision'=>['bill','revision']],'transactions'=>['active_bill'=>['active_bill'],'settled_bill'=>['settled_bill'],'ticket'=>['processor','ticket'],'confirmation'=>['processor','confirmation']],'refunds'=>['request_key'=>['request_key']]];
		$required += ['tariffs'=>['version'=>['service','scope','version']],'tariff_imports'=>['token'=>['token']],'premium_snapshots'=>['bill'=>['bill','revision']]];
		foreach (array_keys(self::tables()+Forms::tables()+Channels::tables()+FinanceSchema::tables()+Tariffs::tables()) as $suffix) {
			$table=Cases::table($suffix);
			$engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table));
			if ($engine!=='InnoDB') { throw new \RuntimeException('Case operations require transactional storage.'); }
			if (!isset($required[$suffix])) { continue; }
			$actual=[];
			foreach ($wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table)) as $row) {
				if (!(int)$row->Non_unique) { $actual[$row->Key_name][(int)$row->Seq_in_index]=$row->Column_name; }
			}
			foreach ($required[$suffix] as $name=>$columns) {
				if (array_values($actual[$name]??[])!==$columns) { throw new \RuntimeException('Required case integrity index missing.'); }
			}
		}
	}

	public static function tables(): array {
		$id = 'id bigint unsigned NOT NULL AUTO_INCREMENT';
		$case = 'case_id bigint unsigned NOT NULL';
		$user = 'actor bigint unsigned NOT NULL';
		$time = 'created datetime NOT NULL';
		$pk = 'PRIMARY KEY  (id)';
		$index = 'KEY case_id (case_id,id)';
		$tables = [
			'cases' => [$id,'ref char(24) NOT NULL','customer bigint unsigned NOT NULL','service bigint unsigned NOT NULL','expert bigint unsigned NOT NULL DEFAULT 0','title varchar(160) NOT NULL','description text NOT NULL','status varchar(24) NOT NULL',$time,'updated datetime NOT NULL','closed datetime DEFAULT NULL',"priority varchar(12) NOT NULL DEFAULT 'normal'",'deadline datetime DEFAULT NULL','KEY created (created,id)','KEY updated (updated,id)','KEY service (service,created)','KEY status (status,created)','KEY deadline (deadline)',$pk,'UNIQUE KEY ref (ref)','KEY customer (customer,id)','KEY expert (expert,id)'],
			'assignments' => [$id,$case,$user,'expert bigint unsigned NOT NULL',$time,$pk,$index,'KEY created (created,id)','KEY expert (expert,id)'],
			'history' => [$id,$case,$user,'status varchar(24) NOT NULL','reason text NOT NULL',$time,$pk,$index,'KEY created (created,id)'],
			// A requirement is a document slot. Unsolicited staff files get their own slot.
			'documents' => [$id,$case,'title varchar(160) NOT NULL','instructions text NOT NULL','required tinyint NOT NULL','formats varchar(32) NOT NULL','file_limit int unsigned NOT NULL DEFAULT 0',"product_stage varchar(16) NOT NULL DEFAULT ''",'review_needed tinyint NOT NULL DEFAULT 1','visibility varchar(16) NOT NULL','state varchar(24) NOT NULL','revision int unsigned NOT NULL DEFAULT 0','reason text NOT NULL',$pk,'KEY review (case_id,state)',$index],
			'versions' => [$id,'document bigint unsigned NOT NULL','revision int unsigned NOT NULL','storage_key char(64) NOT NULL','filename varchar(220) NOT NULL','mime varchar(32) NOT NULL','bytes bigint unsigned NOT NULL','state varchar(24) NOT NULL','reason text NOT NULL',$user,$time,$pk,'UNIQUE KEY document (document,revision)','UNIQUE KEY storage_key (storage_key)'],
			'messages' => [$id,$case,$user,'internal tinyint NOT NULL','body text NOT NULL',$time,$pk,'KEY audience (case_id,internal,id)'],
			'notifications' => [$id,$case,'recipient bigint unsigned NOT NULL','event varchar(32) NOT NULL','unread tinyint NOT NULL DEFAULT 1','in_app tinyint NOT NULL DEFAULT 1','routed tinyint NOT NULL DEFAULT 1',"variant varchar(20) NOT NULL DEFAULT ''","case_status varchar(24) NOT NULL DEFAULT ''",'KEY external_queue (routed,id)',$time,$pk,'KEY recipient (recipient,unread,id)'],
			'receipts' => ['token char(64) NOT NULL',$case,$user,$time,"operation varchar(24) NOT NULL DEFAULT ''","detail varchar(60) NOT NULL DEFAULT ''",'KEY activity (case_id,created)','KEY created (created)','PRIMARY KEY  (token)'],
		];
		return array_map( fn($columns) => implode(",\n",$columns), $tables );
	}
}
