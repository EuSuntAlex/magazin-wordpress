M.pe('change','[name=mro_cadou]',function(e,t){t.closest('.mro-cadou').querySelector('[data-mesaj]').hidden=!t.checked;window.jQuery&&jQuery(document.body).trigger('update_checkout')});
