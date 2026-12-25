/* Harta e a pluginului Sameday. Aici: se deschide singura cand alegi easybox, pe localitatea clientului. */
if (window.jQuery) jQuery(function ($) {
	const S = window.SamedayCourier;
	if (!S || !S.getCheckoutAddressValue || !document.querySelector('form.checkout')) return;
	const camp = c => $(($('#ship-to-different-address-checkbox').prop('checked') ? '#shipping_' : '#billing_') + c);
	// Pluginul citeste orasul din adresa de livrare chiar si cand e ascunsa si goala.
	const vechi = S.getCheckoutAddressValue;
	S.getCheckoutAddressValue = (c, rezerva) => camp(c).val() || vechi(c, rezerva);
	// Fara localitate scrisa, harta porneste pe judet, nu pe Bucuresti.
	const deschide = S.openLockerPlugin;
	S.openLockerPlugin = function (o, f) {
		const L = window.LockerPlugin;
		if (L && !L.mro) {
			L.mro = true; const init = L.init.bind(L);
			L.init = function (d) {
				const judet = camp('state').find('option:selected').text().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
				const c = getComputedStyle(document.body).backgroundColor.match(/[\d.]+/g) || [255, 255, 255], tema = (+c[0] + +c[1] + +c[2]) / 3 < 110 ? 'dark' : 'light'; // ca magazinul, nu ca sistemul
				document.documentElement.style.setProperty('--mro-harta', tema); // panoul hartii se ia dupa color-scheme
				if (L.options && L.options.county !== judet) L.firstTimeInit = true;
				init(Object.assign({}, d, { county: judet, initialMapCenter: d.city ? 'City' : 'County', theme: tema }));
			};
		}
		deschide(o, f);
	};
	let deDeschis = false;
	$(document.body).on('change', 'input[name^="shipping_method"]', function () { deDeschis = /^samedaycourier:\d+:LN$/.test(this.value); });
	$(document.body).on('updated_checkout', function () {
		const ales = document.getElementById('showLockerDetails'), b = document.getElementById('select_locker');
		if (deDeschis && b && !ales) b.click();
		deDeschis = false;
		// Dupa ce ai ales lockerul, nu mai are rost mesajul „Alege un easybox”.
		if (ales) $('.woocommerce-NoticeGroup-checkout, .woocommerce-error').filter((_, e) => e.textContent.trim() === M.t('Alege un easybox de pe hartă.')).remove();
	});
});
