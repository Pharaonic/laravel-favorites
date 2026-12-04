## AI Ready

Laravel Favorites is AI ready. It ships [Laravel Boost](https://laravel.com/docs/boost) resources, so the coding agent in your application (Claude Code, Cursor, Codex, Copilot, Gemini CLI, Junie…) knows how to use the package.

### Install

With Laravel Boost in your application, run:

```bash title="Terminal" no-line-numbers
php artisan boost:install
```

Boost finds the package's guideline and skill in `vendor/` and adds them for the agents you choose. After updating the package, refresh them with:

```bash title="Terminal" no-line-numbers
php artisan boost:update
```

### Which Boost Installs What

On Laravel 11.45.3 and later, Boost 2 (PHP 8.2 and later) installs the guideline and the `favorites-development` skill; Boost 1 (1.8) installs the guideline only. Laravel 11 releases before 11.45.3 have no Boost.

### What the Agent Learns

| Resource | Loaded | Covers |
| --- | --- | --- |
| Guideline (`resources/boost/guidelines/core.blade.php`) | In every session | The two traits, what `favorite()`, `unfavorite()` and `toggleFavorite()` return, counting in SQL, and events after commit |
| Skill `favorites-development` | When the agent works on favorites | Every public method, relation and scope, configuration and publish tags, morph maps and keys, events, deletes, concurrency, pitfalls and testing |

:::tip Keep Them Current
Add `@php artisan boost:update --ansi` to your Composer `post-update-cmd` scripts so the agent always matches the installed release.
:::
