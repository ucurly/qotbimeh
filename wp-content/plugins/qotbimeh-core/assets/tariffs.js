document.addEventListener('click', event => {
    const button = event.target.closest('[data-add],[data-remove]');
    if (!button) return;
    const container = button.form.querySelector('[data-rules]');
    if (button.hasAttribute('data-add') && container.children.length < 200) {
        const row = container.firstElementChild.cloneNode(true);
        row.querySelectorAll('input,select').forEach(el => {el.value = el.name.endsWith('[type]') ? 'add' : '';});
        container.append(row);
        row.querySelector('input').focus();
    } else if (button.hasAttribute('data-remove') && container.children.length > 1) {
        button.closest('fieldset').remove();
    }
    [...container.children].forEach((row,i) => {
        row.querySelector('legend').textContent = 'قاعده ' + (i+1);
        row.querySelectorAll('input,select').forEach(el => {el.name = el.name.replace(/rules\[\d+\]/,'rules['+i+']');});
    });
});

for (const root of document.querySelectorAll('[data-contract]')) {
    const source = root.querySelector('[name=definition]');
    const model = JSON.parse(source.value);
    const inputRows = Object.entries(model.inputs).map(([id, data]) => ({id, ...data}));
    const pages = new WeakMap();
    const tables = Object.entries(model.tables).map(([id, data]) => ({id, ...data}));
    const types = {integer:'صحیح', decimal:'اعشاری', boolean:'بله یا خیر', enum:'انتخابی'};
    const ops = {base:'مبلغ پایه', add:'افزایش ثابت', subtract:'کاهش ثابت', factor_bp:'ضریب نسبی', discount_bp:'تخفیف نسبی', surcharge_bp:'افزایش نسبی',minimum:'کف',maximum:'سقف',reject:'رد درخواست', multiply:'ضرب در ورودی', lookup_base:'پایه از جدول',lookup_add:'افزایش از جدول',lookup_factor:'ضریب از جدول',progressive:'نرخ پلکانی تجمعی',single_bracket:'نرخ یک پله برای کل مقدار'};
    const list = s => s.split(',').map(x=>x.trim()).filter(Boolean);
    const el = (parent, tag, title) => {
        const node=document.createElement(tag);
        if(title!==undefined) node.textContent=title;
        parent.append(node); return node;
    };
    function action(parent,title,fn) {
        const b=el(parent,'button',title); b.type='button'; b.className='button';
        b.addEventListener('click',()=>{fn();draw();});
    }
    function field(parent,label,obj,key,options={}) {
        const wrap=el(parent,'label',label);
        const c=el(wrap,options.choices?'select':options.json?'textarea':'input');
        if(options.choices){
            for(const [v,t] of Object.entries(options.choices)){el(c,'option',t).value=v;}
        }
        let current=obj[key];
        if(options.json) current=JSON.stringify(current||options.empty||[],null,2);
        else if(options.list) current=(current||[]).join(', ');
        c.value=current===undefined?'':String(current);
        c.addEventListener(options.choices?'change':'input',()=>{
            c.setCustomValidity('');
            try{
                if(!c.value&&options.optional) delete obj[key];
                else if(options.json) obj[key]=JSON.parse(c.value);
                else if(options.list) obj[key]=list(c.value);
                else if(options.number) obj[key]=Number(c.value);
                else if(options.bool) obj[key]=c.value==='true';
                else obj[key]=c.value;
                if(options.changed) {options.changed();draw();}
            }catch{c.setCustomValidity('ساختار مقدار معتبر نیست.');}
        });
    }
    function group(parent, title, array, index) {
        const box=el(parent,'fieldset');el(box,'legend',title+' '+(index+1));
        action(box,'حذف',()=>{if(confirm('این مورد حذف شود؟'))array.splice(index,1);});
        return box;
    }
    function condition(parent,node,depth) {
        if(node.mode){
            field(parent,'ترکیب شرط‌ها',node,'mode',{choices:{all:'همه (و)',any:'حداقل یکی (یا)'}});
            node.items.forEach((item,i)=>condition(group(parent,'شرط',node.items,i),item,depth+1));
            if(node.items.length<8&&depth<4){
                action(parent,'افزودن شرط',()=>node.items.push({input:'',op:'eq',value:''}));
                if(depth<3) action(parent,'افزودن گروه',()=>node.items.push({mode:'all',items:[]}));
            }
        }else{
            field(parent,'شناسه ورودی شرط',node,'input');
            field(parent,'عملگر شرط',node,'op',{choices:{eq:'برابر',ne:'نابرابر',lt:'کمتر',le:'کمتر یا برابر',gt:'بیشتر',ge:'بیشتر یا برابر',range:'بازه',in:'عضو مجموعه'},changed(){node.value=node.op==='in'?[]:'';}});
            field(parent,node.op==='range'?'بازه، مانند [1,5)':node.op==='in'?'اعضا با کامای لاتین':'مقدار شرط',node,'value',{list:node.op==='in'});
        }
    }
    function draw() {
        root.querySelector('.qb-contract-body')?.remove();
        const body=el(root,'div');body.className='qb-contract-body';
        el(body,'h2','ورودی‌های قیمت‌گذاری');
        inputRows.forEach((d,i)=>{
            const box=group(body,'ورودی',inputRows,i);
            field(box,'شناسه لاتین',d,'id');field(box,'عنوان فارسی',d,'label');
            field(box,'نوع ورودی',d,'type',{choices:types,changed(){delete d.min;delete d.max;delete d.default;delete d.options;delete d.precision;if(d.type==='decimal')d.precision=2;}});
            field(box,'الزام',d,'required',{choices:{true:'الزامی',false:'اختیاری'},bool:true,changed(){if(d.required)delete d.default;}});
            for(const [k,l] of [['help','راهنما'],['unit','واحد']])field(box,l,d,k,{optional:true});
            if(d.type==='decimal')field(box,'تعداد ارقام اعشار',d,'precision',{number:true});
            if(['decimal','integer'].includes(d.type)){field(box,'حداقل',d,'min',{optional:true});field(box,'حداکثر',d,'max',{optional:true});}
            if(d.type==='enum')field(box,'شناسه گزینه‌ها با کامای لاتین',d,'options',{list:true});
            if(!d.required)field(box,'پیش‌فرض مصوب',d,'default',{optional:true});
            field(box,'شناسه نسخه فرم (اختیاری)',d,'version',{number:true,optional:true});
            field(box,'شناسه فیلد همان نسخه',d,'field',{optional:true});
        });
        action(body,'افزودن ورودی',()=>inputRows.push({id:'',label:'',type:'integer',required:true}));
        el(body,'h2','جدول‌های تعرفه');
        tables.forEach((t,i)=>{
            const box=group(body,'جدول',tables,i);
            field(box,'شناسه جدول',t,'id');
            field(box,'ابعاد (شناسه ورودی‌ها با کاما)',t,'dimensions',{list:true});
            field(box,'ستون‌های خروجی با کاما',t,'outputs',{list:true});
            action(box,'نمایش ستون‌ها',()=>{});
            const columns=[...t.dimensions,...t.outputs];
            const page=Math.min(pages.get(t)||0,Math.max(0,Math.ceil(t.rows.length/10)-1));
            const offset=page*10;
            if(columns.length){
                t.rows.slice(offset,offset+10).forEach((row,j)=>{
                    const line=group(box,'ردیف جدول',t.rows,j+offset);
                    for(const k of columns)field(line,k,row,k);
                });
                if(page)action(box,'ده ردیف قبلی',()=>pages.set(t,page-1));
                if(offset+10<t.rows.length)action(box,'ده ردیف بعدی',()=>pages.set(t,page+1));
                action(box,'افزودن ردیف جدول',()=>{if(t.rows.length<1000){t.rows.push({});pages.set(t,Math.floor((t.rows.length-1)/10));}});
                if(t.fallback){
                    const fallback=el(box,'fieldset');el(fallback,'legend','مقادیر جایگزین مصوب');
                    for(const k of t.outputs)field(fallback,k,t.fallback,k);
                    action(fallback,'حذف جایگزین',()=>delete t.fallback);
                }else{action(box,'تعریف جایگزین برای نبود تطبیق',()=>{t.fallback={};});}
            }
        });
        action(body,'افزودن جدول',()=>tables.push({id:'',dimensions:[],outputs:[],rows:[]}));
        el(body,'h2','قواعد محاسبه');
        model.rules.forEach((r,i)=>{
            const box=group(body,'قاعده',model.rules,i);
            if(i)action(box,'انتقال به بالا',()=>{[model.rules[i-1],model.rules[i]]=[r,model.rules[i-1]];});
            field(box,'شناسه قاعده',r,'code');field(box,'عنوان قاعده',r,'label');
            field(box,'عملیات',r,'type',{choices:ops,changed(){
                for(const k of ['input','table','output','value','tiers'])delete r[k];
                if(['progressive','single_bracket'].includes(r.type))r.tiers=[];
            }});
            if(r.type.startsWith('lookup_')){field(box,'جدول',r,'table');field(box,'خروجی',r,'output');}
            else if(['multiply','progressive','single_bracket'].includes(r.type)){
                field(box,'شناسه ورودی عددی',r,'input');
                if(r.type!=='multiply'){
                    r.tiers.forEach((tier,j)=>{const part=group(box,'پله',r.tiers,j);field(part,'تا (شامل)',tier,'to');field(part,'ریال به ازای واحد',tier,'rate');});
                    action(box,'افزودن پله',()=>r.tiers.push({to:'',rate:''}));
                }
            }else if(r.type!=='reject')field(box,'مقدار',r,'value');
            if(i&&!['minimum','maximum'].includes(r.type)){
                if(r.when){condition(box,r.when,1);action(box,'برداشتن شرط',()=>delete r.when);}
                else action(box,'تعریف شرط',()=>{r.when={mode:'all',items:[{input:'',op:'eq',value:''}]};});
            }
        });
        action(body,'افزودن قاعده',()=>model.rules.push({type:model.rules.length?'add':'base',code:'',label:'',value:'0'}));
        el(body,'h2','گردکردن');
        field(body,'روش',model.rounding,'mode',{choices:{half_up:'نزدیک‌ترین، نیم به بالا',up:'رو به بالا',down:'رو به پایین'}});
        model.rounding.precision ??= 0;
        field(body,'ارقام اعشار در محاسبه',model.rounding,'precision',{choices:{0:'۰',1:'۱',2:'۲',3:'۳',4:'۴'},number:true});
        field(body,'گام نهایی (ریال)',model.rounding,'quantum',{choices:{1:'۱',10:'۱۰',100:'۱۰۰',1000:'۱۰۰۰'},number:true});
    }
    root.closest('form').addEventListener('submit',event=>{
        for(const [key,items] of [['inputs',inputRows],['tables',tables]]){
            if(new Set(items.map(x=>x.id)).size!==items.length){event.preventDefault();alert('شناسه تکراری است.');return;}
            model[key]=Object.fromEntries(items.map(({id,...data})=>[id,data]));
        }
        source.value=JSON.stringify(model);
    });
    draw();
}
