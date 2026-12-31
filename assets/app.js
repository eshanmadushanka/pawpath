document.querySelectorAll('[data-modal]').forEach(button=>button.addEventListener('click',()=>document.getElementById(button.dataset.modal).showModal()));
document.querySelectorAll('[data-book-clinic]').forEach(button=>button.addEventListener('click',()=>{
  const modal=document.getElementById('book-clinic-modal'); if(!modal) return;
  document.getElementById('book-clinic-id').value=button.dataset.bookClinic;
  document.getElementById('book-clinic-title').textContent='Book · '+button.dataset.clinicName;
  modal.showModal();
}));
document.querySelectorAll('.close').forEach(button=>button.addEventListener('click',()=>button.closest('dialog').close()));
document.addEventListener('click',event=>document.querySelectorAll('.profile-menu[open]').forEach(menu=>{if(!menu.contains(event.target))menu.removeAttribute('open');}));
if ('serviceWorker' in navigator) window.addEventListener('load',()=>navigator.serviceWorker.register('sw.js'));
const bg=document.createElement('link');bg.rel='stylesheet';bg.href='assets/backgrounds.css?v=22';document.head.appendChild(bg);

const breedCatalog={
  Dog:['Afghan Hound','Beagle','Belgian Malinois','Border Collie','Boxer','Bulldog','Chihuahua','Cocker Spaniel','Dachshund','Dalmatian','Doberman Pinscher','French Bulldog','German Shepherd','Golden Retriever','Great Dane','Husky','Jack Russell Terrier','Labrador Retriever','Maltese','Pomeranian','Poodle','Rottweiler','Shih Tzu','Siberian Husky','Sri Lankan Hound','Mixed Breed'],
  Cat:['Abyssinian','American Shorthair','Bengal','Birman','British Shorthair','Burmese','Maine Coon','Persian','Ragdoll','Russian Blue','Scottish Fold','Siamese','Sphynx','Turkish Angora','Domestic Shorthair','Domestic Longhair','Mixed Breed'],
  Other:['Mixed Breed','Unknown']
};
function setupBreedSuggestions(){
  document.querySelectorAll('input[name="breed"]').forEach((input,index)=>{
    const form=input.closest('form'); const species=form?.querySelector('select[name="species"]'); if(!species) return;
    const listId=`breed-options-${index}`; let list=document.getElementById(listId);
    if(!list){list=document.createElement('datalist');list.id=listId;input.after(list);}
    input.setAttribute('list',listId);
    const refresh=()=>{list.innerHTML='';(breedCatalog[species.value]||breedCatalog.Other).forEach(b=>{const option=document.createElement('option');option.value=b;list.appendChild(option);});};
    species.addEventListener('change',()=>{input.value='';refresh();}); refresh();
  });
}
setupBreedSuggestions();

