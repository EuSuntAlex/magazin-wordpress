/* Ajutor comun pentru scripturile modulelor. */
(function(M){
/* Un text in limba paginii. {n1} si {1} tin locul valorilor: M.t('{n1} poze',{n1:3}). Traducerile vin de la functia „Mai multe limbi”. */
M.t=function(t,x){t=M.texte&&M.texte[t]||t;for(const k in x||{})t=t.replace('{'+k+'}',x[k]);return t};
M.cere=async function(nume,date,reincerc){
	const b=date instanceof FormData?date:new URLSearchParams(date||{});b.set('jeton',M.jeton);
	const r=await fetch(M.ajax.replace('%%',nume),{method:'POST',body:b,credentials:'same-origin'});
	let j;try{j=await r.json()}catch(e){throw new Error(M.t('Nu am putut face legătura cu magazinul. Încearcă din nou.'))}
	if(!j.success){
		if(j.data&&j.data.cod==='jeton'&&!reincerc){const n=await fetch(M.ajax.replace('%%','jeton'),{credentials:'same-origin'});M.jeton=(await n.json()).data;return M.cere(nume,date,true)}
		throw new Error((j.data&&j.data.mesaj)||M.t('Ceva nu a mers. Încearcă din nou.'))
	}
	return j.data;
};
M.pe=function(ev,sel,f){document.addEventListener(ev,function(e){const t=e.target.closest&&e.target.closest(sel);if(t)f(e,t)})};
M.gata=function(f){document.readyState==='loading'?document.addEventListener('DOMContentLoaded',f):f()};
M.mesaj=function(el,text,rau){if(!el)return;el.textContent=text;el.dataset.tip=rau?'rau':'bun';el.hidden=!text};
M.fereastra=function(html,eticheta){
	const d=document.createElement('dialog');d.className='mro-fereastra';d.setAttribute('aria-label',eticheta||'');
	d.innerHTML='<button type="button" class="mro-rotund mro-fereastra__inchide" aria-label="'+M.t('Închide')+'"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button><div class="mro-fereastra__corp"></div>';
	d.lastElementChild.innerHTML=html;document.body.append(d);
	d.addEventListener('click',e=>{if(e.target===d||e.target.closest('.mro-fereastra__inchide'))d.close()});
	d.addEventListener('close',()=>d.remove());d.showModal();return d;
};
M.pastreaza=function(k,v){try{if(v===undefined)return JSON.parse(localStorage.getItem('mro_'+k));localStorage.setItem('mro_'+k,JSON.stringify(v))}catch(e){return null}};
M.numar=function(n){document.querySelectorAll('.mro-cos-nr').forEach(e=>{e.textContent=n;e.dataset.nr=n})};
/* pagina poate veni din cache: numarul din cos se cere separat */
M.gata(async function(){if(/woocommerce_items_in_cart=1/.test(document.cookie)){try{M.numar(await M.cere('cos_nr'))}catch(e){}}});
/* f(formular, varianta) cand clientul alege o varianta, f(formular, null) cand sterge alegerea. Merge si in vizualizarea rapida. */
M.varianta=function(f){M.gata(function(){if(window.jQuery)jQuery(document.body).on('found_variation reset_data','.variations_form',function(e,v){f(this,e.type==='reset_data'?null:v)})})};
/* Ce se afla pe aceeasi pagina de produs (sau in aceeasi fereastra) cu elementul dat. */
M.langa=function(el,sel){return[...(el.closest('dialog,main')||document).querySelectorAll(sel)]};
/* O suma in lei, scrisa in moneda paginii. x are data-moneda, data-curs si data-zecimale, puse de mro_valuta_atribute(). */
M.bani=function(lei,x){return(lei/x.curs).toLocaleString('ro-RO',{minimumFractionDigits:+x.zecimale,maximumFractionDigits:+x.zecimale})+' '+x.moneda};
M.cosSchimbat=function(){if(M.deschideCos)M.deschideCos();else M.cere('cos_nr').then(M.numar)};
M.pe('click','.mro-anunt button',(e,b)=>{const a=b.closest('.mro-anunt');a.hidden=true;M.pastreaza('anunt',a.dataset.cheie)});
// Anuntul pleaca in sus odata cu pagina, iar antetul lipit ramane doar cu meniul. Tema scade din pozitia antetului inaltimea scrisa aici.
M.gata(()=>{const a=document.querySelector('.mro-anunt');if(a&&window.ResizeObserver)new ResizeObserver(()=>document.documentElement.style.setProperty('--mro-anunt',a.offsetHeight+'px')).observe(a)});
/* Formular simplu: <form data-mro-trimite="nume_actiune"> cu un <p class="mro-mesaj"> */
M.pe('submit','form[data-mro-trimite]',async function(e,f){
	e.preventDefault();const b=f.querySelector('[type=submit]'),m=f.querySelector('.mro-mesaj');b.disabled=true;M.mesaj(m,'');
	try{const r=await M.cere(f.dataset.mroTrimite,new FormData(f));M.mesaj(m,r.mesaj||M.t('Gata.'));f.reset();f.dispatchEvent(new CustomEvent('mro:trimis',{bubbles:true,detail:r}))}
	catch(x){M.mesaj(m,x.message,true)}b.disabled=false;
});
})(window.MRO=window.MRO||{});

