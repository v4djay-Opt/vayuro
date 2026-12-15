(() => {
  const $ = (selector, root=document) => root.querySelector(selector);
  const bag = $('#bag'), quick = $('#quick');
  if (!bag) return;
  const feedback = $('#feedback');
  let timer, pending = false;
  function notice(text) {
    clearTimeout(timer);
    const host = $('dialog[open]') || document.body;
    host.append(feedback);
    feedback.textContent = text;
    feedback.hidden = false;
    timer = setTimeout(() => { feedback.hidden = true; }, 3600);
  }
  async function updateBag(form, submitter) {
    if (pending) return;
    const summary = form?.closest('[data-totals]');
    const page = $('[data-basket]');
    const drawer = !page && !summary;
    const target = summary || page || $('[data-drawer]');
    const renderHeaders = {'X-Vayuro':'fragment','X-Drawer':drawer?'yes':'no'};
    pending = true;
    target.setAttribute('aria-busy','true');
    const payment = $('[data-pay]');
    if(payment) payment.disabled = true;
    try {
      const options = {headers:renderHeaders, cache:'no-store'};
      if(form) {
        options.method = 'POST';
        options.body = new FormData(form,submitter || undefined);
      }
      const result = await fetch(form ? form.action : '/cart',options);
      const html = await result.text();
      if(!result.ok || !result.headers.has('X-Bag-Count')) throw Error(result.status===422 ? html : 'Could not refresh your bag. Reload to check its contents.');
      const count = result.headers.get('X-Bag-Count');
      if(summary && count==='0'){ location.assign('/cart');return; }
      for(const n of document.querySelectorAll('.count')){
        n.textContent = count;
        n.parentElement.setAttribute('aria-label','Bag, '+count+' items');
      }
      target.innerHTML = html;
      if(drawer){
        if(quick.open) quick.close();
        if(!bag.open)bag.showModal();
      }
      if(submitter?.classList.contains('plain') && submitter.closest('.counter')){
        const id = form.elements.variant_id.value;
        target.querySelector('input[name=variant_id][value="'+id+'"]')?.form.querySelector('[aria-label="'+submitter.getAttribute('aria-label')+'"]')?.focus({preventScroll:true});
      }
      updatePayment();
    } catch(err) { notice(err.message); }
    finally { pending = false; target.removeAttribute('aria-busy'); if(payment?.isConnected) payment.disabled=false; }
  }
  function choose(el){
    const card = el.closest('.product');
    const opt = JSON.parse(el.dataset.choice);
    for(const a of card.querySelectorAll('.swatch'))a.setAttribute('aria-pressed',String(a===el));
    for(const a of card.querySelectorAll('.photo a,h3 a'))a.href=el.href;
    const image = $('.photo img',card);
    image.src = opt.photo;
    image.alt = $('h3 a',card).textContent + ' · '+el.title;
    $('.alternate',card).src = opt.alternate;
    $('.product-meta strong',card).textContent=opt.price;
    $('.saving',card).innerHTML=opt.saving;
    $('[name=variant_id]',card).value=opt.id;
    const add=$('form button',card);
    add.disabled=opt.sold;
    add.textContent=opt.sold?'Unavailable':'Add to bag';
    if($('.sold',card))$('.sold',card).hidden=!opt.sold;
  }
  document.addEventListener('click',event=>{
    if(event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
    const el=event.target.closest('a,button');
    if(!el)return;
    if(el.matches('[href="/cart"]') && !$('#delivery') && !$('[data-basket]')){
      event.preventDefault();updateBag();
    }else if(el.matches('[data-dismiss]'))bag.close();
    else if(el.matches('[data-print]'))window.print();
    else if(el.matches('[data-choice]')){event.preventDefault(); choose(el);}
    else if(el.matches('[data-peek]')){
      event.preventDefault();
      const card=el.closest('.product').cloneNode(true);
      card.querySelectorAll('.peek,.save').forEach(n=>n.remove());
      const link=document.createElement('a');
      link.href=el.href;link.className='under continue';link.textContent='View all details ↗';
      card.querySelector('h3').append(link);
      $('[data-preview]').replaceChildren(card);
      quick.showModal();
    }
  });
  document.addEventListener('submit',event=>{
    const form=event.target;
    if(form===delivery && pending){event.preventDefault();delete form.dataset.done;return;}
    if(form.matches('[action="/delivery"]')){
      event.preventDefault();checkPin(form.elements.pin);return;
    }
    if(!form.matches('[action="/cart/code"],[action="/cart/add"],[action="/cart/update"]') || event.submitter?.name==='buy')return;
    event.preventDefault();updateBag(form,event.submitter);
  });
  const delivery=$('#delivery');
  async function checkPin(field){
    const result=$('[data-pin-info]');
    if(!result)return;
    const pin=field.value;
    result.textContent='';
    if(!/^[1-9]\d{5}$/.test(pin))return;
    try{
      const r=await fetch('/delivery?pin='+pin);
      if(!r.ok)throw Error();
      const text=await r.text();
      if(field.value===pin)result.textContent=text;
    } catch{result.textContent='Contact us to confirm delivery.';}
  }
  $('[data-address]')?.addEventListener('change',event=>{
    if(!event.target.value)return;
    const a=JSON.parse(event.target.value);
    for(const field of delivery.querySelectorAll('input:not([type=hidden])'))field.value=a[field.name]||'';
    checkPin(delivery.elements.pincode);
  });
  function updatePayment(){
    const button=$('[data-pay]');
    if(!button)return;
    const total=button.textContent.split(' · ').pop();
    button.textContent=(delivery.elements.payment_method.value==='cod'?'Place COD order':'Review and pay')+' · '+total;
  }
  if(delivery){
    delivery.elements.pincode.addEventListener('input',e=>checkPin(e.target));
    delivery.elements.payment_method.addEventListener('change',updatePayment);
    checkPin(delivery.elements.pincode);updatePayment();
  }
  document.querySelectorAll('.variantbtn').forEach(el=>el.addEventListener('click',()=>{
    $('.stickybuy [name=buy]').disabled=el.disabled;
    if($('[data-restock]'))$('[data-restock]').hidden=true;
    const gallery=JSON.parse($('.gallery').dataset.galleries)[el.dataset.id];
    const photos=Object.entries(gallery).slice(1,4);
    document.querySelectorAll('.detail-photos img').forEach((img,i)=>{
      img.hidden=!photos[i];
      if(photos[i])[img.src,img.alt]=photos[i];
    });
  }));
})();
