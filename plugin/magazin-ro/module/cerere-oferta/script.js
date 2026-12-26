(function(){
	const ia=()=>(M.pastreaza('oferta')||[]).filter(x=>x&&x.p>0&&x.q>0),tine=l=>{M.pastreaza('oferta',l);arata()};
	function adauga(p,q){const l=ia(),x=l.find(y=>y.p===p);if(x)x.q=Math.min(99999,x.q+q);else l.push({p,q});tine(l)}
	/* Cat timp ai o lista, produsul nou se adauga la ea: datele le scrii o singura data, in pagina cererii. */
	function arata(){const n=ia().length;document.querySelectorAll('.mro-cerere-bara').forEach(b=>{b.querySelector('b').textContent=n;b.hidden=!n});
		document.querySelectorAll('form.mro-oferta [name=varianta]').forEach(i=>{const f=i.form;f.querySelector('.mro-oferta__date').hidden=!!n;f.querySelector('.mro-oferta__lista').hidden=!n;f.querySelectorAll('.mro-oferta__date input,.mro-oferta__date textarea,.mro-oferta__date button').forEach(x=>{x.disabled=!!n})})}
	M.varianta((f,v)=>M.langa(f,'form.mro-oferta [name=varianta]').forEach(i=>{i.value=v?v.variation_id:''}));
	const lipseste=f=>{if(!('variante' in f.dataset)||f.elements.varianta.value)return false;M.mesaj(f.querySelector('.mro-mesaj'),M.t('Alege întâi varianta produsului, mai sus.'),true);return true};
	document.addEventListener('submit',e=>{const f=e.target;if(!f.matches||!f.matches('form.mro-oferta')||!f.elements.varianta)return;if(ia().length||lipseste(f)){e.preventDefault();e.stopImmediatePropagation()}},true);
	M.pe('click','[data-mro-la-cerere]',(e,b)=>{const f=b.form;if(lipseste(f))return;const q=Math.max(1,parseInt(f.elements.cantitate.value,10)||1);adauga(+f.elements.varianta.value||+f.elements.produs.value,q);M.mesaj(f.querySelector('.mro-mesaj'),M.t('L-am adăugat la cerere.'))});
	M.pe('click','[data-mro-cere-cosul]',async(e,b)=>{b.disabled=true;try{const r=await M.cere('oferta_cos');const l=ia().filter(x=>!r.linii.some(y=>y.p===x.p));tine(l.concat(r.linii));location.href=M.cerere}catch(x){b.disabled=false;M.mesaj(b.parentNode.querySelector('.mro-mesaj'),x.message,true)}});
	M.pe('click','[data-mro-accept]',async(e,b)=>{const m=b.closest('.mro-oferta-pag').querySelector('.mro-mesaj');b.disabled=true;M.mesaj(m,'');try{location.href=(await M.cere('oferta_accept',{oferta:b.dataset.mroAccept})).url}catch(x){M.mesaj(m,x.message,true);b.disabled=false}});
	/* Pagina cererii */
	async function pagina(){const p=document.querySelector('.mro-cerere');if(!p)return;const c=p.querySelector('.mro-cerere__lista'),f=p.querySelector('form'),l=ia(),gol=x=>{p.querySelector('.mro-cerere__gol').hidden=!x;f.hidden=x;if(x)c.innerHTML=''};if(!l.length)return gol(true);
		try{const r=await M.cere('oferta_lista',{linii:JSON.stringify(l)});tine(r.linii);c.innerHTML=r.html;f.elements.linii.value=JSON.stringify(r.linii);gol(!r.linii.length)}catch(x){c.textContent=x.message}}
	const scrie=()=>{const f=document.querySelector('.mro-cerere form');if(f)f.elements.linii.value=JSON.stringify(ia())};
	M.pe('click','.mro-cerere [data-scoate]',(e,b)=>{const p=+b.closest('li').dataset.p;tine(ia().filter(x=>x.p!==p));pagina()});
	M.pe('change','.mro-cerere li input',(e,i)=>{const p=+i.closest('li').dataset.p,q=Math.min(99999,Math.max(1,parseInt(i.value,10)||1));i.value=q;tine(ia().map(x=>x.p===p?{p,q}:x));scrie()});
	document.addEventListener('mro:trimis',e=>{const p=e.target.closest('.mro-cerere');if(!p)return;tine([]);const g=p.querySelector('.mro-cerere__gata');g.textContent=e.detail.mesaj;g.hidden=false;p.querySelector('.mro-cerere__lista').innerHTML='';p.querySelector('form').hidden=true});
	M.gata(()=>{arata();pagina()});window.addEventListener('pageshow',e=>{if(e.persisted){arata();pagina()}});window.addEventListener('storage',e=>{if(e.key==='mro_oferta')arata()});
})();