// In cos, cantitatea se actualizeaza singura, din − si + sau scrisa; butonul „Actualizeaza” ramane pentru cine nu are JavaScript.
window.MRO&&window.MRO.gata(function(){
	const F='.woocommerce-cart-form';if(!document.querySelector(F)||!window.jQuery)return;document.body.classList.add('js-actualizare');let t,ultim;
	const stare=()=>document.querySelectorAll(F+' .quantity').forEach(q=>{const i=q.querySelector('.qty');q.querySelectorAll('[data-pas]').forEach(b=>{b.hidden=i.type==='hidden'||i.readOnly;b.disabled=b.dataset.pas<0?+i.value<=Math.max(1,+i.min):!!i.max&&+i.value>=+i.max})});
	stare();
	window.MRO.pe('click',F+' [data-pas]',(e,b)=>{const i=b.parentNode.querySelector('.qty');b.dataset.pas<0?i.stepDown():i.stepUp();ultim=[i.name,b.dataset.pas];stare();i.dispatchEvent(new Event('change',{bubbles:true}))});
	document.addEventListener('change',e=>{if(!e.target.matches(F+' .qty'))return;clearTimeout(t);t=setTimeout(()=>{const b=document.querySelector('[name=update_cart]');if(b){b.disabled=false;b.click()}},500)});
	// Formularul vine din nou de pe server: butonul apasat isi pastreaza locul la tastatura.
	const stire=document.createElement('p');stire.className='mro-ascuns';stire.setAttribute('role','status');document.body.append(stire);
	jQuery(document.body).on('updated_wc_div',()=>{stare();const s=document.querySelector('.order-total .amount');stire.textContent=s?window.MRO.t('Coș actualizat. Total: {1}',{1:s.textContent}):'';if(!ultim)return;const i=document.querySelector(`${F} .qty[name="${ultim[0]}"]`),b=i&&i.parentNode.querySelector(`[data-pas="${ultim[1]}"]`);ultim=null;if(b)(b.disabled?i:b).focus({preventScroll:true})});
});

// Lista cu limbi si monede din antet se inchide cand apesi in alta parte sau pe Escape.
(function(){
	const inchide=(e,tot)=>document.querySelectorAll('.mro-alege[open]').forEach(d=>{if(tot||!d.contains(e.target)){d.open=false;if(tot)d.firstElementChild.focus()}});
	document.addEventListener('click',e=>inchide(e));document.addEventListener('keydown',e=>{if(e.key==='Escape')inchide(e,true)});
})();
