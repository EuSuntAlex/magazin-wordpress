// Butonul pluteste peste pagina. Cand derularea se opreste si sub el e un buton, un camp sau un link, se da la o parte; revine cum locul e liber.
// Pozele mari care sunt si linkuri (sau bife) nu se pun la socoteala: raman destul de mari ca sa poata fi apasate.
M.gata(()=>{
	const b=document.querySelector('.mro-wa');if(!b||!document.elementsFromPoint)return;let t;
	const acopera=()=>{
		if(b===document.activeElement)return false;const r=b.getBoundingClientRect();
		for(let y=0;y<5;y++)for(let x=0;x<3;x++){
			const e=document.elementsFromPoint(r.left+r.width*x/2,r.top+r.height*y/4).find(z=>!b.contains(z)),l=e&&e.closest('button,input,select,textarea,summary,label,[role=button],a[href]');
			if(l&&!(l.matches('a,label')&&Math.max(l.offsetHeight,e.offsetHeight||0)>90)&&getComputedStyle(l).opacity!=='0')return true;
		}
		return false;
	};
	const pune=()=>b.classList.toggle('mro-wa--retras',acopera()),vezi=()=>{clearTimeout(t);t=setTimeout(pune,120)};
	['scroll','resize','load'].forEach(e=>addEventListener(e,vezi,{passive:true}));['click','focusin','mro:continut'].forEach(e=>document.addEventListener(e,vezi));
	if(window.ResizeObserver)new ResizeObserver(vezi).observe(document.body);pune();
});
