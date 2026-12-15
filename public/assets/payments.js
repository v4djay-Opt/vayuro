(() => {
  const form=document.getElementById('pay-settings');
  if(!form)return;
  const status=document.getElementById('pay-result');
  const show=(text,kind='')=>{status.textContent=text;status.className=kind};
  const switchProfile=()=>{
    for(const pane of form.querySelectorAll('[data-profile]')){
      pane.hidden=pane.dataset.profile!==form.elements.mode.value;
      if(pane.tagName==='FIELDSET')pane.disabled=pane.hidden;
    }
    const live=form.querySelector('.confirm-live');
    live.hidden=!form.elements.online.checked;
    if(!form.elements.online.checked || form.elements.mode.value!=='live')form.elements.confirm_live.checked=false;
  };
  let dirty=false;
  form.addEventListener('input',()=>{dirty=true;show('Unsaved changes')});
  form.addEventListener('change',switchProfile);
  document.getElementById('setup-test')?.addEventListener('click',()=>form.querySelector('[value=test][type=radio]').click());
  switchProfile();
  window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue=''}});
  document.getElementById('copy-hook').onclick=async e=>{
    const input=document.getElementById('hook-url'),button=e.currentTarget;
    try{await navigator.clipboard.writeText(input.value);button.textContent='Copied ✓'}
    catch{input.focus();input.select();button.textContent='URL selected · copy manually'}
  };
  let busy=false;
  form.addEventListener('submit',async e=>{
    e.preventDefault();
    if(busy||!e.submitter)return;
    const action=e.submitter.value;
    const data=new FormData(form);
    data.set('action',action);
    if(action==='save' && !data.has('online') && !data.has('cod'))return show('Keep at least one payment method enabled.','bad');
    if(action==='save' && data.get('mode')==='live' && data.has('online') && !data.has('confirm_live'))return show('Confirm live payments to continue.','bad');
    busy=true;
    form.inert=true;show(action==='test'?'Checking API access…':'Saving payment settings…');
    try{
      const response=await fetch(form.getAttribute('action'),{method:'POST',body:data,redirect:'error',cache:'no-store'});
      const result=await response.json();
      if(result.saved){dirty=false;location.replace(form.getAttribute('action'));return}
      show(result.error||result.message,result.error?'bad':'good');
    }catch{show('Could not confirm this action. Check your connection and sign-in.','bad')}
    finally{busy=false;form.inert=false}
  });
})();
