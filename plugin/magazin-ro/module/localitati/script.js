/* Localitatea se alege din lista judetului: apare cum scrii, cu sau fara diacritice, iar codul postal se completeaza singur. Campul ramane un camp obisnuit, deci se poate scrie si altceva. */
(function(){
	if(!M.localitati)return;const $=window.jQuery,liste={},el=i=>document.getElementById(i),
	cheie=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim(),lipit=s=>s.replace(/ /g,''),
	fel=/^(?:municipiul|mun|orasul|oras|comuna|com|satul|sat) (?=.)/,dia=s=>cheie(s)!==s.toLowerCase().replace(/[^\p{L}\d]+/gu,' ').trim(),
	ia=j=>liste[j]||(liste[j]=fetch(M.ajax.replace('%%','localitati')+'&v='+M.localitati+'&judet='+encodeURIComponent(j)).then(r=>r.json()).then(r=>(r.data||[]).map(x=>({n:x[0],c:x[1],o:x[2],k:cheie(x[0])}))).catch(()=>{delete liste[j];return[]})),
	gaseste=(l,q)=>{if(!q)return l.filter(x=>x.o).slice(0,8);const r=[[],[],[]],s=lipit(q);for(const x of l){const i=x.k.startsWith(q)||lipit(x.k).startsWith(s)?0:(' '+x.k).includes(' '+q)?1:q.length>2&&x.k.includes(q)?2:-1;if(i>=0)r[i].push(x)}return r.flat().slice(0,8)},
	exact=(l,v)=>{const q=cheie(v),f=q.replace(fel,'');let g=l.filter(x=>x.k===q);if(!g.length)g=l.filter(x=>x.k===f||lipit(x.k)===lipit(q));return g.length===1?g[0]:null};
	const leaga=function(t){
		const o=el(t+'_city'),cutie=o&&o.closest('.woocommerce-input-wrapper,.form-row');if(!o||o.tagName!=='INPUT'||!cutie)return;
		const judet=()=>(el(t+'_country')||{value:'RO'}).value==='RO'?(el(t+'_state')||{}).value||'':'',cod=el(t+'_postcode'),lista=document.createElement('ul'),stire=document.createElement('span');let l=[],vad=[],ales=-1,din=null;
		lista.id='mro-loc-'+t;lista.className='mro-loc';lista.hidden=true;lista.setAttribute('role','listbox');lista.setAttribute('aria-label',M.t('Localități'));stire.className='mro-ascuns';stire.setAttribute('role','status');cutie.classList.add('mro-loc-camp');cutie.append(lista,stire);
		for(const[k,v]of Object.entries({role:'combobox','aria-autocomplete':'list','aria-expanded':'false','aria-controls':lista.id,spellcheck:'false',autocorrect:'off'}))o.setAttribute(k,v);
		const inchide=()=>{lista.hidden=true;ales=-1;o.setAttribute('aria-expanded','false');o.removeAttribute('aria-activedescendant')},
		arata=()=>{vad=gaseste(l,cheie(o.value));if(!vad.length){inchide();stire.textContent=l.length&&o.value.trim()?M.t('Nicio localitate cu numele acesta în listă'):'';return}
			ales=-1;o.removeAttribute('aria-activedescendant');lista.replaceChildren(...vad.map((x,i)=>{const e=document.createElement('li'),m=x.n.match(/^(.*?) \((.*)\)$/);e.id=lista.id+'-'+i;e.setAttribute('role','option');e.setAttribute('aria-selected','false');e.append(m?m[1]:x.n);if(m){const s=document.createElement('small');s.textContent=', com. '+m[2];e.append(s)}return e}));
			lista.hidden=false;lista.scrollTop=0;o.setAttribute('aria-expanded','true');stire.textContent=vad.length===1?M.t('O localitate'):M.t('{n1} localități',{n1:vad.length})},
		muta=n=>{ales=(n+vad.length)%vad.length;[...lista.children].forEach((e,i)=>e.setAttribute('aria-selected',String(i===ales)));const e=lista.children[ales];o.setAttribute('aria-activedescendant',e.id);e.scrollIntoView({block:'nearest'})},
		scrieCod=c=>{if(cod&&cod.value!==c){cod.value=c;cod.dispatchEvent(new Event('change',{bubbles:true}))}},
		// „din” e localitatea recunoscuta ultima data. Codul postal e al ei, deci se schimba odata cu ea; cel scris inainte de a alege localitatea ramane.
		pune=x=>{const n=x||(o.value.trim()?{k:cheie(o.value),c:'',o:0}:null);if(n?din&&n.k===din.k:!din)return;if(din||!cod||!cod.value.trim())scrieCod(n?n.c:'');din=n},
		alege=x=>{o.value=x.n;inchide();pune(x);o.dispatchEvent(new Event('change',{bubbles:true}));if($&&o.closest('form.checkout'))$(document.body).trigger('update_checkout')},
		potriveste=()=>{const x=exact(l,o.value);if(x&&(dia(x.n)||!dia(o.value)))o.value=x.n;pune(x)},
		incarca=async()=>{const j=judet();const n=j?await ia(j):[];if(j===judet())l=n;return j===judet()};
		o.addEventListener('focus',async()=>{if(await incarca()&&document.activeElement===o&&!exact(l,o.value))arata()});
		o.addEventListener('input',async()=>{await incarca();if(document.activeElement===o)arata()});
		o.addEventListener('blur',inchide);
		o.addEventListener('keydown',e=>{
			if(e.key==='Escape'&&!lista.hidden){e.preventDefault();return inchide()}
			if(e.key==='ArrowDown'||e.key==='ArrowUp'){if(lista.hidden)arata();if(!vad.length||lista.hidden)return;e.preventDefault();return muta(ales<0&&e.key==='ArrowUp'?-1:ales+(e.key==='ArrowDown'?1:-1))}
			if(e.key==='Enter'&&!lista.hidden&&(ales>=0||o.value.trim())){e.preventDefault();alege(vad[Math.max(0,ales)])}
		});
		lista.addEventListener('pointerdown',e=>e.preventDefault());lista.addEventListener('mousedown',e=>e.preventDefault());
		lista.addEventListener('click',e=>{const i=[...lista.children].indexOf(e.target.closest('li'));if(i>=0)alege(vad[i])});
		// Alt judet: o localitate aleasa din lista celui dinainte nu mai are ce cauta aici, decat daca exista si in el.
		const schimbat=async()=>{if(await incarca())potriveste()},alt=async()=>{const x=din,v=o.value;if(!await incarca()||o.value!==v)return;if(x&&x.o!==0&&cheie(v)===x.k&&!exact(l,v)){o.value='';pune(null);if($&&o.closest('form.checkout'))$(document.body).trigger('update_checkout')}else potriveste()};
		if($)$(document.body).on('change','#'+t+'_city',schimbat).on('change','#'+t+'_state',alt);else{M.pe('change','#'+t+'_city',schimbat);M.pe('change','#'+t+'_state',alt)}
		// Adresa venita din cont sau completata de browser: codul ei e al localitatii ei.
		incarca().then(()=>{if(!din&&o.value.trim())din=exact(l,o.value)||{k:cheie(o.value),c:'',o:0}});
	};
	M.gata(()=>['billing','shipping'].forEach(leaga));
})();
