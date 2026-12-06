<?php
namespace Qotbimeh\Core;

final class ProductPolicy {
	public static function handle(object $case,string $op,array $p):void {
		Forms::tx(static function()use($case,$op,$p){
			$c=Cases::one($case->ref,true);Cases::allowed(Cases::staff());$link=Products::binding($c->id);Cases::allowed($link);
			$d=Products::version($link->version);
			if($op==='product_review'){
				Cases::update('product_cases',['reviewer'=>Cases::actor()],['case_id'=>$c->id]);Cases::write(Access::audit('product_review',$c->customer,'ok',null,$c->ref));return;
			}
			Cases::allowed($op==='product_issue'&&(Cases::manager()||current_user_can('qb_issue_policy'))&&!in_array($c->status,['cancelled','closed'],true));Products::quoteEligible($c,$link,$d);
			if($d['payment']){Cases::allowed(Cases::rows("SELECT id FROM %i WHERE case_id=%d AND kind='order' AND state='paid'",Cases::table('bills'),$c->id));}
			Cases::allowed(!Cases::rows("SELECT id FROM %i WHERE case_id=%d AND visibility='request' AND required=1 AND state<>'accepted' AND (review_needed=1 OR state<>'submitted')",Cases::table('documents'),$c->id));
			$doc=CaseDocuments::slot($c,absint($p['document']??0));Cases::allowed($doc->visibility==='shared'&&$doc->state==='accepted'&&$doc->revision>0);
			$issued=Tariffs::day($p['issued']??'');$starts=Tariffs::day($p['starts']??'');$ends=Tariffs::day($p['ends']??'');
			PricingInputs::require($starts<=$ends&&$issued<=current_datetime()->format('Y-m-d'),'تاریخ بیمه‌نامه معتبر نیست.');
			Cases::allowed(!self::record($c));$file=Cases::rows('SELECT actor FROM %i WHERE document=%d AND revision=%d AND state=%s',Cases::table('versions'),$doc->id,$doc->revision,'accepted')[0]??null;
			Cases::allowed($file&&(int)$file->actor!==(int)$c->customer);
			Cases::insert('policies',['case_id'=>$c->id,'version'=>$link->version,'insurer'=>$link->insurer,'plan'=>$link->plan,'number'=>Cases::text($p['number']??'',90),'issued'=>$issued,'starts'=>$starts,'ends'=>$ends,'document'=>$doc->id,'doc_revision'=>$doc->revision,'actor'=>Cases::actor(),'created'=>Cases::now()]);
			Cases::notice($c,'policy_issued',$c->customer);Cases::write(Access::audit('policy_issued',$c->customer,'ok',null,$c->ref));
		});
	}
	public static function record(object $case):?object {
		return Cases::rows('SELECT * FROM %i WHERE case_id=%d',Cases::table('policies'),$case->id)[0]??null;
	}
	public static function remind():void {
		if(!Schema::ready()){return;}
		Forms::tx(static function(){
			$now=current_datetime();$rows=Cases::rows('SELECT p.id,c.id case_id,c.customer FROM %i p JOIN %i c ON c.id=p.case_id WHERE p.reminded=0 AND p.ends BETWEEN %s AND %s ORDER BY p.ends,p.id LIMIT 50 FOR UPDATE',Cases::table('policies'),Cases::table('cases'),$now->format('Y-m-d'),$now->modify('+7 days')->format('Y-m-d'));
			foreach($rows as $r){
				if(!Access::suspended($r->customer)){Cases::notice((object)['id'=>$r->case_id,'customer'=>$r->customer],'policy_renewal',$r->customer);}
				Cases::update('policies',['reminded'=>1],['id'=>$r->id]);
			}
		});
	}
}
