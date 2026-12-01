# Přispívání do Balíkovna for WooCommerce

Díky za zájem přispět! Tento dokument shrnuje, jak nahlásit chybu, navrhnout vylepšení a poslat pull request.

## Nahlášení chyby

1. Zkontrolujte [existující issues](https://github.com/luberan/balikovna-woocommerce/issues), zda už není problém nahlášený.
2. Otevřete nový bug report přes šablonu a uveďte:
   - verzi WordPressu, WooCommerce a PHP,
   - aktivní téma a další shipping/checkout pluginy,
   - kroky k reprodukci,
   - co jste očekávali a co se reálně stalo,
   - relevantní výpisy z konzole prohlížeče (zejména při zapnutém `WP_DEBUG` – plugin loguje `postMessage` z widgetu).

**Bezpečnostní zranitelnosti** prosím nehlaste ve veřejných issues – řiďte se [SECURITY.md](SECURITY.md).

## Návrh funkce

Otevřete issue typu „Feature request" s popisem use-case a alternativ, které jste zvažovali.

## Pull requesty

1. Forkněte repozitář a vytvořte větev z `main` (`git checkout -b feat/short-name`).
2. Držte se WordPress coding standards (PSR-12 pro nové soubory je také OK, ale dodržujte styl okolního kódu).
3. PHP kód cílí na **PHP 7.4+** (testováno proti aktuální stabilní větvi 8.6), WordPress 6.9+, WooCommerce 10.8+.
4. Žádné nové runtime závislosti bez diskuse v issue.
5. Texty viditelné uživateli vždy přes `__()` / `_e()` s textdomain `balikovna-wc` a po přidání spusťte regeneraci POT:
   ```
   composer pot
   ```
6. Commit message v angličtině, imperativ, krátký první řádek (max 72 znaků), volitelně rozšířený popis. PR se slučují jako squash a jeho název se stane commitem v `main`, proto musí mít název PR tvar [Conventional Commits](https://www.conventionalcommits.org/) (`fix: …`, `feat: …`, `compat: …`, `docs: …`, `chore: …`). Podle typu se rozhoduje, jestli změna vytvoří nové vydání a do které části changelogu patří; `chore`, `ci`, `test` a `style` vydání nevytvářejí.
7. Changelog needitujte ručně: [CHANGELOG.md](CHANGELOG.md) i sekci Changelog v [readme.txt](readme.txt) generuje Release Please z názvů sloučených PR.
8. PR popíše motivaci, dopad, kompatibilitu (klasický vs. Block Checkout, HPOS) a screen/GIF u UI změn.

## Spuštění lokálně

Runtime plugin nemá kompilaci assetů – stačí jej naklonovat do `wp-content/plugins/`. `composer build` vytvoří staging i distribuční ZIP; vývojové prostředí proto potřebuje PHP rozšíření `zip`.

Doporučená lokální stack (libovolná z nich):
- [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) (`npx wp-env start`)
- [LocalWP](https://localwp.com/)
- DDEV / Lando

Pro otestování diagnostického módu zapněte v `wp-config.php`:
```php
define( 'WP_DEBUG', true );
```

## Testy a lint

Nejprve nainstalujte přesně uzamčené vývojové závislosti:

```
composer install
```

PHP syntax check (běží i v CI):
```
find . -name "*.php" -not -path "./vendor/*" -not -path "./includes/lib/*" -print0 | xargs -0 -n1 php -l
```

Regresní testy a blokující WordPress/PHPCompatibility kontrola:
```
composer test
composer lint
composer analyse
```

PHPStan běží na úrovni 5 nad vlastním pluginovým PHP kódem s cílovým PHP 7.4.33 a WordPress/WooCommerce stuby, bez baseline a plošného ignorování chyb. Matice minimálních verzí, test ZIP upgradu a práce s diagnostickými artefakty jsou popsané v [tests/README.md](tests/README.md).

## Automatizace údržby a vydávání

- Dependabot kontroluje GitHub Actions, Composer a npm v režimu `daily`, tedy každý pracovní den v 05:17 v časové zóně `Europe/Prague`. Bezpečnostní aktualizace reagují na nalezené zranitelnosti nezávisle na tomto rozvrhu. Minor/patch aktualizace se seskupují po ekosystému; major aktualizace zůstávají oddělené. Nové verze se navrhují až sedm dní po vydání (`cooldown`), bezpečnostní aktualizace bez odkladu. Commity Dependabota mají prefix `chore`, který stejně jako `ci` a `test` nevytváří nové vydání pluginu: vydání vzniká jen z typů viditelných v changelogu.
- Frameworkové stuby `php-stubs/*` jsou z nezávislých Dependabot aktualizací vyřazené: musí se aktualizovat společně s aktuálním integračním profilem WordPressu/WooCommerce, kontrolním součtem release ZIPu a metadaty podle [testovací dokumentace](tests/README.md).
- Samostatný [audit závislostí](.github/workflows/composer-audit.yml) kontroluje Composer i npm lock soubor denně i bez nového PR a umožňuje ruční spuštění. Doplňuje Dependabot security updates o přímou kontrolu upozornění Packagistu a npm; audit v PR zůstává blokující.
- Automatické squash sloučení je omezené na minor/patch aktualizace vývojových Playwright závislostí a těch Actions, které běží jen v CI bez zápisových oprávnění (`actions/cache`, `actions/setup-node`), viz [pravidla auto-merge](.github/scripts/dependabot-automerge.cjs). Akce použité v release workflow nebo v jobu se zápisem (`actions/checkout`, `shivammathur/setup-php`, `googleapis/release-please-action`, `dependabot/fetch-metadata`, `actions/upload-artifact`, `actions/download-artifact`, `actions/attest-build-provenance`) se slučují ručně; hlídá to test. Při každé změně PR se předchozí auto-merge vypne a ověří se nové změny; ruční push ani selhání ověření jej znovu nepovolí. Composer, major aktualizace, neznámé závislosti a změny upravené maintainerem vyžadují ruční posouzení. Bot neobchází ochranu větve ani neschvaluje vlastní PR.
- Hlavní větev vyžaduje PR a úspěšný check `CI result` z GitHub Actions nad aktuální větví. Tento souhrnný check selže také při přeskočení nebo zrušení některé povinné sady testů. Pravidla se nastavují v GitHub repository rulesetu; samotná změna YAML ochranu větve nezapíná.
- Tagy `v*` chrání druhý ruleset „Protect release tags“: nelze je přesunout ani smazat a nikdo nemá výjimku. Chybný tag lze odstranit jen po dočasném vypnutí rulesetu. V repozitáři jsou zapnuté immutable releases, takže zveřejněné vydání už nejde doplnit ani změnit; ruční spuštění Release Please se vstupem `release_tag` proto slouží jen k dokončení vydání, které zůstalo jako draft.
- Actions smějí spouštět pouze akce vlastněné GitHubem a tři vyjmenované cizí akce (`shivammathur/setup-php`, `googleapis/release-please-action`, `dependabot/fetch-metadata`); nová cizí akce vyžaduje úpravu seznamu v nastavení repozitáře (Actions → General). Přepínač „Allow GitHub Actions to create and approve pull requests“ musí zůstat zapnutý: řídí i vytváření pull requestů a Release Please jím přes `GITHUB_TOKEN` zakládá release PR. Schválení od Actions přitom nic neodemyká, ruleset pro `main` žádné schválení nevyžaduje. Připnutí na SHA vynucuje test, ne nastavení repozitáře: workflow spravovaná GitHubem (CodeQL, Dependabot) odkazují své akce tagem.
- Starší CI běhy stejného PR se ruší, jednotlivé joby mají časové limity a cache obsahují pouze stažené Composer/npm balíčky podle lock souborů. Při selhání integračních/browserových testů se screenshoty, traces a PHP logy uchovají sedm dní. Release workflow se při novém commitu neruší.
- Release Please připraví verze, normalizovaný changelog i jeho převod do [readme.txt](readme.txt) přímo v release PR. Otevřený release PR se vyhledává i při nezměněných release notes, aby opakovaný běh dokončil případnou přerušenou přípravu. GitHub u PR vytvořených nebo aktualizovaných přes `GITHUB_TOKEN` vyžaduje ruční schválení PR workflow: po dokončení přípravy otevřete release PR, zvolte **Approve workflows to run** a počkejte na úspěšný `CI result`. Samostatný `workflow_dispatch` tento schvalovací krok nenahrazuje. **Release PR se poté slučuje ručně**. Následně workflow vytvoří tag a GitHub Release ve stavu draft. Job `build-zip` sestaví ZIP jen s oprávněním ke čtení a předá jej jako artefakt; job `publish-zip`, ve kterém běží pouze akce GitHubu a `gh`, vystaví atestaci původu, ZIP přiloží a teprve potom vydání zveřejní. E-shopy tak nikdy neuvidí vydání bez balíčku; když sestavení selže, vydání zůstane jako draft. Opakované spuštění po přerušené publikaci znovu použije už přiložený shodný ZIP; na odlišný ZIP skončí chybou a nic nepřepíše. Původ staženého ZIPu lze ověřit příkazem `gh attestation verify balikovna-woocommerce.zip --repo luberan/balikovna-woocommerce`. Z vydávání se již nezapisuje přímo do hlavní větve a není potřeba PAT, GitHub App ani výjimka z jejích ochran.
- Sloučení provedené přes `GITHUB_TOKEN` samo nespouští další workflow. Denní běh Release Please v 08:41 UTC proto doplní release PR i po automaticky sloučených aktualizacích. Pro okamžitou kontrolu lze Release Please spustit ručně; vstup `release_tag` zůstává určený k dokončení vydání, které zůstalo jako draft.
- CI i publikování používají jediný [balicí skript](.github/scripts/build-plugin.php). ZIP má kořenovou složku `balikovna-woocommerce`, obsahuje distribuční allowlist, licence a normalizovaný changelog; Composer, npm, testy ani konfigurace CI se nebalí.
- Denní kontrola adresáře poboček při selhání založí nebo aktualizuje jediné incident issue s odkazem na běh. Po zotavení je uzavře a při opakování znovu otevře. Souběžné kontroly se řadí do fronty, aby nevznikala duplicitní hlášení; podrobnosti zůstávají v logu Actions.

## Licence

Příspěvkem souhlasíte, že váš kód bude šířen pod stejnou licencí jako celý projekt – **GPL-3.0-or-later**.
