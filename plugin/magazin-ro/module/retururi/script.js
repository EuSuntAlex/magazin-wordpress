/* „Toata comanda” bifeaza toate produsele; debifat un produs, nu mai e toata. */
M.gata(function(){
	const f=document.querySelector('.mro-retur-form'),t=f&&f.querySelector('#mro-r-tot');if(!t)return;const l=[...f.querySelectorAll('.mro-retur-rand input[type=checkbox]')],toate=()=>l.every(x=>x.checked)&&[...f.querySelectorAll('.mro-retur-cate select')].every(s=>s.selectedIndex===s.options.length-1);
	t.addEventListener('change',()=>{l.forEach(x=>{x.checked=t.checked});if(t.checked)f.querySelectorAll('.mro-retur-cate select').forEach(s=>{s.selectedIndex=s.options.length-1})});
	f.addEventListener('change',e=>{if(e.target===t)return;const s=e.target.closest('.mro-retur-cate');if(s)s.closest('.mro-retur-rand').querySelector('input[type=checkbox]').checked=true;t.checked=toate()});
	t.checked=toate();
});
