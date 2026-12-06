/* Adapter website ke API PHP/MySQL XAMPP. */
(() => {
  const localRenderAdmin=renderAdmin,localEditOrder=editOrder,localRenderProducts=renderProducts,baseShowOrder=showOrder;
  let remote=true,shownTrackStatus='',shownReviewState=false,knownOrderIds=null;
  const statusBox=document.createElement('div');statusBox.className='admin-banner';statusBox.id='xamppStatus';
  document.querySelector('#adminView .admin-bar').insertAdjacentElement('afterend',statusBox);
  const note=t=>{statusBox.textContent=t;statusBox.classList.remove('hidden')};
  const noticeButton=document.createElement('button');noticeButton.type='button';noticeButton.className='btn';noticeButton.style.cssText='padding:8px 11px;font-size:12px;white-space:nowrap';noticeButton.textContent='🔔 Notifikasi';
  document.querySelector('.nav').appendChild(noticeButton);
  noticeButton.onclick=async()=>{
    if(!('Notification' in window))return toast('Browser ini tidak mendukung notifikasi.');
    const permission=await Notification.requestPermission();
    noticeButton.textContent=permission==='granted'?'🔔 Notifikasi aktif':'🔔 Izinkan notifikasi';
    toast(permission==='granted'?'Notifikasi browser aktif.':'Izin notifikasi belum diberikan.');
  };
  if('Notification' in window&&Notification.permission==='granted')noticeButton.textContent='🔔 Notifikasi aktif';
  function notify(title,message,view='track',orderId=''){
    if(!('Notification' in window)||Notification.permission!=='granted')return;
    const n=new Notification(title,{body:message,icon:'./images/martabak-hihu-etalase.jpeg',tag:`hihu-${view}-${orderId||Date.now()}`});
    n.onclick=()=>{window.focus();navigate(view);if(orderId){document.querySelector('#trackId').value=orderId;document.querySelector('#trackForm').requestSubmit()}};
  }
  const stockLocal=stock;
  stock=function(p){return remote&&Number.isInteger(p.availableStock)?p.availableStock:stockLocal(p)};
  sold=function(productId){const today=new Date().toDateString();return data.orders.reduce((sum,o)=>sum+(new Date(o.createdAt).toDateString()===today?(o.items||[]).reduce((n,i)=>n+(i.productId===productId?Number(i.qty):0),0):0),0)};
  save=function(){localStorage.setItem(KEY,JSON.stringify(data));};
  async function api(action,payload=null){
    const options=payload===null?{headers:{'Accept':'application/json'}}:{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':window.HIHU_XAMPP?.csrf||''},body:JSON.stringify(payload)};
    const res=await fetch(`api.php?action=${encodeURIComponent(action)}`,options);
    let value;try{value=await res.json()}catch{throw new Error('Balasan server tidak valid. Pastikan Apache dan MySQL berjalan di XAMPP.')}
    if(!res.ok)throw new Error(value?.error||'Permintaan gagal.');return value;
  }
  function fail(e){toast(e?.message||'Koneksi ke server gagal.');}
  async function pullReviews(){
    try{const r=await api('reviews');
      document.querySelector('#reviewSummary').textContent=r.count?`★ ${Number(r.average).toFixed(1)} · ${r.count} ulasan`:'Belum ada ulasan';
      document.querySelector('#reviewsList').innerHTML=r.reviews.length?r.reviews.map(x=>`<article class="panel review-card"><div class="review-stars">${'★'.repeat(x.rating)}${'☆'.repeat(5-x.rating)}</div><b>${esc(x.name)}</b><p>${esc(x.comment)}</p><small class="muted">${new Date(x.createdAt).toLocaleDateString('id-ID')}</small></article>`).join(''):'<div class="panel muted">Belum ada ulasan. Selesaikan pesanan untuk berbagi pengalaman pertama!</div>';
    }catch{document.querySelector('#reviewSummary').textContent='Ulasan belum tersedia'}
  }
  renderProducts=function(){
    localRenderProducts();
    document.querySelectorAll('#productGrid .product-card').forEach(card=>{
      const id=card.querySelector('[data-add]')?.dataset.add||'',p=data.products.find(x=>x.id===id);
      const hot=id.toLowerCase().includes('mercon')||p?.name?.toLowerCase().includes('mercon'),visual=card.querySelector('.product-visual');if(!visual)return;
      visual.classList.add('photo');const src=hot?'./images/martabak-tahu-mercon.jpeg':'./images/martabak-tahu-original.jpeg';
      visual.innerHTML=`<img class="product-photo ${hot?'mercon-photo':'original-photo'}" src="${src}" alt="${hot?'Martabak Tahu Mercon pedas':'Martabak Tahu Original'} disajikan dengan saus" loading="lazy">`;
    });
  };
  async function pull(){
    try{
      const ps=await api('products');data.products=ps;
      const me=await api('me');adminUnlocked=Boolean(me.admin);
      if(adminUnlocked){
        const nextOrders=await api('orders'),nextIds=new Set(nextOrders.map(o=>o.id));
        if(knownOrderIds)for(const order of nextOrders)if(!knownOrderIds.has(order.id))notify('Pesanan baru masuk',`${order.name} membuat pesanan ${order.id}.`,'admin');
        knownOrderIds=nextIds;data.orders=nextOrders;
      }else data.orders=[];
      remote=true;localStorage.setItem(KEY,JSON.stringify(data));
      const banner=document.querySelector('#adminContent .admin-banner');if(banner)banner.textContent='Dashboard terhubung ke database MySQL XAMPP pada server ini.';
      renderProducts();renderCart();localRenderAdmin();bindAdmin();await pullReviews();await refreshTrackedOrder();
      note('Terhubung ke MySQL XAMPP. Produk, stok, pesanan, dan status diperbarui bersama dari server ini.');
    }catch(e){remote=false;note('API belum terhubung. Nyalakan Apache dan MySQL di XAMPP, impor database.sql, lalu muat ulang.');}
  }
  showOrder=function(o){
    baseShowOrder(o);shownTrackStatus=o.status;shownReviewState=Boolean(o.reviewed);
    const host=document.querySelector('#trackResult');if(!host)return;
    let block='';
    if(o.status==='selesai'&&o.reviewed)block='<div class="panel review-form-card"><b>Terima kasih atas ulasanmu!</b><p class="muted">Ulasan pesanan ini sudah tercatat dan tampil di katalog.</p></div>';
    else if(o.status==='selesai')block=`<form id="reviewForm" class="panel review-form-card"><h3>Bagaimana pengalamanmu?</h3><p class="muted">Pesanan selesai! Bagikan ulasan untuk membantu pelanggan lain.</p><div class="form-grid"><div class="field"><label for="reviewPhone">Nomor WhatsApp saat memesan</label><input id="reviewPhone" required inputmode="tel" placeholder="Nomor yang dipakai saat checkout"></div><div class="field"><label for="reviewRating">Beri bintang</label><select id="reviewRating" required><option value="5">★★★★★ — Sangat puas</option><option value="4">★★★★☆ — Puas</option><option value="3">★★★☆☆ — Cukup</option><option value="2">★★☆☆☆ — Kurang puas</option><option value="1">★☆☆☆☆ — Tidak puas</option></select></div><div class="field"><label for="reviewComment">Ulasan</label><textarea id="reviewComment" required minlength="3" maxlength="500" placeholder="Ceritakan rasa dan pengalamanmu"></textarea></div><button class="btn" type="submit">Kirim ulasan</button></div></form>`;
    else block='<div class="panel review-form-card muted">Form ulasan akan muncul setelah status pesanan Selesai.</div>';
    host.insertAdjacentHTML('beforeend',block);
    const form=document.querySelector('#reviewForm');if(form)form.onsubmit=async e=>{e.preventDefault();try{await api('submit-review',{id:o.id,phone:document.querySelector('#reviewPhone').value,rating:Number(document.querySelector('#reviewRating').value),comment:document.querySelector('#reviewComment').value.trim()});const fresh=await api('track',{id:o.id});showOrder({...fresh,name:'Pesanan kamu',address:''});await pullReviews();toast('Terima kasih! Ulasanmu sudah tampil.')}catch(err){fail(err)}};
  };
  async function refreshTrackedOrder(){
    const input=document.querySelector('#trackId');if(!input?.value||document.querySelector('#trackView').classList.contains('hidden')||document.activeElement?.closest?.('#reviewForm'))return;
    try{const o=await api('track',{id:input.value.trim().toUpperCase()});if(o&&(o.status!==shownTrackStatus||Boolean(o.reviewed)!==shownReviewState)){
      if(shownTrackStatus&&o.status!==shownTrackStatus){const labels={diterima:'Pesanan diterima',diproses:'Pesanan sedang diproses',diantarkan:'Pesanan sedang diantarkan',selesai:'Pesanan selesai'};const message=o.status==='selesai'?'Pesananmu selesai. Buka pelacakan untuk memberi rating dan ulasan.':`Status pesananmu: ${labels[o.status]||o.status}.`;notify(labels[o.status]||'Status pesanan diperbarui',message,'track',o.id)}
      showOrder({...o,name:'Pesanan kamu',address:''})
    }}catch{}
  }
  function exportRecap(){
    if(!adminUnlocked)return toast('Masuk admin untuk mengunduh rekap.');
    const quote=v=>'"'+String(v??'').replaceAll('"','""')+'"',sep=';';
    const rows=[['REKAP PESANAN MARTABAK TAHU HIHU'],['Jumlah pesanan',data.orders.length],['Total pendapatan (Rp)',data.orders.reduce((s,o)=>s+Number(o.total||0),0)],[],['No. Pesanan','Tanggal','Nama','WhatsApp','Alamat','Rincian Pesanan','Total (Rp)','Status']];
    for(const o of data.orders)rows.push([o.id,new Date(o.createdAt).toLocaleString('id-ID'),o.name,o.phone,o.address,o.items.map(i=>`${i.name} x ${i.qty}`).join(', '),o.total,o.status]);
    const csv='\uFEFF'+rows.map(row=>row.map(quote).join(sep)).join('\r\n'),url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'})),a=document.createElement('a');
    a.href=url;a.download=`rekapan-martabak-hihu-${new Date().toISOString().slice(0,10)}.csv`;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);toast('Rekap pesanan berhasil diunduh.');
  }
  window.downloadHihuRecap=exportRecap;
  async function bindAdmin(){
    const recapButton=document.querySelector('#downloadRecap');
    if(recapButton)recapButton.onclick=exportRecap;
    const login=document.querySelector('#adminLogin');
    login.onclick=async()=>{
      if(adminUnlocked){try{await api('logout',{});adminUnlocked=false;data.orders=[];renderAdmin()}catch(e){fail(e)}return}
      const username=prompt('Nama pengguna admin:');if(username===null)return;
      const password=prompt('Kata sandi admin:');if(password===null)return;
      try{await api('login',{username,password});await pull();toast('Berhasil masuk sebagai admin.')}catch(e){fail(e)}
    };
    if(!adminUnlocked)return;
    document.querySelectorAll('#ordersBody [data-status]').forEach(s=>s.onchange=async()=>{try{await api('status',{id:s.dataset.status,status:s.value});await pull();toast('Status pesanan diperbarui.')}catch(e){fail(e)}});
    document.querySelectorAll('#ordersBody [data-delete]').forEach(b=>b.onclick=async()=>{if(!confirm(`Hapus pesanan ${b.dataset.delete}? Stok akan kembali tersedia.`))return;try{await api('delete-order',{id:b.dataset.delete});await pull();toast('Pesanan dihapus dan stok dipulihkan.')}catch(e){fail(e)}});
    document.querySelectorAll('#ordersBody [data-edit]').forEach(b=>b.onclick=()=>{
      localEditOrder(b.dataset.edit);const saveEdit=document.querySelector('#saveEdit');if(!saveEdit)return;
      saveEdit.onclick=async()=>{const o=data.orders.find(x=>x.id===b.dataset.edit),items=[...document.querySelectorAll('[data-qty]')].map(i=>({productId:i.dataset.qty,qty:Number(i.value)})).filter(i=>i.qty>0);
        try{await api('edit-order',{id:o.id,name:document.querySelector('#editName').value.trim(),phone:document.querySelector('#editPhone').value.trim(),address:document.querySelector('#editAddress').value.trim(),items});closeModal();await pull();toast('Pesanan diperbarui.')}catch(e){fail(e)}
      };
    });
    document.querySelector('#addProduct').onclick=async()=>{const name=prompt('Nama menu:');if(!name?.trim())return;const price=Number(prompt('Harga per porsi (rupiah):','5000'));if(!Number.isInteger(price)||price<1)return toast('Harga tidak valid.');try{await api('add-product',{name:name.trim(),price});await pull();toast('Menu ditambahkan dengan stok awal 10 porsi.')}catch(e){fail(e)}};
    document.querySelectorAll('#productsAdmin [data-price]').forEach(i=>i.onchange=async()=>{const p=data.products.find(x=>x.id===i.dataset.price),n=Number(i.value);if(!Number.isInteger(n)||n<1){toast('Harga tidak valid.');return pull()}try{await api('update-product',{id:p.id,price:n});await pull()}catch(e){fail(e)}});
    document.querySelectorAll('#productsAdmin [data-stock]').forEach(i=>i.onchange=async()=>{const p=data.products.find(x=>x.id===i.dataset.stock),n=Number(i.value);if(!Number.isInteger(n)||n<sold(p.id)){toast('Stok awal tidak boleh kurang dari jumlah yang sudah dipesan.');return pull()}try{await api('update-product',{id:p.id,initialStock:n});await pull()}catch(e){fail(e)}});
    document.querySelectorAll('#productsAdmin [data-product-delete]').forEach(b=>b.onclick=async()=>{if(!confirm('Hapus menu ini?'))return;try{await api('delete-product',{id:b.dataset.productDelete});await pull();toast('Menu dihapus.')}catch(e){fail(e)}});
  }
  renderAdmin=function(){localRenderAdmin();bindAdmin()};
  document.querySelector('#checkoutForm').onsubmit=async e=>{
    e.preventDefault();const entries=Object.entries(cart).filter(([,q])=>q>0);if(!entries.length)return toast('Pilih menu terlebih dahulu.');
    try{const o=await api('place-order',{name:document.querySelector('#customerName').value.trim(),phone:document.querySelector('#customerPhone').value.trim(),address:document.querySelector('#customerAddress').value.trim(),items:entries.map(([productId,qty])=>({productId,qty}))});
      cart={};e.target.reset();document.querySelector('#trackId').value=o.id;navigate('track');showOrder({...o,address:''});await pull();toast('Pesanan tersimpan dan stok diperbarui.');
    }catch(err){fail(err);await pull()}
  };
  document.querySelector('#trackForm').onsubmit=async e=>{e.preventDefault();const id=document.querySelector('#trackId').value.trim().toUpperCase();try{const o=await api('track',{id});showOrder({...o,name:'Pesanan kamu',address:''})}catch(err){fail(err)}};
  pull();pullReviews();setInterval(()=>{const active=document.activeElement,editing=active&&active.matches('input,textarea,select,[contenteditable="true"]');if(!editing&&!document.querySelector('#modalRoot').innerHTML){pull();pullReviews();refreshTrackedOrder()}},6000);
})();