function showPetQr(petName,code){
  let dialog=document.getElementById('pet-qr-dialog');
  if(!dialog){dialog=document.createElement('dialog');dialog.id='pet-qr-dialog';dialog.className='auth-dialog pet-qr-dialog';document.body.appendChild(dialog);}
  const payload=encodeURIComponent('PAWPATH-PET:'+code);
  dialog.innerHTML=`<div class="modal-form"><div class="modal-head"><h2>Pet access QR</h2><button type="button" class="close">×</button></div><p class="qr-pet-name">${petName}</p><img class="qr-image" src="https://api.qrserver.com/v1/create-qr-code/?size=240x240&data=${payload}" alt="QR code for ${petName}"><p class="qr-code-label">Veterinarian access code</p><code class="share-code">${code}</code><p class="form-hint">A veterinarian can scan this QR or enter the code in their dashboard.</p></div>`;
  dialog.querySelector('.close').addEventListener('click',()=>dialog.close()); dialog.addEventListener('close',()=>dialog.remove(),{once:true}); dialog.showModal();
}
function setupPetQrButtons(){
  document.querySelectorAll('.pet-card[href*="id="]').forEach(card=>{
    if(card.querySelector('.qr-access-button')) return;
    const id=new URL(card.href,location.href).searchParams.get('id'); if(!id) return;
    const button=document.createElement('button'); button.type='button'; button.className='qr-access-button'; button.title='Show pet QR access'; button.innerHTML='<img src="assets/qr-icon.svg" alt="Show pet QR access">';
    button.addEventListener('click',async event=>{event.preventDefault();event.stopPropagation();const data=await fetch(`api.php?action=pet_code&pet_id=${encodeURIComponent(id)}`).then(r=>r.json());if(data.ok)showPetQr(data.pet,data.code);else alert(data.message||'Could not create the pet code.');});
    card.appendChild(button);
  });
}
function setupVetCodeEntry(){
  const isVet=document.body.dataset.role==='vet'||document.body.innerText.includes('VET PORTAL'); const hero=document.querySelector('.hero'); const anchor=document.querySelector('.dashboard-grid');
  if(!isVet || !anchor || document.querySelector('.vet-code-card')) return;
  const card=document.createElement('details'); card.className='form-card vet-code-card'; card.open=true;
  const csrf=document.querySelector('input[name="csrf"]')?.value||document.querySelector('meta[name="csrf-token"]')?.content||'';
  card.innerHTML=`<summary>Connect to a pet by QR code</summary><p class="form-hint">Scan the owner's QR with your camera, or enter the access code to jump straight into the pet profile.</p><form><input name="csrf" type="hidden" value="${csrf}"><input name="action" type="hidden" value="claim_pet"><input name="share_code" maxlength="24" placeholder="Enter pet code" required><button type="submit">Connect pet</button><button type="button" class="outline vet-scan-qr-btn">Scan QR</button></form>`;
  if(hero) hero.after(card); else anchor.before(card);

  const claimAndOpen=async rawCode=>{
    const body=new URLSearchParams({csrf,action:'claim_pet',share_code:rawCode});
    const result=await fetch('api.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body}).then(r=>r.json());
    if(result.ok && result.pet_id){
      location.href=`index.php?page=pet&id=${encodeURIComponent(result.pet_id)}`;
    } else if(result.ok){
      location.reload();
    } else {
      alert(result.message||'Could not connect to that pet.');
    }
  };

  card.querySelector('form').addEventListener('submit',async e=>{
    e.preventDefault();
    await claimAndOpen(e.target.querySelector('[name="share_code"]').value);
  });

  card.querySelector('.vet-scan-qr-btn').addEventListener('click',()=>{
    if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){
      alert('Camera access is not available in this browser. Please enter the code manually.');
      return;
    }
    let dialog=document.getElementById('vet-qr-scanner-dialog');
    if(dialog) dialog.remove();
    dialog=document.createElement('dialog');
    dialog.id='vet-qr-scanner-dialog';
    dialog.className='auth-dialog pet-qr-dialog';
    dialog.innerHTML=`<div class="modal-form"><div class="modal-head"><h2>Scan pet QR code</h2><button type="button" class="close">×</button></div><video class="vet-qr-video" playsinline autoplay muted></video><p class="form-hint vet-qr-status">Opening camera…</p></div>`;
    document.body.appendChild(dialog);

    const video=dialog.querySelector('video');
    const status=dialog.querySelector('.vet-qr-status');
    let stream=null, rafId=0, stopped=false;

    const cleanup=()=>{
      stopped=true;
      if(rafId) cancelAnimationFrame(rafId);
      if(stream) stream.getTracks().forEach(t=>t.stop());
    };
    dialog.querySelector('.close').addEventListener('click',()=>dialog.close());
    dialog.addEventListener('close',()=>{cleanup();dialog.remove();},{once:true});
    dialog.showModal();

    (async()=>{
      try{
        stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:'environment'}});
        video.srcObject=stream;
        await video.play();
        status.textContent='Point your camera at the pet QR code…';

        let detector='BarcodeDetector' in window ? new BarcodeDetector({formats:['qr_code']}) : null;
        if(!detector && !window.jsQR){
          await new Promise((resolve,reject)=>{
            const s=document.createElement('script');
            s.src='https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js';
            s.onload=resolve; s.onerror=reject; document.head.appendChild(s);
          }).catch(()=>{});
        }
        const canvas=document.createElement('canvas');
        const ctx=canvas.getContext('2d',{willReadFrequently:true});

        const scanFrame=async()=>{
          if(stopped) return;
          if(video.readyState>=2 && video.videoWidth>0){
            let found='';
            if(detector){
              try{
                const codes=await detector.detect(video);
                if(codes.length) found=codes[0].rawValue||'';
              }catch(e){}
            } else if(window.jsQR){
              canvas.width=video.videoWidth; canvas.height=video.videoHeight;
              ctx.drawImage(video,0,0,canvas.width,canvas.height);
              const img=ctx.getImageData(0,0,canvas.width,canvas.height);
              const qr=window.jsQR(img.data,img.width,img.height);
              if(qr && qr.data) found=qr.data;
            } else {
              status.textContent='QR scanning is not supported in this browser. Please enter the code manually.';
              return;
            }
            if(found){
              status.textContent='QR detected! Opening pet profile…';
              const cleanCode=found.replace(/^PAWPATH-PET:/i,'').trim();
              dialog.close();
              await claimAndOpen(cleanCode);
              return;
            }
          }
          rafId=requestAnimationFrame(scanFrame);
        };
        rafId=requestAnimationFrame(scanFrame);
      }catch(err){
        status.textContent='Could not access camera. Please allow camera permission or enter the code manually.';
      }
    })();
  });
}
setupPetQrButtons(); setupVetCodeEntry();

