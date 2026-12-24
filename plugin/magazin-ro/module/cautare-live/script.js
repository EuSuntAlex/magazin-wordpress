M.gata(function(){document.querySelectorAll('.mro-cauta__buton').forEach(b=>b.addEventListener('click',()=>{const d=b.getAttribute('aria-expanded')!=='true';b.setAttribute('aria-expanded',String(d));if(d)b.nextElementSibling.querySelector('input').focus()}));document.querySelectorAll('.mro-cauta').forEach(f=>{
	const i=f.querySelector('input[type=search]'),l=f.querySelector('.mro-cauta__lista');let t,u,ult='';
	const inchide=()=>{l.hidden=true;i.setAttribute('aria-expanded','false')};
	const cauta=async final=>{const v=i.value.trim();if(v.length<2)return inchide();if(v===ult&&!final){l.hidden=false;return}ult=v;try{const r=await M.cere('cauta',final?{t:v,final:1}:{t:v});if(i.value.trim()!==v||document.activeElement!==i&&!f.contains(document.activeElement))return;l.innerHTML=r.html;l.hidden=!r.html;i.setAttribute('aria-expanded',String(!l.hidden))}catch(e){}};
	i.addEventListener('input',()=>{clearTimeout(t);clearTimeout(u);t=setTimeout(cauta,220);u=setTimeout(()=>cauta(true),1600)});i.addEventListener('focus',()=>i.value.trim().length>1&&cauta());
	f.addEventListener('keydown',e=>{const o=[...l.querySelectorAll('a')];if(e.key==='Escape'){inchide();i.focus()}if(l.hidden||!o.length||!['ArrowDown','ArrowUp'].includes(e.key))return;e.preventDefault();const n=o.indexOf(document.activeElement)+(e.key==='ArrowDown'?1:-1);n<0?i.focus():o[Math.min(n,o.length-1)].focus()});
	document.addEventListener('click',e=>{if(!f.contains(e.target))inchide()});
})});
