(() => {
  const one = (s,root=document) => root.querySelector(s);
  const all = (s,root=document) => [...root.querySelectorAll(s)];
  const body = document.body;
  const mobile=matchMedia('(max-width: 980px)');
  const toggle=one('.desk-top [data-menu]');
  const sync=()=>{
    toggle.setAttribute('aria-expanded',String(mobile.matches?body.classList.contains('menu-open'):!body.classList.contains('compact')));
    if(mobile.matches)one('#desk-body').inert=body.classList.contains('menu-open');
    else one('#desk-body').inert=false;
  };
  mobile.addEventListener('change',()=>{body.classList.remove('menu-open');sync()});
  all('[data-menu]').forEach(btn=>btn.addEventListener('click',()=>{
    body.classList.toggle(mobile.matches?'menu-open':'compact');
    sync();
    if(mobile.matches)(body.classList.contains('menu-open')?one('#side .identity button'):toggle).focus();
  }));
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&body.classList.contains('menu-open')){body.classList.remove('menu-open');sync();toggle.focus()}});
  sync();
  const bulk=one('[data-bulk]');
  if(bulk){
    const master=one('[data-select-all]'),boxes=all('td input[type=checkbox]',bulk);
    const tally=()=>{
      const n=boxes.filter(b=>b.checked).length;
      master.checked=n>0&&n===boxes.length;
      master.indeterminate=n>0&&n<boxes.length;
      one('[data-selected]').textContent=n+' selected';
      one('button',bulk).disabled=!n;
    };
    master.addEventListener('change',()=>{boxes.forEach(b=>b.checked=master.checked);tally()});
    boxes.forEach(b=>b.addEventListener('change',tally));
    bulk.addEventListener('submit',e=>{
      const n=boxes.filter(b=>b.checked).length;
      if(!n||!confirm((bulk.elements.intent.value==='draft'?'Move to draft':'Publish')+' for '+n+' selected product(s)?'))e.preventDefault();
    });
    tally();
  }
  document.addEventListener('input',e=>{
    if(!e.target.matches('input[name$="[stock]"]'))return;
    const note=one('.stock-note',e.target.closest('.variation'));
    if(note)note.hidden=e.target.value===e.target.defaultValue;
  });
  const quick=one('#quick');
  if(quick){
    const target=one('.quick-body',quick);
    let changed=false,saving=false,request;
    const dismiss=()=>{
      if(saving || (changed&&!confirm('Discard unsaved product changes?')))return;
      request?.abort();quick.close();target.replaceChildren();
    };
    quick.addEventListener('cancel',e=>{e.preventDefault();dismiss()});
    one('button',quick).onclick=dismiss;
    quick.addEventListener('input',()=>changed=true);
    window.addEventListener('beforeunload',e=>{if(changed){e.preventDefault();e.returnValue=''}});
    all('[data-quick]').forEach(link=>link.addEventListener('click',async e=>{
      if(e.ctrlKey||e.metaKey||e.shiftKey||!quick.showModal)return;
      e.preventDefault();changed=false;
      target.textContent='Loading product…';quick.showModal();
      request=new AbortController();
      try{
        const response=await fetch(link.href,{headers:{'X-Vayuro-Editor':'1'},signal:request.signal,redirect:'error'});
        const json=await response.json();
        if(!json.editor)throw Error();
        const markup=document.createElement('template');markup.innerHTML=json.editor;
        const edit=one('#product-form',markup.content);
        target.replaceChildren(edit);
        one('.save-bar button[value=draft]',edit).remove();
        const save=one('.save-bar button',edit);
        save.value=one('.state.live',edit)?'publish':'draft';
        save.textContent=save.value==='draft'?'Save draft':'Update';
        const full=document.createElement('a');full.href=link.href;full.textContent='Full editor';save.before(full);
        one('[name=title]',edit).focus();
        edit.onsubmit=async event=>{
          event.preventDefault();if(saving)return;
          const formData=new FormData(edit);formData.set('intent',save.value);
          const problem=one('[data-error]',edit);problem.hidden=true;
          saving=true;edit.inert=true;save.textContent='Saving…';
          try{
            const result=await fetch(link.href,{method:'POST',body:formData,headers:{'X-Vayuro-Editor':'1'},redirect:'error'});
            const outcome=await result.json();
            if(outcome.next){changed=false;location.reload();return}
            problem.textContent=outcome.error||'Unable to update product.';
          }catch{problem.textContent='Could not confirm this update. Check your sign-in and reload Products.'}
          saving=false;edit.inert=false;save.textContent=save.value==='draft'?'Save draft':'Update';
          problem.hidden=false;problem.scrollIntoView({block:'center'});
        };
      }catch(err){if(err.name!=='AbortError')target.textContent='Unable to load product. Close quick edit and refresh the page.'}
    }));
  }
  const form=one('#product-form');
  if(!form)return;
  const create=one('[data-category-create]',form);
  if(create){
    const field=one('input',create),button=one('button',create),message=one('small',create);
    one('[data-category-add]',form).onclick=()=>{
      create.hidden=!create.hidden;if(!create.hidden)field.focus();
    };
    field.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();button.click()}};
    button.onclick=async()=>{
      if(field.value.trim().length<2){message.textContent='Enter a category name.';return}
      button.disabled=true;message.textContent='Saving…';
      try{
        const res=await fetch('/admin/products/categories',{method:'POST',headers:{'X-Vayuro-Editor':'1'},body:new URLSearchParams({name:field.value.trim(),_csrf:form.elements._csrf.value}),redirect:'error'});
        const result=await res.json();
        if(!result.slug){message.textContent=result.error||'Check this category name.';return}
        form.elements.family.add(new Option(result.name,result.slug,false,true));
        field.value='';message.textContent='';create.hidden=true;dirty=true;
      }catch{message.textContent='Check your sign-in and refresh Categories before retrying.'}
      finally{button.disabled=false}
    };
  }
  const tabs=all('[data-panel]');
  function panel(btn){
    for(const t of tabs){
      t.setAttribute('aria-pressed',String(t===btn));
      one('#'+t.dataset.panel).hidden=t!==btn;
    }
  }
  tabs.forEach(t=>t.addEventListener('click',()=>panel(t)));
  panel(tabs[0]);
  form.addEventListener('invalid',e=>{
    const section=e.target.closest('.product-data > div[id]');
    if(section)panel(one('[data-panel="'+section.id+'"]'));
    const details=e.target.closest('details');if(details)details.open=true;
  },true);
  const title=one('[name=title]',form),slug=one('[name=slug]',form);
  let auto=!slug.value;
  slug.addEventListener('input',()=>auto=!slug.value);
  title.addEventListener('input',()=>{if(auto)slug.value=title.value.toLowerCase().replace(/[^a-z0-9]+/g,'-').slice(0,160).replace(/^-+|-+$/g,'')});
  const kind=one('#kind'),rows=one('#variant-rows');
  let index=rows.children.length;
  const error=one('[data-error]');
  function problem(text){
    error.textContent=text;error.hidden=false;error.scrollIntoView({block:'center'});
  }
  function refresh(){
    const many=rows.children.length>1;
    if(many)kind.value='variable';
    kind.options[0].disabled=many;
    rows.classList.toggle('simple',kind.value==='simple');
    all('.variation',rows).forEach((row,n)=>{
      const label=one('[name$="[value]"]',row);
      one('.variant-head strong',row).textContent=kind.value==='simple'?'Inventory & price':(label.value||'Variation '+(n+1));
    });
  }
  kind.addEventListener('change',()=>{
    if(kind.value==='simple'){
      const picker=one('.variation-image input',rows);
      if(picker.files.length){kind.value='variable';problem('Clear the variation photo before switching to a simple product.');}
      else all('.option-field input',rows).forEach(i=>i.value='');
    }
    refresh();panel(tabs[0]);
  });
  one('#add-variation').addEventListener('click',()=>{
    if(rows.children.length>=50)return problem('The editor supports up to 50 variations per product.');
    kind.value='variable';
    rows.insertAdjacentHTML('beforeend',one('#variation-template').innerHTML.replaceAll('INDEX',String(index++)));
    refresh();
    one('input[name$="[sku]"]',rows.lastElementChild).focus();
  });
  rows.addEventListener('input',e=>{if(e.target.closest('.option-field'))refresh()});
  rows.addEventListener('click',e=>{
    const remove=e.target.closest('.remove-row');
    if(remove && rows.children.length>1){remove.closest('.variation').remove();refresh()}
  });
  refresh();
  const previews=new Map();
  form.addEventListener('change',e=>{
    const field=e.target;
    if(!field.matches('input[type=file]'))return;
    const label=field.closest('.photo-picker');
    const target=one('.photo-preview',label);
    if(!target.dataset.initial)target.dataset.initial=target.innerHTML;
    for(const url of previews.get(field)||[])URL.revokeObjectURL(url);
    previews.set(field,[]);
    if([...field.files].some(f=>f.size>2097152||!['image/jpeg','image/png','image/webp'].includes(f.type))){
      field.value='';problem('Each photo must be JPG, PNG or WebP and up to 2 MB.');
    }
    target.innerHTML=field.files.length?'':target.dataset.initial;
    for(const file of field.files){
      const img=new Image();img.src=URL.createObjectURL(file);img.alt=file.name;
      previews.get(field).push(img.src);target.append(img);
    }
    let clear=label.nextElementSibling;
    if(!clear?.matches('.clear-photo')){
      clear=document.createElement('button');clear.type='button';clear.className='link clear-photo';clear.textContent='Clear selection';
      label.after(clear);clear.onclick=()=>{field.value='';field.dispatchEvent(new Event('change',{bubbles:true}))};
    }
    clear.hidden=!field.files.length;
  });
  let busy=false,dirty=false;
  form.addEventListener('input',()=>dirty=true);
  form.addEventListener('change',()=>dirty=true);
  window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue=''}});
  form.addEventListener('submit',async e=>{
    e.preventDefault();if(busy)return;
    const files=all('input[type=file]',form).flatMap(f=>[...f.files]);
    if(files.length>18 || files.reduce((s,f)=>s+f.size,0)>7*1024*1024)return problem('Save up to 18 photos and 7 MB per update.');
    const submit=e.submitter||one('button[value=draft]',form);
    if(submit.textContent==='Move to draft' && !confirm('Hide this product from the store and move it to drafts?'))return;
    const data=new FormData(form);data.set('intent',submit.value);
    const initial=submit.textContent;
    busy=true;error.hidden=true;submit.textContent='Saving…';form.inert=true;
    try{
      const res=await fetch(form.action,{method:'POST',body:data,headers:{'X-Vayuro-Editor':'1'},redirect:'error'});
      if(res.status===419)throw Error('Your session expired. Sign in again before saving.');
      const json=await res.json();
      if(!res.ok||!json.next){problem(json.error||'Unable to save the product.');return}
      dirty=false;location.assign(json.next);
    }catch(ex){problem('Unable to confirm the save. Check your connection and sign-in, then check Products before retrying.')}
    finally{form.inert=false;busy=false;submit.textContent=initial}
  });
})();
