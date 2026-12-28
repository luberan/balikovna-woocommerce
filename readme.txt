=== Balíkovna for WooCommerce ===
Contributors: lukasberan
Tags: woocommerce, shipping, balikovna, ceska-posta, pickup
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 10.8
WC tested up to: 11.4
<!-- x-release-please-start-version -->
Stable tag: 1.30.4
<!-- x-release-please-end -->
License: GPLv3 or later

Integrace České pošty do WooCommerce: shipping metody, výdejní místa, CSV, Track & Trace a automatická synchronizace stavů přes B2B nAPI.

== Description ==

* Shipping metody **Balíkovna**, **Balík na adresu (Balíkovna)**, **Balíkovna plus**, **Balík Do ruky**, **Balík Na poštu** s podporou shipping zón.
* Balíkovna plus standardně do 31,5 kg, smluvně do 50 kg; nejdelší strana do 200 cm a součet rozměrů do 300 cm.
* Cenotvorba: fixní cena, váhová tabulka (`max_kg|cena`), volitelný práh „zdarma od" z mezisoučtu celého košíku napříč shipping packages.
* Produkty Balíkovna se nabízejí jen pro CZ zásilky do 15 kg a 50 × 50 × 50 cm. Známé parametry se kontrolují; chybějící údaj u fixní ceny sazbu ve výchozím nastavení neskryje, váhová cenotvorba vyžaduje hmotnost. Volbou „Produkty bez hmotnosti nebo rozměrů“ lze u každé instance dopravy určit, že se bez hmotnosti, případně bez hmotnosti nebo rozměrů nenabídne.
* Checkout pro Balíkovnu vyžaduje platný e-mail a české mobilní číslo s předvolbou země.
* Výběr výdejního místa přes oficiální widget České pošty v modálním okně (`b2c.cpost.cz/locations/`); volitelný telefon z widgetu doplní chybějící WooCommerce billing telefon.
* Serverové ověření ID a typu pobočky proti kanonickému seznamu ČP; samostatný výběr pro každý shipping package.
* Podpora **klasického shortcode checkoutu** i **Block Checkoutu** (Store API rozšíření); picker blokové pokladny se registruje přes `IntegrationInterface`, takže funguje i v upravených šablonách a vzorech.
* Uložení zvoleného místa k objednávce, zobrazení v adminu, v e-mailech (zákazník i admin) a na stránce Děkujeme / Můj účet.
* Ruční podací číslo per shipping item a oficiální Track & Trace odkaz v administraci, e-mailu a detailu objednávky. Uložit je smí každý, kdo může upravovat objednávky.
* Automatická synchronizace agregovaných stavů přes oficiální B2B-ZSK/CIS nAPI přibližně každých 30 minut; plánuje se jen při zapnutém a nakonfigurovaném sledování.
* Chyba jedné objednávky nebo opakovaně neúspěšný dotaz na zásilku se odkládá s rostoucím odstupem 30 minut až 24 hodin a neblokuje ostatní objednávky.
* Změna stavu objednávky se potvrdí v databázi dřív, než WooCommerce spustí hooky změny stavu a e-maily.
* Stav, čas události a čas poslední kontroly samostatně u každého shipping itemu; všech pět metod ČP je podporováno.
* Packeta-like nastavení limitu objednávek, počtu dnů sledování, sledovaných WooCommerce/carrier stavů a volitelného mapování na stav objednávky. Lhůta sledování běží od uložení podacího čísla k zásilce, ne od vytvoření objednávky.
* Dynamická podpora vlastních stavů z `wc_get_order_statuses()`; plugin sám `wc-shipped` ani `wc-ready-pickup` neregistruje.
* Konzervativní vícezásilková logika - objednávka se dokončí až po doručení všech sledovaných zásilek; smíšené objednávky s jinými dopravci se automaticky nemění bez výslovného integračního souhlasu.
* Sloupec **Balíkovna** v přehledu objednávek (HPOS i klasické).
* Hromadná akce **Export Balíkovna (CSV Podání Online)** v přehledu objednávek - CSV ve Windows-1250, středník jako oddělovač, per-package hmotnost a hodnota obsahu, atomická validace všech řádků.
* HPOS ready, kompatibilní s `cart_checkout_blocks`.
* **Automatické aktualizace** z GitHub Releases (Plugin Update Checker, MIT) - po první instalaci se další verze zobrazují v WP admin → Aktualizace stejně jako u pluginů z wordpress.org; detail verze ukazuje poznámky nabízeného releasu nad úplnou historií.
* **Diagnostický mód**: vypisuje pouze pevné stavové zprávy; telefon, payload widgetu ani údaje výdejního místa se do konzole nezapisují.
* Přihlašovací údaje jsou uložené pomocí AES-256-GCM nebo načítané z konfigurace serveru; odinstalace odstraní nastavení, údaje a cache, ale zachová objednávky. Deaktivace (i v celé síti multisite) zruší naplánované úlohy na všech dotčených webech.
* Když uložené přihlašovací údaje nejdou dešifrovat (například po rotaci WordPress salts), synchronizace se pozastaví a administrace na to upozorní na všech stránkách.
* Nástroje WordPressu pro osobní údaje: návrh textu do zásad ochrany soukromí, export a výmaz výdejního místa a podacího čísla spolu s objednávkou.
* Připraveno pro **i18n** (`languages/balikovna-wc.pot`).

