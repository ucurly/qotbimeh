(() => {
  function initialize(container){
  for(const root of container.querySelectorAll('[data-form-definition]')){
    const def=JSON.parse(root.dataset.formDefinition), base=JSON.parse(root.dataset.prior);
    function refresh(){
      const values={};
      const matches=r=>!r?.items?.length || r.items[r.mode==='all'?'every':'some'](c=>{
        if(!(c.field in values))return false;
        const yes=[].concat(values[c.field]).includes(c.value);
        return c.op==='eq'?yes:!yes;
      });
      for(const section of def.steps){
        const sectionEl=root.querySelector('[data-section="'+section.id+'"]'),visible=matches(section.when);
        if(sectionEl)sectionEl.hidden=!visible;
        for(const f of section.fields){
          const el=root.querySelector('[data-field="'+f.id+'"]'),active=visible&&matches(f.when);
          if(!el){if(active && base[f.id]!==undefined && base[f.id]!=='')values[f.id]=base[f.id];continue;}
          el.hidden=!active;const fields=[...el.querySelectorAll('input,textarea,select')];
          for(const input of fields){input.disabled=!active;
            if(!active){if(input.type==='checkbox'||input.type==='radio')input.checked=false;else if(input.multiple)for(const o of input.options||[])o.selected=false;else input.value='';}
          }
          if(!active)continue;
          const req=f.required||!!f.requireIf?.items?.length&&matches(f.requireIf);
          const badge=el.querySelector('[data-required]');if(badge)badge.textContent=req?'(الزامی)':'';
          for(const input of fields)input.setAttribute('aria-required',String(req));
          const chosen=fields.flatMap(input=>input.type==='checkbox'||input.type==='radio'?input.checked?[input.value]:[]:input.tagName==='SELECT'&&input.multiple?[...input.selectedOptions].map(x=>x.value):[input.value.trim()]).filter(Boolean);
          if(chosen.length)values[f.id]=chosen;
        }
      }
    }
    root.addEventListener('input',refresh);root.addEventListener('change',refresh);refresh();
  }
  const format=new Intl.DateTimeFormat('fa-IR-u-ca-persian-nu-latn',{year:'numeric',month:'numeric',day:'numeric',timeZone:'UTC'});
  const parts=d=>Object.fromEntries(format.formatToParts(d).map(p=>[p.type,Number(p.value)]));
  const fa=n=>n.toLocaleString('fa-IR',{useGrouping:false});
  const day=86400000;
  for(const input of container.querySelectorAll('input[data-jalali]')){
    const open=document.createElement('button');open.type='button';open.className='btn secondary calendar-key';open.textContent='تقویم';
    open.setAttribute('aria-label','باز کردن تقویم شمسی');open.setAttribute('aria-haspopup','dialog');input.after(open);
    open.addEventListener('click',()=>{
      const dialog=document.createElement('dialog');dialog.className='qb-calendar';dialog.setAttribute('aria-label','تقویم شمسی');document.body.append(dialog);
      let date=Date.parse((document.documentElement.dataset.today||new Date().toISOString().slice(0,10))+'T12:00Z');
      const latin=v=>v.replace(/[۰-۹]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c))).replace(/[٠-٩]/g,c=>String('٠١٢٣٤٥٦٧٨٩'.indexOf(c)));
      const wanted=latin(input.value).match(/^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$/);
      if(wanted){let a=Date.UTC(1600,0,1)/day,b=Date.UTC(2700,0,1)/day,target=+wanted[1]*10000+ +wanted[2]*100+ +wanted[3];while(a<=b){const m=Math.floor((a+b)/2),p=parts(m*day),v=p.year*10000+p.month*100+p.day;if(v===target){date=m*day;break;}if(v<target)a=m+1;else b=m-1;}}
      const button=(label,fn)=>{const b=document.createElement('button');b.type='button';b.className='btn secondary';b.textContent=label;b.onclick=fn;return b;};
      function render(){
        const p=parts(date),first=date-(p.day-1)*day;dialog.replaceChildren();
        const head=document.createElement('h2');head.textContent=new Intl.DateTimeFormat('fa-IR-u-ca-persian',{month:'long',year:'numeric',timeZone:'UTC'}).format(first);head.setAttribute('aria-live','polite');dialog.append(head);
        for(const [label,delta] of [['ماه قبل',-1],['ماه بعد',32]])dialog.append(button(label,()=>{date=first+delta*day;render();dialog.querySelector('button').focus();}));
        const grid=document.createElement('div');grid.className='calendar-grid';
        for(const d of ['ش','ی','د','س','چ','پ','ج']){const el=document.createElement('span');el.textContent=d;grid.append(el);}
        for(let i=0;i<(new Date(first).getUTCDay()+1)%7;i++)grid.append(document.createElement('span'));
        for(let i=0;i<31;i++){const d=parts(first+i*day);if(d.month!==p.month)break;
          const b=button(fa(d.day),()=>{input.value=[d.year,d.month,d.day].map(n=>String(n).padStart(2,'0')).join('/');input.dispatchEvent(new Event('input',{bubbles:true}));dialog.close();});
          b.setAttribute('aria-label',[d.year,d.month,d.day].map(fa).join('/'));grid.append(b);
        }
        dialog.append(grid,button('بستن',()=>dialog.close()));
      }
      dialog.addEventListener('close',()=>{dialog.remove();open.focus();});render();dialog.showModal();
    });
  }
  }
  initialize(document);
  document.addEventListener('qb-preview',event=>initialize(event.target));
  for(const form of document.querySelectorAll('.request-form'))form.addEventListener('submit',e=>{e.submitter?.setAttribute('aria-busy','true');});
})();
