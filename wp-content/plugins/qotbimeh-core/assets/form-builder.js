(() => {
  const root=document.querySelector('#qb-editor');
  if(!root) return;
  const form=root.closest('form'), store=form.elements.schema, model=JSON.parse(store.value), types=JSON.parse(root.dataset.types);
  let dirty=false, selected=0, focusId='', timer, sequence=0;
  const id=()=> 'f_'+crypto.randomUUID().replaceAll('-','');
  function node(tag,text){const el=document.createElement(tag);if(text!==undefined)el.textContent=text;return el;}
  function button(text,run){const el=node('button',text);el.type='button';el.className='button';el.onclick=run;return el;}
  function control(label,obj,key,kind='text',options=null){
    const wrap=node('label',label),el=node(options?'select':kind==='area'?'textarea':'input');
    el.setAttribute('aria-label',label);
    if(options)for(const [v,t] of Object.entries(options)){const o=node('option',t);o.value=v;el.append(o);}
    if(!options&&kind!=='area')el.type=kind;
    if(kind==='checkbox')el.checked=!!obj[key];else el.value=obj[key]??'';
    el.oninput=()=>{obj[key]=kind==='checkbox'?el.checked:el.value;changed();};wrap.append(el);return wrap;
  }
  function changed(){dirty=true;store.value=JSON.stringify(model);root.querySelector('[role=status]').textContent='تغییرات ذخیره نشده';preview();}
  async function renderPreview(n){
    const data=new URLSearchParams({action:'qb_forms',op:'preview',schema:JSON.stringify(model),
      id:form.elements.namedItem('id').value,_wpnonce:form.elements.namedItem('_wpnonce').value});
    try{const response=await fetch(form.getAttribute("action"),{method:'POST',body:data});const html=await response.text();
      if(n!==sequence)return;const box=root.querySelector('.qb-live');
      if(response.ok){box.innerHTML=html;
        for(const input of box.querySelectorAll('input,textarea,select')) input.setAttribute('form','qb-preview-only');
        box.dispatchEvent(new Event('qb-preview',{bubbles:true}));}else box.textContent='تنظیمات ناقص است. فیلدها و شرط‌ها را بررسی کنید.';
    }catch{if(n===sequence)root.querySelector('.qb-live').textContent='پیش‌نمایش در دسترس نیست.';}
  }
  function preview(){clearTimeout(timer);const n=++sequence;timer=setTimeout(()=>renderPreview(n),400);}
  function move(arr,i,delta){const j=i+delta;if(j<0||j>=arr.length)return;[arr[i],arr[j]]=[arr[j],arr[i]];}
  function rules(obj,key,prior,label){
    const box=node('details'),head=node('summary',label);box.append(head);
    if(!prior.length){box.append(node('p','یک فیلد متنی یا انتخابی در بخش قبلی اضافه کنید.'));return box;}
    const r=obj[key]?.items?obj[key]:{mode:'all',items:[]};
    box.append(control('ترکیب شرط‌ها',r,'mode','text',{all:'همه',any:'حداقل یکی'}));
    function sync(){obj[key]=r.items.length?r:[];changed();}
    for(const [i,item] of r.items.entries()){
      const line=node('div');line.className='qb-rule';
      line.append(control('فیلد',item,'field','text',Object.fromEntries(prior.map(f=>[f.id,f.label]))),control('مقایسه',item,'op','text',{eq:'برابر',ne:'نابرابر'}));
      const source=prior.find(f=>f.id===item.field);
      const opts=source?.options&&Object.keys(source.options).length?source.options:['check','boolean'].includes(source?.type)?{yes:'بله',no:'خیر'}:null;
      line.append(control('مقدار',item,'value','text',opts),button('حذف شرط',()=>{r.items.splice(i,1);sync();draw();}));
      line.querySelector('select').onchange=()=>{const f=prior.find(x=>x.id===item.field);item.value=Object.keys(f.options||{})[0]||(['check','boolean'].includes(f.type)?'yes':'');sync();draw();};
      box.append(line);
    }
    box.append(button('افزودن شرط',()=>{if(r.items.length>=6)return;r.items.push({field:prior[0].id,op:'eq',value:Object.keys(prior[0].options||{})[0]||'yes'});sync();draw();}));
    box.open=!!r.items.length;return box;
  }
  function draw(){
    root.replaceChildren();const status=node('p',dirty?'تغییرات ذخیره نشده':'پیش‌نویس');status.setAttribute('role','status');root.append(status);
    const meta=node('div');meta.className='qb-controls';meta.append(control('عنوان فرم',model,'title'),control('شرح',model,'description'),control('راهنما',model,'instructions','area'),control('نمایش',model,'mode','text',{steps:'چندمرحله‌ای',single:'یک صفحه'}),control('پس از ارسال',model,'behavior','text',{case:'ایجاد پرونده مشاوره'}));root.append(meta);
    const layout=node('div');layout.className='qb-layout';root.append(layout);
    const editor=node('div'),live=node('section');live.append(node('h2','پیش‌نمایش زنده'));const box=node('div');box.className='qb-live';live.append(box);layout.append(editor,live);
    const tabs=node('div');tabs.className='qb-tools';model.steps.forEach((s,i)=>tabs.append(button(s.label,()=>{selected=i;focusId='';draw();})));tabs.append(button('افزودن بخش',()=>{if(model.steps.length>=12)return;model.steps.push({id:id(),label:'بخش جدید',description:'',fields:[]});selected=model.steps.length-1;changed();draw();}));editor.append(tabs);
    const s=model.steps[selected];editor.append(control('عنوان بخش',s,'label'),control('راهنمای بخش',s,'description'));
    const controls=node('div');controls.className='qb-tools';
    for(const [d,t] of [[-1,'بخش به بالا'],[1,'بخش به پایین']])controls.append(button(t,()=>{const dest=selected+d;if(dest<0||dest>=model.steps.length)return;move(model.steps,selected,d);selected=dest;changed();draw();}));
    controls.append(button('حذف بخش',()=>{if(model.steps.length>1&&confirm('این بخش و فیلدهای آن حذف شوند؟')){model.steps.splice(selected,1);selected=0;changed();draw();}}));editor.append(controls);
    const eligible=f=>['text','select','multi','radio','check','checks','boolean'].includes(f.type);
    const prior=model.steps.slice(0,selected).flatMap(x=>x.fields).filter(eligible);editor.append(rules(s,'when',prior.slice(),'شرط نمایش بخش'));
    const palette=node('select');palette.setAttribute('aria-label','نوع فیلد');for(const [v,t] of Object.entries(types)){const opt=node('option',t);opt.value=v;palette.append(opt);}
    editor.append(palette,button('افزودن فیلد',()=>{const field={id:id(),type:palette.value,label:types[palette.value],options:['select','multi','radio','checks'].includes(palette.value)?{option_a:'گزینه اول'}:{}};s.fields.push(field);focusId=field.id;changed();draw();}));
    for(const [i,f] of s.fields.entries()){
      const row=node('details');row.open=focusId===f.id;row.ontoggle=()=>{if(row.open)focusId=f.id;};row.append(node('summary',f.label+' · '+types[f.type]));
      const tools=node('div');tools.className='qb-tools';
      for(const [d,l] of [[-1,'بالا'],[1,'پایین']])tools.append(button(l,()=>{move(s.fields,i,d);changed();draw();}));
      tools.append(button('رونوشت',()=>{const copy=structuredClone(f);copy.id=id();s.fields.splice(i+1,0,copy);focusId=copy.id;changed();draw();}),button('حذف فیلد',()=>{if(confirm('این فیلد حذف شود؟')){s.fields.splice(i,1);changed();draw();}}));row.append(tools);
      for(const [k,l] of [['label','برچسب'],['description','توضیح'],['placeholder','نمونه ورودی'],['error','پیام خطا']])row.append(control(l,f,k));
      row.append(control('الزامی',f,'required','checkbox'),control('نیم‌عرض',f,'half','checkbox'));
      if(['text','long','integer','decimal','email','mobile','tel','date','select','radio','boolean','check'].includes(f.type))row.append(control('مقدار پیش‌فرض',f,'default'));
      if(['integer','decimal'].includes(f.type))for(const [k,l] of [['min','حداقل'],['max','حداکثر']])row.append(control(l,f,k,'number'));
      if(['text','long','tel'].includes(f.type))for(const [k,l] of [['minLength','کمترین طول'],['maxLength','بیشترین طول']])row.append(control(l,f,k,'number'));
      if(['select','multi','radio','checks'].includes(f.type)){
        for(const [key,text] of Object.entries(f.options||{})){const line=node('div');line.append(control('گزینه',f.options,key),button('حذف گزینه',()=>{if(confirm('گزینه حذف شود؟')){delete f.options[key];changed();draw();}}));row.append(line);}
        row.append(button('افزودن گزینه',()=>{f.options[id()]='گزینه جدید';changed();draw();}));
      }
      if(f.type==='profile')row.append(control('اطلاعات حساب',f,'profile','text',{mobile:'موبایل تأییدشده',first_name:'نام',last_name:'نام خانوادگی'}));
      if(f.type==='file'){
        f.formats??=['pdf','jpg','png'];f.files??=1;f.mb??=4;
        for(const fmt of ['pdf','jpg','png']){const l=node('label',fmt.toUpperCase()),el=node('input');el.type='checkbox';el.checked=f.formats.includes(fmt);el.onchange=()=>{f.formats=el.checked?[...f.formats,fmt]:f.formats.filter(x=>x!==fmt);changed();};l.append(el);row.append(l);}
        row.append(control('تعداد فایل',f,'files','number'),control('حد هر فایل (مگابایت)',f,'mb','number'));
      }
      row.append(rules(f,'when',prior.slice(),'شرط نمایش فیلد'),rules(f,'requireIf',prior.slice(),'شرط الزامی بودن'));editor.append(row);if(eligible(f))prior.push(f);
    }preview();
  }
  window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
  form.addEventListener('submit',()=>{store.value=JSON.stringify(model);dirty=false;});
  document.querySelectorAll('[data-confirm]').forEach(b=>b.onclick=()=>confirm('تغییر وضعیت این فرم انجام شود؟'));draw();
})();
