// Aucune mise en cache des pages, comptes ou données privées.
self.addEventListener('install',()=>self.skipWaiting());
self.addEventListener('activate',event=>event.waitUntil(self.clients.claim()));
self.addEventListener('push',event=>{
 let data={};try{data=event.data?.json()||{}}catch{}
 event.waitUntil(self.registration.showNotification(data.title||'Tennis Saint-Soupplets',{
  body:data.body||'Une nouvelle information est disponible.',icon:'/icons/icon-192.png',tag:data.tag||'tss',data:{url:data.url||'/tournois.php'}
 }));
});
self.addEventListener('notificationclick',event=>{
 event.notification.close();let url=new URL(event.notification.data?.url||'/',self.location.origin);
 if(url.origin!==self.location.origin)url=new URL('/',self.location.origin);
 event.waitUntil((async()=>{const windows=await self.clients.matchAll({type:'window',includeUncontrolled:true});for(const client of windows){if(new URL(client.url).origin===url.origin){await client.navigate(url.href);return client.focus();}}return self.clients.openWindow(url.href);})());
});
