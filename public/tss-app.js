(()=>{
 const panel=document.querySelector('[data-tss-app]');if(!panel)return;
 const status=panel.querySelector('[role=status]');const enable=panel.querySelector('[data-enable]');const disable=panel.querySelector('[data-disable]');const install=panel.querySelector('[data-install]');
 let promptEvent;window.addEventListener('beforeinstallprompt',e=>{e.preventDefault();promptEvent=e;install.hidden=false;});
 install.addEventListener('click',async()=>{if(promptEvent){await promptEvent.prompt();promptEvent=null;install.hidden=true;}});
 window.addEventListener('appinstalled',()=>{install.hidden=true;});
 const api=async(data)=>{const res=await fetch('/notifications.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':panel.dataset.csrf},body:JSON.stringify(data)});const result=await res.json();if(!res.ok)throw Error(result.error||'Erreur serveur');return result;};
 if(!('serviceWorker'in navigator)){status.textContent='Ce navigateur ne prend pas en charge les notifications.';return;}
 const ready=navigator.serviceWorker.register('/sw.js',{scope:'/'}).then(()=>navigator.serviceWorker.ready);
 const key=panel.dataset.key;
 if(key&&'PushManager'in window&&'Notification'in window){
  enable.hidden=false;disable.hidden=false;
  enable.onclick=async()=>{try{const permission=await Notification.requestPermission();if(permission!=='granted')throw Error('Autorisation non accordée.');const reg=await ready;const base64=key.replace(/-/g,'+').replace(/_/g,'/');const bytes=Uint8Array.from(atob(base64.padEnd(Math.ceil(base64.length/4)*4,'=')),c=>c.charCodeAt(0));const sub=await reg.pushManager.getSubscription()||await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes});await api({action:'subscribe',subscription:sub.toJSON()});status.textContent='Notifications activées pour ce compte sur cet appareil.';}catch(e){status.textContent=e.message;}};
  disable.onclick=async()=>{try{const sub=await(await ready).pushManager.getSubscription();if(sub){await api({action:'unsubscribe',endpoint:sub.endpoint});await sub.unsubscribe();}status.textContent='Notifications désactivées.';}catch(e){status.textContent=e.message;}};
 }else if(key){status.textContent='Sur iPhone, installez puis ouvrez l’application depuis l’écran d’accueil.';}
 ready.catch(()=>{status.textContent='Impossible de charger le service worker.';});
 if(panel.dataset.admin==='1'&&key){(async()=>{try{for(let i=0;i<5;i++){const result=await api({action:'dispatch'});if(!result.pending)break;}}catch(e){status.textContent='Envoi automatique indisponible : '+e.message;}})();}
})();
