# Testování pluginu

Jednotkové testy běží bez WordPress databáze; testy balíčku potřebují PHP rozšíření `zip`. Integrační a browserové testy instalují skutečný distribuční ZIP do WordPressu/WooCommerce podle profilů v [versions.json](versions.json), nad samostatnou MySQL/MariaDB databází s InnoDB. Instalační skript odmítne databázi bez prefixu `balikovna_test_` a existující adresář bez testovacího markeru. Nepoužívejte produkční přístupové údaje.

## Rychlé kontroly

```sh
composer install
composer test
composer lint
composer analyse
composer vendor:check
composer build
npm ci --ignore-scripts
npm run test:js
```

Po úpravě translatovatelných řetězců spusťte `composer pot`. Při aktualizaci uzamčeného Parsedown spusťte `php .github/scripts/vendor-parsedown.php`; výsledný namespacovaný soubor, manifest a licence jsou součástí distribuce a kontrolují se proti Composer locku. Při aktualizaci Plugin Update Checkeru zachovejte lokální úpravy označené `Local patch` i neoznačené použití namespacovaného Parsedownu v safe mode (`Autoloader.php`, `Vcs/Api.php`, `Vcs/GitHubApi.php`, `vendor/Parsedown.php`, `vendor/PucReadmeParser.php`); nejspolehlivější je porovnat přibalenou verzi s čistým upstreamem téže verze a rozdíl přenést. Verzi knihovny a obě úpravy hlídá `BundledLibraryTest`; `composer lint` kontroluje kompatibilitu přibalených knihoven s PHP 7.4+.

`composer build` vytvoří `build/balikovna-woocommerce/` i `build/balikovna-woocommerce.zip` stejným postupem jako release workflow. Normalizace changelogu mění jen balíček, nikoli zdrojové soubory. Regresní testy kontrolují obsah a kořen ZIPu, licence, vyloučení vývojových souborů, přestavění bez pozůstatků a odmítnutí nesouhlasících verzí.

## Varování a deprekace PHP

Jednotkové testy selžou při každém varování a také při deprekaci, kterou vyvolá soubor tohoto repozitáře (plugin, přibalená knihovna, testy, skripty); deprekace z `vendor/` se jen vypíší, protože je používá i samotný PHPUnit. Díky tomu každá verze PHP v CI matici skutečně ověřuje, že je kód pro ni čistý. Testy build a changelog skriptů kontrolují totéž na jejich výstupu.

Integrační testy selžou, když plugin během testu vyvolá varování, upozornění nebo deprekaci. Deprekace jádra PHP se přičítá pluginu jen tehdy, když je přímo v jeho souboru: WordPress ani WooCommerce nemusí být na nejnovějším PHP čisté. Po browserových testech CI navíc zkontroluje, že `wp-content/debug.log` neobsahuje chybu ze souboru pluginu. Kontrola zahrnuje i samostatnou instalaci pro upgrade.

Testovací stuby ověřují nonce proti konkrétní akci, oprávnění lze odepřít přes `$GLOBALS['balikovna_test_denied_caps']`, hooky se volají podle priority a `wc_get_weight()` / `wc_get_dimension()` převádějí z jednotek nastavených v `$GLOBALS['balikovna_test_weight_unit']` a `$GLOBALS['balikovna_test_dimension_unit']`.

## Bezpečnost vývojových závislostí

`composer audit --locked` kontroluje uzamčené závislosti včetně vývojových nástrojů a zůstává blokující součástí PR kontrol. Samostatný [Composer security audit](../.github/workflows/composer-audit.yml) běží denně a lze jej spustit ručně; neinstaluje ani nemění závislosti. Zachytí tak nová upozornění Packagistu i bez otevřeného PR a nezávisle na dostupnosti Dependabot security alertu. Při nálezu aktualizujte dotčený balíček a lock soubor, neignorujte advisory ani nevypínejte audit.

## Statická analýza

