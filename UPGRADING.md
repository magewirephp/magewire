# Upgrading to Magewire 3.9.0

Magewire 3.9.0 moves its core to Livewire 3.8.14 (from 3.7.15) and ships Alpine 3.17.6 in the bundled `magewire.js` and `magewire.csp.js`. Livewire 3.8.12 through 3.8.14 are security releases, so updating is recommended. No component code has to change.

### After deploying

- **Refresh pages that were already open.** The bundled JavaScript has a new version hash, and update requests are validated more strictly. A tab that still runs the old script can get its next update rejected; a reload fixes it.
- Run `bin/magento setup:static-content:deploy` (production mode) and `bin/magento cache:flush` as usual, so the new bundles are served.
- If your theme brings its own Alpine (Hyvä does), Magewire keeps using it. The Alpine bump only affects pages that load Magewire's bundled Alpine.

### What changes

- **Stricter payload validation.** An update request whose payload doesn't have the expected shape is rejected before any component is touched. A malformed payload means: `components` missing, empty or not a list, or an entry without a string `snapshot` and array `updates` and `calls`. A snapshot without `data`, `memo`, `checksum`, `memo.id` and `memo.name` is rejected too, and so is a call without a string `method` and array `params`. It's rejected with a `CorruptComponentPayloadException`, which goes through the normal exception handling, instead of surfacing as a PHP `TypeError`. Requests sent by Magewire's own JavaScript always pass.
- **Lazy-load hardening.** A lazy component that hasn't loaded yet accepts only its own `__lazyLoad` call. Property updates, other method calls and events are rejected until then, and `__lazyLoad` refuses parameters sent by the browser, because Magewire re-derives mount arguments from the layout. Listeners of a lazy component are registered once it has loaded.
- **Nested components.** A child that its parent renders again in the same request must belong to that parent and key.
- Smaller upstream fixes come along as well: nested synthesizer values in property updates, updates to uninitialized typed properties, enum hydration checks, form object resets and per-field validation, and pagination page numbers.

### Left out as Laravel-only

Some Livewire 3.8.x fixes depend on Laravel routing, middleware or `app.debug`, and Magento has no equivalent for them. They are part of the ported code but not wired in:

