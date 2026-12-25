/* Arata campurile de firma doar cand se alege „Firma” si completeaza datele din ANAF. */
(function(){
	const el=k=>document.getElementById('billing_'+k),val=k=>(el(k)||{}).value||'',ADR=['city','address_1','postcode'];
	const ales=()=>{const x=document.querySelector('[name=billing_tip]:checked');return x&&x.value==='pj'};
	const arata=()=>{if(document.querySelector('[name=billing_tip]'))document.querySelectorAll('.mro-pj').forEach(e=>{e.hidden=!ales()})};
	const pune=(k,v)=>{const e=el(k);if(e&&val(k)!==(v||'')){e.value=v||'';if(window.jQuery)jQuery(e).trigger('change')}};
	// Sediul firmei se pune intreg sau deloc. Pus pe bucati, codul lui postal ajungea peste adresa scrisa de client.
	let sediu=null,pus=null,judet='';
	const completeaza=()=>{if(!sediu||ADR.some(val))return;judet=val('state');pune('state',sediu.state||judet);ADR.forEach(k=>pune(k,sediu[k]));pus=Object.fromEntries(ADR.map(k=>[k,val(k)]))};
	const goleste=()=>{if(pus&&ADR.every(k=>val(k)===pus[k])){pune('state',judet);ADR.forEach(k=>pune(k,''))}pus=null};
	M.gata(arata);if(window.jQuery)jQuery(document.body).on('updated_checkout country_to_state_changed',arata);
	M.pe('change','[name=billing_tip]',()=>{arata();ales()?completeaza():goleste()});
	// Clientul scrie alta localitate sau alta strada peste sediu: codul postal al sediului nu mai e bun.
	M.pe('change','#billing_city,#billing_address_1',()=>{if(pus&&pus.postcode&&val('postcode')===pus.postcode&&(val('city')!==pus.city||!val('address_1').toLowerCase().includes((sediu.strada||'').toLowerCase())))pune('postcode','')});
	M.pe('change','#billing_cui',async function(e,t){
		const r=t.closest('.form-row');let m=r.querySelector('.mro-mesaj');if(!m){m=document.createElement('p');m.className='mro-mesaj';m.setAttribute('role','status');r.append(m)}
		if(!t.value.trim()||t.dataset.anaf!=='1'||(val('country')||'RO')!=='RO')return M.mesaj(m,'');M.mesaj(m,M.t('Caut firma la ANAF…'));
		try{const d=await M.cere('cui',{cui:t.value});M.mesaj(m,d.tva?M.t('Plătitor de TVA'):M.t('Neplătitor de TVA'));
			pune('company',d.denumire);if(d.reg_com)pune('reg_com',d.reg_com);
			goleste();sediu={state:d.judet,city:d.oras,address_1:(d.strada+' '+d.numar).trim(),postcode:d.cod,strada:d.strada};completeaza()}
		catch(x){M.mesaj(m,x.message,true)}
	});
})();
