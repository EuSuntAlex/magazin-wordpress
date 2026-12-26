// Ratele sunt pentru varianta aleasa; pana atunci, pentru cea mai ieftina.
M.varianta((f,v)=>M.langa(f,'[data-mro-rate]').forEach(x=>{if(x.dataset.tot===undefined)x.dataset.tot=x.innerHTML;x.innerHTML=v?v.mro_rate||'':x.dataset.tot;x.hidden=!x.innerHTML}));
