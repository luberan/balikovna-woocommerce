# Balíkovna for WooCommerce

[![CI](https://github.com/luberan/balikovna-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/luberan/balikovna-woocommerce/actions/workflows/ci.yml)
[![Latest Release](https://badgen.net/github/release/luberan/balikovna-woocommerce/stable)](https://github.com/luberan/balikovna-woocommerce/releases/latest)
[![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue.svg)](LICENSE)

Open-source WooCommerce plugin pro integraci služeb **České pošty** – Balíkovna, Balík na adresu, Balíkovna plus, Balík Do ruky a Balík Na poštu.

Komunikace s výdejními místy probíhá přes oficiální widget České pošty (`b2c.cpost.cz/locations`). Plugin nastavuje stabilní `messageId=pickerResult` a pro zpětnou kompatibilitu přijímá také historickou hodnotu `pickResult`.

## Funkce

- Pět shipping metod:
  - **Balíkovna** – výdejní místa včetně partnerských míst a samoobslužných boxů
  - **Balík na adresu (Balíkovna)** – doručení produktu Balíkovna na adresu
  - **Balíkovna plus** – větší a těžší zásilky na adresu; standardně do 31,5 kg, smluvně do 50 kg
  - **Balík Do ruky** – doručení na adresu
  - **Balík Na poštu** – doručení na vybranou pobočku České pošty
- **Výběr výdejního místa** přes oficiální widget v přístupném modálním okně (parametry `type=BALIKOVNY|POST_OFFICE`, `skipLocation=false`, volitelně `phone=true`); vrácený telefon doplní chybějící `billing_phone`
- Serverové ověření ID, typu a kanonických údajů pobočky proti veřejně dostupnému JSON seznamu používanému widgetem ČP
- Samostatný výběr pro každý WooCommerce shipping package a přesnou instanci shipping metody
- Podpora **klasického checkoutu** (`wp-admin → WooCommerce → checkout shortcode`) i **Block Checkoutu** (Store API extension). Picker blokové pokladny se registruje přes oficiální `IntegrationInterface` WooCommerce Blocks, takže se načte všude, kde se blok Pokladna nebo Košík vykreslí – i v upravené šabloně nebo synchronizovaném vzoru. Skript klasické pokladny se načítá jen s jejím formulářem.
- **Cenotvorba** per metoda: fixní cena / podle hmotnosti (tabulka `max_kg|cena`) / volitelný práh „zdarma od“ z mezisoučtu celého košíku napříč shipping packages
- Produkty Balíkovna se nabízejí jen pro CZ zásilky do 15 kg a 50 × 50 × 50 cm. Známé parametry se vždy kontrolují; u fixní ceny chybějící katalogový údaj sazbu ve výchozím nastavení neskryje, váhová cenotvorba však vyžaduje vyplněnou hmotnost. Volbou „Produkty bez hmotnosti nebo rozměrů“ lze u každé instance dopravy určit, že se bez hmotnosti, případně bez hmotnosti nebo rozměrů nenabídne.
- Doprava zdarma nemění dostupnost metody: ve váhovém režimu musí být hmotnost známá a pokrytá platnou váhovou tabulkou i po dosažení finančního prahu.
- Checkout pro Balíkovnu vyžaduje platný e-mail a české mobilní číslo s předvolbou `+420` nebo `00420`
- **Kódy služeb ČP** (CSV sloupec I) konfigurovatelné per metoda v admin nastavení
- Uložení místa k objednávce, sloupec v přehledu objednávek, zobrazení v e-mailech a na stránce „Děkujeme"
- Ruční **podací číslo** pro každou zásilku České pošty; odkaz na oficiální Track & Trace v administraci, zákaznickém e-mailu a detailu objednávky
- Automatická **synchronizace stavů zásilek** přes oficiální B2B-ZSK/CIS nAPI přibližně každých 30 minut:
  - využívá stávající podací číslo na konkrétním shipping itemu a podporuje všech pět shipping metod,
  - stav, čas události a čas poslední kontroly ukládá samostatně ke každé zásilce,
  - každou zásilku sleduje nastavený počet dnů od uložení jejího podacího čísla, takže se sleduje i zásilka podaná dlouho po vytvoření objednávky,
  - odmítá odpovědi s jiným nebo chybějícím podacím číslem; při této chybě zachová poslední známý stav a pokus zopakuje při další synchronizaci,
  - jednotlivý běh má rozpočet 25 sekund a nejvýše 10 dotazů na zásilky; před dalším dotazem ponechává 17 sekund na HTTP timeout a uložení výsledku. Rozpočet zahrnuje i obnovu číselníku. Nejde o násilné přerušení běžícího PHP nebo databázového dotazu,
  - zbývající objednávky i dokončené zásilky aktuální objednávky ukládá průběžně. Po vyčerpání rozpočtu plánuje pokračování přes Action Scheduler nejdříve za minutu; při přerušení procesu nebo nedostupném plánovači uloženou práci převezme další pravidelný či ruční běh,
  - chyba jedné objednávky (například výjimka v hooku jiného pluginu) se zapíše do logu jako `order_sync_failed`, objednávka se odloží s rostoucím odstupem 30 minut až 24 hodin a ostatní objednávky se zpracují dál,
  - zásilku, jejíž dotaz opakovaně selhává (například neexistující podací číslo), dotazuje s rostoucím odstupem 30 minut až 24 hodin; úspěšný dotaz nebo nové podací číslo odstup ruší,
  - opakovanou akci plánuje jen při zapnutém sledování s vyplněnými přihlašovacími údaji; plán kontroluje v administraci a ve WP-Cronu, běžné požadavky návštěvníků nastavení sledování ani Action Scheduler nečtou,
  - souběžné běhy chrání zámkem s atomickým převzetím (`INSERT IGNORE`) a atomickou kontrolou původní hodnoty při prodloužení i uvolnění. Proces, který ztratí zámek během API volání, odpověď neuloží a skončí,
  - dynamicky načítá číselník agregovaných stavů přes `statusesOverview` a bezpečně zachovává poslední funkční cache,
  - umí volitelně mapovat stabilní kódy ČP na libovolné stavy z `wc_get_order_statuses()`, včetně stavů registrovaných jiným pluginem,
  - mění stav přes standardní `WC_Order::update_status()`, takže existující WooCommerce e-maily reagují přirozeně a plugin je neduplikuje. Ochranná transakce se potvrdí hned po uložení objednávky, ještě před hooky změny stavu, poznámkami a e-maily,
  - u více zásilek postupuje konzervativně; chybějící sledovací číslo u kterékoli zásilky České pošty blokuje automatickou změnu stavu. Smíšené objednávky s jinými dopravci se automaticky nemění bez explicitního souhlasu koordinující integrace.
- Hromadný **CSV export pro Podání Online** – jeden řádek pro každou zásilku, formát sloupců A–O, Windows-1250, středník
  - Pro typ NB (Balíkovna): adresa `Balíkova` + ID balíkovny v PSČ dle pokynů ČP
  - Pro typ NP (Balík Na poštu): adresa, PSČ a město vybrané pošty
  - Hodnota obsahu a hmotnost se ukládají samostatně pro každý shipping package; neúplná objednávka zastaví celý export
  - Bloková pokladna obnovuje hmotnost i hodnotu obsahu také při zachování stejné sazby dopravy. Snapshoty jsou vázané na obsah objednávky; po jeho změně se jediná zásilka přepočítá z položek, ale u více balíků se export zastaví, protože nové rozdělení obsahu nelze spolehlivě určit. Prosté uložení položek v administraci snapshoty nemění.
  - Příjemce a adresa se přebírají jako celek z dodacích údajů; fakturační údaje se použijí jen při chybějících dodacích údajích. Prázdná dodací firma nebo druhý řádek adresy se nedoplňuje z fakturace.
  - Finanční částky se exportují pouze v CZK, dobírka v celých korunách po odečtení refundací a jen na první zásilce objednávky. Dobírkovou objednávku bez kladné částky k vybrání export odmítne.
  - Variabilní symbol ve sloupci J je číslo objednávky, pokud má nejvýše 10 číslic; číslo s písmeny nebo delší (např. z pluginu pro vlastní číslování) se nahradí číselným ID objednávky
  - Telefon ve sloupci K patří příjemci: platné mobilní číslo z dodací adresy má přednost před fakturačním. Používá mezinárodní zápis `00420…` namísto `+420…`, bez vloženého apostrofu. Ochrana ostatních hodnot CSV proti vzorcům zůstává aktivní.
  - Import v Podání Online musí být nakonfigurovaný pro uvedené sloupce A–O a kódy odpovídající smlouvě odesílatele
- Nástroje WordPressu pro **osobní údaje**: návrh textu do zásad ochrany soukromí, export a výmaz výdejního místa a podacího čísla spolu s objednávkou
- **HPOS** ready (High-Performance Order Storage), kompatibilní s Cart/Checkout blocks
- **Diagnostický mód** (`WP_DEBUG` nebo filtr) vypisuje jen pevné stavové zprávy, nikdy payload widgetu, telefon ani výdejní místo
- Logo služby ČP v shipping metodě (klasický checkout)
- **Automatické aktualizace** z GitHub Releases (knihovna [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker), MIT) – v admin Pluginy se nové verze zobrazují jako u pluginů z wordpress.org
- Aktualizace se nabízí pouze s přiloženým instalačním souborem `balikovna-woocommerce.zip`; chybějící release asset se nenahrazuje zdrojovým archivem tagu ani větve.
- Okno „Zobrazit podrobnosti verze“ ukazuje poznámky nabízené verze z GitHub release nad úplnou historií změn.
- Připraveno pro **i18n** (`languages/balikovna-wc.pot`)

## Kompatibilita

| | Minimum | Testováno |
|---|---|---|
| WordPress | 6.9 | 7.2 |
| WooCommerce | 10.8 | 11.4.1 |
| PHP | 7.4 | 8.6 |

CI ověřuje minimální i aktuální kombinaci WordPressu/WooCommerce pro CPT i HPOS. Instalace používá skutečný distribuční ZIP; na PHP 8.5 a 8.6 se ověřuje také upgrade z připnutého vydání se zachováním nastavení a dat objednávek. Podrobnosti a lokální příkazy jsou v [testovací dokumentaci](tests/README.md).

## Instalace

WooCommerce musí být nainstalovaný a aktivní dřív; WordPress plugin bez něj neaktivuje (hlavička `Requires Plugins: woocommerce`).

### Z GitHub releasu (doporučeno)

1. Stáhněte `balikovna-woocommerce.zip` z [posledního releasu](https://github.com/luberan/balikovna-woocommerce/releases/latest).
   (Pozor – **ne** „Source code (zip)", ten má v názvu složky verzi a rozbije aktualizace.)
2. WordPress admin → Pluginy → Přidat nový → Nahrát plugin → vyberte ZIP → Instalovat → Aktivovat.

Od verze 1.29.9 má ZIP atestaci původu z GitHub Actions. Volitelně ji ověříte příkazem `gh attestation verify balikovna-woocommerce.zip --repo luberan/balikovna-woocommerce`.

### Z gitu (pro vývoj)

```bash
cd wp-content/plugins
git clone https://github.com/luberan/balikovna-woocommerce.git
```

## Konfigurace

1. WooCommerce → Nastavení → Doprava → vyberte zónu → **Přidat dopravu** → zvolte jednu z pěti služeb ČP.
2. Editujte metodu a nastavte:
   - **Název** zobrazený zákazníkovi
   - **Typ ceny** (fixní / podle hmotnosti)
   - **Cena** nebo **váhová tabulka** (řádky `max_kg|cena`, např. `5|79`; neplatnou tabulku okno metody odmítne s chybou a ponechá předchozí hodnotu)
   - **Zdarma od částky** (volitelně, vyhodnocuje se z celého košíku)
   - **Kódy služeb ČP** (např. `7+45+S+41` – dle označení ve vaší smlouvě s ČP; použije se ve sloupci I exportu)
   - **Produkty bez hmotnosti nebo rozměrů** (jen u služeb s limity): dopravu nabízet (výchozí), nenabízet, když chybí hmotnost, nebo nenabízet, když chybí hmotnost nebo rozměry
    - U produktů používaných s Balíkovnou vyplňte hmotnost, délku, šířku a výšku pro úplnou automatickou kontrolu. Známý nadlimitní parametr dopravu vždy skryje; neznámý údaj ji u fixní ceny ve výchozím nastavení neskryje a překročení limitu se pak projeví až při exportu.
    - U Balíkovny plus vyberte smluvní **typ zásilky DR/DV/DE** a limit 31,5 nebo 50 kg. Limit 50 kg zapněte pouze při sjednané smlouvě; žádná strana nesmí překročit 200 cm a součet tří rozměrů 300 cm.
3. Zákazníci ve checkoutu uvidí novou shipping metodu; u Balíkovny a Balíku Na poštu kliknou „Vybrat výdejní místo" → vybere v iframe widgetu → potvrdí objednávku.
4. V detailu objednávky lze ke každému shipping itemu České pošty zadat **podací číslo**. Uloží se před změnou stavu objednávky, takže jej následně odeslaný e-mail obsahuje spolu s odkazem Track & Trace. Uložit je může každý, kdo smí upravovat objednávky (`edit_shop_orders`). Číslo delší než 13 znaků se uloží, ale rozhraní České pošty jej nepřijímá; při zapnutém sledování na to administrace upozorní.
5. Pro automatické stavy otevřete **WooCommerce → Nastavení → Doprava → Sledování stavu zásilek**:
  - v uživatelské aplikaci Pošta Online si vygenerujte přihlašovací údaje `Api-Token` a `secretKey` pro B2B nAPI; uložené hodnoty se v administraci znovu nezobrazují,
  - zvolte produkční nebo oficiální testovací prostředí, údaje uložte a klikněte na **Otestovat připojení**; test ověří přístup k CIS a načtení číselníku, nikoli ZSK stav konkrétní zásilky,
  - zapněte sledování, nastavte počet objednávek na běh (výchozí 100), počet dnů sledování zásilky (výchozí 14 dní) a stavy objednávek, které mají být sledovány; lhůta běží od uložení podacího čísla k zásilce (uložení nového čísla zároveň označí objednávku jako změněnou), u zásilek s číslem uloženým před verzí se záznamem tohoto okamžiku od vytvoření objednávky,
  - zvolte agregované stavy ČP, které se mají dál dotazovat; nový reason kód známého agregovaného stavu bezpečně převezme pouze jednomyslné nastavení skupiny, při nejednoznačnosti se dál kontroluje bez automaticky odhadnutého mapování,
  - volitelně zapněte změny stavů objednávek a nastavte mapování **Česká pošta status → WooCommerce status**.
6. Doporučené stavy `wc-shipped` a `wc-ready-pickup` plugin sám neregistruje. Pokud existují, objeví se automaticky ve volbách a bezpečných výchozích mapováních. Totéž platí pro jakýkoli jiný stav vrácený `wc_get_order_statuses()`.
7. V přehledu objednávek (WC → Objednávky) je hromadná akce **Export Balíkovna (CSV Podání Online)**.

Výchozí automatické mapování používá pouze jednoznačné agregované významy z aktuálního číselníku: `PODÁNO` a `V PŘEPRAVĚ` → `wc-shipped` (pokud existuje), `ULOŽENO` → `wc-ready-pickup` (pokud existuje) a `DORUČENO` → `wc-completed`. Předaná/zpracovaná data, vratky a neznámé stavy výchozí změnu objednávky neprovádějí. Správce může mapování změnit.

## Filtry pro vývojáře

| Filtr | Popis |
|---|---|
| `balikovna_wc_services` | Konfigurace služeb včetně `countries`, `max_weight_kg`, `max_dimensions_cm` a požadavků na kontakt |
| `balikovna_wc_package_metrics` | Úprava vypočtené hmotnosti, rozměrů a objemu shipping package |
| `balikovna_wc_require_complete_package_metrics` | `true` = skrýt Balíkovnu také při chybějící hmotnosti nebo rozměru. Výchozí hodnotu určuje volba „Produkty bez hmotnosti nebo rozměrů“ v nastavení instance dopravy (standardně `false`) |
| `balikovna_wc_widget_url` | URL widgetu výběru pobočky (`$url, $type`) |
| `balikovna_wc_widget_phone` | `true` = zobrazit pole pro telefon; platný výsledek doplní chybějící `billing_phone` (default `false`) |
| `balikovna_wc_free_shipping_subtotal` | Úprava mezisoučtu celého košíku použitého pro práh dopravy zdarma |
| `balikovna_wc_export_headers` | Hlavičky CSV exportu |
| `balikovna_wc_export_row` | Úprava řádku exportu (`$row, $order, $point, $service_id, $shipping_item`) |
| `balikovna_wc_cod_methods` | Seznam payment method ID považovaných za dobírku (default `['cod']`) |
| `balikovna_wc_default_subject` | Default hodnota sloupce N v CSV (`F` = fyzická osoba, `P` = právnická) |
| `balikovna_wc_valid_recipient_phone` | Vlastní ověření normalizovaného telefonu příjemce |
| `balikovna_wc_recipient_contact_errors` | Úprava výsledných chyb kontaktu pro zvolené služby |
| `balikovna_wc_tracking_url` | Úprava Track & Trace URL (`$url, $tracking_number`) |
| `balikovna_wc_tracking_interval` | Interval opakované Action Scheduler akce v sekundách (výchozí 30 minut, bezpečnostní minimum 15 minut) |
| `balikovna_wc_tracking_schedule_check` | Zda aktuální požadavek kontroluje naplánování synchronizace (výchozí jen administrace mimo AJAX a WP-Cron) |
| `balikovna_wc_tracking_retry_delay` | Odstup dalšího dotazu na zásilku po neúspěšném pokusu (`$delay, $failures, $shipping_item`; výchozí 30 minut × 2^(n−1), nejvýše 24 hodin) |
| `balikovna_wc_tracking_batch_size` | Úprava maximálního počtu objednávek pro aktuální běh synchronizace |
| `balikovna_wc_tracking_scan_pages` | Maximální počet stránek kandidátů prohledaných v jednom běhu (výchozí 10, maximum 100) |
| `balikovna_wc_tracking_shipment_eligible` | Poslední rozhodnutí, zda se konkrétní shipping item smí synchronizovat (`$eligible, $shipment, $order, $settings`) |
| `balikovna_wc_parsed_carrier_status` | Úprava bezpečně parsovaného objektu `Shipment_Status` před uložením |
| `balikovna_wc_carrier_status_mapping` | Úprava cílového stavu objednávky pro konkrétní kód a zásilku |
| `balikovna_wc_status_dictionary_ttl` | Doba platnosti cache `statusesOverview` (výchozí 24 hodin) |
| `balikovna_wc_debug` | Vynucený diagnostický mód i bez `WP_DEBUG` |
| `balikovna_wc_point_validation_result` | Vlastní validační výsledek pobočky; `null` ponechá výchozí ověření |
| `balikovna_wc_validated_point` | Úprava kanonických údajů pobočky po úspěšném ověření (`$canonical, $point, $service_id`) |
| `balikovna_wc_allow_mixed_carrier_mapping` | `true` = povolit automatickou změnu stavu i u objednávky se zásilkami jiných dopravců (`$allow, $order, $shipments, $settings`; výchozí `false`) |
| `balikovna_wc_points_directory` | Vlastní kanonický seznam poboček pro daný typ |
| `balikovna_wc_points_api_url` | URL API seznamu poboček |
| `balikovna_wc_points_cache_ttl` | Stáří seznamu poboček v sekundách, po kterém se obnoví na pozadí (výchozí 7 dní) |
| `balikovna_wc_points_max_stale_age` | Maximální stáří seznamu, který se ještě použije během obnovy nebo výpadku API (výchozí 30 dní) |
| `balikovna_wc_points_memory_limit` | Limit paměti pro obnovu seznamu poboček přes `wp_raise_memory_limit()` (výchozí `WP_MAX_MEMORY_LIMIT`) |

Akce `balikovna_wc_shipment_status_changed` se spustí po skutečné změně kódu zásilky. Akce `balikovna_wc_order_status_mapped` se spustí po provedené standardní změně stavu objednávky.

## Česká pošta nAPI

Implementace vychází z aktuálních oficiálních specifikací [B2B-ZSKService 1.13.0](https://www.postaonline.cz/dokumentaceapi/b2b/zsk), [B2B-CISService 1.2.0](https://www.postaonline.cz/dokumentaceapi/b2b/cis) a dokumentu [nAPI – nejčastější dotazy a vyskytující se chyby](https://www.ceskaposta.cz/documents/d/guest/napi-nejcastejsi_dotazy_a_vyskytujici_se_chyby-pdf-2).

Použité read-only operace:

- ZSK `GET /parcelStatuses/current/idParcel/{idParcel}` (`statusInfo`) – aktuální agregovaný stav jedné zásilky,
- CIS `GET /statusesOverview` – číselník kombinací `status`/`reason` a jejich agregovaného názvu.

Oba GET požadavky používají hlavičky `Api-Token`, `Authorization-Timestamp` a `Authorization`. Plugin vygeneruje UUIDv4 `nonce`; pro požadavek bez těla podepisuje řetězec `;Authorization-Timestamp;nonce` pomocí HMAC-SHA256 a `secretKey`, výsledek Base64 vloží do `Authorization: CP-HMAC-SHA256 nonce="…", signature="…"`. `secretKey` požadavek nikdy neobsahuje. Časové razítko je UTC Unix timestamp; specifikace toleruje nejvýše 60 sekund a nepovoluje budoucí čas.

Použité hosty:

- produkce: `https://b2b.postaonline.cz:444/restservices/ZSKService/v1` a `https://b2b.postaonline.cz:444/restservices/CISService/v1`,
- test: `https://b2b-test.postaonline.cz:444/restservices/ZSKService/v1` a `https://b2b-test.postaonline.cz:444/restservices/CISService/v1`.

Oficiální FAQ doporučuje aktuální stav kontrolovat přibližně každých 30 minut. Samotné FAQ neuvádí číselný limit volání; plugin přesto omezuje počet objednávek na běh, neopakuje chyby agresivně a po globální chybě autentizace nebo omezení zastaví celý batch.

## Diagnostika synchronizace

- Na stránce nastavení je čas poslední úspěšné synchronizace, poslední globální chyba a příští naplánovaný běh.
- Řádek **Rozpoznání doručení** se objeví, když číselník neobsahuje žádný stav rozpoznaný jako „Doručeno“ (například po přejmenování stavu Českou poštou). Objednávky se pak automaticky nedokončují, dokud mapování neupravíte.
- Když je sledování zapnuté a uložené přihlašovací údaje nejdou dešifrovat, synchronizace se pozastaví a na všech stránkách administrace se zobrazí chybové upozornění.
- Pokud objednávkové tabulky nejsou transakční InnoDB (například MyISAM nebo emulace MySQL nad SQLite), synchronizace skončí ještě před voláním API a důvod se zobrazí jako poslední globální chyba `unsupported_database`.
- Ruční tlačítko **Synchronizovat nyní** spouští stejný omezený batch jako plánovaná akce a používá stejný zámek.
- Ve **WooCommerce → Stav → Naplánované akce** hledejte hook `balikovna_wc_sync_shipment_statuses` ve skupině `balikovna-woocommerce`. Obnova seznamu poboček používá hook `balikovna_wc_refresh_points`.
- Do WooCommerce logu se zapisují sanitizované dočasné chyby pod zdrojem `balikovna-woocommerce-tracking`; podací čísla, autentizační hlavičky ani tajný klíč se nelogují.
- Při `DISABLE_WP_CRON=true` musí provozovatel pravidelně volat standardní `wp-cron.php`; plugin nepřidává vlastní veřejný cron endpoint.

## Vývoj

Repo používá [Conventional Commits](https://www.conventionalcommits.org/) a [release-please](https://github.com/googleapis/release-please) pro automatické generování changelogu a bumpování verze. Detaily v [CONTRIBUTING.md](CONTRIBUTING.md).

Po `composer install` jsou dostupné příkazy:

```bash
composer test   # regresní a metadata testy
composer lint   # WordPress Core, security sniffs a PHP 7.4+ kompatibilita včetně přibalených knihoven
composer pot    # regenerace languages/balikovna-wc.pot
composer build  # čistý staging do build/balikovna-woocommerce
```

CI běží PHP lint a blokující QA s jednotkovými testy na PHP 7.4, 8.2, 8.3, 8.4, 8.5 a 8.6; statická analýza, kontrola JavaScriptu a překladů běží na PHP 8.6. Release ZIP se skládá stejným build skriptem jako v CI.

Jednotkové testy používají izolované runtime stuby. Samostatná integrační CI matice ověřuje profily `minimum` a `current` nad MariaDB 11.4.9 s CPT i HPOS a profil `current` také nad MySQL 8.4. Playwright dokončuje Classic/Block Checkout s jedním i dvěma balíky a ověřuje trvalá metadata i CSV. Náhrada widgetu v těchto testech nepředstavuje autentizovaný import do Podání Online. Postup lokálního spuštění, přesné verze a rozsah jsou v [tests/README.md](tests/README.md).

PHPCompatibility je připnuté na 10.0.0-alpha2 a PHPCompatibilityWP na 3.0.0-alpha2, protože stabilní řada 9 nezná moderní PHP. Jde pouze o vývojové nástroje; nedistribuují se s pluginem. Rozšíření kontroly PHP nenahrazuje integrační a browserové testy. Přibalený Parsedown 1.8.0 je namespacovaný, běží v safe mode a jeho zdroj i licence se kontrolují proti Composer locku příkazem `composer vendor:check`.

Přibalený Plugin Update Checker 6.0 obsahuje lokální úpravy, které upstream nemá: používá vlastní namespacovaný Parsedown místo globální třídy a vykresluje jím vždy v safe mode. Pro PHP 8.4+ místo `trigger_error()` s úrovní fatální chyby vyhazuje výjimky a `get_html_translation_table()` volá s explicitními příznaky, takže se chová stejně na PHP 7.4 i 8.x. Parsedown v něm běží v safe mode, proto readme parser převádí nadpisy verzí `= 1.2.3 =` na markdownové nadpisy místo surového `<h4>`, které by safe mode zobrazil jako text. Upravená místa jsou označená komentářem `Local patch`. Při aktualizaci knihovny je zachovejte; jejich ztrátu odhalí `composer lint` a `composer test`.

## Externí služby a soukromí

Picker otevírá iframe `https://b2c.cpost.cz/locations/`, takže Česká pošta obdrží běžná HTTP metadata návštěvy. Polohu pro funkci „Moje poloha“ předá prohlížeč widgetu pouze po souhlasu zákazníka. Pokud správce zapne `phone=true`, zákazník zadává telefon přímo ve widgetu České pošty; plugin jej následně převezme a může uložit jako WooCommerce `billing_phone`. Server pluginu stahuje z téhož hostu veřejně dostupný JSON seznam poboček pro ověření výběru; do tohoto požadavku neposílá údaje zákazníka ani objednávky. Endpoint seznamu nemá zveřejněný verzovaný integrační kontrakt, proto lze zdroj nahradit filtry `balikovna_wc_points_api_url` nebo `balikovna_wc_points_directory` a nouzová data se přijímají nejvýše 30 dní.

Při zapnutém nAPI sledování server e-shopu posílá na výše uvedený pevný ZSK host pouze podací číslo potřebné pro `statusInfo` a autentizační hlavičky (`Api-Token`, timestamp, nonce a podpis). Uložené přihlašovací údaje se v HTML nevypisují. V databázi jsou chráněné AES-256-GCM; původní plaintext se automaticky migruje jen při dostupném platném klíči a OpenSSL, s atomickou kontrolou proti souběžnému uložení. `secretKey` se používá lokálně jako HMAC klíč a neposílá se. CIS `statusesOverview` neposílá podací číslo ani údaje zákazníka. Plugin ukládá jen aktuální kód/název stavu, čas události a časy kontroly ke konkrétnímu WooCommerce shipping itemu; neukládá kompletní API odpověď. Podmínky zpracování provozovatele jsou na [webu České pošty](https://www.ceskaposta.cz/ochrana-osobnich-udaju).

### Osobní údaje zákazníků

- Plugin nabízí odstavec do zásad ochrany soukromí (Nastavení → Soukromí → průvodce zásadami): načítání mapy z `b2c.cpost.cz`, uložené výdejní místo a podací číslo.
- Export osobních údajů WooCommerce obsahuje u objednávky výdejní místo a podací číslo každé zásilky České pošty.
- Při anonymizaci objednávky nástrojem WordPressu pro výmaz osobních údajů se z jejích zásilek odstraní výdejní místo, podací číslo a stav zásilky. Služba, hmotnost a hodnota obsahu zůstávají, zákazníka neidentifikují.

### Ochrana přihlašovacích údajů

- `BALIKOVNA_WC_API_TOKEN` a `BALIKOVNA_WC_SECRET_KEY` lze definovat jako konstanty v konfiguraci WordPressu nebo proměnné prostředí. Mají přednost před databází a jejich hodnoty se do ní nekopírují. Prázdná explicitní hodnota daný údaj vypne.
- Doporučený `BALIKOVNA_WC_ENCRYPTION_KEY` obsahuje Base64 zápis 32 náhodných bajtů. Bez něj se šifrovací klíč odvozuje z platných `AUTH_KEY` a `AUTH_SALT` WordPressu pomocí HKDF, takže rotace salts (bezpečnostním pluginem, hostingem nebo příkazem `wp config shuffle-salts`) uložené údaje zneplatní. Klíč uchovávejte odděleně od databázových záloh a nikdy jej necommitujte.
- Změna šifrovacího klíče nebo použitých WordPress salts zneplatní dříve uložené šifrované hodnoty. Obnovte původní klíč nebo zadejte nAPI údaje znovu. Plugin nečitelné hodnoty sám nepřepíše prázdným řetězcem. Dokud je sledování zapnuté a údaje nejdou přečíst, je synchronizace pozastavená a správcům s oprávněním `manage_woocommerce` se na všech stránkách administrace zobrazuje upozornění s odkazem na nastavení.
- Bez použitelného šifrovacího klíče a OpenSSL se nové databázové údaje neuloží v plaintextu. Existující nechráněné údaje zůstanou zachované pro řízenou migraci, ale nAPI z nich neběží, dokud není ochrana dostupná. Externě definované údaje šifrování databáze nepotřebují.
- Odinstalace přes WordPress smaže API nastavení, pracovní dávky, zámky a cache na všech webech multisite. Objednávky, jejich výdejní místa, tracking a nastavení dopravních zón zůstávají zachované. Samotná deaktivace údaje nemaže, jen zruší naplánované úlohy a kontrolu aktualizací; deaktivace v celé síti to provede na všech webech. Smazání adresáře mimo WordPress odinstalační postup nespustí.

### Pravidla synchronizace a exportu

- Zápis výsledku API a automatického stavu používá krátkou transakci s řádkovými zámky InnoDB. Pod zámkem porovnává aktuální stav objednávky, úplný seznam shipping itemů a jejich podací čísla i stavová metadata. Síťové požadavky probíhají mimo transakci. Při změně stavu objednávky se transakce potvrdí hned po jejím uložení, takže hooky `woocommerce_order_status_*`, poznámky a e-maily už neběží pod zámkem a jejich chyba změnu stavu nevrací.
- Při souběžném stornu, změně zásilky, nedostupném zámku nebo již otevřené cizí transakci se zápis odloží; nevytváří se nechráněný fallback. Pro nAPI zápisy jsou potřebné InnoDB objednávkové a shipping-item tabulky; bez nich se API vůbec nevolá. Chyba `order_write_deferred` se objeví ve WooCommerce logu.
- Smíšené objednávky s dalšími dopravci standardně nemění celkový stav. Vlastní koordinátor může udělit souhlas filtrem `balikovna_wc_allow_mixed_carrier_mapping` až po ověření ostatních zásilek.
- Kurzor synchronizace uchovává zbytek nedokončené stránky a znovu ověřuje jeho způsobilost, takže oříznutí dávky nezahazuje objednávky.
- Export odmítne neúplnou, neplatnou nebo nadlimitní hmotnost. Při vzniku objednávky se k zásilce z nastavení instance dopravy uloží efektivní smluvní limit `balikovna_max_weight_kg`, kódy služeb a typ zásilky; v sazbě dopravy, a tedy ve Store API, tyto údaje nejsou. Starší Balíkovna plus bez snapshotu používá konzervativně 31,5 kg. Historický vyšší smluvní limit lze potvrdit uložením metadat příslušného shipping itemu přes WooCommerce CRUD.
- Pro více kusů se kontroluje konzervativní stohovaný obal: maxima dvou delších stran a součet nejkratších stran všech kusů. Nehledá se optimální balení. Obchod s vlastní balicí logikou může dodat skutečné rozměry filtrem `balikovna_wc_package_metrics`; katalogové údaje nezahrnují automaticky tloušťku obalu.
- Seznam poboček se ukládá jednou, rozdělený podle prvních dvou číslic ID do malých neautoloadovaných položek; ověření výběru načte jen jednu z nich. Zastaralý seznam se obnovuje na pozadí přes Action Scheduler a zákazník na stažení nečeká; synchronně se stahuje jen tehdy, když použitelný seznam úplně chybí. Administrace naplánuje obnovu seznamu, který chybí pro povolenou metodu nebo je zastaralý. Obnova je chráněná atomickým zámkem, ještě před stažením nastaví pětiminutový odstup pro případ selhání a zvýší limit paměti kontextem `balikovna_wc_points`. Denní workflow `Pickup Directory Contract` sleduje velikost a parsovatelnost obou veřejných seznamů.

## Rozsah a známá omezení

- Plugin aktuálně končí vytvořením objednávky a CSV pro Podání Online; zásilku automaticky nezakládá u České pošty.
- nAPI integrace je pouze pro čtení stavů. Není implementováno automatické podání/vytvoření zásilky, tisk štítků, storno, vratka, svoz, manifest ani jiná write operace.
- Synchronizace začíná až po ručním nebo jiným systémem provedeném uložení platného podacího čísla ke shipping itemu a vyžaduje smluvní B2B nAPI přístup České pošty.
- Vzácné nebo nově přidané agregované stavy bez jednoznačně zveřejněné sémantiky zůstávají bez výchozí změny objednávky a nadále se kontrolují. Správce je může namapovat po ověření významu.
- Běh závisí na Action Scheduleru/WP-Cronu. Na webu bez návštěv je nutné spouštět `wp-cron.php` externě.
- Produktové prefixy a kódy doplňkových služeb závisejí na smlouvě odesílatele a musí odpovídat jeho konfiguraci Podání Online.
- Veřejně dostupný JSON seznam bodů funguje se současným widgetem, ale není publikovaný jako verzované veřejné API; plugin toto riziko omezuje validací, cache limitem a možností nahradit zdroj filtrem.
- Plugin neregistruje `wc-shipped`, `wc-ready-pickup` ani vlastní zákaznické e-mailové šablony. Použije je pouze tehdy, když je poskytuje jiný plugin nebo vlastní kód webu.

## Roadmap

- [ ] B2B-ZSK nAPI – idempotentní vytvoření zásilek a uložení přidělených podacích kódů
- [ ] Tisk PDF štítků, storna, svozy, manifesty a podací reporty
- [ ] Vratky a související B2B workflow
- [ ] Alternativní picker až nad stabilním a dokumentovaným číselníkem výdejních míst
- [x] Reálné integrační a end-to-end testy Classic/Block Checkoutu, CPT a HPOS
- [ ] Akceptační testy skutečných platebních bran, nAPI a importu Podání Online
- [ ] Integrace s Block Checkoutem na úrovni logo/branding shipping metody

## Bezpečnost

Bezpečnostní problémy hlaste prosím privátně – viz [SECURITY.md](SECURITY.md).

## Licence

[GPL-3.0-or-later](LICENSE). Loga České pošty / Balíkovny jsou majetkem Česká pošta, s.p., a jsou použita v souladu s jejich veřejnou dostupností pro implementaci výdejních míst.