== Konfigurace ==

1. WooCommerce → Nastavení → Doprava → vyberte zónu → **Přidat dopravu** → vyberte jednu z pěti služeb ČP.
2. Nastavte název, typ ceny, případně váhovou tabulku nebo práh dopravy zdarma. U služeb s limity zvolte, zda se doprava nabídne i pro produkty bez hmotnosti nebo rozměrů. U Balíkovny plus nastavte smluvní prefix DR/DV/DE a limit 31,5 nebo 50 kg.
3. Zákazník v checkoutu zvolí službu ČP a klikne na „Vybrat výdejní místo" (u Balíkovny / Balíku Na poštu).
4. Po podání zásilky zadejte v detailu objednávky její podací číslo; následující zákaznický e-mail bude obsahovat Track & Trace odkaz. Číslo delší než 13 znaků se uloží, ale rozhraní České pošty jej nepřijímá, takže se jeho stav nesleduje; při zapnutém sledování na to administrace upozorní.
5. Pro automatické stavy otevřete **WooCommerce → Nastavení → Doprava → Sledování stavu zásilek**, zadejte B2B nAPI credentialy `Api-Token` a `secretKey`, zvolte prostředí a použijte **Otestovat připojení**. Uložené credentialy se znovu nezobrazují a test ověřuje CIS/číselník, nikoli ZSK stav konkrétní zásilky.
6. Nastavte počet objednávek na běh (výchozí 100), počet dnů sledování zásilky (výchozí 14, počítá se od uložení podacího čísla), sledované WooCommerce stavy a carrier stavy. Volitelně zapněte mapování carrier → WooCommerce.

Výchozí mapování: `PODÁNO`/`V PŘEPRAVĚ` → `wc-shipped` (pokud existuje), `ULOŽENO` → `wc-ready-pickup` (pokud existuje), `DORUČENO` → `wc-completed`. WooCommerce e-maily spustí běžná změna stavu; plugin nevytváří vlastní e-mailové šablony.

Nový reason kód v již známém agregovaném stavu převezme mapování nebo polling pouze při jednomyslném nastavení existujících kódů. Konfliktní nebo zcela nový stav zůstává bez automatického mapování a bezpečně se dál kontroluje.

== Filtry pro vývojáře ==

