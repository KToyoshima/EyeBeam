# EyeBeam

EyeBeam shows the models and tables of a Laravel project, and how they are
connected.

![The map of a small shop, with its tables and the lines between them](docs/map.png)

- See every model, table and relationship on one map
- Find the places where your code and your database do not match
- Run sample data through your real models, away from your own data
- Draft models, fields and relationships, then write them to your code
- Let AI tools do the same through MCP, with your approval

EyeBeam is new, so expect changes between versions. They are listed in
[CHANGELOG.md](CHANGELOG.md).

## Install it in your project

You need PHP 8.3 or newer, Laravel 12 or 13, and Composer. In the folder of your
project, run:

```bash
composer require ktoyoshima/eyebeam --dev
```

Start your project as you always do, for example with `php artisan serve`, and
add `/eyebeam` to its address: http://localhost:8000/eyebeam. If your project
runs in Docker, run the command in its container.

EyeBeam only switches on in the `local` and `testing` environments. It saves what
you make in a folder called `eyebeam` in your project, which you can commit to
share it with your team. Commit your work before you let EyeBeam write code, so
that you can always go back.

### If something is missing

- **The page says 404.** Check that `.env` has `APP_ENV=local`. Then run
  `php artisan optimize:clear`, because Laravel may remember older routes.
- **Models are missing.** EyeBeam looks in `app/Models`. For other folders, run
  `php artisan vendor:publish --tag=eyebeam-config` and add them to
  `model_folders` in `config/eyebeam.php`.
- **A simulation cannot create its database.** EyeBeam shows the commands that
  give your database user this permission.

### Update or remove it

```bash
composer update ktoyoshima/eyebeam
composer remove ktoyoshima/eyebeam --dev
```

The code that EyeBeam wrote does not need EyeBeam, so it stays and keeps
working. After removing the package, you can delete the `eyebeam` folder and
`config/eyebeam.php`.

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

## Simulate

Choose **Simulate** to run sample data through your real models and watch it on
the map. EyeBeam suggests a first scenario. In the demo shop, it shows that
deleting a customer leaves their reviews behind.

A scenario is a list of steps:

- **Create** records, with related records if you like
- **Attach** records through a pivot table
- **Load** records with their relationships
- **Delete** the first record or all of them

Each step can have expectations, such as a number of rows, no records left
behind, or the database refusing the step. Records are made by your model
factories. A model without a factory gets values that fit its columns.

Scenarios are saved in `eyebeam/scenarios.json`. You can run one in the terminal
too:

```bash
php artisan eyebeam:simulate "Delete one customer"
```

### What a simulation can touch

- It runs in databases of its own, built from your migrations and emptied before
  every run. They are named after yours, with `_eyebeam_simulation` at the end.
  On MySQL, your database user needs permission to create one. If it has none,
  EyeBeam shows the commands to run.
- EyeBeam stops a simulation that opens any other database.
- Emails, notifications, queued jobs and web requests made through Laravel are
  listed and not sent. Files and cache entries are kept apart.
- Code that contacts a service without Laravel's tools cannot be held back.

Simulations work with MySQL, MariaDB and SQLite. MariaDB is not covered by the
automatic tests yet.

## Draft changes

Try a change before you make it. Drafts are saved in `eyebeam/drafts.json`, so
you can commit them for your team. Your code and your database stay as they are.

- **Add model** drafts a model with its table and fields.
- Select a table, then choose **Add fields** or **Add relationship**.
- To draw a relationship, point at a table, then drag the round handle at its
  bottom edge to another table. EyeBeam fills in the names that Laravel expects,
  and you can change each of them.
- Drafts have a dashed border or a purple line. Find them all under **Drafts**
  in the list on the left, where you can also change or discard them.

EyeBeam checks each draft against your project, for example for a table or a
method that already exists. Simulations include every draft, so you can test a
new relationship with sample data first.

## Write changes to your code

EyeBeam edits the real files of your project. Your code and your database change
in two steps, and you approve each of them.

1. Choose **Write to code** under your drafts. You see every line that will
   change: a new model with its factory, the migrations, and what is added to
   models and factories that you already have. Nothing else in those files
   changes.
2. Choose **Update database**. EyeBeam first tries your new migrations in the
   simulation database and shows their SQL. Then it runs them on the database
   that your project uses, as `php artisan migrate` does.

The changes appear in Git like any other edit, so you can review or undo them
there. If a file changed after you opened the preview, nothing is written.

To undo what you tried in the demo shop, run this in the EyeBeam folder:

```
docker compose exec demo-shop php artisan migrate:rollback
git restore demo-shop && git clean -fd demo-shop/app demo-shop/database
```

To skip the first preview, select **Write changes immediately**. EyeBeam then
writes your drafts each time you save one. Your browser remembers this choice,
and the database still waits for you.

## Connect an AI tool

EyeBeam has an MCP server, so AI tools that support MCP can read your map, draft
changes and test them. Your AI tool starts the server itself. Add this to its MCP
settings, and let it run in the folder of your project:

```json
{
    "mcpServers": {
        "eyebeam": {
            "command": "php",
            "args": ["artisan", "mcp:start", "eyebeam"]
        }
    }
}
```

If your project runs in Docker, start the server there. For the demo shop:

```json
{
    "mcpServers": {
        "eyebeam": {
            "command": "docker",
            "args": ["compose", "exec", "-T", "demo-shop", "php", "artisan", "mcp:start", "eyebeam"]
        }
    }
}
```

Then ask for something like "Draft suppliers for our products, and test what
happens when a supplier is deleted".

| An AI tool can | What it changes |
| --- | --- |
| Read tables, fields, models and relationships, and find mismatches | Nothing |
| Draft models, fields and relationships | Only the drafts |
| Save and run scenarios | Only the scenarios and the simulation databases |
| Ask to write the drafts to your code, or to update your database | Nothing, until you approve it on the page |

- The map shows new drafts of an AI tool within a few seconds, marked **AI**.
- A request appears at the top of the page. Choose **Look at the changes** to see
  every line first, or **Decline**. The MCP server has no way to approve.
- **Write changes immediately** does not count for drafts of an AI tool.
- An AI tool cannot replace or discard what you drafted.
- EyeBeam gives it the structure of your database and the sample records of
  simulations, and never the rows in your own tables.

This is about what an AI tool does through EyeBeam. One that can also edit files
or run commands on your computer can still do that without EyeBeam.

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
shop, and they clear its saved map layout and scenarios:

```bash
npx playwright install chromium
npm run test:browser
```

## Licence

MIT. See [LICENSE](LICENSE). The built page contains other open source packages,
listed in [dist/third-party-licences.md](dist/third-party-licences.md).
