(function(){
	let l=M.pastreaza('favorite')||[];
	function arata(){document.querySelectorAll('[data-mro-favorit]').forEach(b=>{const da=l.includes(+b.dataset.mroFavorit);b.setAttribute('aria-pressed',da);const s=b.querySelector('span');if(s)s.textContent=da?M.t('E la favorite'):M.t('Adaugă la favorite')});
		document.querySelectorAll('.mro-fav-nr').forEach(e=>{e.textContent=l.length;e.hidden=!l.length})}
	const tine=()=>{M.pastreaza('favorite',l);arata()};
	async function pagina(){const p=document.querySelector('.mro-favorite');if(!p)return;if(!l.length){p.innerHTML='<p></p>';p.firstChild.textContent=p.dataset.gol;return}
		try{const r=await M.cere('favorite',{ids:l.join(','),html:1});l=r.ids;p.innerHTML=r.html;tine();if(!l.length)pagina()}catch(e){p.textContent=e.message}}
	M.gata(async function(){arata();
		if(M.cont&&M.pastreaza('favorite_cont')!==M.cont){try{const r=await M.cere('favorite',{ids:l.join(','),ce:'uneste'});l=r.ids;tine();M.pastreaza('favorite_cont',M.cont)}catch(e){}}
		else if(!M.cont)M.pastreaza('favorite_cont',0);
		pagina()});
	M.pe('click','[data-mro-favorit]',function(e,b){e.preventDefault();e.stopPropagation();const i=+b.dataset.mroFavorit;l=l.includes(i)?l.filter(x=>x!==i):[i,...l];tine();if(M.cont)M.cere('favorite',{ids:l.join(',')}).catch(()=>{});if(b.closest('.mro-favorite'))pagina()});
	document.addEventListener('mro:continut',arata);
})();