`composer analyse` spouští PHPStan na úrovni 5 pro cílové PHP 7.4.33 i [8.6.0](phpstan/php86.neon) nad vstupním souborem pluginu, odinstalací a vlastními třídami. Přibalené knihovny slouží pro objevování symbolů, ale jejich implementace se tímto nástrojem neaudituje. WordPress extension a WooCommerce stuby poskytují frameworkové typy.

Obranné kontroly zůstávají platné i pro neplatné vstupy hooků a měnící se databázový stav; PHPDoc ani opakované stavové volání se nepovažují za neměnné runtime záruky. Úzké opravy skutečných WooCommerce kontraktů v [phpstan/woocommerce.stub](phpstan/woocommerce.stub) zachovávají smíšené hodnoty metadat a nullable košík. Konfigurace nepoužívá baseline ani `ignoreErrors`. Negativní regresní test ověřuje, že skutečná chyba typu argumentu analýzou neprojde.

## Reálná Integrace

Potřebujete PHP s `mysqli`, `pdo_mysql`, `curl`, `zip`, `mbstring`, `openssl` a lokální MariaDB/MySQL server. Účet musí smět vytvořit novou testovací databázi. Chromium testy potřebují Node.js 20 nebo novější.

| Profil | WordPress | WooCommerce | PHP v CI | Úložiště |
|---|---|---|---|---|
| `current` (výchozí) | 7.2 | 11.4.1 | 7.4, 8.5, 8.6 | CPT, HPOS |
| `minimum` | 6.9 | 10.8.0 | 7.4 | CPT, HPOS |

MariaDB 11.4.9 pokrývá všechny řádky tabulky. Na MySQL 8.4 se navíc spouští profil `current` s PHP 8.5 a 8.6 pro CPT i HPOS. V těchto verzích PHP se na obou databázích ověřuje také aktualizace z vydání připnutého v `upgrade`.

Profil se vybírá přes `BALIKOVNA_TEST_VERSION_PROFILE`. Integrační test porovnává skutečně načtené verze a režim úložiště s vybraným profilem, nestačí tedy pouze označení jobu. Pro jiný profil nebo režim úložiště použijte nový testovací adresář a databázi.

Frameworkové stuby `php-stubs/*` se neaktualizují samostatnými Dependabot PR. Při změně aktuálního WordPressu/WooCommerce aktualizujte společně Composer stuby a lock, profil v [versions.json](versions.json), SHA-256 odpovídajícího WooCommerce GitHub release ZIPu, metadata, dokumentaci a regresní testy. Minimální profil se tím nemění. Stuby WordPressu a WooCommerce nevycházejí pro každé opravné vydání. Nesmějí být novější než testovaná verze. Stuby WordPressu patří do stejné větve `X.Y`; stuby WooCommerce vycházejí se zpožděním, proto smějí zaostávat nejvýše o jednu větev `X.Y`.

Příklad pro Bash:

```sh
export BALIKOVNA_TEST_SITE=/tmp/balikovna-integration
export BALIKOVNA_TEST_DB_NAME=balikovna_test_local
export BALIKOVNA_TEST_DB_HOST=127.0.0.1
export BALIKOVNA_TEST_DB_PORT=3306
export BALIKOVNA_TEST_DB_USER=root
export BALIKOVNA_TEST_STORAGE=hpos
export BALIKOVNA_TEST_VERSION_PROFILE=current
export BALIKOVNA_TEST_BASE_URL=http://127.0.0.1:8873
composer build
php .github/scripts/setup-integration.php
composer test:integration
node node_modules/@playwright/test/cli.js install chromium
npm run test:e2e
```

Případné heslo testovací databáze nastavte lokálně přes `BALIKOVNA_TEST_DB_PASSWORD`; neukládejte je do repozitáře. Varianta `BALIKOVNA_TEST_STORAGE=cpt` ověřuje klasické objednávkové úložiště. Použijte jiný testovací adresář a název databáze pro nezávislý běh každé varianty.

