(function(){
  'use strict';
  var cfg=window.ADMIN_DIAGNOSTICS||{};
  function toast(msg,tone){if(window.toast)window.toast(msg,tone);else alert(msg);}
  var search=document.getElementById('settingSearch');
  if(search) search.addEventListener('input',function(){var q=this.value.trim().toLowerCase();document.querySelectorAll('[data-setting-row]').forEach(function(r){r.hidden=q!==''&&r.dataset.search.indexOf(q)===-1;});});
  var refresh=document.getElementById('refreshSettings'); if(refresh)refresh.addEventListener('click',function(){location.reload();});
  document.querySelectorAll('[data-setting-history]').forEach(function(btn){btn.addEventListener('click',async function(){var box=document.getElementById('settingsHistoryBody');box.textContent='Loading history…';try{var form=new URLSearchParams({action:'setting_history',setting_key:btn.dataset.settingHistory,csrf_token:cfg.csrf});var res=await fetch(cfg.manageUrl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:form,credentials:'same-origin'});var data=await res.json();if(!res.ok||!data.ok)throw Error(data.error||'History unavailable');if(!data.rows.length){box.textContent='No changes have been recorded for this setting.';}else{var table=document.createElement('table');table.innerHTML='<thead><tr><th>Previous value</th><th>New value</th><th>Changed by</th><th>Date</th></tr></thead>';var tbody=document.createElement('tbody');data.rows.forEach(function(x){var tr=document.createElement('tr');[x.old_value,x.new_value,x.actor,x.created_at].forEach(function(v){var td=document.createElement('td');td.textContent=v||'—';tr.appendChild(td);});tbody.appendChild(tr);});table.appendChild(tbody);box.replaceChildren(table);}document.getElementById('settingsHistory').showModal();}catch(e){toast(e.message,'error');}});});
  function render(data){var root=document.getElementById('healthResults');root.replaceChildren();data.checks.forEach(function(c){var card=document.createElement('article');card.className='stat';var title=document.createElement('strong');title.className='l';title.textContent=c.name;var status=document.createElement('p');status.className='n';status.textContent=c.status;var msg=document.createElement('p');msg.className='tiny muted';msg.textContent=c.message+(c.response_ms===null?'':' · '+c.response_ms+' ms');card.append(title,status,msg);root.appendChild(card);});document.getElementById('healthChecked').textContent='Overall: '+data.status+' · Checked '+data.checked_at+' · '+data.duration_ms+' ms';window.lastHealth=data;}
  var run=document.getElementById('runHealth');if(run)run.addEventListener('click',async function(){run.disabled=true;run.textContent='Checking…';try{var res=await fetch(cfg.url,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({csrf_token:cfg.csrf}),credentials:'same-origin'});var data=await res.json();if(!res.ok||!data.ok)throw Error(data.error||'Health check failed');render(data);toast('Health check completed.');}catch(e){toast(e.message,'error');}finally{run.disabled=false;run.textContent='Run health check';}});
  var smtpTest=document.getElementById('runSmtpTest');
  if(smtpTest)smtpTest.addEventListener('click',async function(){
    smtpTest.disabled=true;smtpTest.textContent='Sending test email…';
    try{
      var res=await fetch(cfg.url,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'smtp_test',csrf_token:cfg.csrf}),credentials:'same-origin'});
      var data=await res.json();
      if(!res.ok||!data.ok)throw Error(data.error||'SMTP test failed');
      toast(data.message||'Test email sent.','ok');
    }catch(e){toast(e.message,'error');}finally{smtpTest.disabled=false;smtpTest.textContent='Send SMTP test email';}
  });
  var exp=document.getElementById('exportHealth');if(exp)exp.addEventListener('click',function(){if(!window.lastHealth){toast('Run a health check before exporting.','error');return;}var blob=new Blob([JSON.stringify(window.lastHealth,null,2)],{type:'application/json'});var a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download='smart-campus-status-'+new Date().toISOString().slice(0,10)+'.json';a.click();URL.revokeObjectURL(a.href);});
})();
