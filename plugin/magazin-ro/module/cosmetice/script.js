// O nuanta sau un parfum poate avea alta lista de ingrediente.
M.varianta((f,v)=>M.langa(f,'[data-mro-inci]').forEach(x=>{x.dataset.tot=x.dataset.tot||x.textContent;x.textContent=v&&v.mro_inci||x.dataset.tot}));
