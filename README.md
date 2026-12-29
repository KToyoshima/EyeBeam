# EyeBeam

EyeBeam shows the models and tables of a Laravel project, and how they are
connected.

It is at an early stage. Today it draws a map of a project and points out where
the code and the database do not match. Simulated data, and editing models and
relationships, come next.

## Requirements

- PHP 8.3 or newer
- Laravel 13

## Try it with the demo shop

You need Docker. From this folder, run:

```bash
docker compose up --build --detach --wait
```

This takes a few minutes the first time. It starts MySQL and a small Laravel
shop in `demo-shop/` with sample customers, orders and products. Then open
http://localhost:8000/eyebeam. If that port is taken, put `DEMO_SHOP_PORT=8080`
in front of the command.

The demo shop contains 4 mismatches on purpose, which the map points out.

To get the same information in the terminal, run:

```bash
docker compose exec demo-shop php artisan eyebeam:scan
```

To stop the demo shop, run `docker compose down`. Add `--volumes` to delete its
data too.

## Use the map

- **Highlight tables** by clicking their cards or ticking them in the list. You
  can highlight as many as you like. Save a highlight to return to it later.
- **Group tables** by highlighting them and choosing Group. Drag a card onto a
  group to add it. Collapse a group to show it as one card.
- **Read the lines.** A solid line has a foreign key in the database. A dashed
  line exists only in the code of the models. Dots move from the column that
  stores a key to the column it points at. They are off if your computer is set
  to reduce motion.
- **Search** for a table, model or column. Press Enter to highlight every match.
- **Choose Scan again** after you change your models or run a migration.

Positions, groups and highlights are saved in `eyebeam/map-layout.json` in your
project. Commit that file to share the layout with your team.

## What a scan reports

- Models and the table that each one uses
- Tables with their columns, indexes and foreign keys
- Relationships with their type and the columns they use
- Models without a table, and tables without a model
- Relationships that need a missing column or have no foreign key
- Foreign keys that no relationship uses

Add `--json` to get the full result as JSON.

A scan reads the structure of the database and never the rows in its tables. To
learn the keys of a relationship, it calls the relationship's method on an empty
model. To leave a model out, publish the settings and add it to
`skipped_models`:

```bash
php artisan vendor:publish --tag=eyebeam-config
```

EyeBeam only switches on in the `local` and `testing` environments.

## Run the tests

```bash
composer install
composer test
```

To run them on MySQL, in a database of their own:

```bash
docker compose exec --workdir /eyebeam demo-shop composer install
docker compose exec --workdir /eyebeam --env EYEBEAM_TEST_CONNECTION=mysql demo-shop composer test
```

## Work on the page

The page is built with Vue. Its source is in `frontend/`, and the built files
are in `dist/`, so that projects that use EyeBeam do not need Node.

```bash
npm install
npm test
npm run build
```

Commit `dist/` together with your change. The browser tests use the running demo
shop, and they clear its saved map layout:

```bash
npx playwright install chromium
npm run test:browser
```

## Licence

MIT. See [LICENSE](LICENSE). The built page contains other open source packages,
listed in [dist/third-party-licences.md](dist/third-party-licences.md).
