# Changelog

## [1.30.4](https://github.com/luberan/balikovna-woocommerce/compare/v1.30.3...v1.30.4) (2026-12-28)


### 🐛 Opravy chyb

* require a pickup point on every checkout path and support WooCommerce 11.4 ([#100](https://github.com/luberan/balikovna-woocommerce/issues/100)) ([df048c1](https://github.com/luberan/balikovna-woocommerce/commit/df048c197a13c9b67b496db1c8527f2ff52ee9f2))

## [1.30.3](https://github.com/luberan/balikovna-woocommerce/compare/v1.30.2...v1.30.3) (2026-12-16)

### 🐛 Opravy chyb

* accept pickup directories up to 16 MiB and harden the daily check ([#92](https://github.com/luberan/balikovna-woocommerce/issues/92)) ([01fd2b6](https://github.com/luberan/balikovna-woocommerce/commit/01fd2b6c6801c956475bfd2ec15b9e16f8450540))

## [1.30.2](https://github.com/luberan/balikovna-woocommerce/compare/v1.30.1...v1.30.2) (2026-12-13)

### 🐛 Opravy chyb

* preserve order privacy and shipping data across checkout and export ([#88](https://github.com/luberan/balikovna-woocommerce/issues/88)) ([98b1934](https://github.com/luberan/balikovna-woocommerce/commit/98b19347be0ba81ac3955edb4415d7ffb5a07583))

## [1.30.1](https://github.com/luberan/balikovna-woocommerce/compare/v1.30.0...v1.30.1) (2026-12-01)

### 🐛 Opravy chyb

* accept API credentials pasted with spaces or line breaks ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* count fractional quantities in full toward the weight limit ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* drop the contract limit and service codes of the previous method when a shipping line changes its method ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* keep a synchronized parcel status when an order is saved in the administration ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* keep stored pickup points when the classic checkout reads the widget phone ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* leave the billing phone of orders shipped by other carriers untouched ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* resolve the December 2026 review findings and support PHP 8.6 ([#83](https://github.com/luberan/balikovna-woocommerce/issues/83)) ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* show carrier status times in Czech time and a date-only status without a time ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* store weight limits with a decimal point in every locale ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))

### 🔧 Kompatibilita

* test against PHP 8.6, WordPress 7.1.5 and WooCommerce 11.3.1 ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))
* update the bundled Plugin Update Checker to 6.0 ([1117399](https://github.com/luberan/balikovna-woocommerce/commit/1117399fa3eeb4690b7bae3fb9f54cddb8efaf58))

## [1.30.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.9...v1.30.0) (2026-11-26)

### 🚀 Nové funkce

* export and erase pickup points and tracking numbers with personal data ([9b8c13c](https://github.com/luberan/balikovna-woocommerce/commit/9b8c13c6bed0284246d58e037e811e3b5bfd0d9c))
* let a shipping instance refuse products without weight or dimensions ([9b8c13c](https://github.com/luberan/balikovna-woocommerce/commit/9b8c13c6bed0284246d58e037e811e3b5bfd0d9c))

### 🐛 Opravy chyb

* fall back to the post office name when its address is empty in the export ([9b8c13c](https://github.com/luberan/balikovna-woocommerce/commit/9b8c13c6bed0284246d58e037e811e3b5bfd0d9c))
* let everyone who may edit orders save tracking numbers ([9b8c13c](https://github.com/luberan/balikovna-woocommerce/commit/9b8c13c6bed0284246d58e037e811e3b5bfd0d9c))
* report a status dictionary without a recognized delivery ([9b8c13c](https://github.com/luberan/balikovna-woocommerce/commit/9b8c13c6bed0284246d58e037e811e3b5bfd0d9c))
* report tracking numbers the carrier API cannot follow ([9b8c13c](https://github.com/luberan/balikovna-woocommerce/commit/9b8c13c6bed0284246d58e037e811e3b5bfd0d9c))
* resolve the remaining audit findings in shipping, privacy and tracking ([#78](https://github.com/luberan/balikovna-woocommerce/issues/78)) ([9b8c13c](https://github.com/luberan/balikovna-woocommerce/commit/9b8c13c6bed0284246d58e037e811e3b5bfd0d9c))

## [1.29.9](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.8...v1.29.9) (2026-11-26)

### 🐛 Opravy chyb

* count the tracking window from the saved tracking number ([217f134](https://github.com/luberan/balikovna-woocommerce/commit/217f134e72e36368503a839c19b30bf64cbaa2ff))
* ignore non-order objects in email and order detail hooks ([217f134](https://github.com/luberan/balikovna-woocommerce/commit/217f134e72e36368503a839c19b30bf64cbaa2ff))
* keep contract service codes out of Store API shipping rates ([217f134](https://github.com/luberan/balikovna-woocommerce/commit/217f134e72e36368503a839c19b30bf64cbaa2ff))
* keep the CSV export in Windows-1250 when iconv cannot convert ([217f134](https://github.com/luberan/balikovna-woocommerce/commit/217f134e72e36368503a839c19b30bf64cbaa2ff))
* resolve audit findings in tracking, export and release automation ([#76](https://github.com/luberan/balikovna-woocommerce/issues/76)) ([217f134](https://github.com/luberan/balikovna-woocommerce/commit/217f134e72e36368503a839c19b30bf64cbaa2ff))
* warn in the administration when stored nAPI credentials cannot be read ([217f134](https://github.com/luberan/balikovna-woocommerce/commit/217f134e72e36368503a839c19b30bf64cbaa2ff))

## [1.29.8](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.7...v1.29.8) (2026-11-23)

### 🛠 CI

* bump phpstan/phpstan from 2.3.6 to 2.3.7 in the composer-minor-and-patch group ([#74](https://github.com/luberan/balikovna-woocommerce/issues/74)) ([a2e7c98](https://github.com/luberan/balikovna-woocommerce/commit/a2e7c98e400ec94ee9ca860da0ac82779bda9858))

## [1.29.7](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.6...v1.29.7) (2026-11-19)

### 🛠 CI

* bump phpstan/phpstan from 2.3.5 to 2.3.6 in the composer-minor-and-patch group ([#72](https://github.com/luberan/balikovna-woocommerce/issues/72)) ([0cfb885](https://github.com/luberan/balikovna-woocommerce/commit/0cfb8852fae8fccb6d943a9fe5cc6d4cc154ce0d))

## [1.29.6](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.5...v1.29.6) (2026-11-09)

### 🛠 CI

* bump phpstan/phpstan from 2.3.4 to 2.3.5 in the composer-minor-and-patch group ([#68](https://github.com/luberan/balikovna-woocommerce/issues/68)) ([d104b9a](https://github.com/luberan/balikovna-woocommerce/commit/d104b9a948c496f16eb3cfca13536305eb91ec37))

## [1.29.5](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.4...v1.29.5) (2026-11-05)

### 🛠 CI

* bump php-stubs/woocommerce-stubs from 11.2.0 to 11.2.1 in the composer-minor-and-patch group ([#66](https://github.com/luberan/balikovna-woocommerce/issues/66)) ([6b87af9](https://github.com/luberan/balikovna-woocommerce/commit/6b87af975023a5621434f0940ac6619aaabcfd2a))

## [1.29.4](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.3...v1.29.4) (2026-11-02)

### 🛠 CI

* bump phpstan/phpstan from 2.3.2 to 2.3.4 in the composer-minor-and-patch group ([#64](https://github.com/luberan/balikovna-woocommerce/issues/64)) ([7f779eb](https://github.com/luberan/balikovna-woocommerce/commit/7f779ebc4d58d2865a92f4858cea1bb299da3f86))

## [1.29.3](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.2...v1.29.3) (2026-10-26)

### 🔧 Kompatibilita

* test WordPress 7.1.2 and WooCommerce 11.2 ([2c008eb](https://github.com/luberan/balikovna-woocommerce/commit/2c008eb4ec4268604d9ee5bb6a67b692be433090))

### 🛠 CI

* automate dependency maintenance and protected releases ([7cb0f8d](https://github.com/luberan/balikovna-woocommerce/commit/7cb0f8d6778c02dd48b9c27ec4289df33e9ff49f))
* bump shivammathur/setup-php from 2.37.2 to 2.40.0 in the actions-minor-and-patch group ([#59](https://github.com/luberan/balikovna-woocommerce/issues/59)) ([8b08f3c](https://github.com/luberan/balikovna-woocommerce/commit/8b08f3c13112e501d938cce6342eb5add8a1d493))
* require native approval for release pull request workflows ([42d1a05](https://github.com/luberan/balikovna-woocommerce/commit/42d1a051a9a7056c15c3ed60f462e50a02992f26))
* test minimum runtimes, ZIP upgrades and PHP types ([29d38e2](https://github.com/luberan/balikovna-woocommerce/commit/29d38e29c3b4c4d27feef2d3e971b5409117b462))

## [1.29.2](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.1...v1.29.2) (2026-10-03)

### 🐛 Opravy chyb

* render version headings and release notes in update details ([2125b99](https://github.com/luberan/balikovna-woocommerce/commit/2125b99ddfcfdccce016526f276073d53535f294))

## [1.29.1](https://github.com/luberan/balikovna-woocommerce/compare/v1.29.0...v1.29.1) (2026-10-03)

### 🛠 Build

* keep nested changelog entries in the release readme ([3f18758](https://github.com/luberan/balikovna-woocommerce/commit/3f18758173f24c3240cf4c41137ed79822453c5b))

## [1.29.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.28.5...v1.29.0) (2026-10-03)

### 🚀 Nové funkce

* add retry delay, schedule check and memory limit filters ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))

### 🐛 Opravy chyb

* acquire the synchronization lock atomically ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* back off failing parcel lookups and require InnoDB tables ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* commit status changes before WooCommerce status hooks and emails ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* defer a failing order instead of blocking the sync queue ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* load the block checkout picker through IntegrationInterface ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* reject non-scalar request and API values ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* replace deprecated fatal user errors in bundled update checker ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* report an invalid weight table in the shipping zone modal ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* resolve review findings in sync, checkout, export and updates ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* show the offered release notes in the update details ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* start the update checker on init to avoid early translations ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* stop scheduled work on every site on network deactivation ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* subtract refunds from COD and keep the variable symbol numeric ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))

### 🔧 Kompatibilita

* declare the WooCommerce dependency with Requires Plugins ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))

### ⚡ Výkon

* skip tracking queries on front-end requests ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))
* store the pickup directory in shards, refresh it in background ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))

### ♻️ Refaktor

* remove an unused order shipment helper ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))

### 📚 Dokumentace

* update known limitations, roadmap and developer notes ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))

### 🛠 CI

* check PHP 7.4 compatibility including bundled libraries ([052ca4e](https://github.com/luberan/balikovna-woocommerce/commit/052ca4ef305bd57fc34de464f8e4940e05982c8c))

## [1.28.5](https://github.com/luberan/balikovna-woocommerce/compare/v1.28.4...v1.28.5) (2026-09-08)

### 🛠 CI

* disable checkout JIT and verify API responses ([fc39c28](https://github.com/luberan/balikovna-woocommerce/commit/fc39c28973ea0d5e03010988a432c77ea7ecf34d))
* expose checkout server crashes and integration logs ([99e6d6d](https://github.com/luberan/balikovna-woocommerce/commit/99e6d6d211787c87903e9eb5edfdd27e80d0020a))

## [1.28.4](https://github.com/luberan/balikovna-woocommerce/compare/v1.28.3...v1.28.4) (2026-09-07)

### 🔧 Kompatibilita

* declare WordPress 7.1 compatibility ([fd2be87](https://github.com/luberan/balikovna-woocommerce/commit/fd2be87078941a3ba523f0944e8abb73c1b46284))

## [1.28.3](https://github.com/luberan/balikovna-woocommerce/compare/v1.28.2...v1.28.3) (2026-09-07)

### 🐛 Opravy chyb

* resolve checkout, export and tracking audit findings ([799ec8c](https://github.com/luberan/balikovna-woocommerce/commit/799ec8cbb8a6dbba61ad54c0ee539fec38e3d4eb))

## [1.28.2](https://github.com/luberan/balikovna-woocommerce/compare/v1.28.1...v1.28.2) (2026-08-18)

### 🐛 Opravy chyb

* update references to rowError in checkout.js for consistency ([bf77c57](https://github.com/luberan/balikovna-woocommerce/commit/bf77c578ce86f6f1d58f6b44ba426bfac1652e40))

## [1.28.1](https://github.com/luberan/balikovna-woocommerce/compare/v1.28.0...v1.28.1) (2026-08-12)

### 🐛 Opravy chyb

* reconcile shipment tracking settings ([4a10aa8](https://github.com/luberan/balikovna-woocommerce/commit/4a10aa80d203861188448f6fd253edf855fd1c78))

## [1.28.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.27.1...v1.28.0) (2026-08-12)

### 🚀 Nové funkce

* add automatic shipment status synchronization ([c1eb1ac](https://github.com/luberan/balikovna-woocommerce/commit/c1eb1ac748f35637d1724a41abfad240be4ad019))

## [1.27.1](https://github.com/luberan/balikovna-woocommerce/compare/v1.27.0...v1.27.1) (2026-08-11)

### 🐛 Opravy chyb

* restore Balikovna rates for incomplete products ([dc3627e](https://github.com/luberan/balikovna-woocommerce/commit/dc3627e489342d19f75fa81f4f71111e3787744e))

## [1.27.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.7...v1.27.0) (2026-08-11)

### 🚀 Nové funkce

* add Balíkovna plus and manual tracking ([e4f8c85](https://github.com/luberan/balikovna-woocommerce/commit/e4f8c852edf9a334b4c833a36ba58eff972b186a))

## [1.26.7](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.6...v1.26.7) (2026-08-11)

### 🐛 Opravy chyb

* enforce carrier contracts across checkout and export ([7da546b](https://github.com/luberan/balikovna-woocommerce/commit/7da546b94527218671ce5ae0cb04fd745d0247f2))

## [1.26.6](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.5...v1.26.6) (2026-08-11)

### 🐛 Opravy chyb

* resolve checkout and release audit findings ([b1343f7](https://github.com/luberan/balikovna-woocommerce/commit/b1343f749edf24f2a6a45f1891f065952200b213))

## [1.26.5](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.4...v1.26.5) (2026-07-01)

### 🛠 CI

* bump actions/checkout from 6 to 7 ([#42](https://github.com/luberan/balikovna-woocommerce/issues/42)) ([a8bdd82](https://github.com/luberan/balikovna-woocommerce/commit/a8bdd8283ff6fa910f0dea46907c2e418c580e8b))

## [1.26.4](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.3...v1.26.4) (2026-06-15)

### 🐛 Opravy chyb

* harden CSV export and picker postMessage origin check ([08d63d3](https://github.com/luberan/balikovna-woocommerce/commit/08d63d3c7d94d4a48cb6ee1ad5eff7b0a85a57c5))

## [1.26.3](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.2...v1.26.3) (2026-06-01)

### 🛠 CI

* bump googleapis/release-please-action from 4 to 5 ([#39](https://github.com/luberan/balikovna-woocommerce/issues/39)) ([70691fb](https://github.com/luberan/balikovna-woocommerce/commit/70691fbeb9fa731e0a3fbb759075cb76609414b3))

## [1.26.2](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.1...v1.26.2) (2026-05-30)

### 🐛 Opravy chyb

* harden checkout integration and exact shipping-method matching ([a64688c](https://github.com/luberan/balikovna-woocommerce/commit/a64688c7b2eda8cfa8fd45ad89598d39d5e3ae2e))

## [1.26.1](https://github.com/luberan/balikovna-woocommerce/compare/v1.26.0...v1.26.1) (2026-05-29)

### 📚 Dokumentace

* switch release badge to badgen (shields.io token pool errors) ([0898682](https://github.com/luberan/balikovna-woocommerce/commit/0898682e04e27d439f90bdbc08b9ad949e6d5fd9))

## [1.26.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.25.0...v1.26.0) (2026-05-29)

### 🚀 Nové funkce

* add Balíkovna 'Balík na adresu' shipping method (NA) ([fc4984c](https://github.com/luberan/balikovna-woocommerce/commit/fc4984c5de2efd414a3cfbe884b16cf2a510dcf5))

## [1.25.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.24.0...v1.25.0) (2026-05-29)

### 🐛 Opravy chyb

* **ci:** remove broken auto-merge to prevent release-please loop ([9a7dbde](https://github.com/luberan/balikovna-woocommerce/commit/9a7dbde151dcbf620b1caf41f4687f621cfd588e))
* use POST_OFFICE widget type and persist picker selection ([54a0f7d](https://github.com/luberan/balikovna-woocommerce/commit/54a0f7d0fda283bf821581c8588b58ed8a977421))

## [1.10.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.9.0...v1.10.0) (2026-05-29)

### 🐛 Opravy chyb

* **ci:** use 'chore:' prefix in sync commit to avoid release-please bump loop ([d769d86](https://github.com/luberan/balikovna-woocommerce/commit/d769d860f4fc16747692bafb99cb9cd00095328a))

## [1.3.6](https://github.com/luberan/balikovna-woocommerce/compare/v1.3.5...v1.3.6) (2026-05-29)

### 🐛 Opravy chyb

* **ci:** clone without --depth so PR branch is available for merge ([d8dde35](https://github.com/luberan/balikovna-woocommerce/commit/d8dde35a786c2e9dd834be8a0b54795110035837))

### 🛠 CI

* merge release PR via git+PAT instead of gh CLI to bypass anti-loop ([136cb84](https://github.com/luberan/balikovna-woocommerce/commit/136cb844b6f97a606c5d5b4abcce0be4eb140dce))

## [1.3.5](https://github.com/luberan/balikovna-woocommerce/compare/v1.3.4...v1.3.5) (2026-05-29)

### 📚 Dokumentace

* sync readme.txt changelog with v1.3.4 [skip ci] ([aa075f1](https://github.com/luberan/balikovna-woocommerce/commit/aa075f1b2c1898d632ed1feaf21bec468427ce64))

### 🛠 CI

* auto-merge release-please PR via PAT for fully unattended releases ([c7f7a9b](https://github.com/luberan/balikovna-woocommerce/commit/c7f7a9bd523efbedd41c9ca65b405bb3785b8ebe))

## [1.3.4](https://github.com/luberan/balikovna-woocommerce/compare/v1.3.3...v1.3.4) (2026-05-29)

### 📚 Dokumentace

* sync readme.txt changelog with v1.3.3 [skip ci] ([e04b302](https://github.com/luberan/balikovna-woocommerce/commit/e04b3022ae4fcbfc4120ba83037f2c72b7d1654b))

### 🛠 CI

* use PAT for release-please to break GITHUB_TOKEN anti-loop ([445e8be](https://github.com/luberan/balikovna-woocommerce/commit/445e8bef5399331cd6dd3a55fb8f9eee4f1f3460))

## [1.3.3](https://github.com/luberan/balikovna-woocommerce/compare/v1.3.2...v1.3.3) (2026-05-29)

### 🐛 Opravy chyb

* do not break block checkout when picker not yet selected ([0000a78](https://github.com/luberan/balikovna-woocommerce/commit/0000a787b225f4e53109642a4c6382ff6f910c52))

### 📚 Dokumentace

* sync readme.txt changelog with v1.3.2 [skip ci] ([4a6ccf9](https://github.com/luberan/balikovna-woocommerce/commit/4a6ccf9f73d6b486a4a77bd51a80b19755fd80fd))

### 🛠 CI

* add workflow_dispatch trigger to release-please for manual re-runs ([698f6d9](https://github.com/luberan/balikovna-woocommerce/commit/698f6d954122b766868a2adfee89d392580de744))

## [1.3.2](https://github.com/luberan/balikovna-woocommerce/compare/v1.3.1...v1.3.2) (2026-05-29)

### 🐛 Opravy chyb

* override changelog modal with local readme.txt history ([5901ee4](https://github.com/luberan/balikovna-woocommerce/commit/5901ee477117bdcd870fc890aa240c85914fd37c))

### 📚 Dokumentace

* sync readme.txt changelog with v1.3.1 [skip ci] ([943209c](https://github.com/luberan/balikovna-woocommerce/commit/943209c4b812108dece064a298276751bdd2bf37))

## [1.3.1](https://github.com/luberan/balikovna-woocommerce/compare/v1.3.0...v1.3.1) (2026-05-29)

### 🐛 Opravy chyb

* **ci:** sync readme.txt changelog back to main so PUC sees it ([7007386](https://github.com/luberan/balikovna-woocommerce/commit/70073868a0a041884c6d5b700cbb6fc5525e6f8a))
* trigger release to publish synced readme.txt changelog to main ([44ef828](https://github.com/luberan/balikovna-woocommerce/commit/44ef8287cb3e543bc1e91e67b373dba714649437))

## [1.3.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.2.2...v1.3.0) (2026-05-29)

### 🚀 Nové funkce

* **ci:** include full changelog history in release ZIP readme.txt ([2fa9110](https://github.com/luberan/balikovna-woocommerce/commit/2fa91105871921b47e8d0300ac4e06d8da83324e))

## [1.2.2](https://github.com/luberan/balikovna-woocommerce/compare/v1.2.1...v1.2.2) (2026-05-29)

### 🐛 Opravy chyb

* **ci:** anchor release ZIP excludes so PUC vendor Parsedown survives ([95c4c86](https://github.com/luberan/balikovna-woocommerce/commit/95c4c86a92479b942343c3ca5e8458379cf221b2))
* harden Plugin Update Checker bootstrap against fatals ([ad7a70c](https://github.com/luberan/balikovna-woocommerce/commit/ad7a70c10c01b6c96417927a68d98d2c26b6b923))

## [1.2.1](https://github.com/luberan/balikovna-woocommerce/compare/v1.2.0...v1.2.1) (2026-05-29)

### 🐛 Opravy chyb

* **ci:** build release ZIP in the same workflow as release-please ([a8d9fc7](https://github.com/luberan/balikovna-woocommerce/commit/a8d9fc73da29661f5d302c66c987dc2b2b7d3f3d))

## [1.2.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.1.0...v1.2.0) (2026-05-29)

### 🚀 Nové funkce

* GitHub-driven auto-updates via Plugin Update Checker ([e29f487](https://github.com/luberan/balikovna-woocommerce/commit/e29f487efd4589f1c7d197be79e3411d56af4fa2))

## [1.1.0](https://github.com/luberan/balikovna-woocommerce/compare/v1.0.0...v1.1.0) (2026-05-29)

### 🚀 Nové funkce

* implement official CP picker payload and Podani Online CSV format ([146501a](https://github.com/luberan/balikovna-woocommerce/commit/146501a9f1c85093268c72be1b0157678d0776a6))
* per-method admin setting for CP service codes (CSV column I) ([cdd6771](https://github.com/luberan/balikovna-woocommerce/commit/cdd6771f8805be3c9c2fa3ff17147a23597ec7bf))

### 🐛 Opravy chyb

* declare shipping method instance properties (PHP 8.2+ deprecation) ([524ab83](https://github.com/luberan/balikovna-woocommerce/commit/524ab838d3daa87fab146eb036efc648a1b18d58))
* load textdomain on init hook (WP 6.7+ requirement) ([c1a03dc](https://github.com/luberan/balikovna-woocommerce/commit/c1a03dce6b86e2f56c8bb081a55ad6bcf5e7d148))

### 🔧 Kompatibilita

* bump targets to WP 7.0, PHP 8.5, WC 10.8 ([4b758ff](https://github.com/luberan/balikovna-woocommerce/commit/4b758ff6d189dd50b9a04e21bcc099712f215e22))
* declare realistic PHP minimum 7.4 (tested up to 8.5) ([58367d3](https://github.com/luberan/balikovna-woocommerce/commit/58367d3e336806eef395842731740f4f81a9953e))
* declare realistic WordPress minimum 6.0 (tested up to 7.0) ([f2bdaf6](https://github.com/luberan/balikovna-woocommerce/commit/f2bdaf6a4754fef19492e91d29ca9683513115a1))

### 📚 Dokumentace

* add Author URI to plugin header ([295b9de](https://github.com/luberan/balikovna-woocommerce/commit/295b9de28a8fabce3e4f7a1ecadb5dccfd8acf97))
* align license metadata with GPL-3.0-or-later ([597a953](https://github.com/luberan/balikovna-woocommerce/commit/597a953e231ecf2d58d135c9590043730a96b86c))
* fix plugin and POT repository URL to luberan/balikovna-woocommerce ([8ed2e22](https://github.com/luberan/balikovna-woocommerce/commit/8ed2e22982bb95b53624c58da43ef9c11a81c9b0))
* refresh README with current feature set and CP-confirmed details ([c9064f2](https://github.com/luberan/balikovna-woocommerce/commit/c9064f296762ac8af05614e74b639ccd41b24722))

### 🛠 CI

* add least-privilege permissions to workflow ([ffb6701](https://github.com/luberan/balikovna-woocommerce/commit/ffb6701b1731d72b95c3f1f3cf589495d6500b09))
* add release-please for automated changelog and version bumps ([a5cd194](https://github.com/luberan/balikovna-woocommerce/commit/a5cd194c961e2c81060b9d8fdc966d0c634e12c7))
* allow phpcodesniffer-composer-installer plugin (Composer 2.2+) ([d60fe6b](https://github.com/luberan/balikovna-woocommerce/commit/d60fe6b95a872502f0956dfd3159a928fa50be37))
* build proper plugin ZIP on release publish ([314c053](https://github.com/luberan/balikovna-woocommerce/commit/314c0530a7c0acf100e9ada338f58eef350db028))
* bump actions/checkout from 4 to 6 ([#2](https://github.com/luberan/balikovna-woocommerce/issues/2)) ([aeb12f2](https://github.com/luberan/balikovna-woocommerce/commit/aeb12f206826ed53034f5f9a60759c52fbaa46e8))
