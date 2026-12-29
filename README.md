# EyeBeam

EyeBeam shows the models and tables of a Laravel project, and how they are
connected.

It is at an early stage. Today it can scan a project from the command line. A
visual map, simulated data, and editing models and relationships come next.

## Requirements

- PHP 8.3 or newer
- Laravel 13

## Try it with the demo shop

You need Docker. From this folder, run:

```bash
docker compose up --build --detach --wait
docker compose exec demo-shop php artisan eyebeam:scan
```

The first command takes a few minutes the first time. It starts MySQL and a
small Laravel shop in `demo-shop/` with sample customers, orders and products.
The shop runs at http://localhost:8000. If that port is taken, put
`DEMO_SHOP_PORT=8080` in front of the first command.

The scan lists 9 models, 10 tables and 20 relationships. It also lists 4 things
to look at, which the demo shop contains on purpose.

To stop the demo shop, run `docker compose down`. Add `--volumes` to delete its
data too.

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

## Licence

MIT. See [LICENSE](LICENSE).
