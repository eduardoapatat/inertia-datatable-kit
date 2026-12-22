# Frontend and demo

How the Vue side of the kit is built and checked. The backend contract it reads is in [backend.md](backend.md).

## What the app needs

The kit's Vue files are copied onto an app made from the Laravel Vue starter kit: shadcn-vue on Reka UI, style `new-york`, Tailwind 4, Inertia 3. On top of what the starter kit ships, the app adds:

```bash
pnpm add @tanstack/vue-table
pnpm dlx shadcn-vue@latest add table popover command
```

When the shadcn-vue CLI asks to overwrite a component the app already has (button, dialog…), answer no: the kit uses the app's own components, whatever their style.

The kit's components only import from `@/components/ui/*`, so they take the look of the app.

## The demo

`demo/` is a real app made from the starter kit with the kit copied in, the way a user would. It is never committed; `bin/demo` rebuilds it:

| Command | What it does |
|---|---|
| `bin/demo setup` | `laravel new demo --vue --pest`, the packages above, Pest's browser plugin with Playwright, then `sync` and a seeded database |
| `bin/demo sync` | Copies `laravel/`, `vue/`, `demo-src/` and `tests/js/` into `demo/`, and requires `routes/demo.php` from `routes/web.php` |
| `bin/demo check` | `sync`, a production build, the demo's own `composer ci:check` (`vp check`, `vue-tsc`, Pint, PHPStan level 7, Pest with browser tests) and Vitest over `tests/js/` |
| `bin/demo serve` | `sync`, a fresh seed and `composer run dev` |

`composer ci:check` in the kit ends with `bin/demo check`.

What the demo adds lives in `demo-src/`, with the destination paths: the `Product`, `Category` and `Tag` models, their migration, factories and seeder (500 products, every nullable column empty now and then), `app/Tables/ProductsTable.php`, the `/products` route behind `auth`, its page, and the browser tests in `tests/Feature/Browser/`.

To look at it: `bin/demo serve`, log in as `test@example.com` / `password` and open `/products`.

## Tooling

The files follow the current starter kit (Laravel 13): Vite+ (`vp check` runs oxfmt and oxlint with types; 4 spaces, single quotes, semicolons) and `vue-tsc`. Until August 2026 the starter kit used ESLint and Prettier (apps from the Laravel 12 days): nothing in `vue/` depends on Vite+, so those apps only reformat the files.

## Pitfalls

- `demo/` has its own `git init`: without it, Vite+ reads the kit's `.gitignore`, which ignores `demo/`, and finds no files to check.
- Playwright stays at 1.65.2: 1.66 exits as soon as its stdin closes, and Pest starts it with stdin closed (the browser tests then fail with "is not running or has stopped unexpectedly").
- Pest's `assertNoJavaScriptErrors()` only sees uncaught errors. Vue catches errors thrown while rendering and prints them with `console.error`, which Pest does not collect: a page can fail inside the layout and still pass. Check the console in a real browser too.
- Every page but `Welcome` gets the starter kit's `AppLayout`, which reads the signed-in user: a page without `auth` breaks it.