* `balikovna_wc_services` - úprava seznamu dostupných služeb ČP.
* `balikovna_wc_package_metrics` - úprava vypočtené hmotnosti, rozměrů a objemu shipping package.
* `balikovna_wc_require_complete_package_metrics` - `true` skryje Balíkovnu i při chybějící hmotnosti nebo rozměru. Výchozí hodnotu určuje volba „Produkty bez hmotnosti nebo rozměrů“ v nastavení instance dopravy (standardně `false`).
* `balikovna_wc_widget_url` - URL widgetu výběru pobočky (`$url`, `$type`).
* `balikovna_wc_widget_phone` - `true` zapne pole pro telefon; platný výsledek doplní chybějící `billing_phone` (default `false`).
* `balikovna_wc_free_shipping_subtotal` - úprava mezisoučtu celého košíku pro práh dopravy zdarma.
* `balikovna_wc_export_headers` - hlavičky CSV exportu.
* `balikovna_wc_export_row` - úprava řádku exportu (`$row, $order, $point, $service_id, $shipping_item`).
* `balikovna_wc_cod_methods` - seznam payment method ID považovaných za dobírku.
* `balikovna_wc_default_subject` - default Subjekt v CSV (`F` = fyzická, `P` = právnická).
* `balikovna_wc_valid_recipient_phone` - vlastní ověření normalizovaného telefonu příjemce.
* `balikovna_wc_recipient_contact_errors` - úprava výsledných chyb kontaktu pro zvolené služby.
* `balikovna_wc_tracking_url` - úprava Track & Trace URL (`$url`, `$tracking_number`).
* `balikovna_wc_tracking_interval` - interval Action Scheduleru (výchozí 30 minut, minimum 15 minut).
* `balikovna_wc_tracking_schedule_check` - zda aktuální požadavek kontroluje naplánování synchronizace (výchozí administrace mimo AJAX a WP-Cron).
* `balikovna_wc_tracking_retry_delay` - odstup dalšího dotazu na zásilku po neúspěšném pokusu (výchozí 30 minut × 2^(n−1), nejvýše 24 hodin).
* `balikovna_wc_tracking_batch_size` - maximální počet objednávek pro aktuální běh.
* `balikovna_wc_tracking_scan_pages` - maximální počet stránek kandidátů prohledaných v jednom běhu (výchozí 10, maximum 100).
* `balikovna_wc_tracking_shipment_eligible` - povolení synchronizace konkrétního shipping itemu.
* `balikovna_wc_parsed_carrier_status` - úprava parsovaného objektu stavu před uložením.
* `balikovna_wc_carrier_status_mapping` - úprava mapování carrier kódu na WooCommerce stav.
* `balikovna_wc_allow_mixed_carrier_mapping` - `true` povolí automatickou změnu stavu i u objednávky se zásilkami jiných dopravců (výchozí `false`).
* `balikovna_wc_status_dictionary_ttl` - platnost cache číselníku (výchozí 24 hodin).
* `balikovna_wc_debug` - vynucený diagnostický mód i bez `WP_DEBUG`.
* `balikovna_wc_point_validation_result` - vlastní validační výsledek pobočky.
* `balikovna_wc_validated_point` - úprava kanonických údajů pobočky po úspěšném ověření (`$canonical, $point, $service_id`).
* `balikovna_wc_points_directory` - vlastní kanonický seznam poboček pro daný typ.
* `balikovna_wc_points_api_url` - URL API seznamu poboček.
* `balikovna_wc_points_cache_ttl` - stáří seznamu poboček, po kterém se obnoví na pozadí (výchozí 7 dní).
* `balikovna_wc_points_max_stale_age` - maximální stáří seznamu použitého během obnovy nebo výpadku API (výchozí 30 dní).
* `balikovna_wc_points_memory_limit` - limit paměti pro obnovu seznamu poboček (výchozí `WP_MAX_MEMORY_LIMIT`).

Akce `balikovna_wc_shipment_status_changed` se spustí po skutečné změně kódu zásilky, akce `balikovna_wc_order_status_mapped` po provedené změně stavu objednávky.

== CSV pro Podání Online ==

