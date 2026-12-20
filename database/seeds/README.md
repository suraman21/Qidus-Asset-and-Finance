# Asset-label demo data

`AssetLabelPrintDemoSeed` adds three demo assets, two active sheet profiles, and one active roll profile. It uses the Standard dual-code and Compact QR templates installed by the migrations. The records are clearly marked, repeatable, and only reruns update rows owned by this seed.

## Use the existing development database

The Phinx `development` environment uses the application's normal `DB_*` environment values, falling back to ignored `config/local.php`. That lets you test in the database already configured for local development. Before running the seed, confirm that `APP_ENV` in the active configuration is `development`, `local`, or `testing` and that `DB_*` points to your development database—not production.

Migrate that same configured development database if needed:

```sh
vendor/bin/phinx migrate -e development
APP_ENV=development QIDUS_LOAD_DEMO_DATA=1 QIDUS_DEMO_SEED_ACTION=seed \
  vendor/bin/phinx seed:run -e development -s AssetLabelPrintDemoSeed
```

The seed refuses to run without the Phinx `development` environment (or the optional `demo` environment), an explicit non-production `APP_ENV`, `QIDUS_LOAD_DEMO_DATA=1`, and an explicit `QIDUS_DEMO_SEED_ACTION=seed|cleanup`. When you override `APP_ENV` for Phinx, it still reads the DB connection from `config/local.php` unless `DB_*` environment variables override it, so verify that configured database is your development database before running migrations or seeds.

The seed does not create users or credentials. Log in using an existing user permitted to view Assets, open an asset whose number begins `DML-`, then select **Label**. Fixtures include:

- Standard 100 × 50 mm labels on an A4 sheet;
- Compact 50 × 30 mm labels on an A4 sheet;
- Compact 50 × 30 mm labels on a 50 mm roll;
- Laptop, Projector, and Microscope examples, with varied descriptions and serial-number presence.

The label flow offers SVG and PDF output and an explicit copy count. Use 100% print scale. PDF/vector fidelity, driver margins, barcode scanner readability, and physical printer behavior still require QA.

## Optional isolated demo database

To avoid touching the existing development database, set `DEMO_DB_HOST`, `DEMO_DB_NAME`, `DEMO_DB_USER`, `DEMO_DB_PASSWORD`, and optionally `DEMO_DB_PORT`, then use `-e demo` for both commands. This target is separate from `DB_*` production settings.

## Remove the fixtures

Run against the same Phinx environment used to seed them:

```sh
APP_ENV=development QIDUS_LOAD_DEMO_DATA=1 QIDUS_DEMO_SEED_ACTION=cleanup \
  vendor/bin/phinx seed:run -e development -s AssetLabelPrintDemoSeed
```

Cleanup removes only rows marked as seed-owned. Demo categories and locations are retained when other records reference them. If the demo assets have been used in workflows with restrictive foreign keys, cleanup rolls back instead of cascading into those records; remove related test records first.
