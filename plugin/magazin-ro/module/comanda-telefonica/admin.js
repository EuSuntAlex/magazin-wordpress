/* Caseta „Livrare și plată”: cere preturile din nou cand se schimba produsele, adresa sau alegerea. */
(function($){
	const c=document.querySelector('[data-mro-tel]');if(!c||!$)return;const f=c.closest('form'),o=c.querySelector('[data-optiuni]'),eb=c.querySelector('[data-easybox]'),ascuns=c.querySelector('[name="mro_tel[easybox]"]'),nume=c.querySelector('[data-nume]'),nou=c.dataset.nou==='1';let nr=0,t,punem=false,manual=!nou;
	const v=k=>{const e=f.querySelector('[name="'+k+'"]');return e?e.value:''},ales=n=>{const e=o.querySelector('[name="mro_tel['+n+']"]:checked');return e?e.value:null};
	/* La o comanda noua, starea merge dupa plata, pana o alege omul: rambursul se pregateste, transferul se asteapta. */
	const stare=()=>{const p=ales('plata');if(manual||!p)return;punem=true;$('#order_status').val(p==='cod'?'wc-processing':(p==='bacs'?'wc-on-hold':'wc-pending')).trigger('change');punem=false};
	const punct=()=>o.querySelector('[name="mro_tel[punct]"]');
	const arata=()=>{eb.hidden=!/:LN$/.test(ales('livrare')||'');stare()};
	async function cere(){
		const n=++nr,d=new FormData();d.append('comanda',c.dataset.comanda);d.append('jeton',c.dataset.jeton);for(const k of ['livrare','plata']){const x=ales(k);if(x!==null)d.append(k,x)}const p=punct();if(p)d.append('punct',p.value);
		for(const a of ['billing','shipping'])for(const k of ['country','state','city','postcode','address_1'])d.append(a+'_'+k,v('_'+a+'_'+k));
		o.setAttribute('aria-busy','true');
		try{const r=await(await fetch(c.dataset.url,{method:'POST',body:d,credentials:'same-origin'})).json();if(n!==nr)return;if(r.success){o.innerHTML=r.data.html;arata()}else o.innerHTML='<p>'+(r.data&&r.data.mesaj||'Prețurile nu s-au putut calcula. Reîncarcă pagina.')+'</p>'}
		catch(e){if(n===nr)o.insertAdjacentHTML('beforeend','<p>Nu am putut calcula prețurile. Verifică internetul.</p>')}finally{if(n===nr)o.removeAttribute('aria-busy')}
	}
	const curand=()=>{clearTimeout(t);t=setTimeout(cere,300)};
	$(f).on('change','input,select',function(){if(this.id==='order_status'){if(!punem)manual=true}else if(/^_(billing|shipping)_(country|state|city|postcode)$/.test(this.name)||(o.contains(this))){if(o.contains(this))arata();curand()}});
	const p=document.querySelector('#woocommerce-order-items .inside');if(p)new MutationObserver(curand).observe(p,{childList:true});
	c.querySelector('[data-harta]').addEventListener('click',()=>{
		const L=window.LockerPlugin;if(!L){nume.textContent='Harta Sameday nu s-a încărcat. Verifică internetul și reîncarcă pagina.';return}
		const x={clientId:'b8cb2ee3-41b9-4c3d-aafe-1527b453d65e',apiUsername:c.dataset.utilizator,city:v('_shipping_city')||v('_billing_city'),countryCode:c.dataset.tara,langCode:c.dataset.tara.toLowerCase()};
		L.init(x);if(L.options&&(L.options.countryCode!==x.countryCode||L.options.city!==x.city))L.reinitializePlugin(x);const h=L.getInstance();h.open();h.subscribe(l=>{h.close();ascuns.value=JSON.stringify(l);nume.textContent=l.name+', '+l.address;eb.removeAttribute('data-lipsa')});
	});
	/* Creionul de langa „Facturare” e usor de ratat. */
	c.addEventListener('click',e=>{if(!e.target.closest('[data-adresa]'))return;const n=document.getElementById('_billing_first_name');if(n&&!n.offsetParent)$(n).closest('.order_data_column').find('a.edit_address').first().trigger('click');if(n){n.scrollIntoView({block:'center'});n.focus()}});
	/* Fara easybox sau alt punct ales nu pleaca: altfel comanda s-ar salva cu livrarea veche. */
	f.addEventListener('submit',e=>{const p=punct();if(p&&!p.value){e.preventDefault();e.stopImmediatePropagation();p.closest('p').setAttribute('data-lipsa','');p.scrollIntoView({block:'center'});p.focus();return}if(eb.hidden||ascuns.value)return;e.preventDefault();e.stopImmediatePropagation();eb.setAttribute('data-lipsa','');nume.textContent='alege-l pe hartă înainte să salvezi';eb.scrollIntoView({block:'center'});c.querySelector('[data-harta]').focus()},true);
	arata();
})(window.jQuery);