Hlavičky a struktura odpovídají importní šabloně Podání Online (sloupce A-O) potvrzené podporou ČP. Každý shipping item tvoří samostatný řádek s vlastní hmotností a hodnotou obsahu. Pro **NB** se použije `Balíkova` a ID balíkovny, pro **NP** adresa, PSČ a město vybrané pošty. Sloupec **Služby** se naplní z nastavení konkrétní shipping metody. Export přijímá jen CZK, dobírku po odečtení refundací zaokrouhlí na celé koruny a dobírkovou objednávku bez kladné částky odmítne. Variabilní symbol je číslo objednávky, pokud má nejvýše 10 číslic, jinak číselné ID objednávky. Telefon patří příjemci: platné mobilní číslo z dodací adresy má přednost před fakturačním. Při neúplné zásilce export nevytvoří částečný soubor. Import v Podání Online musí mít odpovídající mapování A-O a smluvní kódy. Lze jej upravit filtrem `balikovna_wc_export_row`.

== Externí služby a soukromí ==

Picker otevírá iframe `https://b2c.cpost.cz/locations/`, takže Česká pošta obdrží běžná HTTP metadata návštěvy. Geolokaci předá prohlížeč widgetu jen po souhlasu zákazníka. Při zapnutém `phone=true` zadává zákazník telefon přímo ve widgetu České pošty a plugin jej může uložit jako WooCommerce `billing_phone`. Server pluginu stahuje veřejně dostupný JSON seznam poboček pro ověření výběru, bez údajů zákazníka nebo objednávky.

Při nAPI sledování server posílá podací číslo a autentizační hlavičky na pevné hosty `https://b2b.postaonline.cz:444/restservices/ZSKService/v1` a `https://b2b.postaonline.cz:444/restservices/CISService/v1`, případně na oficiální testovací varianty `b2b-test.postaonline.cz:444`. Používá pouze `GET /parcelStatuses/current/idParcel/{idParcel}` a `GET /statusesOverview`. `Api-Token` a `secretKey` jsou credentialy; uložené hodnoty se v HTML nevypisují. `secretKey` se neposílá a lokálně podepisuje bodyless řetězec `;timestamp;nonce` pomocí HMAC-SHA256. Plugin ukládá jen aktuální stav a časy ke shipping itemu, ne kompletní odpověď. Zásady provozovatele: https://www.ceskaposta.cz/ochrana-osobnich-udaju

Plugin nabízí odstavec do zásad ochrany soukromí (Nastavení → Soukromí). Export osobních údajů WooCommerce obsahuje u objednávky výdejní místo a podací číslo každé zásilky České pošty. Při anonymizaci objednávky nástrojem WordPressu pro výmaz osobních údajů se odstraní výdejní místo, podací číslo a stav zásilky; služba, hmotnost a hodnota obsahu zůstávají.

== Známá omezení ==

* Plugin aktuálně vytváří objednávku a CSV pro Podání Online; zásilku automaticky nezakládá u České pošty.
* nAPI integrace je pouze pro čtení stavů. Nevytváří zásilky, štítky, storna, vratky, svozy, manifesty ani jiné write operace.
* Automatické sledování vyžaduje smluvní B2B nAPI údaje a existující podací číslo na shipping itemu.
* Neznámé carrier stavy se dál kontrolují, ale bez výchozí automatické změny objednávky.
* Action Scheduler vyžaduje funkční WP-Cron nebo externí pravidelné volání `wp-cron.php`. Hooky jsou `balikovna_wc_sync_shipment_statuses` a `balikovna_wc_refresh_points`, log source `balikovna-woocommerce-tracking`.
* Synchronizace stavů vyžaduje transakční InnoDB tabulky objednávek; bez nich se API nevolá a nastavení ukáže chybu `unsupported_database`.
* Kódy produktů a doplňkových služeb musí odpovídat smlouvě a konfiguraci Podání Online.
* CI spouští unit testy na PHP 7.4 a 8.2–8.6. Integračně ověřuje minimální i aktuální testovací kombinaci WordPressu a WooCommerce (CPT i HPOS, MariaDB, PHP 7.4, 8.5 a 8.6), aktuální kombinaci také na MySQL 8.4, a browserové end-to-end testy klasické i blokové pokladny. Skutečné přihlášení do nAPI, platební brány a import CSV do Podání Online tyto testy nepokrývají; ověřte je se smluvním účtem.

== Roadmap ==

