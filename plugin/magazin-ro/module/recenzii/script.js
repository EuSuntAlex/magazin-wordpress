// Spune pe loc daca pozele alese sunt prea multe sau prea mari; altfel serverul le-ar lasa deoparte fara un cuvant.
M.pe('change','.mro-recenzie-poze input',(e,i)=>{
	const f=[...i.files],x=f.length>3?M.t('Alege cel mult 3 poze.'):f.some(p=>p.size>5242880)?M.t('O poză are peste 5 MB. Alege una mai mică.'):'';
	let m=i.parentNode.querySelector('.mro-mesaj');if(!m){m=document.createElement('span');m.className='mro-mesaj';m.setAttribute('role','alert');i.after(m)}
	M.mesaj(m,x,true);if(x)i.value='';
});
