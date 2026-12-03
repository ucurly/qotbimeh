<?php
namespace Qotbimeh\Core;

final class FinanceSchema {
	public static function tables(): array {
		$id='id bigint unsigned NOT NULL AUTO_INCREMENT';
		$pk='PRIMARY KEY  (id)';
		$ref='ref char(32) NOT NULL';
		$time='created datetime NOT NULL';
		$money='amount bigint unsigned NOT NULL';
		$state='state varchar(20) NOT NULL';
		return array_map(fn($fields)=>implode(",\n",$fields),[
			'bills'=>[$id,$ref,'kind varchar(8) NOT NULL','case_id bigint unsigned NOT NULL','owner bigint unsigned NOT NULL','service bigint unsigned NOT NULL','service_title varchar(255) NOT NULL','quote_id bigint unsigned DEFAULT NULL','revision int unsigned NOT NULL',$state,$money,'currency char(3) NOT NULL','terms text NOT NULL','expires datetime NOT NULL','issue_key char(64) NOT NULL',$time,$pk,'UNIQUE KEY ref (ref)','UNIQUE KEY issue_key (issue_key)','UNIQUE KEY quote_id (quote_id)','KEY owner (owner,id)','KEY case_id (case_id,id)','KEY expiry (state,expires)'],
			'bill_revisions'=>[$id,'bill bigint unsigned NOT NULL','revision int unsigned NOT NULL','terms text NOT NULL',$money,'expires datetime NOT NULL','actor bigint unsigned NOT NULL',$time,$pk,'UNIQUE KEY revision (bill,revision)'],
			'bill_items'=>[$id,'revision_id bigint unsigned NOT NULL','label varchar(200) NOT NULL','quantity int unsigned NOT NULL','unit_price bigint unsigned NOT NULL','discount bigint unsigned NOT NULL',$money,$pk,'KEY revision_id (revision_id,id)'],
			'gateways'=>[$id,'adapter varchar(40) NOT NULL','label varchar(100) NOT NULL','credential varchar(64) NOT NULL','enabled tinyint NOT NULL','test_mode tinyint NOT NULL',$time,$pk],
			'transactions'=>[$id,$ref,'bill bigint unsigned NOT NULL','connection bigint unsigned NOT NULL','processor varchar(40) NOT NULL','active_bill bigint unsigned DEFAULT NULL','settled_bill bigint unsigned DEFAULT NULL','ticket varchar(96) DEFAULT NULL','confirmation varchar(96) DEFAULT NULL','attempt_key char(64) NOT NULL',$money,'currency char(3) NOT NULL',$state,'review varchar(32) NOT NULL','test_mode tinyint NOT NULL','updated datetime NOT NULL',$time,$pk,'UNIQUE KEY ref (ref)','UNIQUE KEY active_bill (active_bill)','UNIQUE KEY settled_bill (settled_bill)','UNIQUE KEY ticket (processor,ticket)','UNIQUE KEY confirmation (processor,confirmation)','UNIQUE KEY attempt_key (attempt_key)','KEY bill (bill,id)','KEY review (review,id)'],
			'refunds'=>[$id,$ref,'txn bigint unsigned NOT NULL','request_key char(64) NOT NULL',$money,$state,'reason varchar(240) NOT NULL','actor bigint unsigned NOT NULL','approver bigint unsigned DEFAULT NULL','receipt varchar(96) DEFAULT NULL',$time,$pk,'UNIQUE KEY ref (ref)','UNIQUE KEY request_key (request_key)','UNIQUE KEY receipt (txn,receipt)','KEY txn (txn,id)'],
			'finance_events'=>[$id,'bill bigint unsigned NOT NULL','txn bigint unsigned NOT NULL DEFAULT 0','refund bigint unsigned NOT NULL DEFAULT 0','actor bigint unsigned NOT NULL','event varchar(32) NOT NULL',$time,$pk,'KEY bill (bill,id)','KEY txn (txn,id)']
		]);
	}
}
