# Magazin WordPress, șablon

WordPress + WooCommerce, cu 104 funcții care se opresc dintr-un comutator. Pentru un client nou schimbi aspectul și scoți ce nu îi trebuie.

[Ce oferim](#ce-oferim) · [Pornire](#pornire) · [Client nou](#client-nou) · [Aspectul](#aspectul) · [Funcțiile](#funcțiile) · [Integrări](#integrări) · [Înainte de lansare](#înainte-de-lansare) · [Versiuni noi](#versiuni-noi-pentru-magazinele-lansate)

## Ce oferim

- **Vânzare:** catalog cu variante și filtre, coș, comandă fără cont, cont de client, cupoane, puncte, carduri cadou, promoții, prețuri pentru firme, cereri de ofertă
- **Plată:** ramburs, transfer bancar, card prin Stripe, PayU sau Netopia, rate cu cardul și prin tbi bank
- **Livrare:** Sameday, Cargus, GLS, Packeta și FAN Courier, la adresă sau la punct, plus ridicare personală
- **După comandă:** AWB și etichetă din panou, starea comenzii schimbată singură după colet, facturi și stornouri prin SmartBill sau Oblio, retururi și schimburi
- **Obligații legale:** retragere din contract, cel mai mic preț din 30 de zile, garanția legală, producător și siguranță, cookies, GDPR, ANPC și SAL
- **Alte canale:** eMAG și Fashion Days, feeduri pentru Google, Meta, TikTok și Compari, campanii pe email și SMS
- **Administrare:** panou simplificat, roluri pentru angajați, import din Excel, raport contabil, profit, copii de siguranță

Fiecare dintre cele 104 funcții, cu ce face, e la [Funcțiile](#funcțiile). Cele marcate „(oprit)” se pornesc doar la cine are nevoie de ele.

**Din WooCommerce și din temă:** produse simple și cu variante, stocuri, categorii, branduri, etichete și atribute, filtre după categorie, preț, atribute și disponibilitate, cupoane, conturi, rambursări, rapoarte, articole. Paginile obișnuite vin scrise: termeni, confidențialitate, cookies, livrare, retur, întrebări frecvente, contact, despre noi. Sunt patru stiluri gata făcute, iar așezarea paginilor se schimbă din editorul WordPress.

**De știut înainte să promiți ceva:** curierii, cardul, ratele, facturile, eMAG, campaniile, Meta, TikTok și Google Analytics sunt încercate cu răspunsuri simulate, niciuna pe un cont adevărat. La primul client cu fiecare, lasă timp pentru probele din [Înainte de lansare](#înainte-de-lansare).

**Ce nu vine gata făcut:** abonamente cu plată lunară, stoc pe mai multe depozite, aplicație de telefon, alte marketplace-uri în afară de eMAG și Fashion Days, texte traduse în altă limbă decât engleza. Unele se pot adăuga cu pluginuri, dar nu sunt încercate cu șablonul.

## Pornire

```
bin/porneste.sh      # magazinul demo: http://localhost:8090
bin/opreste.sh
bin/wp.sh magazin verifica   # orice comandă WP-CLI, pe magazinul local
```

Admin: http://localhost:8090/wp-admin, utilizator `admin`, parola `admin` (doar pe local). Pe local nu pleacă emailuri: le găsești ca fișiere în `.local/emailuri/`.

## Client nou

1. `cp client.exemplu.json clienti/firma.json` și completează-l: firmă, culori, TVA, livrare, plăți, funcții.
2. `bin/instaleaza.sh clienti/firma.json --de-la-zero` (cu `--demo` dacă vrei produsele de probă). Înlocuiește magazinul local; baza veche se salvează în `.local/copii/`, dar pozele încărcate se șterg. Tot atunci apare folderul `clienti/firma/`, tema lui.
3. Lucrezi la aspect, în `clienti/firma/`, și la produse. Folderul `clienti/` nu intră în git, deci ține-i o copie separat.
4. `bin/exporta.sh https://www.client.ro` verifică magazinul, apoi face arhiva și baza de date pentru găzduire, în `gata/`. Se oprește dacă găsește adrese de probă (`.test`), date de exemplu, produse demo, TVA sau plăți greșite, și spune unde. Pentru un magazin de încercare adaugi `--proba`: îl exportă oricum și îl lasă ascuns de Google.

La primul export se face cheia cu care semnezi versiunile viitoare. Pune-i imediat o copie în managerul de parole; de ce contează scrie la „Versiuni noi pentru magazinele lansate”.

Adresa din `magazin.email` ajunge peste tot: site, contul de administrator, comenzi, retrageri, stoc, întrebări, raport. O schimbi în fișier și îl aplici din nou; un destinatar adăugat de client din panou rămâne.

Vrei mai mulți clienți în paralel? Pune înaintea comenzilor `MAGAZIN_SITE=~/cale/client MAGAZIN_LOCAL=~/cale/client-local MAGAZIN_PORT=8091`. Pluginul și tema comună rămân ale șablonului, deci ce repari o dată ajunge la toți.

Fișierul de client se poate aplica din nou oricând: `bin/wp.sh magazin aplica clienti/firma.json`. Suprascrie setările din el și zonele de livrare făcute din el, nu și produsele, comenzile, paginile editate sau zonele adăugate de mână în panou. Dacă ai schimbat doar livrarea: `bin/wp.sh magazin livrare clienti/firma.json`. O pagină pe care nu a atins-o nimeni primește textul nou din șablon.

## Aspectul

Aspectul unui client stă în tema lui, `clienti/firma/`. Ce nu scrii acolo vine din tema comună, `tema/magazin-baza/`, iar la o versiune nouă tema lui rămâne neatinsă. În `tema/` și `plugin/` schimbi doar ce vrei la toți clienții.

| Vrei să schimbi | Unde |
|---|---|
| Culori, colțuri, forma pozelor, logo | `aspect` în fișierul clientului. Logoul poate sta în folderul lui: `"logo": "firma/sigla.svg"` |
| Tot stilul dintr-o dată | `"stil"`: `cobalt`, `padure`, `editorial`, `nocturn` |
| Fonturi, mărimi, spații | `clienti/firma/theme.json`, doar ce diferă de cel din `tema/magazin-baza/` |
| Detalii de CSS | `clienti/firma/style.css` |
| Prima pagină | `patterns/acasa.php`, copiat din tema comună în `clienti/firma/patterns/`, apoi `bin/wp.sh magazin acasa`; sau din Pagini > Acasă |
| Așezarea în pagina de produs, în catalog | `templates/*.html`, copiat la fel în `clienti/firma/templates/`; sau Aspect > Editor |
| Cum arată o funcție | `clienti/firma/magazin-ro/<funcție>/stil.css` înlocuiește stilul ei |
| Cod PHP doar pentru el | `clienti/firma/functions.php` |
| Lățimea de la care apare meniul întreg | Doar la toți odată: `tema/magazin-baza/style.css`, cele două reguli cu `1240px` |

Culorile din `theme.json` au nume fixe (`primar`, `accent`, `banda`, `subsol`...). Schimbă valorile, nu numele: funcțiile le folosesc.

Pluginul merge și pe alte teme. Pe o temă clasică își pune singur elementele în pagina de produs; am probat pe Storefront, nu pe Avada.

## Funcțiile

Se pornesc și se opresc din Magazin > Funcții, din `module` în fișierul clientului sau cu `wp magazin opreste puncte card-cadou`. Setările și datele rămân. Dacă nu vrei deloc o funcție, ștergi folderul ei din `plugin/magazin-ro/module/`; restul merge mai departe.

Pagina Magazin > Funcții e împărțită pe grupurile de mai jos și are căutare. Clientul (rolul „Administrator magazin”) nu poate opri funcțiile din grupul „Legal și date firmă”; le poate opri doar administratorul site-ului.

### Legal și date firmă

| Folder | Funcție | Ce face |
|---|---|---|
| `anpc` | ANPC și SAL | Linkul către ANPC și pictograma oficială pentru soluționarea alternativă a litigiilor (SAL), în subsol. Pictograma vine cu șablonul. |
| `confirmare-legala` | Confirmarea comenzii, cu textele legale | Primul email despre comandă cuprinde tot ce cere OUG 34/2014: vânzătorul, plata, livrarea, dreptul de retragere cu formularul-tip, garanția, reclamațiile și textul întreg din Termeni, Retur și Livrare. Textele se iau din paginile magazinului. |
| `cookies` | Cookies, consimțământ și Tag Manager | Banner cu „Accept” și „Refuz” la fel de vizibile, alegere pe categorii, Consent Mode v2. Încarcă GTM doar după acord. Când clientul se răzgândește, cookie-urile de statistică și de marketing se șterg. |
| `date-firma` | Datele firmei | Denumire, CUI, sediu și contact, scrise o singură dată. Apar în subsol, în paginile legale și în emailuri. |
| `gdpr` | Cereri GDPR din cont | Clientul cere din contul lui o copie a datelor sau ștergerea contului și confirmă pe email. Cererile apar în Magazin > Cereri GDPR și în „De făcut azi”, cu termenul de o lună. La ștergere dispar contul, abonarea, mesajele, coșurile, punctele, istoricul coletelor refuzate și pozele trimise pentru produse personalizate; comenzile rămân. |
| `garantie` | Garanția legală și eticheta GARAN | Notificarea europeană despre garanția legală, obligatorie din 27 septembrie 2026, pe pagina „Garanția legală” și pe fiecare produs, în limba paginii. La o garanție a producătorului mai lungă de 2 ani, eticheta oficială GARAN. |
| `plata-livrare` | Cum plătești și unde livrăm | Metodele de plată, țările și prețurile de livrare în subsol, în coș și la începutul comenzii. Pe produs: cât costă livrarea, de la cât e gratuită, câte zile de retur, cum plătești. Se iau singure din setările de livrare, cu zonele lor, deci sunt aceleași și pe pagina Livrare. Oriunde altundeva: `[preturi_livrare]`, `[plata_livrare]`. |
| `pret-30-zile` | Cel mai mic preț din 30 de zile | Ține istoricul prețurilor. Prețul tăiat și procentul pornesc de la cel mai mic preț din cele 30 de zile dinaintea reducerii, cum cere legea. Dacă prețul nou nu e mai mic decât acela, produsul nu apare ca redus. |
| `retragere` | Buton de retragere din contract | Obligatoriu din 19 iunie 2026. Pune „Retrageți-vă din contract aici” în subsol, în cont și în emailul de comandă; clientul primește confirmarea cu data și ora. Formularul-tip din lege apare pe pagina „Retur și rambursare”. Un produs care nu se poate returna (făcut la comandă, igienă, perisabil) se bifează pe produs, iar clientul vede asta înainte să comande. Ce urmează după cerere ține de `retururi`. |
| `siguranta-produs` | Producător și siguranță | Cerute de Regulamentul (UE) 2023/988 la orice produs vândut online: producătorul cu adresă și contact, responsabilul din UE, codurile și avertismentele. |
| `termeni` | Dovada acceptării termenilor | Salvează în comandă data și ora la care clientul a acceptat termenii, plus versiunea lor. |

### Coș, comandă și livrare

| Folder | Funcție | Ce face |
|---|---|---|
| `ambalaj-cadou` | Ambalaj cadou | Bifă la comandă pentru ambalaj cadou, cu preț și mesaj pentru destinatar. |
| `awb` | AWB și urmărire colet | Scrii curierul și AWB-ul în comandă: comanda trece în „Expediată”, iar clientul primește linkul de urmărire. Cu contul curierului conectat, AWB-ul se face din butonul „Generează AWB”, iar câmpurile rămân pentru alt curier. |
| `stari-comanda` | Starea comenzii după colet | Stări noi: Expediată, Refuzată, Returnată. Magazinul întreabă curierul de fiecare colet și schimbă singur starea. Opțional, AWB-ul se face singur. Vezi „Drumul unei comenzi”. |
| `sameday` | Sameday și easybox | Livrare la adresă sau la easybox ales pe hartă, prin pluginul oficial Sameday. Aici pui prețurile finale; transportul gratuit se aplică și la easybox. Easybox apare doar când coletul încape într-un sertar; altfel, clientul vede de ce. Formularul de AWB e în română. |
| `cargus` | Cargus | Livrare la adresă sau la un punct Ship & Go, prin pluginul oficial, cu prețurile și stările magazinului. AWB-ul se face din comandă. Vezi „Cargus, GLS, Packeta, FAN Courier”. |
| `fan` | FAN Courier | Livrare la adresă sau la un FANbox ales din listă, direct cu contul selfAWB, fără alt plugin. AWB-ul, eticheta și chemarea curierului se fac din comenzi. |
| `gls` | GLS | Livrare la adresă, la locker sau la un magazin partener, prin pluginul oficial, cu prețurile și stările magazinului. |
| `packeta` | Packeta | Livrare la un punct Packeta, la un Z-BOX sau la adresă, prin pluginul oficial, cu prețurile și stările magazinului. |
| `awb-retur` | AWB de retur, prin easybox | Când accepți un retur sau un schimb, magazinul face AWB-ul prin Sameday, iar clientul lasă coletul în orice easybox, cu un cod și fără etichetă. Poți scrie și un AWB făcut de tine, la orice curier. Vezi „Comenzile cu probleme”. |
| `checkout-simplu` | Checkout scurt pentru România | Scoate câmpurile care nu se folosesc, pune județul înaintea localității și verifică numărul de telefon. |
| `colete-refuzate` | Ramburs oprit după colete refuzate | După două colete refuzate, plata la livrare dispare pentru acel număr de telefon; clientul poate comanda cu altă plată. Dacă vrei, comenzile cu ramburs se confirmă întâi din email. Vezi „Comenzile cu probleme”. |
| `comanda-minima` | Comandă minimă și cantități | Valoare minimă a comenzii, plus cantitate minimă, maximă și multiplu pe produs (fila Inventar). |
| `comanda-telefonica` | Comandă telefonică | Când scrii tu o comandă în panou, alegi livrarea, easybox-ul pe hartă sau FANbox-ul din listă și plata, iar transportul și taxa de ramburs se calculează ca pe site. Merge și la o comandă care încă nu a plecat și nu e plătită. |
| `comenzi-duble` | Comenzi duble, unite într-un colet | Când același client comandă de două ori într-o zi, te anunță. Dintr-un buton, a doua comandă intră în prima: un colet, o livrare, stocul și totalul corecte. Vezi „Comenzile cu probleme”. |
| `comenzi-false` | Protecție la comenzi false | Oprește comenzile trimise de roboți și prea multe comenzi la rând: 5 pe oră cu același telefon sau email, 15 pe oră de la aceeași adresă de internet. Comanda prin API e închisă, și pentru asistenții AI; o pornești doar pentru butoanele Apple Pay sau Google Pay. |
| `cos-lateral` | Coș lateral | Coșul se deschide în lateral când adaugi un produs. Cantitățile se schimbă pe loc. |
| `firma-checkout` | Facturare pe firmă | Persoană fizică sau firmă la comandă. Verifică CUI-ul și completează datele firmei din ANAF. Dacă clientul se răzgândește și comandă ca persoană fizică, datele firmei nu ajung nici în comandă, nici în cont. CUI-ul și datele firmei se corectează direct în comandă, lângă adresa de facturare. |
| `facturi` | Facturi prin SmartBill sau Oblio | Factura pleacă singură la starea aleasă, iar clientul o primește pe email și în cont. Rambursarea sau comanda anulată face stornoul. Ce nu poate pleca apare în „De făcut azi”, cu motivul. Vezi „Facturile”. |
| `livrare-estimata` | Livrare estimată | Arată ziua în care ajunge comanda sau, la ridicarea personală, ziua în care e gata. Sare peste weekend, sărbătorile legale din România, inclusiv Paștele, și vacanța ta. Dacă numele livrării spune cât durează („Curier, în 3–5 zile”), socotește după el. Nu apare la produsele și variantele epuizate. |
| `localitati` | Localitatea din listă | Clientul alege județul, scrie două litere și alege localitatea; codul poștal se completează singur. Lista e cea care vine cu pluginul Sameday și merge și fără cont. Un nume care nu e în listă se poate păstra. |
| `plata-card` | Plata cu cardul | Stripe, PayU sau Netopia. O plată refuzată nu pierde comanda: clientul o reia pe loc sau din email, cu alt card ori în alt fel. Cât timp banca nu a răspuns, vede că așteptăm confirmarea. Vezi „Plata cu cardul”. |
| `ridicare` | Ridicare personală | Clientul vede de unde și din ce zi poate lua comanda. Când e gata, îl anunți dintr-un clic și primește emailul „Comanda te așteaptă”, cu adresa, programul și ziua până la care o păstrezi. Cele nepreluate apar în „De făcut azi”. |
| `retururi` | Retururi, de la cerere la bani | Clientul bifează produsele din comanda lui și, dacă a plătit la livrare, lasă IBAN-ul. Tu accepți, primești produsele și dai banii din caseta „Retur”; clientul primește email la fiecare pas. Vezi „Retururile”. |
| `schimb-produs` | Schimb de produs | La retur, clientul poate alege în loc de bani altă mărime sau altă culoare. Când accepți, magazinul face comanda nouă și pune produsele deoparte. Vezi „Comenzile cu probleme”. |
| `taxa-ramburs` | Taxă de ramburs | Adaugă o taxă când clientul plătește la livrare, cu TVA-ul ei în comandă. Suma se vede lângă metoda de plată. Se poate anula peste o valoare a coșului. La ridicarea personală nu se pune. |
| `transfer-termen` | Termen la transferul bancar | Clientul vede până când poate plăti și primește un memento. Dacă banii nu ajung, comanda se anulează și produsele revin în stoc. Implicit: termen de 5 zile lucrătoare, memento după 2. |
| `transport-gratuit` | Bară transport gratuit | „Mai adaugă X lei pentru transport gratuit”, în coș, în coșul lateral și la comandă. Pragul vine din metoda de livrare gratuită. |
| `vacanta` | Vacanță | Scrii prima și ultima zi în care nu lucrezi. Ziua de livrare se mută singură, iar clientul vede anunțul pe site, la comandă și în email. Dacă vrei, magazinul nu primește comenzi cât lipsești. |
| `urmarire` | Unde e comanda mea | Pagină în care clientul scrie numărul comenzii și emailul și vede ce s-a făcut, unde e coletul și cum plătește, fără cont. Emailurile de comandă duc direct la ea. Nu arată adresa și telefonul. |

### Pagina de produs și catalog

| Folder | Funcție | Ce face |
|---|---|---|
| `alimente` (oprit) | Alimente | Ingredientele, cu alergenii îngroșați, valorile nutriționale, păstrarea, originea și prețul pe kilogram, cum cere Regulamentul (UE) 1169/2011 la vânzarea online. Vezi „Tipuri de magazin”. |
| `bauturi` (oprit) | Băuturi (garanție SGR și 18+) | Garanția SGR separat de preț, în coș, în comandă și pe factură, dată înapoi la retur. Tăria alcoolică și bifa „Am împlinit 18 ani” la comandă, pentru alcool și energizante. |
| `cautare-live` | Căutare cu rezultate pe loc | Produse și categorii pe măsură ce scrii. Înțelege pluralul, mai multe cuvinte, greșelile mici de scriere, lipsa diacriticelor și codul unei variante. Ține minte ce au căutat clienții și nu au găsit. |
| `comparare` | Comparare produse | Până la 4 produse alăturate: preț, stoc, dimensiuni și toate atributele. |
| `cos-lipit` | Buton de coș mereu vizibil | Pe pagina de produs, numele, prețul și butonul rămân jos pe ecran când derulezi. |
| `cosmetice` (oprit) | Cosmetice | Lista de ingrediente (INCI), termenul după deschidere, la ce și cum se folosește, prețul pe litru. |
| `electrice` (oprit) | Electrice și electronice | Timbrul verde scris pe produs, în comandă și pe factură. Clasa energetică lângă preț, cu eticheta și fișa produsului la un clic. Clientul poate cere preluarea aparatului vechi. |
| `favorite` | Favorite | Inimă pe fiecare produs și pagină cu lista. Merge și fără cont; după autentificare, lista rămâne în cont. |
| `ghid-marimi` | Ghid de mărimi | O pagină aleasă pe categorie se deschide în fereastră, lângă alegerea mărimii. |
| `insigne` | Insigne pe produse | Reducerea în procente, „Nou”, „Ultimele bucăți”, „Cel mai vândut” și un text propriu pe produs. Se calculează din date reale. |
| `intrebari` | Întrebări despre produs | Clienții întreabă pe pagina produsului. Răspunzi din administrare; clientul primește răspunsul pe email, iar întrebarea apare public. |
| `mostre` | Mostre de culoare și butoane pentru variante | Înlocuiește listele de variante cu butoane și mostre de culoare. Arată culorile și în grila de produse, și în filtre. Când cineva filtrează după o culoare, produsele din listă apar în culoarea aceea. Varianta epuizată e tăiată cu o linie, dar se poate alege pentru alerta de stoc. |
| `partajare` | Trimite unui prieten | Buton care deschide meniul de partajare al telefonului sau copiază linkul. Fără scripturi de la rețele sociale. |
| `personalizare` | Produse personalizate | Clientul scrie textul gravat, alege din lista ta sau trimite o poză, cu sau fără preț în plus. Cu text sau poză, produsul nu se mai poate returna, iar clientul vede asta înainte să comande. Vezi „Produse personalizate”. |
| `precomanda` | Precomandă | Pentru produse care încă nu au sosit: butonul devine „Precomandă”, iar data livrării apare pe produs, în coș și în comandă. |
| `pret-euro` (oprit) | Preț orientativ în euro | Sub prețul în lei apare echivalentul în euro, la cursul BNR al zilei. Plata rămâne în lei. Dacă vrei ca omul să aleagă moneda, folosește `monede`. |
| `pret-unitate` (oprit) | Preț pe kg, litru sau metru | Lângă preț apare și cât costă un kilogram, un litru, un metru sau o bucată (HG 947/2000). Pe produs scrii doar cantitatea, de exemplu „500 g”. Pornește singură la `alimente`, `bauturi` și `cosmetice`. |
| `recenzii` | Recenzii verificate, cu poze | Doar cine a cumpărat poate scrie. Se pot adăuga până la 3 poze. După livrare, clientul primește un email care îi cere părerea; linkul din el merge și pentru comenzile fără cont. Pe site, „Ana Pop” apare ca „Ana P.”. |
| `stoc-alerta` | Anunță-mă când revine în stoc | La produsele și variantele epuizate, clientul lasă emailul și primește un mesaj automat când revin. Lista e în WooCommerce > Notificări. |
| `vazute-recent` | Văzute recent | Ultimele produse văzute, pe pagina de produs și oriunde pui [vazute_recent]. Lista stă doar în browserul clientului. |
| `vizualizare-rapida` | Vizualizare rapidă | Produsul într-o fereastră, direct din listă, cu alegerea variantei și adăugare în coș. |

### Vânzare și fidelizare

| Folder | Funcție | Ce face |
|---|---|---|
| `card-cadou` | Carduri cadou | Clientul cumpără un card, scrie cui îl trimite și un mesaj. Destinatarul primește codul pe email. Soldul nefolosit rămâne pe card. |
| `cerere-oferta` (oprit) | Cerere de ofertă | Pentru firme sau produse la comandă: în loc de coș apare „Cere ofertă”. Clientul strânge mai multe produse într-o cerere, tu îi răspunzi cu prețuri din panou, iar oferta acceptată devine comandă. Vezi „Prețuri pentru firme și oferte”. |
| `cos-abandonat` | Recuperare coș abandonat | Două emailuri către cine a început comanda și nu a terminat-o, cu link care reface coșul. Opțional, reducere în al doilea. |
| `cumparate-impreuna` | Cumpărate împreună | Pe pagina produsului, un set de produse care se adaugă în coș dintr-un clic, cu reducere opțională. Se alege pe produs, în fila Produse legate. |
| `emag` (oprit) | eMAG Marketplace | Vinzi și pe eMAG sau Fashion Days, fără două evidențe: prețurile și stocurile pleacă singure din magazin, comenzile de acolo intră în lista ta, iar AWB-ul și factura se fac din ele. Vezi „eMAG Marketplace”. |
| `limbi` (oprit) | Mai multe limbi | Magazinul întreg și în engleză, la adresele care încep cu `/en/`, cu emailurile comenzii în limba clientului. Textele șablonului vin traduse; produsele, paginile și meniul le traduci în Magazin > Traduceri. Vezi „Mai multe limbi și monede”. |
| `monede` (oprit) | Prețuri și în alte monede | Clientul alege moneda și vede prețurile la cursul BNR al zilei, iar în coș și la comandă și suma exactă în lei. Comanda, plata și factura rămân în lei. Vezi „Mai multe limbi și monede”. |
| `newsletter` | Newsletter cu cupon de bun venit | Formular [newsletter], bifă la comandă și fereastră opțională. Abonarea se confirmă pe email, apoi vine cuponul. Lista se exportă în CSV sau ajunge singură în Brevo ori MailPoet, cu funcția `campanii`. |
| `numaratoare` | Numărătoare la promoții | Arată cât mai ține reducerea, din data reală de sfârșit pusă pe produs. Fără dată de sfârșit, nu apare. |
| `preturi-firme` (oprit) | Prețuri pentru firme | Revânzătorii, firmele sau colaboratorii văd prețurile lor, cu și fără TVA, după ce intră în cont. Reducerile se scriu pe tip de client. Vezi „Prețuri pentru firme și oferte”. |
| `promotii` | Promoții pe categorii | Reducere procentuală pe o categorie sau pe tot magazinul, cu dată de început și de sfârșit. Dacă produsul are deja un preț redus, rămâne cel mai mic. |
| `puncte` | Puncte de fidelitate | Clienții cu cont strâng puncte la fiecare comandă finalizată și le folosesc la următoarea. La anulare sau retur, punctele se întorc; la un retur parțial se scad cele primite pentru suma dată înapoi. |
| `rate` (oprit) | Rate | Rata lunară scrisă pe produs, în coș și la comandă, cu dobânda, DAE și totalul cerute de lege. Carduri cu rate fără dobândă, prin PayU sau Netopia, și credit prin tbi bank. Vezi „Rate”. |
| `reducere-cantitate` | Reducere la cantitate | Preț mai mic de la un număr de bucăți în sus. Regula generală se pune aici, iar pe produs se poate schimba (fila General). |

### Marketing și SEO

| Folder | Funcție | Ce face |
|---|---|---|
| `anunt` | Bară de anunț | Un rând deasupra antetului, pentru transport gratuit sau promoții. Se poate programa. Cât ține anunțul de vacanță, îi lasă locul. |
| `campanii` (oprit) | Campanii pe email și SMS | Abonații care au confirmat ajung singuri în Brevo sau MailPoet. Dezabonările merg în ambele sensuri. Cu Brevo se poate cere la comandă și acordul pentru SMS. Vezi „Campanii pe email și SMS”. |
| `feed-produse` | Feed Google, Meta, TikTok și Compari | Fișier XML cu toate produsele și variantele, la /feed-produse.xml, cu perioada reducerii și, dacă vrei, costul livrării. Se pune în Merchant Center, Meta Commerce Manager sau TikTok. Cel pentru Compari se pornește separat. Vezi „Google, Meta, TikTok și Compari”. |
| `masurare` | Evenimente GA4 pentru Tag Manager | Vizualizare produs și listă, adăugare în coș, început de comandă, livrarea și plata alese, achiziție cu valoarea reală. Achiziția se trimite o singură dată. Cu un cod GA4 și cheia lui, vânzările anulate, refuzate sau rambursate se scad singure din rapoarte. |
| `meta-tiktok` | Meta și TikTok | Pentru pluginurile oficiale Meta și TikTok: pornesc doar cu acordul din banner și numără o vânzare o singură dată, după ce e confirmată. Magazin > Verificare spune dacă o rețea e numărată de două ori sau pornește fără acord. Vezi „Google, Meta, TikTok și Compari”. |
| `redirectionari` | Redirecționări | Adresele magazinului vechi duc, cu 301, la produsele noi. Le lipești sau le încarci în Magazin > Redirecționări; acolo se strâng și adresele căutate care nu mai există. Vezi „Mutarea de pe alt site”. |
| `seo` | SEO | Titlu și descriere pentru fiecare pagină, produs și categorie, imagine pentru rețele sociale, date structurate despre firmă. Se oprește singur dacă instalezi Yoast sau Rank Math. |
| `whatsapp` | Buton WhatsApp | Buton fix pentru WhatsApp, care se dă la o parte când ar acoperi un buton sau un link. În coș e un rând sub total, iar la comandă lipsește. Pe pagina unui produs, mesajul începe cu numele și linkul lui. Apare doar dacă scrii numărul. |

### Tehnic și administrare

| Folder | Funcție | Ce face |
|---|---|---|
| `actualizari` | Actualizări din panou | Versiunile noi ale pluginului și ale temei apar în Panou control > Actualizări și se instalează de acolo. Setările, comenzile și paginile rămân. Se instalează doar ce e semnat cu cheia ta. Vezi „Versiuni noi pentru magazinele lansate”. |
| `angajati` | Angajați | Rolul „Angajat”, pentru cine pregătește comenzile: vede comenzile, lista „De făcut azi” și ghidul, dar nu rapoartele, setările sau celelalte conturi. Vezi „Angajații și jurnalul”. |
| `borderou-ramburs` | Banii de la curier | Încarci borderoul de ramburs și vezi ce comenzi livrate nu au fost plătite. La fiecare comandă rămâne scris când au venit banii. Vezi „Banii: curier, contabil, profit”. |
| `contact` | Formular de contact | Formular [contact], cu protecție anti-spam. Mesajele ajung pe email și rămân salvate în administrare. |
| `copii-siguranta` | Copii de siguranță | În fiecare noapte, o copie completă a magazinului, cu pluginul UpdraftPlus. Dacă trec două zile fără o copie bună, apare în „De făcut azi”. |
| `curatenie` | Pagini mai ușoare | Scoate din pagini scripturile de emoji, versiunea WordPress și linkurile care nu se folosesc. |
| `doi-pasi` | Autentificare în doi pași | După parolă, administratorii scriu și un cod primit pe email sau luat din aplicația de pe telefon, prin pluginul oficial Two Factor. Pornește singură după ce confirmi emailul de probă. |
| `erori` | Alertă la erori | Când o pagină se oprește cu eroare, apare în WooCommerce > Stare > Jurnale și primești un email, cel mult unul pe oră pentru aceeași eroare. Când un email nu pleacă, vezi în administrare care și către cine. |
| `furnizori` | Prețuri și stoc de la furnizori | Încarci lista furnizorului sau pui linkul către ea. Magazinul ține minte ce e în fiecare coloană și îți arată ce se schimbă înainte să aplici. Vezi „Produse din Excel și de la furnizori”. |
| `ghid` | Ghid în panou | Magazin > Ghid: cum pregătești o comandă, faci un AWB, dai banii înapoi, adaugi un produs. Pașii se potrivesc cu funcțiile pornite și cu drepturile celui care citește. Angajații îl au direct în meniu. |
| `imagini-webp` | Imagini WebP | Pozele JPG și PNG încărcate se transformă în WebP la toate mărimile. Originalul rămâne pe server. |
| `import-excel` | Import din Excel | Produse > Importă primește direct fișierul .xlsx. Același fișier încărcat de două ori nu dublează produsele. |
| `jurnal` | Jurnal | Cine a schimbat un preț, un stoc, o comandă sau o setare, când și din cât în cât: Magazin > Jurnal. Ultimele schimbări ale unui produs apar și pe pagina lui. |
| `lista-comenzi` | Plata și livrarea în lista de comenzi | În lista de comenzi vezi dacă s-a plătit, AWB-ul, ultima veste despre colet și cererile de retragere. |
| `lista-pregatire` | Liste pentru depozit | Din comenzile selectate: o listă de cules, cu totalul pe produse, și câte o pagină de pregătire pe comandă, cu adresa, mesajul de cadou și observațiile. |
| `panou-client` | Administrare simplificată | Pentru rolul „Administrator magazin”: meniu scurt, fără reclame și notificări de la pluginuri, cu lista „De făcut azi” pe prima pagină. Pagina de autentificare poartă sigla magazinului. |
| `profit` | Preț de achiziție și profit | Câmp pentru prețul de achiziție la fiecare produs și, în Magazin > Profit, cât a rămas într-o lună după ce scazi marfa, pe produse și pe comenzi. Angajații și clienții nu văd prețurile de achiziție. |
| `raport-contabil` | Raport contabil | Comenzile și retururile unei luni, cu CUI, TVA pe cote și felul plății, într-un fișier Excel pentru contabil: Magazin > Raport contabil. |
| `raport-email` | Raport săptămânal pe email | Lunea dimineața: comenzi, vânzări față de săptămâna trecută, produsele cele mai vândute și stocul pe terminate. |
| `securitate` | Securitate | Limitează încercările de autentificare, corect și în spatele Cloudflare, închide XML-RPC, ascunde numele utilizatorilor, adaugă antete de securitate și capcană anti-bot la înregistrare și recenzii. |
| `smtp` | Email prin SMTP | Emailurile pleacă de pe adresa domeniului, ca să nu ajungă în spam. Fără server completat, WordPress trimite ca de obicei. |

În plus, din WooCommerce: variante, stocuri, cupoane, recenzii, rapoarte, conturi, rambursări. Clientul primește email și când îi anulezi comanda; îl oprești din WooCommerce > Setări > Emailuri. Ce spune emailul de comandă finalizată depinde de drumul ei: „a ajuns” dacă a trecut prin „Expediată”, „a plecat” dacă are doar AWB, altfel „e finalizată”.

### Drumul unei comenzi

| Stare | Când | Ce se întâmplă |
|---|---|---|
| Plată în așteptare | Clientul e pe pagina băncii | Produsele sunt ținute pentru el 2 ore. Dacă nu plătește, comanda se anulează. |
| Eșuată | Banca a refuzat cardul | Produsele nu mai sunt ținute. Clientul primește emailul cu „Plătește comanda” și o poate plăti oricând. |
| În așteptare | Transfer bancar, până ajung banii | Memento, apoi anulare la termen. Când banii au ajuns, o treci tu în „În procesare”. |
| În procesare | Ramburs sau plătită | O pregătești și faci AWB-ul. |
| Expediată | Curierul a ridicat coletul | Emailul „a plecat”, cu linkul de urmărire. Pleacă și factura. |
| Finalizată | Coletul a ajuns | Emailul „a ajuns”, punctele, cererea de recenzie. |
| Refuzată | Clientul nu l-a primit | Nu mai contează ca vânzare, iar cuponul se poate folosi din nou. Produsele nu sunt încă în stoc. La ramburs, refuzul se numără la telefonul clientului. |
| Returnată | Coletul e înapoi la tine | Produsele revin în stoc. Dacă era plătită, apare în „De făcut azi” până dai banii înapoi. Factura unui ramburs neîncasat se stornează singură. |

- **Cu Sameday**, de la „Expediată” încolo stările se schimbă singure, cam la o oră după ce se mișcă coletul. Un colet pierdut sau deteriorat apare în „De făcut azi”; starea o hotărăști tu.
- **Cu alt curier** sau fără contul Sameday, le schimbi tu, din listă sau din comandă. „Expediată” se pune singură când scrii AWB-ul.
- Dacă finalizezi comenzile la expediere, cum se obișnuiește în WooCommerce, merge și așa: treci direct în „Finalizată”.
- **AWB făcut singur**: `"setari": { "stari-comanda": { "awb_auto": 30 } }` îl face la 30 de minute după plată sau, la ramburs, după comandă. Până atunci poți schimba comanda. Dacă nu reușește, vezi de ce în „De făcut azi”.
- Analizele WooCommerce numără o comandă la data plății. La ramburs, asta e ziua livrării.

Legătura cu Sameday e testată doar cu răspunsuri simulate, după documentația și pluginul lor. La primul client cu cont, urmărește câteva colete până la capăt.

### Livrarea: zone, ridicare, vacanță

**Mai multe zone.** Ce scrii direct sub `livrare` e pentru toată țara. La `zone` pui locurile cu alt preț:

```json
"livrare": {
  "sameday": { "acasa": 19.99, "easybox": 12.99 }, "gratuit_de_la": 300, "tari": ["RO"],
  "ridicare": { "nume": "Ridicare din atelier", "adresa": "Str. Olarilor 8, Cluj-Napoca", "program": "luni–vineri, 10–18", "pastrare": 7 },
  "zone": [
    { "nume": "București și Ilfov", "judete": ["B", "IF"], "sameday": { "acasa": 14.99, "easybox": 9.99 }, "gratuit_de_la": 200 },
    { "nume": "Delta Dunării", "judete": ["TL"], "curier": { "nume": "Curier, în 3–5 zile", "pret": 39 }, "gratuit_de_la": 0 },
    { "nume": "Bulgaria", "tari": ["BG"], "curier": { "nume": "Curier, în 4–6 zile", "pret": 60 } }
  ]
}
```

- Toate prețurile sunt finale, cu TVA. Județele se scriu cu codul sau cu numele. `coduri` primește coduri poștale: `"400001"`, `"40*"` sau `"400000-400999"`.
- În loc de `sameday` sau pe lângă el poți scrie `cargus`, `gls`, `packeta` și `fan`: vezi „Cargus, GLS, Packeta, FAN Courier”.
- O zonă din țară ia de sus ce nu scrii la ea: pragul, ridicarea și, dacă nu scrii niciun curier, livrările. `"gratuit_de_la": 0` oprește transportul gratuit acolo, iar `"ridicare": false` ridicarea.
- O zonă din altă țară are doar ce scrii la ea. Cotele de TVA rămân cele din România: întreabă contabilul ce pui pentru țara aceea.
- Fișierul se aplică din nou oricând, cu `wp magazin livrare`. Un județ greșit sau o zonă fără niciun preț se vede ca avertisment. Prețurile Sameday pe zone se schimbă și din WooCommerce > Setări > Livrare, la zonă.
- Dacă bara de anunț promite transport gratuit de la o sumă, iar o zonă are alt prag, apare în Magazin > Verificare.

**Ridicarea personală.** Comanda rămâne „În procesare”. Când e pregătită, apeși „E gata, anunță clientul” în comandă sau alegi mai multe din listă și „Gata de ridicat, anunță clienții”. După ce o ia, o treci în „Finalizată”. Dacă n-a venit până în ziua promisă, apare în „De făcut azi”. Plata pe loc e oprită, fiindcă cere bon fiscal; o pornești cu `"plata": 1` sau din Magazin > Funcții.

**Vacanța.** Se scrie în Magazin > Funcții > Vacanță, cu prima și ultima zi. Anunțul apare cu 7 zile înainte. Se mută ziua de livrare, termenul de plată la transfer și AWB-urile făcute singure; coletele deja plecate se urmăresc mai departe. Dacă oprești și comenzile, produsele rămân la vedere, fără butonul de coș, iar din panou poți scrie comenzi în continuare. Totul revine singur în prima zi de după.

**Localitățile.** Lista vine cu șablonul: catalogul pe care Sameday îl livrează odată cu pluginul lui, plus orașele și sectoarele. În orașele unde fiecare stradă are codul ei poștal, câmpul rămâne gol și îl scrie clientul. Sulina nu e în catalogul lor, dar se poate scrie de mână.

### Retururile

1. **Cererea.** Din cont sau din email, clientul ajunge direct la comanda lui, cu produsele de bifat. Din subsol scrie întâi numărul comenzii și emailul. Cererea pleacă și fără IBAN; i-l cerem din nou pe email.
2. **Tu.** Cererea apare în „De făcut azi”, cu data până la care trebuie dați banii: 14 zile de când a cerut. În comandă, caseta „Retur” are un singur buton pentru pasul la care ești: „Acceptă returul”, „Am primit produsele”, apoi banii. Când accepți, poți face și AWB-ul de retur.
3. **Banii.** Pe card, prin Stripe sau PayU, îi dă magazinul. Altfel copiezi IBAN-ul în aplicația băncii și apeși „Am trimis banii”. Stornoul pleacă singur, dacă ai pornit facturile.

- **Adresa de retur** e sediul. Alta se scrie la `firma.retur` în fișierul clientului.
- **Retur cerut la telefon, pe email sau pe hârtie**: îl înregistrezi tu, din aceeași casetă, cu data la care l-a cerut.
- **Produs folosit**: scazi din sumă și scrii de ce. Clientul vede motivul.
- **Livrarea**: la un retur întreg se dă înapoi mereu. La unul parțial, bifa pornește goală; ce scrie legea despre cazul ăsta nu am găsit, deci întreabă un jurist. Ce alegi se pune la „Retururi” în Magazin > Funcții.
- **IBAN-ul** se vede întreg doar în casetă. După ce ai dat banii rămân ultimele 4 caractere.
- Un colet venit înapoi („Returnată”) sau o comandă anulată cu returul deschis trece direct la bani.

### Comenzile cu probleme

**Colete refuzate.** Se numără comenzile cu ramburs trecute în „Refuzată”, după telefon, oricum ar fi scris. La al doilea refuz în 12 luni, plata la livrare nu mai apare pentru numărul acela, iar pagina de comandă îi spune clientului ce poate face. Ambele cifre se schimbă din Magazin > Funcții.

- **O greșeală** se corectează în Magazin > Colete refuzate: scoți un refuz de la socoteală sau permiți din nou rambursul. Tot acolo oprești tu un număr, de exemplu după o comandă falsă.
- **La ridicarea personală** plata pe loc nu se oprește: niciun curier nu face drumul degeaba.
- **Confirmarea din email** vine oprită. Cu `"confirmare": "refuz"` o cer doar cei care au mai refuzat un colet, cu `"toate"` toți cei cu ramburs. Până apasă butonul, comanda stă în „De făcut azi” și AWB-ul automat așteaptă.
- **Istoricul e dată personală.** Se șterge singur la termen, intră în copia și în ștergerea cerute din cont, chiar dacă ai oprit funcția între timp, iar politica de confidențialitate spune ce se ține, cât și de ce. Dacă politica e scrisă de altcineva, Magazin > Verificare îți spune ce lipsește din ea.

**Comenzi duble.** Magazinul caută după telefon și email comenzile neplecate făcute la mai puțin de 24 de ore una de alta. Pe amândouă scrie care e cealaltă, iar caseta „Altă comandă a clientului” are butonul potrivit:

- **Ambele neplătite**: „Unește” mută produsele într-o singură comandă, cu un singur transport și o singură taxă de ramburs. Vezi totalul înainte să apeși, iar clientul primește un email cu el. Dacă aveau deja facturi, se stornează și se face una nouă.
- **Una e plătită**: rămân două comenzi, fiecare cu factura ei, dar „Pune-le în același colet” le trimite cu un singur AWB. Curierul cere doar banii comenzii neplătite.
- **Sunt chiar două comenzi**: spui asta o dată și nu mai întreabă.

**Schimbul de produs.** În formularul de retur, lângă fiecare produs, clientul poate alege altă variantă în loc de bani: la același preț și aflată în stoc. Nu îi trebuie IBAN.

1. Când accepți, magazinul face o comandă nouă, fără plată, și pune produsele deoparte.
2. Când primești produsele vechi, comanda nouă trece singură în lucru. Cu `"schimb-produs": { "cand": "acum" }` pleacă imediat ce accepți, dacă cea veche e încasată.
3. În rapoarte, produsul vechi iese din comanda lui și intră cel nou, deci vânzarea nu se numără de două ori. Cu facturile pornite, cel vechi se stornează, iar cel nou are factura lui.

Clientul poate cere în aceeași cerere bani pentru un produs și schimb pentru altul. Dacă produsele vechi nu vin în 14 zile, schimbul apare în „De făcut azi”.

**AWB-ul de retur.** Pe contul Sameday al clientului trebuie să fie serviciul „Locker Retur”: îl ceri de la ei, apoi actualizezi lista de servicii din setările pluginului lor. De atunci, la „Acceptă returul” apare bifa „Fă AWB-ul prin Sameday”.

- **Clientul** primește un cod prin email și îl scrie pe ecranul oricărui easybox. Coletul trebuie să aibă cel mult 20 kg și să încapă într-un sertar.
- **Drumul** îl plătești tu. Dacă vrei să îl plătească cel care returnează, `"awb-retur": { "cost": 14.99 }` scade suma din banii înapoi; clientul o vede în email și poate trimite coletul și altfel. La un schimb nu se scade nimic.
- **Când ajunge coletul**, apare în „De făcut azi”. La fel dacă se pierde sau se strică.
- **La alt curier**, faci AWB-ul în contul lui și îl scrii în aceeași casetă.

Ce nu e probat: numele serviciului „Locker Retur” și codul pentru easybox sunt luate din descrieri publice, nu dintr-un cont adevărat. La primul client cu serviciul pornit, fă un retur de probă până la capăt.

### Comanda telefonică

WooCommerce > Comenzi > Adaugă comandă. Adaugi produsele, scrii adresa, apoi alegi livrarea și plata în caseta „Livrare și plată”. Dacă lipsește easybox-ul sau telefonul clientului, comanda rămâne în așteptare și nu pleacă niciun email. Un preț de transport scris de tine în rândul lui rămâne cel scris.

Regulile care țin de coș nu se aplică aici: reducerea la cantitate, comanda minimă, punctele. Un cupon se pune din butonul „Aplică cuponul”. Prețurile pentru firme se aplică, dacă alegi clientul înaintea produselor.

### Prețuri pentru firme și oferte

Două funcții care merg împreună sau separat. În fișierul clientului: `"module": { "preturi-firme": 1, "cerere-oferta": 1 }`.

**Prețuri pentru firme.** Tipurile de client și reducerile lor se scriu câte una pe rând, în Magazin > Funcții sau în fișier:

```
"preturi-firme": { "reguli": "Revânzători | toate | 15\nRevânzători | vaze | 20\nHoteluri | toate | 10" }
```

- **Regula unei categorii** o înlocuiește pe cea generală. Cu `0`, tipul nu are reducere acolo.
- **Un preț anume** pentru un tip îl scrii pe produs, în Generale, sau în fișierul Excel, în coloana „Preț pentru Revânzători”. Trece înaintea regulilor.
- **Doar clientul intrat în cont** își vede prețul: în listă, pe produs, în coș și la comandă, cu valoarea fără TVA dedesubt. Vizitatorii, Google și feedurile văd prețul din magazin.
- **Reducerile nu se adună.** Dacă o promoție e mai bună decât prețul lui, clientul o plătește pe ea. Reducerea la cantitate și cupoanele nu scad și din prețul de firmă; pentru cupoane se poate schimba, cu `"cupoane": 1`. Cardurile cadou merg oricum.
- **Cine vrea un astfel de cont** îl cere din pagina „Prețuri pentru firme”. Răspunzi în Magazin > Clienți firme, unde vezi și ce spune ANAF despre CUI. Tot acolo adaugi un client după email.

**Oferte.** Setarea `unde` spune la ce produse apare „Cere ofertă”: `"fara_pret"` (cele fără preț și cele bifate), `"toate"` sau `"firme"`, pentru un magazin en-gros: vizitatorii cer ofertă, iar firmele cu cont văd prețurile lor și cumpără. Cu `"cos": 1` apare și în coș „Cere ofertă pentru coș”.

1. Clientul adună produsele dintr-o pagină în alta și trimite o singură cerere.
2. În Magazin > Cereri de ofertă pui prețurile, cu sau fără TVA, transportul, termenul și un mesaj. „Trimite oferta pe email” îi dă un link.
3. Din link, clientul acceptă și comandă ca de obicei. Prețurile și cantitățile din ofertă rămân cele convenite, iar cupoanele nu se aplică la ele.
4. Dacă acceptă la telefon, „Fă comanda acum” face comanda din panou.

- **O ofertă se comandă o singură dată și doar până la termen.** Comanda anulată o redeschide.
- **Stocul nu oprește o ofertă trimisă**, fiindcă ai promis-o. Când răspunzi, panoul îți spune dacă nu ai destule bucăți.
- **La produsele cu „Preț la cerere”**, prețul nu apare nicăieri: nici în filtre, nici în datele pentru Google, nici în feeduri.

### Banii: curier, contabil, profit

**Banii de la curier**, în Magazin > Banii de la curier:

1. Descarci borderoul de ramburs din contul de curier, în Excel sau CSV, și îl încarci.
2. Magazinul găsește singur coloanele și leagă fiecare rând de comanda lui, după AWB. Dacă nu le nimerește, le alegi tu.
3. Vezi ce a găsit și confirmi. Abia atunci scrie în comenzi ziua și suma.

- **Livrate, fără bani**: după 7 zile de la livrare, comanda apare în listă și în „De făcut azi”. Zilele se schimbă din Magazin > Funcții.
- **De lămurit**: altă sumă decât trebuia, comandă plătită deja cu cardul sau trecută ca refuzată. Rămân acolo până le bifezi.
- **Borderou greșit**: îl scoți din listă, iar comenzile lui așteaptă din nou banii.
- Fișierul are nume și adrese de clienți, deci se șterge după ce confirmi.

**Raportul contabil.** Alegi luna și descarci fișierul Excel. Totalul e exact suma comenzilor: pornește de la TVA-ul scris în ele, nu îl socotește din nou. Dacă magazinul face și facturile, luna e cea din data facturii; altfel, cea în care s-au încasat banii, iar un ramburs se socotește încasat la livrare. Comenzile fără factură și cele cu TVA-ul stricat de o modificare făcută de mână apar la „De verificat”.

**Profitul.** Prețul de achiziție se scrie în pagina produsului, fără TVA dacă firma e plătitoare. Vine și singur, din lista furnizorului sau dintr-un Excel cu o coloană „Preț de achiziție”.

- La vânzare, comanda ține minte prețul de achiziție din ziua aceea. Dacă îl schimbi mai târziu, lunile trecute rămân cum erau; dacă l-ai scris greșit, „Pune prețurile din produse” corectează luna.
- Nu sunt scăzute transportul plătit curierului, reclamele, comisioanele și salariile.
- Produsele fără preț de achiziție sunt arătate separat și nu intră în profit. La unul care nu te-a costat nimic scrii 0,01.
- La o comandă rambursată toată, marfa se socotește întoarsă la tine.

Borderoul e încercat cu tabele făcute de noi. Curierii nu își publică formatul, deci la primul client uită-te la ce a găsit înainte să confirmi. Raportul trebuie văzut o dată de contabil: întreabă-l după ce dată vrea luna și dacă îi ajung coloanele.

### Angajații și jurnalul

Contul se face din Utilizatori > Adaugă utilizator, cu rolul „Angajat”. Omul vede comenzile, returul până la pasul banilor, listele pentru depozit, AWB-urile și ghidul. Din Magazin > Funcții > Angajați îi mai poți da două drepturi:

- **Produse**: prețuri, stoc, descrieri și poze. De șters, șterge doar cine administrează magazinul.
- **Banii înapoi**: rambursările și pasul „Am trimis banii” din retur.

Cât timp funcția e oprită, angajații nu mai intră în administrare.

Jurnalul ține minte cine a schimbat prețuri, stocuri, produse, cupoane, comenzi, setări, zone de livrare și drepturi. Parolele și cheile apar doar ca „schimbate”, iar la o adresă scrie ce câmp s-a schimbat, nu și ce era în el. Se păstrează 30 de zile. Un asemenea jurnal poate fi socotit monitorizare la locul de muncă, iar [Legea 190/2018, art. 5](https://www.dataprotection.ro/servlet/ViewDocument?id=1520), cere să îi anunți pe angajați dinainte. Dacă se aplică și aici nu am găsit scris negru pe alb, deci întreabă un jurist înainte să mărești termenul.

### Produse din Excel și de la furnizori

**Importul.** Produse > Importă primește direct fișierul .xlsx. Coloanele cu nume obișnuite („Cod”, „Denumire”, „Preț”, „Stoc”, „Categorie”, „Poze”) se potrivesc singure, chiar dacă numele lor nu sunt pe primul rând. Produsele fără cod se recunosc după nume, deci nici ele nu se dublează. Pagina are și un model de descărcat.

**Lista unui furnizor**, în Magazin > Furnizori:

1. Încarci fișierul sau pui linkul către el. Merge și un tabel Google la care are acces oricine are linkul.
2. Arăți o singură dată ce e în fiecare coloană și scrii cât pui peste prețul de cumpărare.
3. Vezi ce prețuri și ce stocuri se schimbă, apoi apeși „Aplică în magazin”.

- **Cum se potrivesc produsele**: după cod, după codul de bare sau după codul de la furnizor, scris pe produs. Cele care nu sunt în magazin se pot adăuga ca ciorne.
- **În fiecare noapte**: un fișier de la un link se poate aduce și aplica singur. Dacă lipsește, e trunchiat, are alte coloane sau arată ciudat, nu schimbă nimic și primești un email.
- **Prețurile care sar** cu peste 30% te așteaptă pe tine. Procentul se schimbă din Magazin > Funcții.
- **Doi furnizori pentru același produs**: îl actualizează doar unul, primul care l-a găsit. Pe celălalt îl alegi din pagina produsului, la Inventar.
- **Ce nu merge**: fișierele .xls vechi, care se salvează întâi ca .xlsx, și cele XML.

Totul e încercat cu fișiere făcute de noi. La primul furnizor adevărat, uită-te la lista schimbărilor și lasă actualizarea de noapte oprită câteva zile.

### Mutarea de pe alt site

1. Înainte să închizi magazinul vechi, scoate din el lista produselor, cu adresă și cod, și `sitemap.xml`. Din Google Search Console, exportă paginile pe care intră lumea.
2. Încarcă-le în Magazin > Redirecționări. Fiecare adresă veche se leagă de produsul cu același cod; dacă nu are cod, de cel cu același nume în adresă. Dacă fișierul de import are o coloană „Adresa veche”, adresele intră odată cu produsele.
3. La cele rămase alegi tu unde duc. Până atunci, Magazin > Verificare îți spune câte sunt.

- O adresă veche e legată de produs, nu de adresa lui: dacă o schimbi, cea veche îl urmează.
- `/blog/*` spre `/noutati/*` mută un dosar întreg.
- După lansare, ce caută lumea și nu mai există se strânge în aceeași pagină. O adresă căutată de cel puțin cinci ori apare și în „De făcut azi”.
- Dacă se schimbă și domeniul, cel vechi trebuie să ducă la aceeași găzduire. Altfel cererile nu ajung la magazin.
- O adresă ca `product_info.php?products_id=12` ajunge la magazin doar dacă găzduirea trimite spre WordPress și fișierele `.php` care lipsesc. Pe unele servere Nginx nu o face: încearcă una.

E încercat cu adrese inventate, de forma celor din OpenCart, PrestaShop și WooCommerce, nu cu ale unui magazin adevărat.

### Producătorul, avertismentele și eticheta GARAN

Producătorul obișnuit se scrie o dată, în fișierul clientului: `"setari": { "siguranta-produs": { "producator": "…", "producator_adresa": "…", "producator_contact": "…" } }`. Dacă marfa vine din afara UE, adaugi și `responsabil`, `responsabil_adresa`, `responsabil_contact`. Un produs cu alt producător le are pe ale lui, în fila „Producător și siguranță”.

La un catalog mare, le aduci din CSV (Produse > Importă). Coloanele cu numele acestea se potrivesc singure: `Producător`, `Adresa producătorului`, `Contactul producătorului`, `Responsabil în UE`, `Adresa responsabilului în UE`, `Contactul responsabilului în UE`, `Model, tip sau lot`, `Avertismente`, `Garanția producătorului (ani)`, `Marca garanției`, `Modelul garanției`. Exportul de produse le cuprinde și el.

Eticheta GARAN apare doar când scrii o garanție a producătorului de cel puțin 3 ani și marca. Fișierele ei și notificarea sunt cele de pe commission.europa.eu; nu le modifica.

### Tipuri de magazin

În fișierul clientului pornești doar ce vinde: `"module": { "alimente": 1 }`, `"electrice": 1`, `"bauturi": 1` sau `"cosmetice": 1`. Dacă doar o parte din magazin e de felul acela, scrii categoriile: `"setari": { "alimente": { "categorii": "Dulciuri, Conserve" } }`. Fără categorii, tot magazinul e de felul lui.

- **Pe produs** apare o filă nouă („Aliment”, „Electrice”, „Băutură”, „Cosmetic”), iar cantitatea se scrie sub preț: `500 g`, `0,75 l`, `6 x 330 ml`. La un catalog mare, Produse > Exportă scoate fișierul cu toate coloanele; îl completezi și îl aduci înapoi.
- **Ce lipsește** la fiecare produs scrie în Magazin > Verificare, cu link către lista lor.
- **Alimente.** Alergenii bifați se îngroașă singuri în lista de ingrediente. Valorile nutriționale se pot scrie și la vrac, și la produsele făcute în cantități mici, dar nu ți le cere.
- **Electrice.** Timbrul verde e deja în preț: scrii doar cât din el este. Eticheta energetică e poza de la furnizor sau pagina din registrul european (numărul EPREL).
- **Băuturi.** Garanția SGR e 0,50 lei pe ambalaj, pentru toate felurile de ambalaj. Pe produs scrii câte ambalaje are: 1 la o sticlă, 6 la un bax. Se adună o singură dată, sub produse, fără TVA, și se dă înapoi cu produsul returnat. La un schimb nu se cere încă o dată.
- **Peste 18 ani.** Alcoolul de peste 1,2% și energizantele cer bifa de vârstă la comandă. La Apple Pay și Google Pay nu ai unde bifa, deci cu un astfel de produs în coș clientul e trimis la pagina de comandă. Poți porni și întrebarea de la intrarea în magazin sau poți scoate la aceste produse easybox-ul și celelalte puncte de ridicare, unde coletul îl ia oricine are codul.
- **Cosmetice.** Avertismentele și firma responsabilă se scriu la „Producător și siguranță”.

Textele de lege citite: Regulamentul (UE) 1169/2011, anexele despre eticheta energetică, HG 1074/2021 (SGR), OUG 5/2015. Pentru HG 947/2000 (prețul pe unitate) și pentru cosmetice am avut doar surse secundare, iar că garanția SGR nu are TVA o confirmă contabilul. Încărcătorul comun (pictograma de la telefoane, tablete, laptopuri) nu e făcut: îl pui în pozele produsului.

### Produse personalizate

Pe produs, în fila „Personalizare”, adaugi câmpuri: text scurt, text lung, alegere dintr-o listă sau poză. Fiecare poate fi obligatoriu sau cu preț în plus; la liste, prețul se scrie la opțiune: `Argintiu +10`.

- **Prețul** se schimbă pe pagină cât completează clientul. Suma în plus nu se micșorează la reduceri și nici la puncte.
- **Returul.** Un produs cu text sau poză de la client nu se poate returna dacă se răzgândește (OUG 34/2014, art. 16 lit. c). Clientul vede asta lângă câmpuri, în coș, la comandă și în email, iar formularul de retur nu i-l mai oferă. O alegere din lista ta, ca o culoare, nu îi ia dreptul: așa explică și [ghidul Comisiei Europene](https://enterprise.gov.ie/en/legislation/legislation-files/european-commission-guidance-document-on-directive-2011-83-eu-on-consumer-rights.pdf).
- **Poza** se verifică înainte să plece: JPG, PNG sau WebP, cât de mare poate fi și câți pixeli are latura mică. O vezi în comandă și pe lista de pregătire, cu link de descărcare. Nimeni altcineva nu o poate deschide.
- **Pozele se șterg singure** la 6 luni după comandă, iar cele din coșuri neterminate după 14 zile. Termenul se schimbă din Magazin > Funcții și apare lângă câmp. În politica de confidențialitate îl scrie `[personalizare]`.

### Mai multe limbi și monede

În fișierul clientului: `"module": { "limbi": 1, "monede": 1 }`, iar la `setari` alegi limbile și monedele: `"limbi": { "en": 1 }`, `"monede": { "eur": 1 }`. Clientul le schimbă din antet sau din subsol și rămâne pe aceeași pagină.

**Limbile.** Magazinul lucrează în română și se traduce la afișare, deci comenzile, facturile, rapoartele și panoul rămân în română.

- **Engleza** are deja traduse textele șablonului, paginile legale și emailurile. La altă limbă le traduci și pe ele.
- **Ce traduci tu**: produsele, categoriile, paginile scrise de tine, meniul. În Magazin > Traduceri scrii direct sau descarci un Excel pe care îl poți trimite unui traducător.
- **Ce nu e tradus apare în română**, deci din pagină nu lipsește nimic. Dacă schimbi un text în română, traducerea veche nu mai apare și îl găsești din nou pe listă.
- **Un text nou scris de tine în plugin** primește și un rând în `plugin/magazin-ro/module/limbi/texte/en.php`. Scrie propoziția întreagă la un loc, nu lipită din bucăți: se traduce propoziție cu propoziție.
- **WordPress și WooCommerce** au traducerile lor. Dacă lipsesc pentru o limbă, Magazin > Traduceri le descarcă de pe wordpress.org.
- **Google** primește adresele din fiecare limbă, legate între ele, și harta site-ului cu toate.
- **Paginile legale în engleză** sunt traducerea fidelă a celor românești, nu texte pentru legea altei țări.
- **Notificarea europeană despre garanție** nu o traduci: șablonul are fișierul oficial în fiecare limbă. Ucraineana și rusa nu sunt limbi ale Uniunii, deci acolo apare cea în engleză.

**Monedele.** Se schimbă doar ce scrie în pagină, la cursul BNR al zilei. Coșul se socotește în lei, iar comanda, plata și factura rămân în lei:

- Între rezidenți, [Regulamentul BNR 4/2005](https://legislatie.just.ro/Public/DetaliiDocumentAfis/85170), schimbat prin [6/2012](https://legislatie.just.ro/Public/DetaliiDocumentAfis/138131), cere plata în lei. Unui client din altă țară care plătește cu cardul îi face schimbul banca lui.
- Lângă total apare „Plătești în lei”, cu suma exactă și ziua cursului.
- Cine intră pe paginile în engleză vede întâi euro. Se oprește din Magazin > Funcții.
- Dacă găzduirea nu ajunge la bnr.ro, rămâne ultimul curs, iar Magazin > Verificare îți spune din ce zi e.

**Clienții din alte țări** își scriu telefonul cu prefix și, la firme, codul de TVA. Factura unei firme din altă țară se face de mână: TVA-ul depinde de codul ei, verificat în VIES.

## Integrări

Se trec în `integrari` în fișierul clientului și se instalează singure. Ce cere contul clientului **nu e probat aici**.

| Pentru | Nume în `integrari` | Îți trebuie de la client |
|---|---|---|
| Card, prin Stripe, PayU sau Netopia | nimic: se scrie în `plati`, vezi „Plata cu cardul” | contul de comerciant și cheile lui |
| Rate cu cardul, prin PayU sau Netopia | nimic: e funcția `rate`, vezi „Rate” | ratele activate în contractul de plăți și lista cardurilor |
| Rate, tbi bank | nimic: se instalează singur când fișierul pune `tbi` la `rate` | contract, codul și cheia de comerciant, exemplul de calcul |
| Facturi, SmartBill sau Oblio | nimic: e funcția `facturi`, vezi „Facturile” | emailul contului, cheia API, seria de facturi |
| Curier Sameday și easybox | `samedaycourier-shipping` (deja în exemplu) | utilizator și parolă API |
| Curier Cargus | nimic: se instalează singur când `cargus` e scris la `livrare` | cheie API, utilizator și parolă |
| Curier GLS | nimic: la fel, cu `gls` | numărul de client, utilizator și parolă MyGLS |
| Curier Packeta | nimic: la fel, cu `packeta` | parola API și expeditorul |
| Curier FAN | nimic: e funcția `fan`, fără plugin | ID-ul de client, utilizator și parolă selfAWB |
| eMAG Marketplace, Fashion Days | nimic: e funcția `emag`, vezi „eMAG Marketplace” | cont de vânzător, un utilizator cu drept la API și adresa IP a serverului trecută în cont |
| Google: Analytics, Ads, Merchant Center | nimic: codul GTM se scrie la `cookies` | containerul Tag Manager, contul Merchant Center |
| Meta (Facebook, Instagram) | `facebook-for-woocommerce` | contul de Business, cu pixelul lui |
| TikTok | `tiktok-for-business` | contul de reclame |
| Compari | nimic: e în funcția `feed-produse` | contul de magazin de la ei |
| Campanii, Brevo | nimic: e funcția `campanii` | contul și cheia API; SMS-urile se plătesc la ei |
| Campanii, MailPoet | nimic: se instalează singur când fișierul îl alege la `campanii` | nimic; peste numărul gratuit de abonați, un plan plătit |
| Copii de siguranță | `updraftplus` (deja în exemplu) | cont Google Drive sau Dropbox |
| Autentificare în doi pași | `two-factor` (deja în exemplu) | nimic |

Pentru EuPlătesc și FGO nu am găsit plugin oficial pe wordpress.org; se iau de la furnizor.

Coșul și comanda folosesc varianta clasică WooCommerce, nu cea cu blocuri, pentru că pluginul Cargus se leagă doar de ea. Comenzile se scriu și în tabelele vechi, pentru pluginurile care încă le citesc de acolo.

### Sameday și easybox

În fișierul clientului: `"livrare": { "sameday": { "acasa": 19.99, "easybox": 12.99 } }`, prețuri finale cu TVA. Fără cont Sameday, clientul poate alege livrarea la easybox și plasa comanda, dar AWB-uri nu se pot face.

Când ai contul clientului:

1. WooCommerce > Setări > Livrare > SamedayCourier: utilizator și parolă, salvezi.
2. Tot acolo, imporți serviciile, punctele de ridicare și lockerele. Prețurile și numele din șablon se pun la loc singure.
3. O comandă de probă la easybox și un AWB, apoi îl anulezi.
4. În Magazin > Verificare, rândul „Contul Sameday” trebuie să fie în regulă. De atunci, stările comenzilor se schimbă după colet.

**Când apare easybox.** Dimensiunile și greutatea produselor din coș se compară cu cel mai mare sertar (47 × 44,5 × 39 cm, 20 kg). În setări am lăsat loc de ambalaj: 45 × 42 × 37 cm și 19 kg. Dacă produsele tale se împachetează gros, micșorează-le. Produsele fără dimensiuni nu pot fi verificate: la ele, easybox apare la cel mult 5 produse diferite în coș. Completează deci lungimea, lățimea, înălțimea și greutatea la fiecare produs (fila Livrare).

Prețurile se schimbă din Magazin > Funcții > Sameday, nu din pluginul Sameday: ce scrii acolo se suprascrie. Dacă magazinul livrează doar cu alt curier, scoți `sameday` din `livrare` și pui `"curier": { "nume": "Curier la adresă", "pret": 19.99 }`.

### Cargus, GLS, Packeta, FAN Courier

În fișierul clientului, lângă `sameday` sau în locul lui, cu prețuri finale:

```json
"livrare": {
  "cargus":  { "acasa": 21.99, "punct": 14.99 },
  "fan":     { "acasa": 20.99, "punct": 9.99 },
  "gratuit_de_la": 300,
  "zone": [ { "nume": "Ilfov", "judete": ["IF"], "cargus": { "acasa": 17.5, "punct": 14.99 } } ]
}
```

Așa se pornește funcția și se instalează pluginul. Merg și mai mulți deodată: clientul alege. `punct` înseamnă Ship & Go la Cargus, locker la GLS, punct sau Z-BOX la Packeta și FANbox la FAN. Un preț 0 sau lipsă înseamnă că nu se livrează așa.

| | Contul | AWB-ul | Punctul de ridicare |
|---|---|---|---|
| Cargus | WooCommerce > Setări > Livrare > Cargus | din comandă, la „Expediere” | pe harta lor |
| GLS | același loc, la GLS | din caseta GLS a comenzii | pe harta lor |
| Packeta | meniul Packeta | din caseta Packeta a comenzii | pe harta lor |
| FAN Courier | Magazin > Funcții > FAN Courier | din comandă, la „Expediere”, sau pentru mai multe din listă | din lista magazinului, fără hartă |

- **Prețul, numele și pragul** sunt ale magazinului, ca la Sameday; ce scrii la prețuri în plugin nu se mai folosește. Prețul unei zone se schimbă din WooCommerce > Setări > Livrare, la zonă.
- **Punctul de ridicare** apare doar când coletul încape; altfel, clientul vede de ce. La GLS și Packeta am pus limite prudente: cele adevărate sunt în contractul clientului și se scriu în Magazin > Funcții.
- **Starea comenzii** se schimbă după colet, ca la Sameday. La Packeta, pluginul lor întreabă de câteva ori pe zi, deci vestea vine mai târziu.
- **Cargus** nu are o listă publică de stări, doar texte. Unul necunoscut nu schimbă nimic și apare în Magazin > Verificare; în setări scrii ce înseamnă.
- **FAN Courier**: AWB-ul nu aduce singur curierul. Fără ridicare zilnică în contract, îl chemi din lista de comenzi. Dacă serverul lor nu răspunde la timp, magazinul caută întâi AWB-ul la ei, ca să nu iasă două. Pe calculatorul tău nu face AWB-uri.
- **Comanda telefonică**: punctele de pe hartă le poate alege doar clientul, pe site. FANbox-ul îl alegi și tu, din listă.
- **AWB-ul de retur** făcut de magazin merge doar prin Sameday; la ceilalți îl faci în contul curierului și îi scrii numărul.

Nimic de aici nu e probat cu un cont adevărat. Pluginurile lor le-am citit, nu le-am rulat: testele folosesc înlocuitori scriși de noi și răspunsuri după manualele GLS și FAN. La primul client cu fiecare curier, fă drumul întreg din „Înainte de lansare”.

### Plata cu cardul

În fișierul clientului: `"plati": ["stripe", "ramburs", "transfer"]`. În loc de `stripe` poți scrie `payu` sau `netopia`; un magazin are un singur procesator. Pluginul lui se instalează singur, iar metoda pornește pe modul de test și rămâne așa până pui cheile reale și îl oprești tu. Dacă treci pe alt procesator, metoda celui vechi se oprește.

Contul și cheile se scriu în WooCommerce > Setări > Plăți, nu în fișier. Ce lipsește apare în Magazin > Verificare, la „Plata cu cardul”; la Stripe și PayU, tot acolo vezi dacă ai greșit o cheie. Termenii și pagina de cookies spun singure prin cine se plătește.

- **Stripe**: pe lângă cele două chei, adaugă și webhookul. Fără el, o plată aprobată după ce clientul a închis pagina rămâne neconfirmată.
- **PayU**: cheile se scriu în WooCommerce > PayU settings, pagină comună tuturor metodelor lor.
- **Netopia**: certificatul (.cer) și cheia privată (.key) se încarcă din formularul metodei. Magazinul le pune direct în baza de date; pluginul lor ar lăsa o copie a cheii în dosarul public `uploads`, iar pe PHP 8.5 nici nu reușește să le salveze.

Ce se întâmplă cu o comandă:

- **Cardul e refuzat.** Clientul poate încerca pe loc alt card, iar comanda rămâne aceeași. Dacă renunță, după 10 minute primește emailul cu „Plătește comanda”, care o deschide direct. Acolo poate alege și transferul sau rambursul; taxa de ramburs nu se mai adaugă. Tu primești emailul despre comanda eșuată tot atunci, nu la fiecare încercare.
- **Banca răspunde târziu.** Pagina spune că așteptăm confirmarea și se schimbă singură. Abia după un minut îi arată cum reia plata, ca să nu plătească de două ori.
- **Renunță pe pagina băncii.** Comanda rămâne neplătită, dar nu se închide: o poate plăti de acolo sau din email.
- **Pleacă fără să apese nimic.** După 2 ore comanda se anulează și produsele se eliberează; emailul despre coșul abandonat îi reface coșul. Dacă banii vin totuși după anulare, comanda pornește.
- **Banca răspunde de două ori sau foarte târziu.** O comandă pornită rămâne unde e: nu se întoarce din „Expediată” și nu se anulează. Nici vestea că prima încercare a picat nu o strică pe a doua, aflată în curs. Răspunsul rămâne scris în notele ei.
- **Anulezi o comandă plătită.** Apare în „De făcut azi” până dai banii înapoi.

**Banii înapoi**: la Stripe și PayU, cu „Rambursează” din comandă. La Netopia se dau doar din contul lor; comanda o spune scris lângă buton. La PayU, ce dai înapoi din contul lor nu apare și în comandă, deci folosește butonul.

La PayU, în contul lor lași pornită încasarea automată: altfel fiecare plată așteaptă să o aprobi acolo. Reclama lor la rate rămâne oprită: după documentația lor, merge doar în zloți și coroane. Ratele cu carduri românești le arată funcția `rate`.

Apple Pay și Google Pay au nevoie de comenzi prin API, oprite de „Protecție la comenzi false”. Dacă le vrei, pornești „Permite comenzi prin API” acolo, apoi butoanele în Stripe. Dacă te conectezi cu butonul Stripe, contul lor le pornește singur; cât timp API-ul e oprit, clienții nu le văd.

Pe calculatorul tău metoda se vede doar pe modul de test, ca să nu ia bani adevărați.

Totul e încercat cu pluginurile adevărate (Stripe 11.3.0, PayU 2.12.4, Netopia 1.4.4, WooCommerce 11.4.1), dar cu răspunsurile băncii simulate pe calculator, nu cu un cont de test. La primul client, pe modul de test: o plată reușită, una refuzată, una reluată din email și o rambursare, cu ochii pe starea comenzii, stoc și emailuri. PayU și Netopia confirmă plata printr-o cerere către magazin, deci se probează doar pe găzduire; Stripe merge și de pe calculator.

### Rate

Sunt două feluri, separate; un magazin le poate avea pe amândouă. În fișierul clientului: `"module": { "rate": 1 }` și

```json
"rate": { "carduri": "CardAvantaj | 12 | 300\nStar BT | 6", "tbi": 1, "exemplu": "…" }
```

| | Cu cardul, fără dobândă | Prin tbi bank |
|---|---|---|
| Cine dă ratele | banca de la care clientul are cardul | tbi bank, printr-un credit |
| Ce îți trebuie | PayU sau Netopia, cu ratele activate în contract | contract cu tbi bank și pluginul lor, care se instalează singur |
| Ce scrii tu | cardurile, câte rate și de la ce sumă | exemplul de calcul primit de la ei |
| Unde apare rata | sub preț, în coș și la „Card online” | în butonul lor, sub „Adaugă în coș” și în coș |
| La retur | banii se întorc pe card | anunți tbi bank, iar creditul scade |

- **Lângă orice rată** stau dobânda, DAE, totalul și avertismentul „Atenție! Banii împrumutați costă bani.”, cu litere la fel de mari. Le cere Directiva (UE) 2023/2225. Când am scris funcția, legea românească ce o aplică era încă proiect, deci textele se arată unui avocat. Totalul și avertismentul nu se pot scoate din setări.
- **Rata cu cardul** e prețul împărțit la numărul de rate, rotunjit în sus. Nu apare la produse epuizate, sub suma aleasă, când clientul se uită în altă monedă sau când plata cu cardul e oprită. Pentru Stripe nu am găsit rate cu carduri românești, deci cu el nu apare nimic.
- **O comandă prin tbi bank** stă „În așteptare” până răspunde banca, cu produsele puse deoparte. Aprobată, pornește singură. Respinsă sau fără răspuns în 3 zile, produsele revin în stoc, iar clientul primește linkul din care plătește altfel. Pluginul lor doar notează răspunsul; starea comenzii o schimbă șablonul.
- **Un răspuns venit prea târziu**, ca o aprobare la o comandă anulată, nu schimbă nimic singur: comanda apare în „De făcut azi”.
- **Factura** unei comenzi prin tbi nu se trece ca încasată: banii vin mai târziu, de la bancă.
- **tbi nu se oferă** la comenzile pe firmă, la cele telefonice și la plata unei comenzi vechi din email. În ultimul caz, pluginul lor ar trimite băncii coșul de acum, nu comanda.

Din codul public al pluginului lor (3.3) mai știm că cere rata de la serverul băncii la fiecare afișare a produsului; șablonul o ține minte 6 ore, ca pagina să nu aștepte. Fontul pe care îl ia de la Google e scos. Fereastra lor de pe produs pune cheia de comerciant în pagină, unde o poate citi oricine: întreabă-i dacă e în regulă.

**Neprobat:** ratele PayU sau Netopia pe un cont care le are și tbi bank cu un cont adevărat. Legătura cu tbi e încercată cu un înlocuitor făcut după codul lor, iar cumpărarea direct din fereastra lor de pe produs nu e încercată deloc. La primul client, pe modul lor de test: o comandă aprobată, una respinsă și un retur.

### Facturile

În fișierul clientului alegi programul, seria și starea la care pleacă factura: `"setari": { "facturi": { "serviciu": "smartbill", "serie": "WEB", "stare": "expediata" } }`. Celălalt program e `oblio`; starea poate fi și `processing` (la plasare sau după plată) ori `completed` (la livrare).

Pe găzduire, după mutare:

1. Magazin > Funcții > Facturi: scrii emailul contului și cheia. La salvare vezi pe loc dacă legătura merge. Cheia se păstrează criptată și nu se mai afișează. Nu merge pe alt domeniu, deci o copie a magazinului nu poate face facturi în contul clientului; după o mutare o scrii din nou.
2. În contul de facturare: o serie doar pentru magazin și trimiterea automată în e-Factura pornită. Trimiterea facturilor pe email de acolo se oprește, altfel clientul le primește de două ori.
3. Pluginurile SmartBill și Oblio de pe wordpress.org nu se instalează lângă funcția asta. Dacă unul e pornit, magazinul nu mai emite și spune de ce.

Cum lucrează:

- **Rambursare**: stornoul are exact suma dată înapoi și numește factura inițială. O comandă anulată se stornează toată. Ce ai rambursat înainte de factură nu mai apare pe ea.
- **Datele s-au schimbat după factură** (alt client, alt CUI): din acțiunile comenzii, „Stornează factura și fă alta”.
- **Factură făcută de mână**: îi scrii numărul în caseta „Factura” din comandă. De atunci magazinul știe de ea și o poate storna.
- **București**: e-Factura cere sectorul, deci îl cere și pagina de comandă.
- **Programul nu răspunde**: magazinul mai încearcă singur. Înainte să retrimită, caută factura în cont, ca să nu iasă două; dacă nu e sigur, te întreabă.
- **e-Factura**: termenul e de 5 zile lucrătoare. La Oblio, o factură respinsă sau rămasă netrimisă apare în „De făcut azi”. SmartBill nu spune asta prin API, deci se urmărește în contul lor.

Pe calculatorul tău nu pleacă nicio factură. Pentru probe cu un cont de test pui în `site/wp-config.php` `define( 'MRO_FACTURI_LOCAL', true );`, cu o serie de probă și cu trimiterea automată în e-Factura **oprită** în cont; altfel facturile de probă ajung la ANAF.

Legătura cu ambele programe e testată doar cu răspunsuri simulate, după documentația lor. La primul client: o comandă pe firmă, una pe persoană fizică, o rambursare totală și una parțială, verificate de contabil.

### Google, Meta, TikTok și Compari

Nimic nu măsoară înainte ca omul să accepte în bannerul de cookies. Dacă se răzgândește, cookie-urile lor se șterg.

**Google.** Codul Tag Manager se scrie la „Cookies”, iar GA4 și Google Ads se adaugă în containerul lui. Magazinul îi dă evenimentele de comerț cu numele din GA4: `view_item_list`, `view_item`, `add_to_cart`, `begin_checkout`, `add_shipping_info`, `add_payment_info`, `purchase`.

Un colet refuzat sau o comandă rambursată rămâne altfel vânzare în Analytics. Ca să se scadă singură, scrii în Magazin > Funcții > Evenimente GA4 codul `G-…` și o cheie făcută în contul lor, la Fluxuri de date > Measurement Protocol. Cheia se scrie pe găzduire: se păstrează criptată și nu merge pe alt domeniu.

**Meta și TikTok.** Fiecare se măsoară dintr-un singur loc, ales în Magazin > Funcții > Meta și TikTok:

| | Pluginul oficial | Tag Manager |
|---|---|---|
| Trimite | din browser și de pe server | doar din browser |
| Ce faci | îl pui în `integrari` și îl legi de contul clientului, din pagina lui | adaugi etichetele în container |

- Vânzarea se numără o singură dată, când clientul ajunge pe pagina de mulțumire și plata e confirmată. Comenzile scrise de tine în panou nu se numără, nici cele la care clientul a închis pagina înainte.
- Dacă o rețea e și în plugin, și în Tag Manager, Magazin > Verificare îți spune. Tot acolo vezi un plugin nelegat de cont sau o pagină de cookies care nu pomenește rețeaua.
- Magazin > Verificare deschide și prima pagină, ca un vizitator care nu a acceptat, și îți spune dacă un pixel pornește oricum: pus de cineva în temă, în alt plugin sau scăpat după o actualizare.
- Dacă pluginul își trimite singur catalogul, nu mai pune și `/feed-produse.xml` în Commerce Manager: fiecare produs ar apărea de două ori.

**Feedul** spune și până când ține o reducere, dacă are dată de sfârșit. Costul livrării intră în el cu `"feed-produse": { "transport": 1 }`, cum e în exemplu, și vine din setările de livrare. Dacă l-ai pus și în Merchant Center, contează cel din feed.

**Compari** se pornește cu `"compari": 1`, iar în contul lor pui adresa `/feed-compari.xml`. Produsele fără stoc nu intră, fiindcă acolo plătești fiecare clic.

**Asistenții AI.** Într-un magazin nou, WooCommerce pornește singur „Permite asistenților AI să cumpere în magazinul tău” (WooCommerce > Setări > Unelte AI). Aici, asistentul poate căuta produse și poate face un coș. Clientul deschide coșul în magazin și termină comanda din formular, cu termenii și celelalte bife. Comanda făcută direct de asistent e închisă, ca orice comandă prin API. WooCommerce o trece la „Obligatoriu” în „Sănătate cumpărături cu AI”, dar nu e nimic de reparat acolo, cum scrie și pe rândul ei. E probat cu cereri trimise de noi, nu cu un asistent adevărat.

**Găzduire cu cache de pagini** (LiteSpeed, Cloudflare): exclude vizitatorii care au cookie-ul `mro_acord` sau `mro_moneda`. Altfel, cine a acceptat primește pagina făcută pentru cine nu a ales încă, fără Meta și TikTok în ea, iar cine a ales euro vede tot lei.

„Origine”, din pagina unei comenzi, se completează doar la clienții care au acceptat marketingul.

Ce nu e probat: conturi adevărate de la Meta, TikTok și Google. Regulile de mai sus sunt încercate cu înlocuitori făcuți după codul public al pluginurilor (Meta for WooCommerce 3.7.10, TikTok 1.4.5). La primul client, urmărește o comandă în „Test Events” din contul fiecăruia. Numele câmpurilor pentru Compari sunt luate din ce se găsește public; la primul client, verifică fișierul în contul lor înainte să îl pornești.

### Campanii pe email și SMS

Newsletter-ul strânge abonații, iar funcția `campanii` îi duce în serviciul din care trimiți mesajele. În fișierul clientului: `"module": { "campanii": 1 }` și

```
"campanii": { "serviciu": "brevo", "lista": "Abonați magazin", "sms": 1 }
```

| | Brevo | MailPoet |
|---|---|---|
| Trimite | email și SMS | doar email |
| Unde lucrezi | în contul Brevo | în panoul magazinului |
| Ce pui | cheia API, în Magazin > Funcții > Campanii | nimic: pluginul se instalează singur |

Lista se face singură, cu numele din setări. Ce s-a trimis, ce așteaptă și cine a fost refuzat se văd în Magazin > Campanii.

- **Pleacă doar cine a confirmat abonarea din email.** Ajung acolo emailul, prenumele și, la un magazin în mai multe limbi, limba.
- **Dezabonările merg în ambele sensuri.** Cine apasă pe linkul de sub mesaj sau trimite STOP iese și din magazin, în cel mult o oră.
- **Acordul pentru SMS e separat**: o bifă la comandă, nepusă dinainte (Legea 506/2004, art. 12). Magazinul ține minte când și la ce comandă a fost dat. Fără el, telefonul nu ajunge la Brevo.
- **Retragerea** se face din linkul mesajului, din cont sau din pagina „Nu mai vreau mesaje” (`/stop`). Pune adresa ei la sfârșitul fiecărui SMS. Pentru cine sună, ai căsuța „Cineva nu mai vrea mesaje” din Magazin > Campanii.
- **Dacă serviciul nu răspunde**, nu se pierde nimeni: magazinul încearcă din nou la un sfert de oră. După o zi, apare în „De făcut azi”.
- **Politica de confidențialitate** spune singură unde ajung datele, prin `[campanii]`. La un magazin mai vechi, codul se pune de mână în pagină.
- **O cerere de ștergere** (GDPR) șterge contactul și din Brevo.

MailPoet cere, din fabrică, încă o confirmare. Oprește-o în MailPoet > Setări, altfel magazinul se oprește și îți spune. Dacă trimiți prin serviciul lor, nu se poate opri: pui `"confirmare": 1`, iar clientul confirmă de două ori.

Pe calculatorul tău nu pleacă nimic la Brevo. Pentru probe cu un cont de test pui în `site/wp-config.php` `define( 'MRO_CAMPANII_LOCAL', true );`.

Legătura e testată doar cu răspunsuri simulate, după documentația lor. La primul client: un abonat nou, o dezabonare din mesaj și un SMS trimis ție.

### eMAG Marketplace

În fișierul clientului: `"module": { "emag": 1 }` și

```
"emag": { "platforma": "emag", "adaos": 15, "rezerva": 1 }
```

`platforma` e `emag` sau `fd` (Fashion Days), `adaos` e procentul pus peste prețul din magazin, pentru comisionul lor, iar `rezerva` câte bucăți păstrezi doar pentru magazin.

Pe găzduire, după mutare:

1. În contul de vânzător faci un utilizator separat, cu drept la API. La Contul meu > Detalii tehnice treci adresa IP cu care serverul iese în internet: o știe firma de găzduire.
2. Scrii utilizatorul și parola în Magazin > Funcții > eMAG Marketplace. Parola se păstrează criptată și nu merge pe alt domeniu, deci o copie a magazinului nu poate schimba ofertele clientului; după o mutare o scrii din nou.
3. Magazin > eMAG citește ofertele pe care le are deja și le potrivește cu produsele din magazin, după cod sau codul de bare. Vezi unde diferă prețul și stocul și alegi ale cui prețuri rămân. O ofertă care se potrivește cu un produs nepublicat sau cu altă cotă de TVA rămâne cum e: o legi tot de acolo, după ce îndrepți produsul. Dacă alt program trimite deja prețuri, stocuri sau facturi la eMAG, oprește-l întâi. Până nu apeși „Pornește sincronizarea”, pe eMAG nu se schimbă nimic.
4. Tot acolo e o adresă de pus în contul de vânzător, ca eMAG să anunțe fiecare comandă nouă. Fără ea, magazinul întreabă la 15 minute.

Cum lucrează:

- **Prețul și stocul** pleacă singure după orice schimbare: o vânzare, o promoție, un import. Pe produs, în fila eMAG, se poate scrie alt preț. Prețul tăiat și zilele de predare puse în contul de vânzător rămân, până când magazinul are o reducere a lui sau scrii tu zilele în setări. Prețul minim și cel maxim, cerute de eMAG, se pun singure, la jumătatea și la dublul prețului. În vacanță, cu comenzile oprite, stocul de acolo devine 0.
- **Produsele noi**: legi o dată categoriile magazinului de ale lor, în Magazin > eMAG > Categorii, și alegi de unde se iau caracteristicile. Apoi alegi „Da” în fila eMAG a produsului sau bifezi mai multe în listă. Ce îi lipsește unui produs ori de ce l-au respins scrie în Magazin > eMAG. Nu ajung acolo cardurile cadou, produsele care nu se livrează și cele cu un câmp de personalizare obligatoriu. Cele vândute doar la cerere sau de la mai multe bucăți ajung numai dacă le scrii un preț pentru eMAG.
- **Produsele care sunt doar pe eMAG** se pot aduce în magazin, ca ciorne, cu poze și descriere. După ce le publici, pe eMAG își țin prețul de acolo.
- **Comenzile** intră în lista obișnuită, cu „(eMAG)” lângă nume, și scad stocul. eMAG nu dă emailul clientului, deci magazinul nu îi scrie nimic: îl anunță ei. Cele aflate în lucru înainte de pornire se termină în contul de vânzător.
- **AWB-ul și eticheta** se fac din comandă sau din listă, pentru mai multe. Curierul e cel legat în contul de vânzător; la easybox îl alege eMAG. Starea comenzii se schimbă apoi după colet.
- **Factura** făcută de funcția `facturi` ajunge singură în comanda de pe eMAG, la fel stornoul.
- **Anularea** se face din comandă, cu un motiv din lista lor. **Retururile, schimbările de produse și banii înapoi** se fac doar în contul de vânzător; cele deschise apar în „De făcut azi”.
- **Când ceva se strică în magazin** la o comandă sau la un produs, celelalte merg mai departe. Comanda rămâne nouă pe eMAG, apare în „De făcut azi” și în Magazin > eMAG, cu motivul, și se mai încearcă singură. Eroarea întreagă e în WooCommerce > Stare > Jurnale, la sursa „emag”.
- **Magazin > Profit** nu știe comisionul eMAG: câștigul de acolo e mai mic decât cel arătat.
- **Dacă oprești funcția**, ofertele rămân pe eMAG cu ultimul stoc trimis. Scoate-le întâi de la vânzare.

Pe calculatorul tău nu pleacă și nu vine nimic. Există `define( 'MRO_EMAG_LOCAL', true );` pentru `site/wp-config.php`, dar nu am găsit la ei un cont de probă: cu ea lucrezi pe ofertele și comenzile adevărate.

Legătura e scrisă după documentația lor publică (API 4.4.9, septembrie 2025) și probată doar cu răspunsuri simulate. Documentația nu spune tot, așa că la primul client compară cu contul de vânzător: totalul și transportul fiecărui fel de comandă, garanția SGR, eticheta la o comandă cu mai multe colete, motivul anulării. Numele stărilor de colet nu sunt publice: unul necunoscut nu schimbă nimic și apare în Magazin > Verificare, iar ce înseamnă scrii în setări.

## Înainte de lansare

Întâi **Magazin > Verificare** (din terminal: `bin/wp.sh magazin verifica`). Se uită singură la adrese de probă, datele firmei, CUI, IBAN, TVA, plăți, livrare, paginile legale, producătorul pe produse, emailuri, Google, cron, copii de siguranță, autentificarea în doi pași și HTTPS, și spune ce lipsește. Ce scrie la „De reparat acum” oprește exportul; restul se face pe găzduire.

Pe găzduire, în ordinea asta:

- [ ] În `wp-config.php`: `define( 'MRO_SMTP_PAROLA', '…' );` și `define( 'DISABLE_WP_CRON', true );`. Parola de email se pune doar acolo, nu în panou
- [ ] Cronul, la 5 minute: linia exactă e în Magazin > Verificare. De el depind facturile, stările după colet, termenul la transfer, copiile de siguranță, coșurile abandonate, alertele de stoc, cererile de recenzie și feedul
- [ ] Emailul de probă din Magazin > Verificare: îl trimiți, apeși butonul din el. De atunci administratorii intră cu parolă și cod
- [ ] Parola de admin din `gata/<site>/parola-admin.txt` (exportul pune singur una nouă, nu „admin”)
- [ ] Facturile: cheia scrisă în Magazin > Funcții > Facturi, apoi „Probează legătura” din Magazin > Verificare
- [ ] Plata cu cardul: cheile reale în WooCommerce > Setări > Plăți, modul de test oprit, apoi o comandă mică plătită cu un card adevărat și rambursată
- [ ] Rate, dacă le are: cardurile, numărul de rate și textul despre dobândă sunt cele din contractul cu procesatorul, iar exemplul de calcul e cel primit de la tbi bank; apoi o comandă prin tbi dusă până la aprobare și una respinsă
- [ ] Google, Meta, TikTok: rândurile lor din Magazin > Verificare în regulă, apoi o comandă de probă cu bannerul acceptat, care apare o singură dată în fiecare cont
- [ ] Campanii, dacă le are: cheia Brevo scrisă în Magazin > Funcții, apoi „Verifică și trimite acum” din Magazin > Campanii; un abonat de probă, dezabonat din mesajul primit, trebuie să iasă și din Magazin > Abonați
- [ ] eMAG, dacă vinde acolo: utilizatorul cu drept la API, adresa IP a serverului trecută în cont, categoriile legate; apoi diferențele din Magazin > eMAG citite împreună cu clientul, înainte de „Pornește sincronizarea”
- [ ] Adresa versiunilor: rândul „Versiunea magazinului” din Magazin > Verificare trebuie să fie în regulă
- [ ] Google Drive sau Dropbox legat în Setări > UpdraftPlus, o copie făcută și una restaurată de probă
- [ ] La urmă, Google: `"indexare": true` sau Setări > Citire

Ce nu poate vedea verificarea:

- [ ] Magazin mutat de pe alt site: adresele vechi puse în Magazin > Redirecționări și câteva deschise, de probă
- [ ] Taxa de ramburs nu trece de cât te costă pe tine rambursul la curier (OUG 34/2014, art. 19¹)
- [ ] Dimensiuni și greutate la toate produsele, dacă livrezi la easybox
- [ ] Câte o comandă de probă din fiecare zonă de livrare și una cu ridicare personală, dacă le ai
- [ ] Cargus, GLS, Packeta sau FAN: contul scris, apoi, la fiecare, o comandă la adresă și una la punct, AWB-ul, eticheta și anularea lui. Urmărește primele colete până la „Finalizată” și compară suma încasată cu cea din comandă
- [ ] Locker GLS sau punct Packeta: dimensiunile și greutatea maximă din contract, scrise în Magazin > Funcții
- [ ] Cargus: după primele colete, textele necunoscute din Magazin > Verificare, lămurite în setări
- [ ] eMAG: primele comenzi urmărite până la capăt, una cu ramburs, una cu cardul, una la easybox și una anulată. Totalul, AWB-ul, eticheta și factura sunt la fel și în contul de vânzător
- [ ] eMAG și contabilul: voucherele date de eMAG apar pe factură ca un rând cu minus, iar banii vin de la ei, fără comision. Întreabă-l dacă e bine așa
- [ ] Produsele care nu se pot returna (făcute la comandă, igienă, perisabile): alese pe produs, la „Se poate returna?”
- [ ] Magazin mutat de pe alt site: istoricul prețurilor pornește de la zero. În primele 30 de zile, prețul obișnuit trebuie să fie cel mai mic preț practicat înainte de reducere
- [ ] Textele legale citite de un avocat: sunt un punct de plecare, nu consultanță
- [ ] Magazin și în engleză: Magazin > Traduceri fără texte netraduse, o comandă de probă făcută în engleză, iar paginile legale traduse citite și ele de avocat
- [ ] Livrare în alte țări: cotele de TVA și pragul pentru vânzări în UE lămurite cu contabilul
- [ ] Retur prin easybox, dacă îl vrei: serviciul „Locker Retur” cerut de la Sameday și un retur de probă, de la codul din email până la „Finalizată”
- [ ] Drumul returului plătit de magazin, dacă așa e: scris și în pagina „Retur și rambursare”, unde implicit îl plătește clientul
- [ ] Alimente, electrice, băuturi, cosmetice: rândul fiecăruia din Magazin > Verificare fără produse incomplete, apoi câteva produse comparate cu eticheta lor
- [ ] Băuturi cu garanție SGR: contabilul spune ce cotă de 0% se trece la garanție pe factură; numele ei se scrie la `bauturi`, în Magazin > Funcții
- [ ] Prețuri pentru firme: intri cu câte un cont de probă din fiecare tip și compari trei produse cu lista de prețuri a clientului
- [ ] Cereri de ofertă: una trimisă de probă, cu răspuns din panou, dusă până la comandă
- [ ] Aparate electrice: cine ridică aparatul vechi și cum, scris în setarea lui `electrice`
- [ ] Produse cu poză de la client: o poză mare, de pe telefon, trimisă de probă. Dacă nu trece, limita e a găzduirii (`upload_max_filesize` și `post_max_size`)
- [ ] Politica de confidențialitate spune de pozele trimise de clienți, dacă vinzi produse personalizate: `[personalizare]`
- [ ] Avertismentele de pe ambalaj, la produsele care le au
- [ ] Garanție a producătorului mai lungă de 2 ani, dacă există: anii și marca pe produs, ca să apară eticheta GARAN
- [ ] Comandă de probă cu fiecare metodă de plată, inclusiv rambursare și factură
- [ ] Întreabă contabilul cum se facturează cardurile cadou: aici se aplică la comandă ca reducere, nu ca metodă de plată
- [ ] Arată-i un raport din Magazin > Raport contabil: după ce dată vrea luna și ce coloane îi lipsesc
- [ ] Tot el confirmă schimbul de produs: stornoul celui vechi și factura nouă pentru cel trimis în loc
- [ ] Și restul facturării: la ce stare pleacă factura, dacă se trece ca încasată, stornoul parțial din SmartBill (o factură cu cantități negative) și numele cotei, dacă ai produse cu TVA 0%

**Ai rămas pe dinafară, fiindcă nu mai vin emailurile cu codul?** Scrie în `wp-config.php` `define( 'MRO_FARA_DOI_PASI', true );`, intri doar cu parola, repari emailul, apoi ștergi rândul.

## Copii de siguranță

Le face UpdraftPlus în fiecare noapte, la ora din fișierul clientului: `"setari": { "copii-siguranta": { "ora": 3, "pastreaza": 14 } }`. Ce schimbi apoi în pagina lui rămâne; se rescrie doar dacă schimbi ora sau numărul de aici. Fără Google Drive sau Dropbox, copiile stau pe aceeași găzduire cu magazinul. Pe calculatorul tău nu pornesc singure, ca să nu îți umple discul; una la cerere: `bin/wp.sh cron event run updraft_backup`.

**Pe calculatorul tău**, din fișierele descărcate: `bin/restaureaza.sh ~/Downloads/copie-client` reface magazinul întreg, într-un loc gol; cu `--de-la-zero` îl înlocuiește pe cel local. Magazinul refăcut nu trimite emailuri și nu mai e legat la Google Drive-ul clientului. Nici facturi nu face. Plata cu cardul pe modul real nu se vede în el. Are însă contul de curier al clientului: nu face AWB-uri de probă cu el.

**Pe găzduire**: un WordPress gol cu UpdraftPlus, Setări > UpdraftPlus, legi același Google Drive sau urci fișierele, apoi Restore, cu toate părțile bifate. Drumul ăsta l-am probat până la alegerea părților, nu și ultimul pas; încearcă-l o dată pe un subdomeniu înainte de primul client.

## Versiuni noi pentru magazinele lansate

Repari ceva o dată, în șablon, iar magazinele lansate îl instalează din panoul lor. Magazinul întreabă de două ori pe zi un folder de pe găzduirea ta și primește doar ce e semnat cu cheia ta.

Butonul îl vede doar contul de administrator, deci de obicei îl apeși tu; rolul „Administrator magazin” nu poate instala nimic. Dacă vrei să se instaleze singure, noaptea, apeși „Activează actualizările automate” la Module și la Teme.

**O singură dată:**

1. Faci pe găzduirea ta un folder cu https, de exemplu `https://versiuni.firma-ta.ro/magazin`.
2. `bin/impacheteaza.sh --adresa=https://versiuni.firma-ta.ro/magazin`. Un magazin exportat după asta știe singur adresa. În unul exportat înainte o scrii în Magazin > Funcții > Actualizări din panou.
3. Cheia, `chei/versiuni.cheie`, stă doar la tine: copie în managerul de parole, niciodată pe găzduire. Cine o are poate trimite cod în toate magazinele. Dacă o pierzi, versiunea următoare se urcă de mână în fiecare magazin.

**La fiecare versiune:**

1. Ridici numărul în trei locuri: antetul din `plugin/magazin-ro/magazin-ro.php`, `MRO_VERSIUNE` din același fișier și `tema/magazin-baza/style.css`.
2. Scrii în `NOUTATI.md` ce aduce. Textul apare la client în panou.
3. `teste/ruleaza.sh`, apoi `bin/impacheteaza.sh`.
4. Din `gata/versiuni/` urci întâi cele două arhive `.zip`, apoi `versiuni.json`. Din clipa aceea magazinele văd versiunea în „De făcut azi” și în Panou control > Actualizări, cel târziu a doua zi.

Ce se întâmplă în magazinul clientului:

- **Setările, comenzile, paginile și tema lui** rămân neatinse. Nici textele noi din paginile legale nu intră singure: le copiezi din `plugin/magazin-ro/pagini/` sau aplici din nou fișierul clientului, cu `wp magazin aplica`. Tabelele noi se fac singure la prima vizită; la un catalog mare, căutarea se completează apoi în fundal.
- **O funcție nouă vine oprită**, cu eticheta „Nouă” în Magazin > Funcții. Cele cerute de lege pornesc singure. O setare nouă la o funcție veche trebuie deci să aibă implicit valoarea care nu schimbă nimic.
- **Un modul pus doar în magazinul lui** rămâne, iar unul șters rămâne șters.
- **Un fișier al șablonului schimbat direct pe găzduire** oprește actualizarea și panoul spune care e. Muți schimbarea în tema clientului sau urci arhiva de mână, dacă nu mai e nevoie de ea.
- **O instalare care pică** nu lasă magazinul fără plugin, nici dacă cea dinainte a fost întreruptă la jumătate.
- **Cu pluginul sau WooCommerce oprit**, actualizarea nu pornește: fără ele nu ar avea cine să păstreze ce e al magazinului. WordPress spune doar „Nu a fost furnizat un URL valid”. Le pornești și încerci din nou.

De la prima plecare, un număr de versiune înseamnă mereu aceleași fișiere: lista lor e în `amprenta.json`, în plugin și în temă. Dacă schimbi ceva fără să ridici versiunea, `exporta.sh` și `impacheteaza.sh` se opresc și spun ce diferă.

Dacă muți folderul, ridici versiunea, rulezi `impacheteaza.sh` cu adresa nouă și urci rezultatul în ambele locuri: magazinele lansate o caută încă la cea veche.

Dacă totuși faci o copie a întregului șablon pentru un client și schimbi pluginul în ea, oprește „Actualizări din panou” în magazinul lui: o versiune nouă i-ar șterge schimbările.

Drumul întreg e încercat pe calculator, cu un magazin vechi care se actualizează din panou. Nu e încercat de pe o găzduire adevărată: la prima versiune, probează pe un subdomeniu.

## Teste

`teste/ruleaza.sh` lucrează pe o copie a șablonului. Face un magazin nou, plasează comenzi reale în el, verifică emailurile, exportă, îl reface dintr-o copie de siguranță și îl compară cu originalul, îl actualizează din panou de la o versiune veche, oprește pe rând fiecare funcție, șterge foldere de funcții și apoi curăță totul. Durează cam un sfert de oră. Rulează-l după orice modificare în plugin și după actualizări WooCommerce.

**Două lucruri deodată.** Aceeași comandă poate fi atinsă în aceeași clipă din panou, de o sarcină programată și de răspunsul băncii. Ce nu are voie să se facă de două ori (facturi, AWB-uri, bani) se ia cu `mro_zavor()`, sau cu `mro_zavor_rand()` dacă merită așteptat puțin, apoi se cheamă `mro_proaspat()` și se citește comanda din nou, fiindcă procesul ține minte ce a citit la început. În lucrările care trec prin multe comenzi, `mro_mai_e()` face asta pentru fiecare. O comandă care nu mai are voie să treacă se oprește cu `mro_opreste_comanda()`: clientul vede de ce, iar magazinul nu primește email. În teste, `in_alt_proces()` ține locul celeilalte ferestre, iar `Client::deodata()` trimite mai multe formulare în aceeași clipă.

## Foldere

`plugin/magazin-ro` funcțiile · `tema/magazin-baza` aspectul · `continut/demo` produse și poze de probă (randate, fără drepturi de autor ale altcuiva) · `clienti/` fișierele și temele clienților · `chei/` cheia cu care semnezi versiunile; nu pleacă nicăieri · `gata/` ce urci pe găzduire · `NOUTATI.md` ce scrie în panou la fiecare versiune · `site/` WordPress-ul local, se poate reface oricând · `.local/` baza de date, parole, emailuri; nu se urcă nicăieri
