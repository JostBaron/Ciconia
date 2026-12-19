# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

`jbaron/ciconia` is Jost Baron's fork of Kazuyuki Hayashi's `kzykhys/ciconia`, an extensible Markdown parser written in plain PHP with no TYPO3 dependency. The fork exists so that `Extensions/markdown` (`meinbauernhof/markdown`, which requires `jbaron/ciconia: ^2.0`) keeps working on modern PHP and TYPO3. Target: PHP 8.2 through 8.6+ and TYPO3 11 through 14+, so symfony/options-resolver stays at `^5.4 || ^6.1 || ^7.0 || ^8.0` (TYPO3 12 needs ^6.4/^7.0, TYPO3 13/14 need ^7.4). Don't use syntax newer than PHP 8.2, and don't drop older symfony majors without asking. Keep the public API stable, because `Extensions/markdown` subclasses `HtmlRenderer` and adds its own extensions.

- Remote: GitHub (`JostBaron/Ciconia`), not Gerrit. Push normally, not to `refs/for/*`. Commit subjects still use `[TASK]` / `[BUGFIX]`.
- The same repo is also checked out at `../../Extensions/Ciconia`. Check which checkout you're meant to change.
- There is no CLI anymore: the upstream `Console` commands, `bin/` scripts and their tests were removed. Don't reintroduce symfony/console.
- `README.md` is the upstream README with the requirements and install instructions adapted to the fork; its demo and docs links still point to upstream.
- CI: `.github/workflows/tests.yaml` runs the tests on PHP 8.2 to 8.6, each with the lowest and highest allowed dependencies.

## Architecture

The parser is event-driven: it does no AST work and instead runs successive regex rewrites over a mutable string.

- `Ciconia` (`src/Ciconia/Ciconia.php`) holds a renderer and a `Collection` of extensions keyed by `getName()`. When you add an extension whose name matches an existing one, it **replaces** that one, which is how you override a core behaviour. `render()` builds a fresh `Markdown` per call, registers every extension on it, then emits `initialize` → `block` → `finalize` on a single `Common\Text`.
- `Markdown` is the per-render context and event emitter (`EmitterTrait`: `on($event, $cb, $priority = 10)` where lower priority runs earlier, then `emit()`). Listeners with **equal** priority run in registration order (PHP 8's `usort` is stable; on PHP 5/7 it wasn't). Core extensions register first, so an opt-in extension that must run before a core one on the same text needs a strictly lower priority. For example, Textile definition lists use 29 to beat `Core\ListExtension` at 30. It also resolves the options (`tabWidth`, `nestedTagLevel`, `strict`, `pygments`; the last one is effectively dead, because the unmaintained `kzykhys/pygments` needs `symfony/process` < 4.0) through symfony/options-resolver, appends the options array to every listener's arguments, and holds shared per-document state: `HashRegistry` (placeholders protecting already-rendered HTML from later regex passes) and the URL/title registries for reference-style links.
- Block-level extensions emit `inline`, `detab` and `outdent` themselves. Those are sub-events listeners call, not top-level phases.
- `Common\Text` is a mutable string wrapper whose `replace()`/`replaceString()` do callback-based regex replacement. Most extension code consists of these calls.
- Extensions (`src/Ciconia/Extension/{Core,Gfm,Html,Textile}`) implement `ExtensionInterface::register(Markdown)` + `getName()`. Implementing `RendererAwareInterface` or `EmitterAwareInterface` makes `Ciconia::registerExtensions()` inject the renderer or emitter. `Core\*` (Markdown.pl semantics) are loaded by default. `Gfm\*`, `Html\*` and `Textile\*` are opt-in.
- Renderers (`Renderer/RendererInterface`, `HtmlRenderer`, `XhtmlRenderer`) produce all HTML tags (via `Common\Tag`), so output format can change without touching the parsing logic.
- `Diagnose\*` subclasses `Ciconia`/`Markdown` to record per-event timing (the old CLI `--diagnose`). It needs `symfony/stopwatch`.
- Strict mode (`'strict' => true`) makes extensions throw `Exception\SyntaxError` instead of tolerating malformed input.

## Tests

`require-dev` allows PHPUnit `^11.5 || ^12.5 || ^13.4`, so Composer picks the newest PHPUnit the running PHP supports (13 needs PHP 8.4+, 12 needs 8.3, 11 needs 8.2). Configured in `phpunit.xml.dist`:
```bash
composer install
vendor/bin/phpunit                                    # all
vendor/bin/phpunit --group MarkdownGfm                # one group (Markdown, MarkdownGfm, Textile, ...)
vendor/bin/phpunit test/Ciconia/Extension/CoreExtensionsTest.php
vendor/bin/phpunit --filter testTextilePatterns
composer update --prefer-lowest && vendor/bin/phpunit # check the symfony ^5.4 floor TYPO3 11 uses
```
`composer.lock` is gitignored. Tests must work on every PHPUnit from 11.5 to 13: use attributes (`#[DataProvider]`, `#[Group]`), never doc-comment annotations (PHPUnit 12 removed them), keep data providers `static`, and use `expectException()`. The Pygments test is always skipped (see above).

To test other PHP versions, use the official `php:<version>-cli` Docker images. They have neither `unzip` nor `git`, so resolve inside the container and install on the host. The `php:8.6-cli` image also lacks mbstring, which PHPUnit needs, so build a derived image with `docker-php-ext-install mbstring` (needs `libonig-dev`).
```bash
docker run --rm -u $(id -u):$(id -g) -e COMPOSER_HOME=/tmp/c -v $PWD:/app -v $(readlink -f $(which composer)):/usr/local/bin/composer:ro -w /app php:8.4-cli composer update --no-install
composer install --ignore-platform-reqs
docker run --rm -u $(id -u):$(id -g) -v $PWD:/app -w /app php:8.4-cli vendor/bin/phpunit
```

The tests are fixture-driven. Each `test/Ciconia/Extension/*ExtensionsTest.php` loads input/expected-output pairs (`*.md` or `*.textile` → `*.out`) from `test/Ciconia/Resources/<core|gfm|html|textile|options>/` through Finder-based data providers, renders the input with the matching extension set and compares the result to the `.out` exactly (line endings normalized). `Resources/core/markdown-testsuite/` is a vendored copy of karlcow/markdown-testsuite. To add a regression case, add a new fixture pair; you don't need a new test method.