Na Windows použijte ekvivalentní `$env:BALIKOVNA_TEST_*` proměnné ve stejné terminálové relaci. Je-li třeba zapnout `mysqli` pouze pro test, nastavte `BALIKOVNA_PHP_ARGS` na JSON `["-d","extension=mysqli"]`. Tato pole argumentů se předávají podprocesům PHP. `BALIKOVNA_PHP_BINARY` dovoluje určit PHP spustitelný soubor pro Playwright.

`BALIKOVNA_TEST_WP_ARCHIVE` a `BALIKOVNA_TEST_WC_ARCHIVE` dovolují použít už stažené oficiální archivy. SHA-256 WooCommerce a SHA-1 WordPressu se vždy kontrolují proti [versions.json](versions.json). WordPress.org zveřejňuje u svých archivů jen SHA-1 (`https://downloads.wordpress.org/release/wordpress-X.Y.Z.zip.sha1`); při změně verze WordPressu proto aktualizujte i `wordpress_sha1`. Stahování archivů opakuje přechodné chyby (HTTP 5xx, 429, 408 a výpadky spojení) třikrát, po 2, 5 a 15 sekundách; chybějící soubor nebo chyba certifikátu skončí hned. Na Windows musí být v PHP nastavený aktuální důvěryhodný CA bundle pro stahování; nevypínejte ověřování TLS.

## Upgrade distribučního ZIPu

CI pro `current` / PHP 8.5 a 8.6 ověřuje upgrade v CPT i HPOS, vždy v další samostatné instalaci a databázi. Příklad pro Bash:

```sh
export BALIKOVNA_TEST_SITE=/tmp/balikovna-upgrade-local
export BALIKOVNA_TEST_DB_NAME=balikovna_test_upgrade_local
export BALIKOVNA_TEST_STORAGE=hpos
export BALIKOVNA_TEST_VERSION_PROFILE=current
composer build
php .github/scripts/setup-integration.php --baseline
php tests/integration/upgrade.php
```

Použijte stejné lokální databázové připojení jako u běžné integrace. Baseline je vydaný instalační ZIP připnutý verzí a SHA-256 v sekci `upgrade` souboru [versions.json](versions.json), aktuálně 1.29.2. Při změně baseline ověřte digest oficiálního release assetu; zdrojový archiv GitHub tagu není instalační balíček.

Test nejprve ověří přesný obsah původního vydání, připraví syntetické nastavení a objednávku a použije skutečný `Plugin_Upgrader::bulk_upgrade` s lokální aktualizační odpovědí, stejně jako AJAX aktualizace v administraci WordPressu. Nový PHP proces následně porovná všechny instalované soubory s cílovým ZIPem, aktivaci, CPT/HPOS, nastavení včetně dešifrovaných testovacích přihlašovacích údajů, objednávku i metadata výdejního místa. Kontroluje se také odstranění zastaralého souboru; test plugin ručně znovu neaktivuje.

PR build může mít před release bumpem stejné číslo jako vydání; verze se kvůli testu nevymýšlí ani nemění, rozhodující je přesná kontrola obsahu. Downgrade je odmítnut. Test odmítá externí přihlašovací údaje dopravce, neposílá zásilky ani e-maily a nemá povolené externí WordPress HTTP požadavky.

## CI diagnostika a cache

CI ruší zastaralé běhy stejného PR nebo větve a omezuje délku jobů; release publikování se neruší. Cache obsahuje Composer download archives a npm cache podle lock souborů, ne hotové `vendor` nebo `node_modules`. Každý běh proto stále provádí uzamčenou instalaci a audity.

Při selhání integrace/E2E se v detailu běhu uloží artefakt označený profilem, PHP, CPT/HPOS a číslem pokusu. Obsahuje dostupné screenshoty, Playwright traces, PHP logy a konzolový výstup integračního/upgrade testu a uchovává se sedm dní. Záznam přes `tee` používá `pipefail`, aby nezakryl chybu testu. Trace lze otevřít lokálním Playwright trace viewerem; neposílejte diagnostiku s reálnými údaji externím službám.

