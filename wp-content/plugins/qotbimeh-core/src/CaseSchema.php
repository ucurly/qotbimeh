<?php
namespace Qotbimeh\Core;

final class CaseSchema {
	public static function tables(): array {
		$id = 'id bigint unsigned NOT NULL AUTO_INCREMENT';
		$case = 'case_id bigint unsigned NOT NULL';
		$user = 'actor bigint unsigned NOT NULL';
		$time = 'created datetime NOT NULL';
		$pk = 'PRIMARY KEY  (id)';
		$index = 'KEY case_id (case_id,id)';
		$tables = [
			'cases' => [$id,'ref char(24) NOT NULL','customer bigint unsigned NOT NULL','service bigint unsigned NOT NULL','expert bigint unsigned NOT NULL DEFAULT 0','title varchar(160) NOT NULL','description text NOT NULL','status varchar(24) NOT NULL',$time,'updated datetime NOT NULL','closed datetime DEFAULT NULL',$pk,'UNIQUE KEY ref (ref)','KEY customer (customer,id)','KEY expert (expert,id)'],
			'assignments' => [$id,$case,$user,'expert bigint unsigned NOT NULL',$time,$pk,$index],
			'history' => [$id,$case,$user,'status varchar(24) NOT NULL','reason text NOT NULL',$time,$pk,$index],
			// A requirement is a document slot. Unsolicited staff files get their own slot.
			'documents' => [$id,$case,'title varchar(160) NOT NULL','instructions text NOT NULL','required tinyint NOT NULL','formats varchar(32) NOT NULL','visibility varchar(16) NOT NULL','state varchar(24) NOT NULL','revision int unsigned NOT NULL DEFAULT 0','reason text NOT NULL',$pk,$index],
			'versions' => [$id,'document bigint unsigned NOT NULL','revision int unsigned NOT NULL','storage_key char(64) NOT NULL','filename varchar(220) NOT NULL','mime varchar(32) NOT NULL','bytes bigint unsigned NOT NULL','state varchar(24) NOT NULL','reason text NOT NULL',$user,$time,$pk,'UNIQUE KEY document (document,revision)','UNIQUE KEY storage_key (storage_key)'],
			'messages' => [$id,$case,$user,'internal tinyint NOT NULL','body text NOT NULL',$time,$pk,'KEY audience (case_id,internal,id)'],
			'notifications' => [$id,$case,'recipient bigint unsigned NOT NULL','event varchar(32) NOT NULL','unread tinyint NOT NULL DEFAULT 1',$time,$pk,'KEY recipient (recipient,unread,id)'],
			'receipts' => ['token char(64) NOT NULL',$case,$user,$time,'PRIMARY KEY  (token)'],
		];
		return array_map( fn($columns) => implode(",\n",$columns), $tables );
	}
}
