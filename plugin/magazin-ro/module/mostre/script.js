(function(){
	const sel=g=>g.nextElementSibling.querySelector('select');
	const variante=f=>{if(f.mroVariante===undefined){try{f.mroVariante=JSON.parse(f.dataset.product_variations)||[]}catch(e){f.mroVariante=[]}}return f.mroVariante};
	// O valoare e epuizata cand toate variantele ei, la celelalte alegeri facute deja, sunt fara stoc.
	const epuizat=(f,s,val)=>{const ales=[...f.querySelectorAll('.variations select')].map(x=>[x.name,x===s?val:x.value]);const l=variante(f).filter(v=>ales.every(([n,a])=>!a||!v.attributes[n]||v.attributes[n]===a));return l.length>0&&l.every(v=>!v.is_in_stock)};
	const arata=()=>document.querySelectorAll('.mro-mostre').forEach(g=>{const s=sel(g),f=g.closest('form');if(!s||!f)return;const o=[...s.options].filter(x=>x.value&&!x.disabled).map(x=>x.value);const b=[...g.querySelectorAll('.mro-mostra')];b.forEach((x,i)=>{const da=x.dataset.val===s.value,lipsa=!o.includes(x.dataset.val),gol=!lipsa&&epuizat(f,s,x.dataset.val);x.setAttribute('aria-checked',da);x.tabIndex=da||(!s.value&&!i)?0:-1;x.classList.toggle('mro-mostra--lipsa',lipsa);
		if(x.classList.toggle('mro-mostra--epuizat',gol)!==!!x.querySelector('.mro-ascuns')){if(gol)x.insertAdjacentHTML('beforeend','<span class="mro-ascuns"> (epuizat)</span>');else x.querySelector('.mro-ascuns').remove();x.title=x.firstElementChild.textContent+(gol?' – epuizat':'')}})});
	const pune=(g,v)=>{const s=sel(g);s.value=v;s.dispatchEvent(new Event('change',{bubbles:true}));if(window.jQuery)jQuery(s).trigger('change')};
	M.pe('click','.mro-mostra',(e,b)=>{const g=b.parentNode;if(b.classList.contains('mro-mostra--lipsa')&&window.jQuery)jQuery(b.closest('form')).find('.reset_variations').trigger('click');pune(g,b.getAttribute('aria-checked')==='true'?'':b.dataset.val);arata()});
	M.pe('keydown','.mro-mostra',(e,b)=>{const d={ArrowRight:1,ArrowDown:1,ArrowLeft:-1,ArrowUp:-1}[e.key];if(!d)return;e.preventDefault();const l=[...b.parentNode.children],n=l[(l.indexOf(b)+d+l.length)%l.length];pune(b.parentNode,n.dataset.val);arata();n.focus()});
	M.gata(()=>{arata();if(window.jQuery)jQuery(document.body).on('woocommerce_update_variation_values reset_data found_variation','.variations_form',()=>setTimeout(arata,0))});
	document.addEventListener('mro:continut',arata);
})();
