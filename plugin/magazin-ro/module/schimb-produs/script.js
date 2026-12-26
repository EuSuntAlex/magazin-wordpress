/* Contul bancar se cere doar cat timp vrei bani pentru ceva: cand la toate produsele bifate ai ales alta varianta, campurile lui dispar. */
M.gata(function(){
	const f=document.querySelector('.mro-retur-form');if(!f||!f.querySelector('.mro-schimb'))return;
	const bani=f.querySelectorAll('.mro-retur-bani'),arata=()=>{
		const r=[...f.querySelectorAll('.mro-retur-rand')].filter(x=>x.querySelector('input[type=checkbox]').checked),doar=r.length>0&&r.every(x=>{const s=x.querySelector('.mro-schimb select');return s&&s.value});
		bani.forEach(b=>{b.hidden=doar});
	};
	f.addEventListener('change',()=>setTimeout(arata));arata();
});
