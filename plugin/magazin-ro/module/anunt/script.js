M.pe('click','.mro-anunt button',(e,b)=>{const a=b.closest('.mro-anunt');a.hidden=true;M.pastreaza('anunt',a.dataset.cheie)});
// Anuntul pleaca in sus odata cu pagina, iar antetul lipit ramane doar cu meniul. Tema scade din pozitia antetului inaltimea scrisa aici.
M.gata(()=>{const a=document.querySelector('.mro-anunt');if(a&&window.ResizeObserver)new ResizeObserver(()=>document.documentElement.style.setProperty('--mro-anunt',a.offsetHeight+'px')).observe(a)});
