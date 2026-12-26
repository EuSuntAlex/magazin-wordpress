/* Lista de FANbox-uri de la comanda: cele din localitatea clientului sunt primele, iar cautarea merge dupa localitate, strada sau nume, cu sau fara diacritice. */
const $=window.jQuery,liste={},el=i=>document.getElementById(i),cheie=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim(),
	ia=j=>liste[j]||(liste[j]=M.cere('fanbox_lista',{judet:j}).catch(e=>{delete liste[j];throw e})),
	camp=n=>{const alta=el('ship-to-different-address-checkbox');return el((alta&&alta.checked?'shipping_':'billing_')+n)};
M.pe('click','[data-mro-fanbox]',function(){
	const d=M.fereastra('<h2></h2><div class="mro-rand"><label class="mro-fanbox__judet"><span></span><select class="mro-camp"></select></label><label class="mro-fanbox__cauta"><span></span><input type="search" class="mro-camp" autocomplete="off"></label></div><p class="mro-mesaj" role="status"></p><ul class="mro-fanbox__lista"></ul><button type="button" class="mro-buton mro-buton--contur" data-mai hidden></button>',M.t('Alege FANbox-ul')),
		q=s=>d.querySelector(s),jud=q('select'),caut=q('input'),stire=q('.mro-mesaj'),ul=q('ul'),mai=q('[data-mai]'),sursa=camp('state');let l=[],cate=30;
	q('h2').textContent=M.t('Alege FANbox-ul');q('.mro-fanbox__judet span').textContent=M.t('Județul');q('.mro-fanbox__cauta span').textContent=M.t('Localitatea, strada sau numele');mai.textContent=M.t('Arată mai multe');
	if(sursa&&sursa.options)for(const o of sursa.options)if(o.value)jud.add(new Option(o.text,o.value));jud.value=sursa?sursa.value:'';if(!jud.value)jud.selectedIndex=0;
	const oras=camp('city');let aproape=cheie(oras?oras.value:'');
	const arata=()=>{
		const c=cheie(caut.value).split(' ').filter(Boolean),v=l.filter(x=>c.every(p=>x.k.includes(p))),aici=x=>aproape&&cheie(x[2])===aproape?0:1;if(!c.length)v.sort((a,b)=>aici(a)-aici(b));
		ul.replaceChildren(...v.slice(0,cate).map(x=>{const li=document.createElement('li'),b=document.createElement('button'),n=document.createElement('strong'),a=document.createElement('span');b.type='button';b.dataset.id=x[0];b.className='notranslate';n.textContent=x[1];a.textContent=[x[3],x[2]].filter(Boolean).join(', ');b.append(n,a);if(x[4]){const r=document.createElement('small');r.textContent=x[4];b.append(r)}li.append(b);return li}));
		mai.hidden=v.length<=cate;M.mesaj(stire,!v.length?(l.length?M.t('Niciun FANbox nu se potrivește. Încearcă doar localitatea.'):M.t('Nu e niciun FANbox în județul acesta. Alege altul.')):v.length===1?M.t('Un FANbox'):v.length%100>0&&v.length%100<20?M.t('{n1} FANbox-uri',{n1:v.length}):M.t('{n1} de FANbox-uri',{n1:v.length}));
	};
	const incarca=async()=>{const j=jud.value;ul.replaceChildren();mai.hidden=true;M.mesaj(stire,M.t('Se încarcă lista…'));try{const r=await ia(j);if(j!==jud.value)return;l=r.map(x=>(x.k=cheie(x.slice(1,5).join(' ')),x));cate=30;arata()}catch(e){if(j===jud.value)M.mesaj(stire,e.message,true)}};
	jud.addEventListener('change',()=>{caut.value='';if(!sursa||jud.value!==sursa.value)aproape='';incarca()});caut.addEventListener('input',()=>{cate=30;arata()});mai.addEventListener('click',()=>{const n=cate;cate+=30;arata();const b=ul.children[n];if(b)b.firstElementChild.focus()});
	ul.addEventListener('click',async e=>{
		const b=e.target.closest('button');if(!b||b.disabled)return;b.disabled=true;
		try{await M.cere('fanbox_alege',{id:b.dataset.id});d.close();if($){$(document.body).one('updated_checkout',()=>{const n=document.querySelector('[data-mro-fanbox]');if(n)n.focus()}).trigger('update_checkout')}}catch(x){b.disabled=false;M.mesaj(stire,x.message,true);stire.scrollIntoView({block:'nearest'})}
	});
	incarca();caut.focus();
});
