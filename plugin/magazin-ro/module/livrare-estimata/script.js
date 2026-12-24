// Varianta epuizata nu are data de livrare.
M.varianta((f,v)=>M.langa(f,'.mro-livrare').forEach(x=>{x.hidden=!!v&&!v.is_in_stock}));