function setupVetTreatmentPlanAccess(){
  const isVet=document.body.dataset.role==='vet' || document.body.innerText.includes('VET PORTAL');
  const plans=document.getElementById('plans');
  if(!isVet) return;
  if(!plans){document.querySelector('.action-card')?.remove();return;}
  if(plans.querySelector('.vet-plan-button')) return;
  const petId=new URL(location.href).searchParams.get('id'); if(!petId) return;
  const button=document.createElement('button'); button.type='button'; button.className='vet-plan-button'; button.textContent='Create plan';
  plans.querySelector('h2')?.after(button);
  button.addEventListener('click',()=>{
    let dialog=document.getElementById('pet-plan-dialog');
    if(!dialog){
      dialog=document.createElement('dialog'); dialog.id='pet-plan-dialog';
      const csrf=document.querySelector('meta[name="csrf-token"]')?.content||document.querySelector('input[name="csrf"]')?.value||'';
      dialog.innerHTML=`<form method="post" class="modal-form large"><input type="hidden" name="csrf" value="${csrf}"><input type="hidden" name="action" value="plan_add"><input type="hidden" name="pet_id" value="${petId}"><input type="hidden" name="return" value="pet"><div class="modal-head"><h2>Create treatment plan</h2><button type="button" class="close">×</button></div><button type="button" class="template-manager-button">Templates</button><label>Plan title<input name="title" required></label><label>Instructions<textarea name="instructions" required></textarea></label><label>Follow-up date<input name="follow_up_on" type="date"></label><fieldset><legend>Tasks</legend>${[0,1,2].map((i)=>`<div class="task-fields"><input name="task_title[]" placeholder="Task title" ${i===0?'required':''}><input name="task_instructions[]" placeholder="Instructions"><input name="task_due[]" type="date"></div>`).join('')}</fieldset><button>Create plan</button></form>`;
      document.body.appendChild(dialog); dialog.querySelector('.close').addEventListener('click',()=>dialog.close()); dialog.querySelector('.template-manager-button').addEventListener('click',()=>openTemplateManager(dialog.querySelector('form'))); dialog.addEventListener('close',()=>dialog.remove(),{once:true});
    }
    dialog.showModal();
  });
}

