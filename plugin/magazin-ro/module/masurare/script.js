const spune=(ev,ec)=>{window.dataLayer=window.dataLayer||[];dataLayer.push({ecommerce:null});dataLayer.push({event:ev,event_id:crypto.randomUUID?crypto.randomUUID():String(Date.now()),ecommerce:ec})};
document.addEventListener('mro:adaugat',e=>{if(!M.articol)return;const f=e.detail.formular;if(f.closest('dialog'))return;const a=Object.assign({},M.articol),q=f.querySelector('.qty'),v=f.querySelector('[name=variation_id]');a.quantity=q?+q.value||1:1;if(v&&v.value){a.item_group_id=a.item_id;a.item_id=v.value}spune('add_to_cart',{currency:M.moneda,value:Math.round(a.price*a.quantity*100)/100,items:[a]})});
/* La comanda: livrarea si plata alese. Fiecare alegere pleaca o data; ce era deja ales si nu s-a schimbat pleaca odata cu comanda. */
M.gata(()=>{
	if(!document.querySelector('form.checkout'))return;
	const LIV='[name^="shipping_method"]',PL='[name=payment_method]',trimise={};let t,schimbate={};
	const ales=(sel,nume)=>[...document.querySelectorAll(`form.checkout ${sel}`)].filter(x=>x.type==='hidden'||x.checked).map(x=>nume[x.value]||x.value).join(', ');
	const trimite=tot=>{clearTimeout(t);let d;try{d=JSON.parse(document.getElementById('mro-casa').textContent)}catch(e){return}
		[['add_shipping_info','shipping_tier',LIV,d.livrari],['add_payment_info','payment_type',PL,d.plati]].forEach(([ev,camp,sel,nume])=>{
			const a=ales(sel,nume);if(!a||(!tot&&!schimbate[sel])||trimise[ev+a])return;trimise[ev+a]=1;spune(ev,Object.assign({},d.ecommerce,{[camp]:a}))});
		schimbate={}};
	/* Dupa o alegere, magazinul reface totalul; pretul nou vine cu el. */
	[LIV,PL].forEach(sel=>M.pe('change','form.checkout '+sel,()=>{schimbate[sel]=1;clearTimeout(t);t=setTimeout(trimite,1500)}));
	/* WooCommerce opreste evenimentul la formular, deci se prinde inainte sa ajunga la el. */
	document.addEventListener('submit',e=>{if(e.target.matches('form.checkout'))trimite(true)},true);
});
