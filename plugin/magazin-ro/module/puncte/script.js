M.pe('click','[data-mro-puncte]',async(e,b)=>{b.disabled=true;try{await M.cere('puncte');if(document.querySelector('form.checkout')&&window.jQuery){jQuery(document.body).trigger('update_checkout');b.closest('.mro-puncte-caseta').remove()}else location.reload()}catch(x){b.disabled=false}});
// Punctele sunt dupa pretul variantei alese; la una epuizata dispar.
M.varianta((f,v)=>M.langa(f,'.mro-puncte-produs').forEach(x=>{x.dataset.tot=x.dataset.tot||x.textContent;x.textContent=v&&v.mro_puncte||x.dataset.tot;x.hidden=!!v&&!(v.is_in_stock&&v.mro_puncte)}));