* B2B-ZSK nAPI write operace - vytvoření zásilek, tisk štítků, storna, svozy a reporty.
* Vratky a související B2B workflow.
* Alternativní picker až nad stabilním a dokumentovaným číselníkem výdejních míst.
* Akceptační testy skutečných platebních bran, nAPI a importu Podání Online.

== Changelog ==

= 1.30.4 =
* 🐛 Opravy chyb: require a pickup point on every checkout path and support WooCommerce 11.4 ([#100](https://github.com/luberan/balikovna-woocommerce/issues/100))

= 1.30.3 =
* 🐛 Opravy chyb: accept pickup directories up to 16 MiB and harden the daily check ([#92](https://github.com/luberan/balikovna-woocommerce/issues/92))

= 1.30.2 =
* 🐛 Opravy chyb: preserve order privacy and shipping data across checkout and export ([#88](https://github.com/luberan/balikovna-woocommerce/issues/88))

= 1.30.1 =
* 🐛 Opravy chyb: accept API credentials pasted with spaces or line breaks
* 🐛 Opravy chyb: count fractional quantities in full toward the weight limit
* 🐛 Opravy chyb: drop the contract limit and service codes of the previous method when a shipping line changes its method
* 🐛 Opravy chyb: keep a synchronized parcel status when an order is saved in the administration
* 🐛 Opravy chyb: keep stored pickup points when the classic checkout reads the widget phone
* 🐛 Opravy chyb: leave the billing phone of orders shipped by other carriers untouched
* 🐛 Opravy chyb: resolve the December 2026 review findings and support PHP 8.6 ([#83](https://github.com/luberan/balikovna-woocommerce/issues/83))
* 🐛 Opravy chyb: show carrier status times in Czech time and a date-only status without a time
* 🐛 Opravy chyb: store weight limits with a decimal point in every locale
* 🔧 Kompatibilita: test against PHP 8.6, WordPress 7.1.5 and WooCommerce 11.3.1
* 🔧 Kompatibilita: update the bundled Plugin Update Checker to 6.0

= 1.30.0 =
* 🚀 Nové funkce: export and erase pickup points and tracking numbers with personal data
* 🚀 Nové funkce: let a shipping instance refuse products without weight or dimensions
* 🐛 Opravy chyb: fall back to the post office name when its address is empty in the export
* 🐛 Opravy chyb: let everyone who may edit orders save tracking numbers
* 🐛 Opravy chyb: report a status dictionary without a recognized delivery
* 🐛 Opravy chyb: report tracking numbers the carrier API cannot follow
* 🐛 Opravy chyb: resolve the remaining audit findings in shipping, privacy and tracking ([#78](https://github.com/luberan/balikovna-woocommerce/issues/78))

= 1.29.9 =
* 🐛 Opravy chyb: count the tracking window from the saved tracking number
* 🐛 Opravy chyb: ignore non-order objects in email and order detail hooks
* 🐛 Opravy chyb: keep contract service codes out of Store API shipping rates
* 🐛 Opravy chyb: keep the CSV export in Windows-1250 when iconv cannot convert
* 🐛 Opravy chyb: resolve audit findings in tracking, export and release automation ([#76](https://github.com/luberan/balikovna-woocommerce/issues/76))
* 🐛 Opravy chyb: warn in the administration when stored nAPI credentials cannot be read

= 1.29.8 =
* 🛠 CI: bump phpstan/phpstan from 2.3.6 to 2.3.7 in the composer-minor-and-patch group ([#74](https://github.com/luberan/balikovna-woocommerce/issues/74))

= 1.29.7 =
* 🛠 CI: bump phpstan/phpstan from 2.3.5 to 2.3.6 in the composer-minor-and-patch group ([#72](https://github.com/luberan/balikovna-woocommerce/issues/72))

= 1.29.6 =
* 🛠 CI: bump phpstan/phpstan from 2.3.4 to 2.3.5 in the composer-minor-and-patch group ([#68](https://github.com/luberan/balikovna-woocommerce/issues/68))

= 1.29.5 =
* 🛠 CI: bump php-stubs/woocommerce-stubs from 11.2.0 to 11.2.1 in the composer-minor-and-patch group ([#66](https://github.com/luberan/balikovna-woocommerce/issues/66))

= 1.29.4 =
* 🛠 CI: bump phpstan/phpstan from 2.3.2 to 2.3.4 in the composer-minor-and-patch group ([#64](https://github.com/luberan/balikovna-woocommerce/issues/64))

= 1.29.3 =
* 🔧 Kompatibilita: test WordPress 7.1.2 and WooCommerce 11.2
* 🛠 CI: automate dependency maintenance and protected releases
* 🛠 CI: bump shivammathur/setup-php from 2.37.2 to 2.40.0 in the actions-minor-and-patch group ([#59](https://github.com/luberan/balikovna-woocommerce/issues/59))
* 🛠 CI: require native approval for release pull request workflows
* 🛠 CI: test minimum runtimes, ZIP upgrades and PHP types

= 1.29.2 =
* 🐛 Opravy chyb: render version headings and release notes in update details

= 1.29.1 =
* 🛠 Build: keep nested changelog entries in the release readme

= 1.29.0 =
* 🚀 Nové funkce: add retry delay, schedule check and memory limit filters
* 🐛 Opravy chyb: acquire the synchronization lock atomically
* 🐛 Opravy chyb: back off failing parcel lookups and require InnoDB tables
* 🐛 Opravy chyb: commit status changes before WooCommerce status hooks and emails
* 🐛 Opravy chyb: defer a failing order instead of blocking the sync queue
* 🐛 Opravy chyb: load the block checkout picker through IntegrationInterface
* 🐛 Opravy chyb: reject non-scalar request and API values
* 🐛 Opravy chyb: replace deprecated fatal user errors in bundled update checker
* 🐛 Opravy chyb: report an invalid weight table in the shipping zone modal
* 🐛 Opravy chyb: resolve review findings in sync, checkout, export and updates
* 🐛 Opravy chyb: show the offered release notes in the update details
* 🐛 Opravy chyb: start the update checker on init to avoid early translations
* 🐛 Opravy chyb: stop scheduled work on every site on network deactivation
* 🐛 Opravy chyb: subtract refunds from COD and keep the variable symbol numeric
* 🔧 Kompatibilita: declare the WooCommerce dependency with Requires Plugins
* ⚡ Výkon: skip tracking queries on front-end requests
* ⚡ Výkon: store the pickup directory in shards, refresh it in background
* ♻️ Refaktor: remove an unused order shipment helper
* 📚 Dokumentace: update known limitations, roadmap and developer notes
* 🛠 CI: check PHP 7.4 compatibility including bundled libraries

= 1.28.5 =
* 🛠 CI: disable checkout JIT and verify API responses
* 🛠 CI: expose checkout server crashes and integration logs

= 1.28.4 =
* 🔧 Kompatibilita: declare WordPress 7.1 compatibility

= 1.28.3 =
* 🐛 Opravy chyb: resolve checkout, export and tracking audit findings

= 1.28.2 =
* 🐛 Opravy chyb: update references to rowError in checkout.js for consistency

= 1.28.1 =
* 🐛 Opravy chyb: reconcile shipment tracking settings

= 1.28.0 =
* 🚀 Nové funkce: add automatic shipment status synchronization

= 1.27.1 =
* 🐛 Opravy chyb: restore Balikovna rates for incomplete products

= 1.27.0 =
* 🚀 Nové funkce: add Balíkovna plus and manual tracking

= 1.26.7 =
* 🐛 Opravy chyb: enforce carrier contracts across checkout and export

= 1.26.6 =
* 🐛 Opravy chyb: resolve checkout and release audit findings

= 1.26.5 =
* 🛠 CI: bump actions/checkout from 6 to 7 ([#42](https://github.com/luberan/balikovna-woocommerce/issues/42))

= 1.26.4 =
* 🐛 Opravy chyb: harden CSV export and picker postMessage origin check

= 1.26.3 =
* 🛠 CI: bump googleapis/release-please-action from 4 to 5 ([#39](https://github.com/luberan/balikovna-woocommerce/issues/39))

= 1.26.2 =
* 🐛 Opravy chyb: harden checkout integration and exact shipping-method matching

= 1.26.1 =
* 📚 Dokumentace: switch release badge to badgen (shields.io token pool errors)

= 1.26.0 =
* 🚀 Nové funkce: add Balíkovna 'Balík na adresu' shipping method (NA)

= 1.25.0 =
* 🐛 Opravy chyb: **ci:** remove broken auto-merge to prevent release-please loop
* 🐛 Opravy chyb: use POST_OFFICE widget type and persist picker selection

= 1.10.0 =
* 🐛 Opravy chyb: **ci:** use 'chore:' prefix in sync commit to avoid release-please bump loop

= 1.3.6 =
* 🐛 Opravy chyb: **ci:** clone without --depth so PR branch is available for merge
* 🛠 CI: merge release PR via git+PAT instead of gh CLI to bypass anti-loop

= 1.3.5 =
* 📚 Dokumentace: sync readme.txt changelog with v1.3.4 [skip ci]
* 🛠 CI: auto-merge release-please PR via PAT for fully unattended releases

= 1.3.4 =
* 📚 Dokumentace: sync readme.txt changelog with v1.3.3 [skip ci]
* 🛠 CI: use PAT for release-please to break GITHUB_TOKEN anti-loop

= 1.3.3 =
* 🐛 Opravy chyb: do not break block checkout when picker not yet selected
* 📚 Dokumentace: sync readme.txt changelog with v1.3.2 [skip ci]
* 🛠 CI: add workflow_dispatch trigger to release-please for manual re-runs

= 1.3.2 =
* 🐛 Opravy chyb: override changelog modal with local readme.txt history
* 📚 Dokumentace: sync readme.txt changelog with v1.3.1 [skip ci]

= 1.3.1 =
* 🐛 Opravy chyb: **ci:** sync readme.txt changelog back to main so PUC sees it
* 🐛 Opravy chyb: trigger release to publish synced readme.txt changelog to main

= 1.3.0 =
* 🚀 Nové funkce: **ci:** include full changelog history in release ZIP readme.txt

= 1.2.2 =
* 🐛 Opravy chyb: **ci:** anchor release ZIP excludes so PUC vendor Parsedown survives
* 🐛 Opravy chyb: harden Plugin Update Checker bootstrap against fatals

= 1.2.1 =
* 🐛 Opravy chyb: **ci:** build release ZIP in the same workflow as release-please

= 1.2.0 =
* 🚀 Nové funkce: GitHub-driven auto-updates via Plugin Update Checker

= 1.1.0 =
* 🚀 Nové funkce: implement official CP picker payload and Podani Online CSV format
* 🚀 Nové funkce: per-method admin setting for CP service codes (CSV column I)
* 🐛 Opravy chyb: declare shipping method instance properties (PHP 8.2+ deprecation)
* 🐛 Opravy chyb: load textdomain on init hook (WP 6.7+ requirement)
* 🔧 Kompatibilita: bump targets to WP 7.0, PHP 8.5, WC 10.8
* 🔧 Kompatibilita: declare realistic PHP minimum 7.4 (tested up to 8.5)
* 🔧 Kompatibilita: declare realistic WordPress minimum 6.0 (tested up to 7.0)
* 📚 Dokumentace: add Author URI to plugin header
* 📚 Dokumentace: align license metadata with GPL-3.0-or-later
* 📚 Dokumentace: fix plugin and POT repository URL to luberan/balikovna-woocommerce
* 📚 Dokumentace: refresh README with current feature set and CP-confirmed details
* 🛠 CI: add least-privilege permissions to workflow
* 🛠 CI: add release-please for automated changelog and version bumps
* 🛠 CI: allow phpcodesniffer-composer-installer plugin (Composer 2.2+)
* 🛠 CI: build proper plugin ZIP on release publish
* 🛠 CI: bump actions/checkout from 4 to 6 ([#2](https://github.com/luberan/balikovna-woocommerce/issues/2))