## Rozsah

- CPT i HPOS: úspěšný zápis stavu, zachování ručního storna, odmítnutí zastaralého podacího čísla, zachování cizí transakce a blokování konkurujícího databázového spojení pod InnoDB zámkem. Hooky změny stavu a e-maily běží až po potvrzení transakce a chyba pozdějšího hooku stav nevrátí ani nezopakuje e-mail.
- Zámky: souběžně vložený zámek jiného procesu se nepřepíše ani při zastaralé cache WordPressu.
- Výběr objednávek: skutečné stránkování bez zahazování přetékající části dávky; objednávka, kterou WooCommerce nedokáže načíst, se nahlásí samostatně a ostatní objednávky ze stejné stránky se zpracují.
- Legacy checkout: existující jednoznačné původní místo je přijato, nové drafty a nejednoznačná přiřazení nikoli.
- Export: neúplná hmotnost a překročený limit se odmítnou; virtuální položky se do fyzické hmotnosti nezapočítávají.
- Cache poboček: při výpadku se provede jediný dotaz během cooldownu, úspěšné obnovení uloží malé části seznamu a uvolní zámek, zastaralý seznam se obslouží bez stahování a obnoví na pozadí.
- Nastavení dopravy: neplatná váhová tabulka vrátí chybu do okna metody v zóně.
- Aktualizace: první požadavek po úklidu znovu naplánuje kontrolu aktualizací bez předčasného načtení překladů WooCommerce.
- Bloky: skript pickeru je závislostí frontend skriptu bloku Pokladna i při vykreslení mimo obsah stránky.
- Browser: Classic i Block Checkout pro jeden a dva balíky, desktop a mobil, serverové odmítnutí bez místa, ověření původu zprávy, samostatná místa a kontrola trvalých údajů a CSV po odeslání.
- Parser, šifrování a cleanup: injekce atributů, kolize globálního parseru, hash manifestu, rotace klíče, migrace a zachování objednávek.

Playwright spouští dočasný PHP server pouze na localhost a nepřebírá již běžící server. Jeho log je v testovacím adresáři jako `php-server.log`; chyby WordPressu jsou v `wp-content/debug.log`. Server se po sadě ukončí. Výsledky neúspěšných testů včetně screenshotů a trace jsou v ignorovaném adresáři `test-results`.

Testovací widget a referenční seznam jsou řízené fixtures; testy nevolají nAPI, neposílají e-maily ani nevytvářejí skutečné zásilky. Reálné CIS/ZSK přihlášení a import CSV do Podání Online vyžadují zvláštní akceptační ověření se smluvním testovacím účtem dopravce. Interpretace HMAC klíče se bez oficiálního referenčního vektoru nemění.

Veřejný seznam poboček lze zkontrolovat bez přihlašovacích údajů příkazem `php .github/scripts/check-points-api.php`. Denní CI workflow stahuje oba typy míst stejně jako plugin (komprimovaně, s limitem `Points::MAX_RESPONSE_BYTES` = 16 MiB na rozbalená data) a ověřuje je aktuálním produkčním parserem. Přechodné výpadky API (timeout, ztracené spojení, HTTP 5xx, 429, 408) opakuje po 10, 30 a 60 sekundách. Seznam, který dosáhne 75 % limitu, kontrolu shodí s varováním dřív, než ho obchody začnou odmítat. Důvod selhání se zapíše do incident issue.

`npm run test:js` ověřuje také pravidla Dependabot auto-merge a životní cyklus incident issue (první i opakované selhání, důvod selhání, stránkování, opětovné otevření, zotavení a chyby GitHub API). Tyto testy používají mock API a nevytvářejí skutečná issues. `composer test` kontroluje konfiguraci denních aktualizací, úplnost povinného CI checku, důvěryhodný checkout v privilegovaném workflow a přípravu release PR bez přímého zápisu do hlavní větve. Release CI používá skutečný PR workflow po ručním schválení, nikoli náhradní dispatch ani uměle zapisované statusy.