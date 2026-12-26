/* Pretul cu tot cu ce a completat clientul, si poza verificata inainte sa plece: o poza prea mica sau prea mare se afla pe loc, nu dupa ce se incarca. */
(function(){
	const plus=b=>[...b.querySelectorAll('.mro-pers__camp')].reduce((s,c)=>{const e=c.querySelector('input,select,textarea');if(e.tagName==='SELECT')return s+ +(e.selectedOptions[0]?.dataset.plus||0);return(e.type==='file'?e.files.length:e.value.trim())?s+ +c.dataset.plus:s},0);
	const arata=b=>{const x=plus(b),t=b.querySelector('.mro-pers__total'),f=b.closest('form'),q=f&&f.querySelector('.qty');t.hidden=!x||!+b.dataset.pret;t.lastElementChild.textContent=M.bani(+b.dataset.pret+x,b.dataset);b.querySelector('[data-mai-multe]').hidden=!q||+q.value<2;document.dispatchEvent(new CustomEvent('mro:personalizat',{detail:{bloc:b,plus:x}}))};
	const poza=async e=>{const c=e.closest('.mro-pers__camp'),v=c.querySelector('.mro-pers__poza'),f=e.files[0];let rau='';v.hidden=true;v.textContent='';e.setCustomValidity('');if(!f)return;
		if(!/^image\/(jpeg|png|webp)$/.test(f.type))rau=M.t('Se poate trimite doar o poză JPG, PNG sau WebP.');else if(f.size>e.dataset.mb*1048576)rau=M.t('Poza are peste {1} MB. Alege una mai mică.',{1:String(+e.dataset.mb).replace('.',',')});
		else{const i=new Image();i.src=URL.createObjectURL(f);try{await i.decode();const m=Math.min(i.naturalWidth,i.naturalHeight);if(m<+e.dataset.latura)rau=M.t('Poza e prea mică pentru tipar. Latura mică are {n1} pixeli și trebuie să aibă cel puțin {n2}.',{n1:m,n2:e.dataset.latura});else{i.alt='';v.append(i)}}catch(x){rau=M.t('Poza nu se poate deschide. Alege alta.')}}
		if(rau){e.setCustomValidity(rau);v.textContent=rau;v.dataset.rau=1}else delete v.dataset.rau;v.hidden=false};
	const toate=(r=document)=>r.querySelectorAll('[data-mro-pers]').forEach(arata);
	document.addEventListener('input',e=>{const b=e.target.closest('[data-mro-pers]');if(b)arata(b);else if(e.target.matches('.qty'))toate(e.target.closest('form')||undefined)});
	document.addEventListener('change',e=>{const b=e.target.closest('[data-mro-pers]');if(b&&e.target.type==='file')poza(e.target);if(b)arata(b);else if(e.target.matches('.qty'))toate(e.target.closest('form')||undefined)});
	M.varianta((f,v)=>{const b=f.querySelector('[data-mro-pers]');if(b){b.dataset.pret=v?v.display_price:'';arata(b)}});
	M.gata(()=>toate());document.addEventListener('mro:continut',()=>toate());
})();