- the origin, route and update-URI checks in `PersistentMiddleware` (Magewire doesn't run Laravel's persistent middleware);
- the `report()`/`render()` methods that turn `CorruptComponentPayloadException` and `CannotUpdateLockedPropertyException` into a bare 419 response (Magewire's exception handling renders these);
- release tokens (`Features/SupportReleaseTokens`), which Magewire doesn't port.

# Upgrading to Magewire 3.0

Magewire 3 is a full rewrite. Its core is now a port of [Laravel Livewire v3](https://livewire.laravel.com/docs/upgrading), layered onto a Magento-native Mechanisms and Features pipeline. If you're coming from Magewire 1.x, or from Laravel Livewire, this guide covers only the essentials — enough to get an existing component booting on 3.0. For the full reference, see the [docs](https://magewirephp.github.io/magewire-docs/) and the `magewire-backwards-compatibility` skill.

## Audience

- **Magewire 1.x users** — existing Magento 2 + Magewire projects. Read the whole document.
- **Livewire-aware readers** — familiar with Livewire v2/v3 but new to Magewire. Skip to [Differences from upstream Livewire](#differences-from-upstream-livewire).

## Requirements

| | 1.x | 3.0 |
|---|---|---|
| PHP | `>=7.4` | `>=8.2` |
| Magento | any 2.x | any 2.x |
| Livewire core | none (hand-written) | ported from `livewire/livewire:~3.7.11` |

## Composer

Update the constraint:

```diff
- "magewirephp/magewire": "^1.13"
+ "magewirephp/magewire": "^3.0"
```

Two dependency changes happen automatically:

- **`rakit/validation` → `magewirephp/validation`** — drop-in fork, keeps the `Rakit\Validation\` namespace. If you `require rakit/validation` directly in your own `composer.json`, remove it; the fork declares `replace`.
- **`magento/framework`** is no longer listed in `require`. Your root project should already constrain Magento — Magewire no longer enforces a floor.

After updating, run:

If the incoming release shares a cache with a live Magewire 1 release, follow [Deploying while v1 is still live](#deploying-while-v1-is-still-live) before running these Magento commands.

```bash
composer update magewirephp/magewire --with-all-dependencies
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

### Deploying while v1 is still live

When the live Magewire 1 release and the incoming Magewire 3 release use the same cache storage and cache prefix, the incoming release can load event configuration written by v1. Magento stores frontend event registrations in `frontend::event_config_cache` within the `config` cache type.

During `setup:upgrade`, Hyvä regenerates `app/etc/hyva-themes.json` and dispatches `hyva_config_generate_before` in the frontend area. The stale event configuration references a Magewire 1 observer that Magewire 3 no longer ships:

```text
Class "Magewirephp\Magewire\Observer\Frontend\HyvaConfigGenerateBefore" does not exist
```

The same cached configuration also contains the old `Observer\Frontend\ViewBlockAbstractToHtmlBefore` and `Observer\Frontend\ViewBlockAbstractToHtmlAfter` registrations. Restoring these classes would leave the incoming release using the old observer list, including obsolete or missing registrations from other modules. An empty Hyvä observer would suppress the missing-class error while still generating `hyva-themes.json` from that stale list.

Cleaning or flushing the shared cache before setup is insufficient while v1 processes remain active: a request or background process can repopulate it before the incoming release reads it. Choose one of these deployment approaches:

1. **Isolate the incoming release's cache before Magento boots.** Give it a separate cache backend or a release-specific `id_prefix` on the cache frontend that stores configuration, normally `cache/frontend/default/id_prefix` in `app/etc/env.php`. Apply the isolation to any custom cache frontend used for configuration too, and use it for all build commands that boot Magento. The incoming release then reads its own event registrations even while v1 writes to its cache. At cutover, keep the new namespace for web requests, cron and consumers. If the isolated namespace is only used during the build, stop and drain all v1 processes before restoring the shared runtime namespace, cleaning its `config` cache and regenerating Hyvä's configuration with the incoming release.

   Configure the prefix in the incoming release's deployment configuration without changing the live release's configuration. If using [`MAGENTO_DC__OVERRIDE`](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/files/config-reference-envphp#override-file-configuration-with-variables), supply the complete existing `cache` section with the changed prefixes: Magento replaces that section rather than merging only the prefix.

2. **Upgrade within a maintenance window.** Stop new v1 traffic and cron, consumers and cache warmers, and wait for in-flight v1 requests and jobs to finish. Once no v1 process can write to the shared cache, run `bin/magento cache:clean config` from the incoming release, then `setup:upgrade` and the remaining deployment steps. Resume traffic and background processes on the new release after deployment completes.

The deployment must control which release can write each cache namespace. A Magewire observer adapter or a one-time cache clean cannot enforce that boundary.

## Turn on backwards compatibility

Most v1 components keep working under a BC layer. Opt in per-component:

```php
use Magewirephp\Magewire\Features\SupportMagewireBackwardsCompatibility\HandleBackwardsCompatibility;

#[HandleBackwardsCompatibility]
class MyComponent extends \Magewirephp\Magewire\Component
{
    // v1-style code keeps working
}
```

The attribute flips a `bc` memo flag in the component snapshot. Without it, new v3 semantics apply. See the `magewire-backwards-compatibility` skill for the full behavior matrix.

Legacy browser events sent through `dispatchBrowserEvent()` are delivered by
[`magewirephp/magewire-hyva-theme`](https://github.com/magewirephp/magewire-hyva-theme),
which preserves Magewire 1's `event.detail` payload shape. Magewire 3.8.0 and later need
`magewirephp/magewire-hyva-theme` 3.1.3 or later for this; older theme releases don't deliver these events.

## Breaking changes you will hit first

### Browser-callable component methods

As in Livewire 3, every public method defined on your application component is callable from the browser, even when no template references it. Keep internal helpers `protected` or `private`, and authorize actions on the server. Methods inherited from Magewire's `Component` or `Component\Form`, or re-imported from their traits, are not browser-callable. This includes `reset`, `fill`, `redirect`, `validate`, and `validateOnly`. Lifecycle hooks are reserved for the framework, and `__lazyLoad` is accepted only for a lazy placeholder.

To expose a specific operation that uses a framework helper, define a public action on your component:

```php
class CheckoutForm extends \Magewirephp\Magewire\Component\Form
{
    public string $email = '';

    public function clearEmail(): void
    {
        $this->reset('email');
    }
}
```

Call `clearEmail` from the frontend, for example with `wire:click="clearEmail"`. The inherited `reset` method remains unavailable as a direct browser action.

Re-declaring an inherited method on your component, for example `public function reset(...$properties)`, makes it browser-callable again. Only do this deliberately.

Event listeners follow the same rule. A `$listeners` entry, `#[On]` attribute, or layout listener that points at a method inherited from Magewire's `Component` or `Component\Form` (such as `reset`) or a lifecycle hook (such as `mount` or `boot`) throws `MethodNotFoundException` when dispatched. Public methods inherited from downstream base components remain browser-callable unless otherwise reserved. Listeners that point at an undeclared method, and `$refresh`, remain no-ops.

The following method names are reserved for the framework and cannot be called from the browser or used as listener targets:

- `boot`, `booted`, `mount`, `exception`, `rendering`, `rendered`, and `placeholder`
- anything matching `hydrate*`, `dehydrate*`, `updating*`, or `updated*`
- `<hook><TraitBasename>` for every trait the component uses, where `<hook>` is one of `boot`, `initialize`, `mount`, `hydrate`, `updating`, `updated`, `rendering`, `rendered`, `dehydrate`, `exception`, `call`, or `booted` (for example `callRequest` or `initializeView`)

Reserved names are matched case-sensitively. Declare lifecycle hooks using the casing shown. Rename application actions that collide with these names.

### `wire:model` is no longer live by default

Livewire v3 changed `wire:model` to defer updates until an explicit action. For v1 behavior, use `wire:model.live`:

```diff
- <input wire:model="query" />
+ <input wire:model.live="query" />
```

The BC attribute above maps plain `wire:model` back to live semantics for tagged components.

### Entangle uses `.live` / `.blur` modifiers

`@entangle('prop')` now defers; `@entangle('prop').live` matches v1 behavior. BC attribute covers the default case.

### Component lookup

Component classes are resolved via layout XML blocks by the `LayoutResolver` (pluggable via `ComponentResolverManager`). If you used internal APIs to look up components manually in v1, migrate to injecting the resolver.

The registry's `new()` method creates a fresh component through Magewire's factory and Magento's object manager, preserving constructor dependency injection and DI preferences before assigning its name and ID.

Target a named component with `dispatch('example.updated')->to('example.panel')` using its layout name. Unregistered layout-name strings must match Magento's `elementNameType` in `Magento/Framework/View/Layout/etc/elements.xsd`: an ASCII letter or digit first, followed by ASCII letters, decimal digits, underscores, hyphens or dots. Invalid names, including an empty string, throw `InvalidArgumentException`. The valid name `'0'` is preserved as a target. Registered aliases retain their registry resolution, and named component instances retain their assigned name. To target a programmatically named block whose name falls outside the XML schema, pass its named component instance instead of an unregistered string.

### PHTML directives

Templates now flow through a compiler. Preferred:

- `@json`, `@if`, `@foreach`, `@script`, `@fragment`, `@slot`, `@template`, `@translate`, `@child`, `@auth`, `@guest`
- `@escape.url`, `@escape.attr`, `@escape.js`, `@escape.html`, `@escape.css`
- `@render.parent`, `@render.child`

Raw PHP in PHTML still works. Raw `<script>` tags are discouraged — use `$magewireFragment->make()->script()->start()/end()` for CSP-safe inline JS.

### Removed / renamed

- `LivewireManager` → `MagewireManager`.
- v1's bespoke runtime, hydration, and update flow are gone — replaced by Livewire-style snapshots (data + memo + checksum).
- Synthesizers replace ad-hoc property casting. Built-ins: `DataObjectSynth`, `ArraySynth`, `EnumSynth`, `FloatSynth`, `IntSynth`, `StdClassSynth`.

## Differences from upstream Livewire

If you know Livewire v3, these are the Magewire-specific bits:

- **Magento route redirects.** Use `redirectRoute('checkout/cart', ['_query' => ['reason' => 'stock']])` to build a URL with Magento's URL builder. It supports Magento route parameters such as `_query`, `_fragment`, and `_secure`, plus Livewire's `$absolute` and `$navigate` arguments.
- **Deprecated redirect parameters.** Passing an array as the second argument to `redirect()` resolves a Magento route or adds query parameters to an absolute URL without an existing query. This compatibility behavior applies to every component, independently of `magewire:bc`. Use `redirectRoute()` in new code. A plain `null` second argument retains native V3 behavior. An explicit third `$secure` argument with array or `null` parameters remains supported as deprecated compatibility behavior; it only selects the scheme for `www.` URLs. Calls with only a URL, or with boolean navigation flags, retain their existing behavior.
- **Deprecated `skipRender(false)` compatibility.** Passing a strict boolean `false` clears an earlier skip and resumes normal rendering for every component, regardless of the `magewire:bc` flag. Call it before the renderer checks the flag. This Magewire 1 convention is deprecated; new code should decide whether rendering is needed before calling `skipRender()`. Calls without an argument, with `null`, or with replacement HTML retain their existing behavior. This cancellation behavior is a Magewire extension to Livewire.
- **No `Livewire::component()` registration.** Components are discovered through Magento layout XML — `<referenceContainer><block class="..."/></referenceContainer>` — and resolved by `ResolveComponents`.
- **Service registration via DI, not a service provider.** Mechanisms and Features are registered in **area-scoped** DI (`etc/frontend/di.xml` or `etc/adminhtml/di.xml`), never global `etc/di.xml`.
- **`app()` bridge.** Livewire code that calls `app('livewire')` or `app('redirect')` works — `Containers` maps those lookups to Magento DI bindings.
- **Update endpoint.** POSTs go to `magewire/update` (registered as a custom router at sort order 5), not `/livewire/update`.
- **Template compiler is opt-in per directive area** — extensible via DI virtualTypes, so themes can add their own directive namespaces.
- **Theme compatibility modules.** Hyvä, Luma, Breeze, and Magento Admin each have their own module under `themes/`, registered via `composer.json`'s `autoload.files`.

## Verifying the upgrade

1. `composer update` resolves cleanly.
2. `bin/magento setup:di:compile` succeeds.
3. Load a page with a Magewire component — initial render works (`PRECEDING` mode).
4. Trigger an action — AJAX update works (`SUBSEQUENT` mode, POST to `magewire/update`).
5. If a v1 component breaks, add `#[HandleBackwardsCompatibility]` and re-test.

## Still stuck?

- [Discussions](https://github.com/magewirephp/magewire/discussions) — questions and migration help.
- [Docs](https://magewirephp.github.io/magewire-docs/) — full API reference.
- Upstream Livewire v3 [upgrade guide](https://livewire.laravel.com/docs/upgrading) — for semantics not changed by Magewire.
