const CACHE='pawpath-v1';const CORE=['./','assets/app.css','assets/app.js','manifest.webmanifest'];
self.addEventListener('install',e=>e.waitUntil(caches.open(CACHE).then(c=>c.addAll(CORE))));
self.addEventListener('fetch',e=>{if(e.request.method==='GET')e.respondWith(fetch(e.request).catch(()=>caches.match(e.request)));});
self.addEventListener('notificationclick',e=>{
  e.notification.close();
  const target=new URL((e.notification.data&&e.notification.data.url)||'index.php',self.location.origin+self.location.pathname.replace(/[^/]*$/,'')).href;
  e.waitUntil(clients.matchAll({type:'window',includeUncontrolled:true}).then(list=>{
    for(const client of list){
      if(client.url===target && 'focus' in client) return client.focus();
    }
    if(clients.openWindow) return clients.openWindow(target);
  }));
});
