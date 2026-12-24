/* Arata campurile de firma doar cand se alege „Firma” si completeaza datele din ANAF. */
(function(){
	const ales=()=>{const x=document.querySelector('[name=billing_tip]:checked');return x&&x.value==='pj'};
	const arata=()=>{if(document.querySelector('[name=billing_tip]'))document.querySelectorAll('.mro-pj').forEach(e=>{e.hidden=!ales()})};
	M.gata(arata);M.pe('change','[name=billing_tip]',arata);if(window.jQuery)jQuery(document.body).on('updated_checkout country_to_state_changed',arata);
	const pune=(id,v)=>{const e=document.getElementById(id);if(e&&v&&!e.value){e.value=v;if(window.jQuery)jQuery(e).trigger('change')}};
	M.pe('change','#billing_cui',async function(e,t){
		const r=t.closest('.form-row');let m=r.querySelector('.mro-mesaj');if(!m){m=document.createElement('p');m.className='mro-mesaj';m.setAttribute('role','status');r.append(m)}
		if(!t.value.trim()||t.dataset.anaf!=='1')return M.mesaj(m,'');M.mesaj(m,'Caut firma la ANAF…');
		try{const d=await M.cere('cui',{cui:t.value});M.mesaj(m,d.tva?'Plătitor de TVA':'Neplătitor de TVA');
			const n=document.getElementById('billing_company');if(n)n.value=d.denumire;const c=document.getElementById('billing_reg_com');if(c&&d.reg_com)c.value=d.reg_com;
			const j=document.getElementById('billing_state');if(j&&d.judet&&!j.value){j.value=d.judet;window.jQuery&&jQuery(j).trigger('change')}pune('billing_city',d.oras);pune('billing_address_1',d.strada);pune('billing_postcode',d.cod)}
		catch(x){M.mesaj(m,x.message,true)}
	});
})();
