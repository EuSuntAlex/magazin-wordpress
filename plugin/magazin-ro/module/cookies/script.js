M.gata(function(){
	const b=document.querySelector('.mro-cookies');if(!b)return;const c=b.querySelector('fieldset');
	const vezi=detalii=>{const a=window.mroAles||{};c.querySelector('[name=statistica]').checked=!!a.statistica;c.querySelector('[name=marketing]').checked=!!a.marketing;c.hidden=!detalii;b.querySelector('[data-alege=detalii]').hidden=detalii;b.querySelector('[data-alege=salveaza]').hidden=!detalii;b.hidden=false};
	if(!window.mroAles)vezi(false);
	M.pe('click','[data-mro-cookies]',()=>{vezi(true);b.querySelector('[name=statistica]').focus()});
	b.addEventListener('click',e=>{const t=e.target.closest('[data-alege]');if(!t)return;const v=t.dataset.alege;if(v==='detalii')return vezi(true);
		const a={v:+b.dataset.versiune,statistica:v==='tot'||(v==='salveaza'&&c.querySelector('[name=statistica]').checked),marketing:v==='tot'||(v==='salveaza'&&c.querySelector('[name=marketing]').checked)};
		document.cookie='mro_acord='+encodeURIComponent(JSON.stringify(a))+';path=/;max-age='+(+b.dataset.zile*86400)+';SameSite=Lax'+(location.protocol==='https:'?';Secure':'');
		window.mroAles=a;window.mroAcord&&mroAcord(a);b.hidden=true});
});
