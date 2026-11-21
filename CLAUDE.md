# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

`jbaron/ciconia` is Jost Baron's fork of Kazuyuki Hayashi's `kzykhys/ciconia`, an extensible Markdown parser written in plain PHP with no TYPO3 dependency. The fork exists so that `Extensions/markdown` (`meinbauernhof/markdown`, which requires `jbaron/ciconia: ^2.0`) keeps working on PHP 8.1+ and TYPO3 11. Recent work has been compatibility fixes only (symfony/options-resolver `^5.4 || ^6.1`, PHP 8.1 `IteratorAggregate`/`Countable` signatures). Keep the public API stable, because `Extensions/markdown` subclasses `HtmlRenderer` and adds its own extensions.

- Remote: GitHub (`JostBaron/Ciconia`), not Gerrit. Push normally, not to `refs/for/*`. Commit subjects still use `[TASK]` / `[BUGFIX]`.
- The same repo is also checked out at `../../Extensions/Ciconia`. Check which checkout you're meant to change.
- `README.md` is the upstream README, so its install instructions (`kzykhys/ciconia`, PHP 5.4), badges and phar links are stale. `.travis.yml` is upstream too and targets PHP 5.4/5.5.

## Known broken state

- **CLI is dead.** Commit `8494b41` removed `src/Ciconia/Console/` along with the symfony/console dependency, but `bin/ciconia` (still declared in `composer.json` `bin`) and `test/Ciconia/Console/*` still reference `Ciconia\Console\Application`.
- **Tests don't run as-is.** `require-dev` has no PHPUnit, and its pins (`symfony/finder`/`stopwatch` `<2.5`) predate PHP 8. The tests extend `PHPUnit_Framework_TestCase` and use `@expectedException` annotations (PHPUnit ≤5 style), and `phpunit.xml.dist` uses the old schema (`syntaxCheck`, `<filter><whitelist>`). Running the suite on PHP 8.1 would mean modernizing it first. Ask before taking that on.

Once a working PHPUnit setup exists, the intended invocation is:
```bash
composer install
vendor/bin/phpunit -c phpunit.xml.dist                       # all
vendor/bin/phpunit --group MarkdownGfm                       # one group (Markdown, MarkdownGfm, ...)
vendor/bin/phpunit test/Ciconia/Extension/CoreExtensionsTest.php
```

## Architecture

The parser is event-driven: it does no AST work and instead runs successive regex rewrites over a mutable string.

- `Ciconia` (`src/Ciconia/Ciconia.php`) holds a renderer and a `Collection` of extensions keyed by `getName()`. When you add an extension whose name matches an existing one, it **replaces** that one, which is how you override a core behaviour. `render()` builds a fresh `Markdown` per call, registers every extension on it, then emits `initialize` → `block` → `finalize` on a single `Common\Text`.
- `Markdown` is the per-render context and event emitter (`EmitterTrait`: `on($event, $cb, $priority = 10)` where lower priority runs earlier, then `emit()`). It also resolves the options (`tabWidth`, `nestedTagLevel`, `strict`, `pygments`) through symfony/options-resolver, appends the options array to every listener's arguments, and holds shared per-document state: `HashRegistry` (placeholders protecting already-rendered HTML from later regex passes) and the URL/title registries for reference-style links.
- Block-level extensions emit `inline`, `detab` and `outdent` themselves. Those are sub-events listeners call, not top-level phases.
- `Common\Text` is a mutable string wrapper whose `replace()`/`replaceString()` do callback-based regex replacement. Most extension code consists of these calls.
- Extensions (`src/Ciconia/Extension/{Core,Gfm,Html,Textile}`) implement `ExtensionInterface::register(Markdown)` + `getName()`. Implementing `RendererAwareInterface` or `EmitterAwareInterface` makes `Ciconia::registerExtensions()` inject the renderer or emitter. `Core\*` (Markdown.pl semantics) are loaded by default. `Gfm\*`, `Html\*` and `Textile\*` are opt-in.
- Renderers (`Renderer/RendererInterface`, `HtmlRenderer`, `XhtmlRenderer`) produce all HTML tags (via `Common\Tag`), so output format can change without touching the parsing logic.
- `Diagnose\*` subclasses `Ciconia`/`Markdown` to record per-event timing (the old CLI `--diagnose`). It needs `symfony/stopwatch`.
- Strict mode (`'strict' => true`) makes extensions throw `Exception\SyntaxError` instead of tolerating malformed input.

## Tests

The tests are fixture-driven. Each `test/Ciconia/Extension/*ExtensionsTest.php` loads `*.md` / `*.out` pairs from `test/Ciconia/Resources/<core|gfm|html|textile|options>/` through Finder-based data providers, renders the `.md` with the matching extension set and compares the result to the `.out` exactly (line endings normalized). `Resources/core/markdown-testsuite/` is a vendored copy of karlcow/markdown-testsuite. To add a regression case, add a new fixture pair; you don't need a new test method.
