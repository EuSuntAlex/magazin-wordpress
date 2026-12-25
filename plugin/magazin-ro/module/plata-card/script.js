/* Clientul s-a intors de la banca inaintea confirmarii: pagina intreaba magazinul pana vine raspunsul, des in primul minut, apoi mai rar. */
M.gata(function(){
	const e=document.querySelector('[data-mro-plata]');let n=0;if(!e)return;
	(async function intreaba(){
		try{if((await M.cere('plata_stare',{comanda:e.dataset.mroPlata,cheie:e.dataset.cheie})).gata)return location.reload()}catch(x){}
		if(++n<50)setTimeout(intreaba,n<15?4000:15000);
	})();
});
