/* In Bucuresti, factura cere sectorul: campul il spune inainte sa apara eroarea. Daca pluginul curierului a facut din localitate o lista, sectorul e deja in ea. */
(function(){
	if(!M.sector)return;let vechi=null;
	const pune=()=>{const j=document.getElementById('billing_state'),o=document.getElementById('billing_city');if(!j||!o||o.tagName!=='INPUT')return;if(vechi===null)vechi=o.placeholder;o.placeholder=j.value==='B'?M.sector:vechi};
	M.gata(pune);if(window.jQuery)jQuery(document.body).on('change','#billing_state',pune).on('updated_checkout country_to_state_changed',pune);
})();
