# Changelog - Magewire

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/).

## [3.9.0-beta.1](https://github.com/magewirephp/magewire/compare/3.8.1...3.9.0-beta.1) (2026-12-20)


### Features

* upgrade Livewire to 3.8.14 with its security fixes ([#356](https://github.com/magewirephp/magewire/issues/356)) ([107a6c7](https://github.com/magewirephp/magewire/commit/107a6c7b43174e1b3c4c3bcf2d2944f15a58922b))


### Bug Fixes

* **bc:** run boot() on v1's reset($properties, true), through a new reset hook ([#340](https://github.com/magewirephp/magewire/issues/340)) ([39a308c](https://github.com/magewirephp/magewire/commit/39a308cd1e13dc9789832d8b27b9d86ccb505c15))
* **events:** pass every argument to a variadic listener ([#349](https://github.com/magewirephp/magewire/issues/349)) ([9711b46](https://github.com/magewirephp/magewire/commit/9711b46087d627701eb8e391dfddb4188172953e))


### Continuous Integration

* **release:** ship 3.9.0 as beta pre-releases first ([#366](https://github.com/magewirephp/magewire/issues/366)) ([2e0f2a9](https://github.com/magewirephp/magewire/commit/2e0f2a98df83b0284b300460ee2b53be46c94bda))

## [3.8.1](https://github.com/magewirephp/magewire/compare/3.8.0...3.8.1) (2026-11-30)


### Bug Fixes

* **deps:** conflict with magewire-hyva-theme releases before 3.1.3 ([#351](https://github.com/magewirephp/magewire/issues/351)) ([e75d9d7](https://github.com/magewirephp/magewire/commit/e75d9d7ce4f3a058cfc9452c487be3c74f34e4f0))

## [3.8.0](https://github.com/magewirephp/magewire/compare/3.7.2...3.8.0) (2026-11-29)


### Features

* **redirects:** add redirectRoute() and keep v1's redirect($path, $params) ([#339](https://github.com/magewirephp/magewire/issues/339)) ([a8fe17c](https://github.com/magewirephp/magewire/commit/a8fe17cbd3019ea7a5ccd16a2037783ef9c49f67))


### Bug Fixes

* **attributes:** read attributes through Magento interceptors ([#336](https://github.com/magewirephp/magewire/issues/336)) ([f71e8e4](https://github.com/magewirephp/magewire/commit/f71e8e4dbf72dab88040a0a680cf8a16e38f4f70))
* **bc:** inherit BC attributes and preserve the legacy event queue ([#326](https://github.com/magewirephp/magewire/issues/326)) ([efafe19](https://github.com/magewirephp/magewire/commit/efafe19dcf9cdab34d1371cde11d2c50672671a9))
* **bc:** pass every emit argument to the listener ([#337](https://github.com/magewirephp/magewire/issues/337)) ([a3959c0](https://github.com/magewirephp/magewire/commit/a3959c08c7c158e9d388b84bd5f7b12a14e263f5))
* **component:** let skipRender(false) take back an earlier skipRender() ([#338](https://github.com/magewirephp/magewire/issues/338)) ([70e101b](https://github.com/magewirephp/magewire/commit/70e101bd4522b1fbbbc69f48e3c7b48286afa4a4))
* **csp:** hash inline scripts exactly as they are rendered ([#332](https://github.com/magewirephp/magewire/issues/332)) ([383cf67](https://github.com/magewirephp/magewire/commit/383cf675e1b1d53901c9c803b4d5942baeca3a31))
* **events:** target components by their layout block name ([#335](https://github.com/magewirephp/magewire/issues/335)) ([a2edd33](https://github.com/magewirephp/magewire/commit/a2edd33d404dfd3a4823c2cebe783ac58f823798))
* **factory:** create runtime types without generated factories ([#325](https://github.com/magewirephp/magewire/issues/325)) ([4c211ff](https://github.com/magewirephp/magewire/commit/4c211ffdce2c852e487370b25d8e68087efb8911))
* **flash-messages:** keep the requested message type ([#334](https://github.com/magewirephp/magewire/issues/334)) ([bb828c6](https://github.com/magewirephp/magewire/commit/bb828c62905c3e737d1be9c240acaea8088300a7))
* **layout:** return layout routes as strings from routeForBlock() and routeForComponent() ([#328](https://github.com/magewirephp/magewire/issues/328)) ([92701d0](https://github.com/magewirephp/magewire/commit/92701d0154721465c543a369ed4955b70270d1e8))
* **update-uri:** build the update URI from the store base URL ([#324](https://github.com/magewirephp/magewire/issues/324)) ([800103e](https://github.com/magewirephp/magewire/commit/800103ede6259ef86356bb2913bc059520f7d546))
* **view-model:** keep a block's own view_model instead of throwing ([#323](https://github.com/magewirephp/magewire/issues/323)) ([90945d6](https://github.com/magewirephp/magewire/commit/90945d6a8f34a6843247b7fa633421e351e99fd5))

## [3.7.2](https://github.com/magewirephp/magewire/compare/3.7.1...3.7.2) (2026-10-06)

### Security

* Fix [GHSA-64j9-rg74-hqc7](https://github.com/magewirephp/magewire/security/advisories/GHSA-64j9-rg74-hqc7) (High): restrict browser-callable component methods to application actions, validate event-listener targets, reserve framework lifecycle hooks, and limit lazy loading to genuine placeholders.
* All users running Magewire 3.0.0 through 3.7.1 must upgrade to 3.7.2 in every environment, including production, staging, development, and local installations.
* A coordinated Hyvä Checkout 1.4.0-beta6 release will follow. Everyone currently using a 1.4.0 beta must upgrade when that release is available and verify the fixed Magewire dependency. Existing beta dependency pins can block a Magewire-only update.

See [UPGRADING.md](UPGRADING.md#browser-callable-component-methods) for compatibility guidance on custom actions and listeners.

## [3.7.1](https://github.com/magewirephp/magewire/compare/3.7.0...3.7.1) (2026-09-29)


### Bug Fixes

* **notifier:** pin notifications to the bottom start on desktop ([#314](https://github.com/magewirephp/magewire/issues/314)) ([5a2887c](https://github.com/magewirephp/magewire/commit/5a2887c027630a8159a05ef88a56f1d52c3e370a))

## [3.7.0](https://github.com/magewirephp/magewire/compare/3.6.1...3.7.0) (2026-09-24)


### Features

* add adaptive loading indicator ([#311](https://github.com/magewirephp/magewire/issues/311)) ([9202ed3](https://github.com/magewirephp/magewire/commit/9202ed39084dee033621b88e9be98e4807bb6f63))
* **layout:** support listener, loader, and component modifiers ([#307](https://github.com/magewirephp/magewire/issues/307)) ([c88e68e](https://github.com/magewirephp/magewire/commit/c88e68e9d0bee6e76e5384d221cb184cab91c90f))
* ship framework-independent component styles ([#305](https://github.com/magewirephp/magewire/issues/305)) ([08d9622](https://github.com/magewirephp/magewire/commit/08d9622bee32f02afaaa79447bf8bc92e9d21d5d))
* support service type item sequences ([#308](https://github.com/magewirephp/magewire/issues/308)) ([eed91ec](https://github.com/magewirephp/magewire/commit/eed91ecca82162a553c7939a8fe776eb9a3c8c05))


### Bug Fixes

* **ci:** dispatch trusted workflow from main ([#298](https://github.com/magewirephp/magewire/issues/298)) ([afdfb81](https://github.com/magewirephp/magewire/commit/afdfb81a390e30fb3d67d95196163d4243f49807))
* **ci:** grant pull request comment access ([#296](https://github.com/magewirephp/magewire/issues/296)) ([5b64c1b](https://github.com/magewirephp/magewire/commit/5b64c1b8a02a644febd48e0d6476529d2b355864))
* **ci:** report trusted results inline ([#304](https://github.com/magewirephp/magewire/issues/304)) ([837c040](https://github.com/magewirephp/magewire/commit/837c0408a0625583af763b979115a38b35268750))
* **ci:** run trusted result reporter ([#303](https://github.com/magewirephp/magewire/issues/303)) ([8612e99](https://github.com/magewirephp/magewire/commit/8612e992f0538b2f090bf096c432ceea7967aba0))
* **ci:** use bot-owned test status comment ([#294](https://github.com/magewirephp/magewire/issues/294)) ([1219bf7](https://github.com/magewirephp/magewire/commit/1219bf70f3e0b0b85f6621df636fb78dfb7d1b01))
* **loader:** show continuation messages after success ([#312](https://github.com/magewirephp/magewire/issues/312)) ([e2117df](https://github.com/magewirephp/magewire/commit/e2117dfce28513b755bc458138f9eb4d752f4238))

## [3.6.1](https://github.com/magewirephp/magewire/compare/3.6.0...3.6.1) (2026-09-01)


### Bug Fixes

* **runtime:** add canonical Magewire runtime providers ([#287](https://github.com/magewirephp/magewire/issues/287)) ([2c927bc](https://github.com/magewirephp/magewire/commit/2c927bc4b62420384d23e7240dab4d96d6721ba4))

## [3.6.0](https://github.com/magewirephp/magewire/compare/3.5.0...3.6.0) (2026-08-28)


### Features

* **notifier:** coalesce repeated messages ([#280](https://github.com/magewirephp/magewire/issues/280)) ([f3e15ee](https://github.com/magewirephp/magewire/commit/f3e15ee5e8eebfbebd65ce241bfb7bdfd41212ff))
* **ported:** WithPagination support ([#283](https://github.com/magewirephp/magewire/issues/283)) ([#284](https://github.com/magewirephp/magewire/issues/284)) ([1d9807a](https://github.com/magewirephp/magewire/commit/1d9807afe1d731d8b8ce4a08b76e39f227f47b43))
* **rate-limiting:** add temporary lockouts ([#281](https://github.com/magewirephp/magewire/issues/281)) ([c8ee94c](https://github.com/magewirephp/magewire/commit/c8ee94ce910161fa70e5bcc599cc7e7f4afb49ac))


### Bug Fixes

* **compiler:** start template fragments ([#282](https://github.com/magewirephp/magewire/issues/282)) ([f913dd4](https://github.com/magewirephp/magewire/commit/f913dd4d5fdd0621e7fc46d5d8b70881c355c3b5))

## [3.5.0](https://github.com/magewirephp/magewire/compare/3.4.0...3.5.0) (2026-08-18)


### Features

* **container:** add Magento app adapter ([#274](https://github.com/magewirephp/magewire/issues/274)) ([2ac8ae1](https://github.com/magewirephp/magewire/commit/2ac8ae1e06d0f8bcf230cefc4b8f9111ada1d156))
* Request filter pipeline ([#273](https://github.com/magewirephp/magewire/issues/273)) ([db83edf](https://github.com/magewirephp/magewire/commit/db83edfced38538dd6234609bc389a3bb5846b49))

## [3.4.0](https://github.com/magewirephp/magewire/compare/3.3.1...3.4.0) (2026-07-29)


### Features

* lazy loading for Magewire components (implementation) ([#261](https://github.com/magewirephp/magewire/issues/261)) ([43e569d](https://github.com/magewirephp/magewire/commit/43e569da75fe5d1f6caacb59adbbfb0fca7a97ad))


### Miscellaneous Chores

* **deps:** bump amannn/action-semantic-pull-request from 5 to 6 ([#270](https://github.com/magewirephp/magewire/issues/270)) ([124afe0](https://github.com/magewirephp/magewire/commit/124afe0a5b7740676162025cd1dac69e3b619905))

## [3.3.1](https://github.com/magewirephp/magewire/compare/3.3.0...3.3.1) (2026-07-23)


### Bug Fixes

* null array offset in Conditions::set() breaking component init in production ([#260](https://github.com/magewirephp/magewire/issues/260)) ([0652c64](https://github.com/magewirephp/magewire/commit/0652c647dd8ceed50baa10fe43bcb3aaf9cdd163))
* remove deprecated ReflectionMethod::setAccessible() call in invade() helper ([#267](https://github.com/magewirephp/magewire/issues/267)) ([02a6248](https://github.com/magewirephp/magewire/commit/02a62483a5b8a08eec2a9d8863bba9815fd5cfb1))
* support Magento 2.4.6 DI compile ([d5578f3](https://github.com/magewirephp/magewire/commit/d5578f35e7f1fd829dc32c7933b7bfdd3d909fb4))


### Miscellaneous Chores

* define release-please changelog-sections ([#259](https://github.com/magewirephp/magewire/issues/259)) ([315fe86](https://github.com/magewirephp/magewire/commit/315fe868602e0ddf842c6bb037899ce9502852f5))

## [3.3.0](https://github.com/magewirephp/magewire/compare/3.2.0...3.3.0) (2026-07-21)


### Features

* Blade-style directive arguments (`EXPRESSION_ARGUMENTS`) ([#249](https://github.com/magewirephp/magewire/issues/249)) ([516c37e](https://github.com/magewirephp/magewire/commit/516c37e76902c823860eb1411e3edb6dc416d4d1))
* Pluggable handler for multiple-root-element detection ([#251](https://github.com/magewirephp/magewire/issues/251)) ([da0d147](https://github.com/magewirephp/magewire/commit/da0d14787ee49cf3920dc01d44fba3c058525c98))
* `magewire:compile:clear` CLI command to purge compiled views ([ac3a815](https://github.com/magewirephp/magewire/commit/ac3a8156c46610c1e5d685c06d15a01ae936b2a1))


### Bug Fixes

* Map `config('app.debug')` to the real Magewire debug toggle ([3dde770](https://github.com/magewirephp/magewire/commit/3dde770c586342b199d4539a2990d2e6c4de97fd))
* Correct named-argument parsing for `@translate`/`@child` and fold `FunctionDirective` into the RAW type ([#248](https://github.com/magewirephp/magewire/issues/248)) ([2819f06](https://github.com/magewirephp/magewire/commit/2819f0622fd16472d5e5ccba574dd086d3a3aaea))
* Accept `Phrase` messages in the `SilentException` constructor ([#257](https://github.com/magewirephp/magewire/issues/257)) ([736ebfe](https://github.com/magewirephp/magewire/commit/736ebfe73ca16cd527df74729cdd0ad573413c27))
* **deps:** widen `illuminate/support` to span v10–v13 ([#253](https://github.com/magewirephp/magewire/issues/253)) ([0a738f9](https://github.com/magewirephp/magewire/commit/0a738f9b5ef95f676f395f97df359c81cf74961d))


### Code Refactoring

* Promote view compiling from a Feature to a Mechanism ([#244](https://github.com/magewirephp/magewire/issues/244)) ([7faea5d](https://github.com/magewirephp/magewire/commit/7faea5d69656a3f0f928f24d5d97fa53f188fb26))
* Remove experimental Feature/Mechanism facades ([#242](https://github.com/magewirephp/magewire/issues/242)) ([c06e5c4](https://github.com/magewirephp/magewire/commit/c06e5c43909cbf94d4a710b6e9ac68060106bacf))


### Miscellaneous Chores

* Mage-OS + Hyvä Playwright end-to-end workflow ([#245](https://github.com/magewirephp/magewire/issues/245)) ([a57c73a](https://github.com/magewirephp/magewire/commit/a57c73a25b0effd3d9a8f4ecdfbbee1f7490d75a))
* Enable Magewire debug toggle for Playwright and retry flaky specs ([#250](https://github.com/magewirephp/magewire/issues/250)) ([1db5f0e](https://github.com/magewirephp/magewire/commit/1db5f0e3df46590257382629e35ffab46bf72e5c))
* Clearer `magewire.legacy` explanation in layout XML ([ff4ad18](https://github.com/magewirephp/magewire/commit/ff4ad18cb0cb7164f1b164ba0fc62b56b2d4b3af))
* Pin release-please last-release-sha to the 3.2.0 commit ([#252](https://github.com/magewirephp/magewire/issues/252)) ([ab3c120](https://github.com/magewirephp/magewire/commit/ab3c1208677b59403a2caa6b28635e9f01cdd234))
* Untrack `portman/lib` and ignore it ([ae0979c](https://github.com/magewirephp/magewire/commit/ae0979cf6639e6373230a31d69e062b554e52716))
* Ignore the `.claude` directory entirely ([e91b35c](https://github.com/magewirephp/magewire/commit/e91b35ca8da7fd31418da20313e5ddb846965eed))
* **deps:** bump GitHub Actions — checkout 6→7, setup-node 4→7, upload-artifact 4→7 ([#237](https://github.com/magewirephp/magewire/issues/237), [#254](https://github.com/magewirephp/magewire/issues/254), [#255](https://github.com/magewirephp/magewire/issues/255), [#258](https://github.com/magewirephp/magewire/issues/258))

## [3.2.0](https://github.com/magewirephp/magewire/compare/3.1.0...3.2.0) (2026-06-14)


### Features

* Magewire compiler resource path from generated to var ([812f6ae](https://github.com/magewirephp/magewire/commit/812f6ae6ee1d7628b546a17f5aa197b5d4fdce18))
* Rate limiting dev-mode disabled ([502706a](https://github.com/magewirephp/magewire/commit/502706afe932781640e4cc4a1c9d3761c8ff07f8))
* Removed all theme compatibility modules from this package ([118d518](https://github.com/magewirephp/magewire/commit/118d518342f26463ed374ad9160a7ce56e26cbb7))


### Bug Fixes

* Correct v1 emit() param spreading and implement empty emit methods ([0eadd6c](https://github.com/magewirephp/magewire/commit/0eadd6c98e81b7e6ce8c558a05096a855caeb4ce))
* Correct v1 emit() param spreading and implement empty emit methods (2/2) ([10c00fc](https://github.com/magewirephp/magewire/commit/10c00fc5bf576b1850f625142de535781c237e06))


### Miscellaneous Chores

* Added updating argument swapping for backwards compatible components ([2377627](https://github.com/magewirephp/magewire/commit/23776279a09be38f14b111394a32f7eced063ff4))
* Rate limiting system config improvements ([0f52472](https://github.com/magewirephp/magewire/commit/0f524725be7f8f1274ee3bf33d33ec90ee553f3b))
* Upgrade docs URL to docs.magewirephp.nl ([#234](https://github.com/magewirephp/magewire/issues/234)) ([9bf650b](https://github.com/magewirephp/magewire/commit/9bf650b29bfb6023277db1db86e7c96755ee8777))

## [3.1.0](https://github.com/magewirephp/magewire/compare/3.0.0...v3.1.0) (2026-06-02)


### Features

* Blade-like echo compilers ([364f5d2](https://github.com/magewirephp/magewire/commit/364f5d28bfefefcd12366ed17991d04652b9442a))
* Compiled views resource path including area and theme ([5d322d7](https://github.com/magewirephp/magewire/commit/5d322d73a9a6076592d8aea30a54695ef5223a1c))


### Bug Fixes

* complies check continues, even if resolver was already found ([069be4f](https://github.com/magewirephp/magewire/commit/069be4fd89e1e9711ddbbdf20a3a519fab99a311))
* HTML fragment attribute render restored ([81c8e9d](https://github.com/magewirephp/magewire/commit/81c8e9dd7d8c0f86f31043e6b262c4896c343141))


### Miscellaneous Chores

* Added missing wire attributes CSS ([3b2d704](https://github.com/magewirephp/magewire/commit/3b2d7042b57452205c77290f52d78f76277e42fb))
* Backwards compatibility improvements (Hyvä) ([b6bf1aa](https://github.com/magewirephp/magewire/commit/b6bf1aae472781548719446f2e747a839ce4cc7c))
* Code revert ([cf4acfa](https://github.com/magewirephp/magewire/commit/cf4acfa34b30fa0c9ac23eb9ce0eb228f7e5f415))
* Compilation refactoring ([6be4fd7](https://github.com/magewirephp/magewire/commit/6be4fd789139e5f071216b1d587bf78489c67249))
* Component call wrapper bugfixes ([6cd2707](https://github.com/magewirephp/magewire/commit/6cd2707dfcee85b415cfb412b0259164ad70689c))
* Component fragment property improvements ([a821297](https://github.com/magewirephp/magewire/commit/a821297fc7144de1450a1cc03c1e4648890aa33c))
* Component resolver edge-case enhancements ([3c4d8cd](https://github.com/magewirephp/magewire/commit/3c4d8cdf2b3626547c5c8d25047a78b30120d0d6))
* Explanation above BC event dispatchment ([a8aba93](https://github.com/magewirephp/magewire/commit/a8aba93e9bd6c30efcf023889871eded836cc0da))
* JS-lib rebuild ([69fc50b](https://github.com/magewirephp/magewire/commit/69fc50bad99925f3918f28d3fa7154f2e8362d3a))
* Magewire priority block for early JS-code execution (after body starts) ([c60353e](https://github.com/magewirephp/magewire/commit/c60353e16c20fc3d2e43879f7096e4c15e702e6d))
* Magewire resolver arguments data-object -&gt; data collection migration ([81c0426](https://github.com/magewirephp/magewire/commit/81c0426252f57bc3732cfbbcad0572165ba1c104))
* Mago fixes ([037ae6b](https://github.com/magewirephp/magewire/commit/037ae6b5e77ac4415d982bdf5a09ed4b9db03ac4))
* Mago Github action ([645c9ef](https://github.com/magewirephp/magewire/commit/645c9efcae595a4f1e448a4dae337c8cc96ff92a))
* Mago improvements ([490df65](https://github.com/magewirephp/magewire/commit/490df65fa9d3964a09f95631d72103c4cf71ce4a))
* Mago run result badge for main ([d98c2dd](https://github.com/magewirephp/magewire/commit/d98c2ddd38a36f4eabf58f096df2b91be40bbcc6))
* Mago test action fixes ([7070a9e](https://github.com/magewirephp/magewire/commit/7070a9e02d551939eb17ab1f7f5afe4e4841b3bf))
* Minor resolver management improvements ([e6ea76b](https://github.com/magewirephp/magewire/commit/e6ea76b6421c2ba96b1cae802d2e1ed17837352a))
* Removal of BC component check on magewireMakeComponentBackwardsCompatible method ([36d6629](https://github.com/magewirephp/magewire/commit/36d6629f663a337512746b5fb8b1e3ed9d030c9b))
* Removed -o on sh command for Mago Github action ([fc45270](https://github.com/magewirephp/magewire/commit/fc45270cf64c7a3b17b82d95f2e31a01fad2c353))
* Removed backup file from Mago config ([eda215a](https://github.com/magewirephp/magewire/commit/eda215a1f81cfb8b3575aa4fa51eb6ae3360f9e2))
* Removed Mago config entity and removed installation of Magento from Mago Github action ([b335034](https://github.com/magewirephp/magewire/commit/b3350347cb05ef8e61e9778a1eccc3bce4f29f26))
* Removing the Flake compiler backup (deprecated) ([f53ff53](https://github.com/magewirephp/magewire/commit/f53ff53d7b494c24592b51b4c6ac37ca2bad3eaa))
* Replaced not-found-exception with replacement ([52dfa04](https://github.com/magewirephp/magewire/commit/52dfa048950a3e0b7a59f7f139c41b13c2a1dd5e))
* Runtime lifecycle improvements ([24dd03f](https://github.com/magewirephp/magewire/commit/24dd03fdd598180090619af23ddc7d48eb9d2f2a))
* Setup addition for Data Collections ([5b7b9e9](https://github.com/magewirephp/magewire/commit/5b7b9e902e8a44c467a16b932d4fba2eeee4f405))
* Support class improvements ([5a30555](https://github.com/magewirephp/magewire/commit/5a3055528a9dc920f21363dc3e6fc0d3429f5fc1))
* Typo ([60a4ef5](https://github.com/magewirephp/magewire/commit/60a4ef5d640daeaf5b7b6a2148152a9b0adaf4ab))

## [Unreleased]

[Unreleased]: https://github.com/magewirephp/magewire/compare/3.0.0...main

## [3.0.0] - 2026-04-23

[3.0.0]: https://github.com/magewirephp/magewire/compare/1.13.3...3.0.0

Magewire 3.0.0 is a full rewrite that ports the Laravel Livewire v3 core into Magento 2,
replaces the hand-written v1 runtime with a formalised Mechanisms and Features pipeline,
and introduces a template compiler, a snapshot-based state flow,
and a first-class backwards compatibility layer for v1 components.

Upgrading from 1.x? See [UPGRADING.md](UPGRADING.md).
Full reference in the [docs](https://magewirephp.github.io/magewire-docs/).

### Added

- Nothing added (new baseline).

### Changed

- Nothing changed (new baseline).

### Removed

- Nothing removed (new baseline).

## [3.0.0-beta1] - 2025-06-02


### Added

- Nothing added.

### Changed

- Now based on Livewire V3.

### Removed

- Support for all PHP version below 8.2.
