# Isolated asset-label demo data

`AssetLabelPrintDemoSeed` adds three clearly marked demo assets, two active label-sheet profiles, and one active roll profile. It requires the migrations that create the built-in Standard dual-code and Compact QR templates. The data is repeatable and only updates rows carrying the seed's ownership markers.

## Safety gates

- Configure a separate disposable database using `DEMO_DB_HOST`, `DEMO_DB_NAME`, `DEMO_DB_USER`, `DEMO_DB_PASSWORD`, and optionally `DEMO_DB_PORT`.
- Use the explicit Phinx `demo` environment. It does not use `DB_*` production settings.
- Set `APP_ENV=development` (or `local`/`testing`), `QIDUS_LOAD_DEMO_DATA=1`, and `QIDUS_DEMO_SEED_ACTION=seed` for seeding. The seed refuses to run without all gates.
- Never point the demo database variables at a production database. These fixtures are fake and include active print profiles.

## Load and test

After creating the isolated database and setting the `DEMO_DB_*` environment variables:

```sh
vendor/bin/phinx migrate -e demo
APP_ENV=development QIDUS_LOAD_DEMO_DATA=1 QIDUS_DEMO_SEED_ACTION=seed \
  vendor/bin/phinx seed:run -e demo -s AssetLabelPrintDemoSeed
```

Run the web app with its normal `DB_*` settings pointing at that same isolated database. The seed does not create users or credentials; log in with an existing user permitted to view Asset records, open an asset whose number begins `DML-`, then use **Label**. The seed includes:

- Standard 100 × 50 mm labels on an A4 sheet;
- Compact 50 × 30 mm labels on an A4 sheet;
- Compact 50 × 30 mm labels on a 50 mm roll;
- Three assets with representative names, descriptions, locations, brands, models, conditions, and serial-number presence/absence.

The print page can generate SVG or PDF and lets you choose copies. Choose 100% print scale. Driver margins, PDF fidelity, and scanner readability still require physical QA.

## Remove the fixtures

```sh
APP_ENV=development QIDUS_LOAD_DEMO_DATA=1 QIDUS_DEMO_SEED_ACTION=cleanup \
  vendor/bin/phinx seed:run -e demo -s AssetLabelPrintDemoSeed
```

Cleanup removes only rows owned by this seed. Demo categories and locations are retained if other records reference them. If demo assets have been used in workflows with foreign-key references, cleanup can fail rather than cascade-delete those records; remove those related test records first.
