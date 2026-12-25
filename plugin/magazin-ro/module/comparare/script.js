(function(){
	let l=M.pastreaza('compara')||[];
	const arata=()=>{document.querySelectorAll('[data-mro-compara]').forEach(b=>{const da=l.includes(+b.dataset.mroCompara);b.setAttribute('aria-pressed',da);b.querySelector('span').textContent=da?M.t('Scoate din comparație'):M.t('Compară')});
		const x=document.querySelector('.mro-compara-bara');if(x){x.hidden=!l.length;x.querySelector('span').textContent='('+l.length+')'}M.pastreaza('compara',l)};
	M.gata(arata);
	M.pe('click','[data-mro-compara]',(e,b)=>{const i=+b.dataset.mroCompara;l=l.includes(i)?l.filter(x=>x!==i):[...l,i].slice(-4);arata()});
	M.pe('click','[data-mro-compara-gol]',()=>{l=[];arata()});
	M.pe('click','[data-mro-compara-vezi]',async()=>{try{M.fereastra((await M.cere('compara',{ids:l.join(',')})).html,M.t('Compară produse'))}catch(e){l=[];arata()}});
})();
