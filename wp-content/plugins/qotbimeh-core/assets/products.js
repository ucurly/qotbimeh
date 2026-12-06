(() => {
  const root = document.querySelector('#qb-product-editor');
  if (!root) return;
  const {draft, choices, advanced, step} = JSON.parse(root.dataset.state);
  const form = root.closest('form'), status = document.querySelector('#qb-product-status');
  const sections = [
    ['شناسه محصول', ['title','english','service','insurer','summary','description']],
    ['طرح‌ها و پوشش‌ها', ['plans','coverage','highlights','exclusions']],
    ['فرم و شرایط درخواست', ['form','form_version','conditions','eligibility','documents']],
    ['قیمت و گردش کار', ['pricing','scope','plan_input','adjust','review','payment']],
    ['اطلاع‌رسانی و انتشار', ['terms','faq','image','starts','ends','position','approved','visible','available']],
    ['پیش‌نمایش و بررسی', []]
  ];
  const labels = {image:'تصویر عمومی',title:'نام فارسی محصول',english:'نام انگلیسی',service:'خدمت بیمه',insurer:'شرکت بیمه',summary:'خلاصه معرفی',description:'توضیحات',plans:'طرح‌ها',coverage:'پوشش‌ها',highlights:'مزایا',exclusions:'استثناها',form:'فرم درخواست',form_version:'نسخه فرم اختصاصی',conditions:'شرایط',eligibility:'توضیحات شرایط پذیرش',documents:'مدارک',pricing:'شیوه تعیین قیمت',scope:'تعرفه',plan_input:'ورودی تعرفه برای طرح',adjust:'اجازه تعدیل مستند قیمت',review:'بررسی کارشناس الزامی است',payment:'پرداخت پیش از صدور الزامی است',terms:'شرایط تأییدشده درخواست',faq:'پرسش‌های متداول',starts:'شروع اعتبار (شمسی)',ends:'پایان اعتبار (شمسی)',position:'ترتیب نمایش',approved:'اطلاعات تجاری را بررسی و تأیید کردم',visible:'نمایش در فهرست عمومی',available:'پذیرش درخواست',label:'عنوان',help:'توضیح',plan:'طرح مرتبط',category:'گروه پوشش',inclusion:'وضعیت پوشش',limit:'حد تعهد (ریال)',person:'حد هر نفر',event:'حد هر رویداد',aggregate:'سقف تجمعی',deductible:'فرانشیز ثابت',percent:'فرانشیز (صدم درصد)',effect:'اثر شرط',field:'فیلد فرم',op:'مقایسه',value:'مقدار',formats:'قالب فایل',required:'الزامی',condition:'شرط دریافت مدرک',stage:'مرحله احراز مدرک',review_needed:'تأیید کارشناس الزامی است'};
  const sets={stage:{issuance:'پیش از صدور',quotation:'پیش از پیشنهاد مالی'},pricing:{consult:'مشاوره بدون قیمت',tariff:'تعرفه الزامی',review:'قیمت پس از بررسی',negotiated:'قیمت توافقی'},form:{basic:'فرم کوتاه',service:'فرم جاری خدمت',dedicated:'فرم اختصاصی'},inclusion:{included:'شامل',optional:'اختیاری',excluded:'مستثنی'},effect:{info:'اطلاع‌رسانی',review:'بررسی کارشناس',block_apply:'توقف درخواست',block_quote:'توقف پیشنهاد'},op:{eq:'برابر',ne:'نابرابر',ge:'حداقل',le:'حداکثر'},formats:{'pdf,jpg,png':'PDF یا تصویر',pdf:'PDF',jpg:'JPEG',png:'PNG'}};
  const groups={plans:['label','help','available','scope'],coverage:['label','help','plan','category','inclusion','limit','person','event','aggregate','deductible','percent'],conditions:['label','help','plan','field','op','value','effect'],documents:['label','help','plan','formats','required','condition','stage','review_needed']};
  const checks=['approved','visible','available','adjust','review','payment','required','review_needed'];
  let current=Math.min(step,sections.length-1), timer, version=0, saved=0, pending=null, submitting=false;
  const el=(tag,txt)=>{const n=document.createElement(tag);if(txt!==undefined)n.textContent=txt;return n;};
  const btn=(text,action)=>{const b=el('button',text);b.type='button';b.className='button';b.onclick=action;return b;};
  function changed(){version++;status.textContent='تغییرات ذخیره نشده';clearTimeout(timer);timer=setTimeout(save,1000);}
  function payload(data){
    data.set('definition',JSON.stringify(draft));data.set('step',String(current));return data;
  }
  async function save(){
    if(pending||saved===version||submitting)return;
    const target=version, data=payload(new FormData(form));data.set('op','save');
    pending=(async()=>{try{
      const response=await fetch(window.ajaxurl,{method:'POST',body:data});
      const result=await response.json();if(!result.success)throw Error(result.data?.message||'ذخیره انجام نشد.');
      form.elements.revision.value=result.data.revision;saved=target;status.textContent='پیش‌نویس ذخیره شد.';
    }catch(error){status.textContent=error.message;}finally{pending=null;if(target!==version&&!submitting)timer=setTimeout(save,500);}})();
  }
  function options(k){
    if(k==='plan'||k==='condition')return Object.fromEntries([['','همه'],...Object.values(draft[k==='plan'?'plans':'conditions']||{}).map(r=>[r.key,r.label])]);
    return choices[k]||sets[k];
  }
  function control(obj,k){
    const l=el('label',labels[k]||k), opts=options(k);
    let input;
    if(opts){input=el('select');for(const [v,t] of Object.entries(opts))input.add(new Option(t,v));}
    else if(['description','summary','terms','faq','exclusions','help'].includes(k))input=el('textarea');
    else{input=el('input');if(checks.includes(k))input.type='checkbox';}
    if(input.type==='checkbox')input.checked=!!obj[k];else input.value=obj[k]??'';
    input.oninput=()=>{obj[k]=input.type==='checkbox'?input.checked:input.value;changed();};
    if(['pricing','form'].includes(k))input.onchange=render;
    l.append(input);return l;
  }
  function group(k){
    const box=el('fieldset');box.append(el('legend',labels[k]));
    draft[k]=Object.fromEntries(Object.values(draft[k]||{}).map(r=>[r.key,r]));
    for(const row of Object.values(draft[k])){
      const card=el('details');card.append(el('summary',row.label));
      for(const field of groups[k])card.append(control(row,field));
      card.append(btn('انتقال به بالا',()=>{const entries=Object.entries(draft[k]),i=entries.findIndex(([id])=>id===row.key);if(i>0){[entries[i-1],entries[i]]=[entries[i],entries[i-1]];draft[k]=Object.fromEntries(entries);changed();render();}}));
      card.append(btn('حذف',()=>{if(confirm('این مورد حذف شود؟')){delete draft[k][row.key];changed();render();}}));box.append(card);
    }
    box.append(btn('افزودن',()=>{const key='r_'+crypto.randomUUID().replaceAll('-','');draft[k][key]={key,label:'مورد جدید',...(k==='documents'?{stage:'issuance',review_needed:true}:{})};changed();render();box.querySelector('summary')?.focus();}));return box;
  }
  function render(){
    root.replaceChildren(el('p','مرحله '+(current+1)+' از '+sections.length));
    const [heading,fields]=sections[current];root.append(el('h2',heading));
    for(const k of fields){
      if(k==='form_version'&&draft.form!=='dedicated'||['scope','plan_input'].includes(k)&&draft.pricing!=='tariff'||k==='plan_input'&&!advanced)continue;
      root.append(groups[k]?group(k):control(draft,k));
    }
    if(!fields.length){root.append(el('h3',draft.title),el('p',draft.summary||''),el('p',draft.terms||'شرایط درخواست هنوز ثبت نشده است.'));
      for(const k of ['insurer','service','pricing','form'])root.append(el('p',labels[k]+' · '+(options(k)[draft[k]]||'انتخاب نشده')));
      for(const k of Object.keys(groups))root.append(el('p',labels[k]+' · '+Object.values(draft[k]||{}).map(r=>r.label).join('، ')));
    }
    for(const [delta,text] of [[-1,'قبلی'],[1,'بعدی']])if(sections[current+delta])root.append(btn(text,()=>{current+=delta;changed();render();}));
  }
  form.addEventListener('formdata',e=>payload(e.formData));
  form.addEventListener('submit',async e=>{
    if(submitting)return;
    if(['publish','archive'].includes(e.submitter?.value)&&!confirm('این عملیات تأیید شود؟')){e.preventDefault();return;}
    clearTimeout(timer);
    if(pending){e.preventDefault();submitting=true;await pending;form.requestSubmit(e.submitter);}
    else submitting=true;
  });
  render();
})();
