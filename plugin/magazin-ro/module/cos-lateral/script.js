(function(){
	const d=()=>document.querySelector('dialog.mro-lateral');
	async function umple(date){const x=d();if(!x)return;x.setAttribute('aria-busy','true');
		try{const r=await M.cere('cos',date);x.firstElementChild.innerHTML=r.html;M.numar(r.nr)}catch(e){x.firstElementChild.innerHTML='<p class="mro-mesaj" data-tip="rau"></p>';x.querySelector('p').textContent=e.message}
		x.removeAttribute('aria-busy')}
	M.deschideCos=async function(){const x=d();if(!x){location.href=M.cos;return}await umple();if(!x.open)x.showModal()};
	M.pe('click','[data-mro-cos]',function(e){if(e.metaKey||e.ctrlKey||!d())return;e.preventDefault();M.deschideCos()});
	document.addEventListener('click',function(e){const x=d();if(!x)return;if(e.target===x||e.target.closest('.mro-lateral [data-inchide]'))return x.close();const b=e.target.closest('.mro-lateral [data-cheie]');if(b)umple({cheie:b.dataset.cheie,cant:b.dataset.cant})});
	/* pagina de produs: trimite formularul normal, in fundal, ca sa mearga orice alt plugin legat de el */
	document.addEventListener('submit',async function(e){
		const f=e.target;if(!f.matches('form.cart')||!d()||f.closest('.product-type-external')||e.defaultPrevented)return;
		const b=e.submitter||f.querySelector('.single_add_to_cart_button');if(b&&b.classList.contains('disabled'))return;
		if(b&&b.dataset.mroDirect!==undefined)return;e.preventDefault();
		const date=new FormData(f);if(b&&b.name)date.set(b.name,b.value);if(b)b.classList.add('loading');
		try{await fetch(f.getAttribute('action')||location.href,{method:'POST',body:date,credentials:'same-origin'});document.dispatchEvent(new CustomEvent('mro:adaugat',{detail:{formular:f}}));await M.deschideCos()}catch(x){f.submit()}
		if(b)b.classList.remove('loading');
	});
	/* butonul din grila (AJAX nativ WooCommerce sau butonul pe blocuri) */
	if(window.jQuery)jQuery(document.body).on('added_to_cart',()=>M.deschideCos());
	document.body.addEventListener('wc-blocks_added_to_cart',()=>M.deschideCos());
})();
