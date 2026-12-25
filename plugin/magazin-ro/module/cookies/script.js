M.gata(function(){
	const b=document.querySelector('.mro-cookies');if(!b)return;const c=b.querySelector('fieldset');
	const vezi=detalii=>{const a=window.mroAles||{};c.querySelector('[name=statistica]').checked=!!a.statistica;c.querySelector('[name=marketing]').checked=!!a.marketing;c.hidden=!detalii;b.querySelector('[data-alege=detalii]').hidden=detalii;b.querySelector('[data-alege=salveaza]').hidden=!detalii;b.hidden=false};
	if(!window.mroAles)vezi(false);
	M.pe('click','[data-mro-cookies]',()=>{vezi(true);b.querySelector('[name=statistica]').focus()});
	b.addEventListener('click',e=>{const t=e.target.closest('[data-alege]');if(!t)return;const v=t.dataset.alege;if(v==='detalii')return vezi(true);
		const a={v:+b.dataset.versiune,statistica:v==='tot'||(v==='salveaza'&&c.querySelector('[name=statistica]').checked),marketing:v==='tot'||(v==='salveaza'&&c.querySelector('[name=marketing]').checked)};
		document.cookie='mro_acord='+encodeURIComponent(JSON.stringify(a))+';path=/;max-age='+(+b.dataset.zile*86400)+';SameSite=Lax'+(location.protocol==='https:'?';Secure':'');
		/* Ce nu mai e acceptat se si sterge, de pe orice domeniu al magazinului. */
		document.cookie.split('; ').map(x=>x.split('=')[0]).filter(n=>(!a.statistica&&/^_ga/.test(n))||(!a.marketing&&/^(_fb[pc]|_ttp|tiktok_ttclid|_gcl_)/.test(n))).forEach(n=>{const p=location.hostname.split('.');for(let i=0;i<=p.length;i++)document.cookie=n+'=;path=/;max-age=0'+(i<p.length?';domain='+p.slice(i).join('.'):'')});
		const w=window.wc_order_attribution;if(w&&w.setOrderTracking)w.setOrderTracking(a.marketing);
		/* Pixelii Meta si TikTok vin de pe server: pagina se ia din nou, cu tot cu adresa reclamei. La comanda nu, ca sa nu se piarda ce a scris clientul. */
		if(M.reincarca&&a.marketing!==!!(window.mroAles||{}).marketing&&!document.querySelector('form.checkout'))return location.reload();
		window.mroAles=a;window.mroAcord&&mroAcord(a);b.hidden=true;if(a.statistica||a.marketing)document.dispatchEvent(new Event('mro:acord'))});
});