(function setupDeviceNotifications(){
  if (!document.body.dataset.role) return;
  const supported = 'Notification' in window;
  const statusEl = document.getElementById('notif-perm-status');
  const enableBtn = document.getElementById('enable-phone-notifs');
  const testBtn = document.getElementById('test-phone-notif');

  async function showDeviceNotification(title, body, url, tag) {
    if (!supported || Notification.permission !== 'granted') return;
    const opts = { body, icon: 'assets/icon.svg', badge: 'assets/icon.svg', data: { url: url || 'index.php' }, tag: tag || ('pawpath-' + Date.now()) };
    try {
      if ('serviceWorker' in navigator) {
        const reg = await navigator.serviceWorker.ready;
        if (reg && reg.showNotification) { await reg.showNotification(title, opts); return; }
      }
    } catch (e) {}
    const n = new Notification(title, opts);
    n.onclick = () => { window.focus(); if (url) location.href = url; };
  }

  function refreshStatus() {
    if (!statusEl) return;
    if (!supported) {
      statusEl.textContent = 'This browser does not support device notifications.';
      if (enableBtn) enableBtn.disabled = true;
      if (testBtn) testBtn.disabled = true;
      return;
    }
    if (Notification.permission === 'granted') {
      statusEl.textContent = 'Enabled — alerts will pop up directly on this device.';
      if (enableBtn) { enableBtn.textContent = 'Notifications enabled'; enableBtn.disabled = true; }
    } else if (Notification.permission === 'denied') {
      statusEl.textContent = 'Blocked in browser settings. Allow notifications for this site to receive phone alerts.';
      if (enableBtn) enableBtn.disabled = true;
    } else {
      statusEl.textContent = 'Tap Enable notifications to receive booking updates and reminders on your phone.';
    }
  }

  async function pollNotifications() {
    if (!supported || Notification.permission !== 'granted') return;
    try {
      const res = await fetch('api.php?action=poll_notifications', { credentials: 'same-origin', cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (data.ok && Array.isArray(data.notifications)) {
        for (const n of data.notifications) {
          await showDeviceNotification(n.title, n.message, n.link, 'pawpath-n-' + n.id);
        }
      }
    } catch (e) {}
  }

  if (enableBtn && supported) {
    enableBtn.addEventListener('click', async () => {
      const perm = await Notification.requestPermission();
      refreshStatus();
      if (perm === 'granted') {
        await showDeviceNotification('PawPath alerts enabled', 'You will now receive booking and reminder notifications on this device.', 'index.php?page=bookings', 'pawpath-enabled');
        pollNotifications();
      }
    });
  }

  if (testBtn && supported) {
    testBtn.addEventListener('click', async () => {
      if (Notification.permission !== 'granted') {
        const perm = await Notification.requestPermission();
        refreshStatus();
        if (perm !== 'granted') return;
      }
      await showDeviceNotification('PawPath test alert', 'Phone notifications are working on this device.', 'index.php?page=bookings', 'pawpath-test');
    });
  }

  refreshStatus();
  if (supported && Notification.permission === 'granted') {
    pollNotifications();
    setInterval(pollNotifications, 20000);
  } else if (supported && Notification.permission === 'default' && !localStorage.getItem('pawpath_notif_prompted')) {
    const askOnce = async (fromClick) => {
      if (localStorage.getItem('pawpath_notif_prompted')) return;
      try {
        const perm = await Notification.requestPermission();
        if (perm !== 'default' || fromClick) {
          localStorage.setItem('pawpath_notif_prompted', '1');
        }
        refreshStatus();
        if (perm === 'granted') {
          await showDeviceNotification('PawPath alerts enabled', 'You will now receive booking and reminder notifications on this device.', 'index.php?page=bookings', 'pawpath-enabled');
          pollNotifications();
          setInterval(pollNotifications, 20000);
        }
      } catch (e) {}
    };
    askOnce(false);
    document.addEventListener('click', () => askOnce(true), { once: true });
  }
})();
setupVetTreatmentPlanAccess();

function setupVetApplicationForm(){
  const action=document.querySelector('input[name="action"][value="vet_application_submit"]'); const form=action?.closest('form'); if(!form||form.querySelector('[name="government_id_number"]')) return;
  form.enctype='multipart/form-data';
  const make=(labelText,name,type='text',accept='')=>{const label=document.createElement('label');label.textContent=labelText;const input=document.createElement('input');input.name=name;input.type=type;input.required=true;if(accept)input.accept=accept;label.appendChild(input);return label;};
  const submit=form.querySelector('button[type="submit"]'); form.insertBefore(make('Government registration / ID number','government_id_number'),submit); form.insertBefore(make('Government verification document (PDF, JPG or PNG)','verification_document','file','.pdf,.jpg,.jpeg,.png'),submit);
}
setupVetApplicationForm();

async function openTemplateManager(planForm){
  let dialog=document.getElementById('template-dialog'); if(dialog) dialog.remove();
  dialog=document.createElement('dialog'); dialog.id='template-dialog'; dialog.className='auth-dialog';
  const csrf=document.querySelector('meta[name="csrf-token"]')?.content||document.querySelector('input[name="csrf"]')?.value||'';
  dialog.innerHTML=`<div class="modal-form"><div class="modal-head"><h2>My treatment templates</h2><button type="button" class="close">×</button></div><p class="form-hint">Only your templates are shown here.</p><div class="template-list">Loading templates…</div><form class="template-create-form"><input type="hidden" name="csrf" value="${csrf}"><input name="title" placeholder="Template title" required><textarea name="instructions" placeholder="Template instructions" required></textarea><button>Create template</button></form></div>`;
  document.body.appendChild(dialog); dialog.querySelector('.close').addEventListener('click',()=>dialog.close());
  const list=dialog.querySelector('.template-list');
  const load=async()=>{const result=await fetch('api.php?action=template_list',{credentials:'same-origin',cache:'no-store'}).then(r=>r.json()); list.innerHTML=''; if(!result.ok||!result.templates.length){list.innerHTML='<p class="empty">No templates yet.</p>';return;} result.templates.forEach(t=>{const row=document.createElement('div');row.className='template-row';row.innerHTML=`<div><strong>${t.title.replace(/[&<>"']/g,'')}</strong><p>${t.instructions.replace(/[&<>"']/g,'')}</p></div><button type="button">Use</button>`;row.querySelector('button').addEventListener('click',()=>{planForm.querySelector('[name="title"]').value=t.title;planForm.querySelector('[name="instructions"]').value=t.instructions;dialog.close();});list.appendChild(row);});};
  dialog.querySelector('.template-create-form').addEventListener('submit',async e=>{e.preventDefault();const body=new URLSearchParams(new FormData(e.target));body.set('action','template_create');const result=await fetch('api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body}).then(r=>r.json());if(result.ok){e.target.reset();await load();}else alert(result.message||'Could not create template.');});
  dialog.addEventListener('close',()=>dialog.remove(),{once:true}); dialog.showModal(); await load();
}

const signInButton=document.querySelector('.google-button');
if(signInButton){
  const showAuthError=(form,message)=>{let error=form.querySelector('.auth-error');if(!error){error=document.createElement('p');error.className='auth-error';error.setAttribute('role','alert');form.prepend(error);}error.textContent=message;};
  signInButton.textContent='Sign in / Register';
  signInButton.removeAttribute('href');
  signInButton.setAttribute('role','button');
  signInButton.addEventListener('click',()=>{
    let dialog=document.getElementById('auth-dialog');
    if(!dialog){
      dialog=document.createElement('dialog'); dialog.id='auth-dialog'; dialog.className='auth-dialog';
      const wrapper=document.createElement('div'); wrapper.className='modal-form';
      const csrf=document.querySelector('input[name="csrf"]')?.value||'';
      wrapper.innerHTML=`<div class="modal-head"><h2>Register / Sign in</h2><button type="button" class="close">×</button></div><form class="password-login email-step" method="post" action="login.php"><input type="hidden" name="csrf" value="${csrf}"><input type="hidden" name="check_email" value="1"><input type="email" name="email" autocomplete="email" required placeholder="Email"><button type="submit">Continue</button></form><div class="or"><span>Or continue with</span></div><a class="google-button google-choice" href="auth.php" aria-label="Continue with Google"><img class="google-logo" src="assets/resoures/google-logo.avif" alt="Google"></a>`;
      const demo=document.querySelector('.demo-actions'); if(demo){const demoOr=document.createElement('div');demoOr.className='or';demoOr.innerHTML='<span>Demo access</span>';wrapper.appendChild(demoOr);wrapper.appendChild(demo.cloneNode(true));}
      dialog.appendChild(wrapper); document.body.appendChild(dialog);
      wrapper.querySelector('.close').addEventListener('click',()=>dialog.close());
      dialog.addEventListener('close',()=>dialog.remove(),{once:true});
      const emailStep=wrapper.querySelector('.email-step');
      emailStep.addEventListener('submit',async event=>{
        if(!emailStep.classList.contains('email-step')) return;
        event.preventDefault(); const body=new URLSearchParams(new FormData(emailStep));
        try {
          const response=await fetch('login.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:body.toString()});
          const result=await response.json();
          if(!result.ok){alert(result.message||'Please enter a valid email.');return;}
          const email=result.email;
          if(result.exists){
            emailStep.className='password-login password-step'; emailStep.innerHTML=`<input type="hidden" name="csrf" value="${csrf}"><input type="hidden" name="password_login" value="1"><input type="email" name="email" value="${email}" readonly><input type="password" name="password" autocomplete="current-password" minlength="6" required placeholder="Password"><button type="submit">Sign in</button>`;
            emailStep.addEventListener('submit',async event=>{
              event.preventDefault();
              const submitButton=emailStep.querySelector('button[type="submit"]'); submitButton.disabled=true;
              try {
                const response=await fetch('login.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:new URLSearchParams(new FormData(emailStep)).toString()});
                const result=await response.json();
                if(!result.ok){showAuthError(emailStep,result.message||'Email or password is incorrect. Try again.'); submitButton.disabled=false; emailStep.querySelector('[name="password"]').focus(); return;}
                location.href=result.redirect||'index.php';
              } catch(error) { showAuthError(emailStep,'Email or password is incorrect. Try again.'); submitButton.disabled=false; }
            });
          } else {
            emailStep.className='password-login register-step'; emailStep.setAttribute('autocomplete','off'); emailStep.innerHTML=`<input type="hidden" name="csrf" value="${csrf}"><input type="hidden" name="register_user" value="1"><input type="hidden" name="email" value="${email}"><p class="form-hint">Create your PawPath owner account</p><input name="first_name" autocomplete="off" required placeholder="First name"><input name="last_name" autocomplete="off" required placeholder="Last name"><input name="town" autocomplete="off" required placeholder="Nearest town"><input type="tel" name="phone" autocomplete="tel" required placeholder="Contact number"><input type="password" name="password" autocomplete="new-password" minlength="6" required placeholder="Create password"><button type="submit">Confirm registration</button>`;
          }
        } catch(error) { alert('Could not check the email. Please try again.'); }
      });
    }
    dialog.showModal();
  });
}

(function setupDeviceNotifications(){
  if (!document.body.dataset.role) return;
  const supported = 'Notification' in window;
  const statusEl = document.getElementById('notif-perm-status');
  const enableBtn = document.getElementById('enable-phone-notifs');
  const testBtn = document.getElementById('test-phone-notif');

  async function showDeviceNotification(title, body, url, tag) {
    if (!supported || Notification.permission !== 'granted') return;
    const opts = { body, icon: 'assets/icon.svg', badge: 'assets/icon.svg', data: { url: url || 'index.php' }, tag: tag || ('pawpath-' + Date.now()) };
    try {
      if ('serviceWorker' in navigator) {
        const reg = await navigator.serviceWorker.ready;
        if (reg && reg.showNotification) { await reg.showNotification(title, opts); return; }
      }
    } catch (e) {}
    const n = new Notification(title, opts);
    n.onclick = () => { window.focus(); if (url) location.href = url; };
  }

  function refreshStatus() {
    if (!statusEl) return;
    if (!supported) {
      statusEl.textContent = 'This browser does not support device notifications.';
      if (enableBtn) enableBtn.disabled = true;
      if (testBtn) testBtn.disabled = true;
      return;
    }
    if (Notification.permission === 'granted') {
      statusEl.textContent = 'Enabled — alerts will pop up directly on this device.';
      if (enableBtn) { enableBtn.textContent = 'Notifications enabled'; enableBtn.disabled = true; }
    } else if (Notification.permission === 'denied') {
      statusEl.textContent = 'Blocked in browser settings. Allow notifications for this site to receive phone alerts.';
      if (enableBtn) enableBtn.disabled = true;
    } else {
      statusEl.textContent = 'Tap Enable notifications to receive booking updates and reminders on your phone.';
    }
  }

  async function pollNotifications() {
    if (!supported || Notification.permission !== 'granted') return;
    try {
      const res = await fetch('api.php?action=poll_notifications', { credentials: 'same-origin', cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (data.ok && Array.isArray(data.notifications)) {
        for (const n of data.notifications) {
          await showDeviceNotification(n.title, n.message, n.link, 'pawpath-n-' + n.id);
        }
      }
    } catch (e) {}
  }

  if (enableBtn && supported) {
    enableBtn.addEventListener('click', async () => {
      const perm = await Notification.requestPermission();
      refreshStatus();
      if (perm === 'granted') {
        await showDeviceNotification('PawPath alerts enabled', 'You will now receive booking and reminder notifications on this device.', 'index.php?page=bookings', 'pawpath-enabled');
        pollNotifications();
      }
    });
  }

  if (testBtn && supported) {
    testBtn.addEventListener('click', async () => {
      if (Notification.permission !== 'granted') {
        const perm = await Notification.requestPermission();
        refreshStatus();
        if (perm !== 'granted') return;
      }
      await showDeviceNotification('PawPath test alert', 'Phone notifications are working on this device.', 'index.php?page=bookings', 'pawpath-test');
    });
  }

  refreshStatus();
  if (supported && Notification.permission === 'granted') {
    pollNotifications();
    setInterval(pollNotifications, 20000);
  } else if (supported && Notification.permission === 'default' && !localStorage.getItem('pawpath_notif_prompted')) {
    const askOnce = async (fromClick) => {
      if (localStorage.getItem('pawpath_notif_prompted')) return;
      try {
        const perm = await Notification.requestPermission();
        if (perm !== 'default' || fromClick) {
          localStorage.setItem('pawpath_notif_prompted', '1');
        }
        refreshStatus();
        if (perm === 'granted') {
          await showDeviceNotification('PawPath alerts enabled', 'You will now receive booking and reminder notifications on this device.', 'index.php?page=bookings', 'pawpath-enabled');
          pollNotifications();
          setInterval(pollNotifications, 20000);
        }
      } catch (e) {}
    };
    askOnce(false);
    document.addEventListener('click', () => askOnce(true), { once: true });
  }
})();
