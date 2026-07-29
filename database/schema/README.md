# Legacy Import

This project includes a repeatable importer that reads the legacy MySQL database `cinch_local`
and rebuilds it into the Laravel-facing database `cinch_laravel_local`.

One-shot rebuild command:

```powershell
php artisan legacy:rebuild --generate-models
```

Low-level import command:

```powershell
php artisan legacy:import --fresh --map=database/schema/legacy_schema_map.json
```

Recommended rebuild flow:

```powershell
php artisan legacy:generate-migrations
php artisan legacy:import --fresh --map=database/schema/legacy_schema_map.json
```

Generate models:

```powershell
php artisan legacy:generate-models --force
```

Generate schema migrations with real foreign keys where the legacy data allows it:

```powershell
php artisan legacy:generate-migrations
```

What it does:

- Creates or refreshes the target database.
- Recreates the target schema from the generated Laravel migrations before any data is copied.
- Renames legacy `sys_*` tables into Laravel-style snake_case plural table names.
- Removes the legacy `dealer_` namespace from business tables like `vehicles`, `contacts`, `sales`, and `job_cards`.
- Renames primary keys like `dealerId` into `id`.
- Renames common relation columns into `*_id` where the legacy schema clearly implies a relation.
- Imports all rows from the legacy database.
- Validates row counts between source and target tables.
- Normalizes legacy sentinel values such as relation `0 => NULL` and invalid temporal values like `0000-00-00 00:00:00 => NULL`.
- Normalizes retired domain values such as job-card `back order => active` and sale/vehicle `booked => awaiting invoice`.
- Applies orphan cleanup rules before strict foreign keys are added.
- Discards operational rows whose required dealer is `0` or does not exist, and records the deletion in the cleanup report.
- Preserves non-empty legacy password hashes; passwordless users receive an unknown random hash and are marked `password_reset_required`.
- Generates Eloquent models from the final schema map when needed.
- Generates Laravel migrations for the rebuilt schema and a foreign-key report for legacy exceptions.

Notes:

- Source connection comes from `LEGACY_DB_*` in `.env`.
- Target connection comes from the default `DB_*` MySQL settings in `.env`.
- You can override the databases per run with `php artisan legacy:rebuild --source=legacy_db_name --target=new_db_name`.
- The generated mapping report is written to `database/schema/legacy_schema_map.json`.
- The generated foreign-key report is written to `database/schema/legacy_foreign_keys_report.json`.
- The import cleanup report is written to `database/schema/legacy_import_cleanup_report.json`.
- `sys_email_templates` is kept separate as `system_email_templates` to avoid colliding with dealer-facing `email_templates`.
- This importer keeps the legacy column types and defaults as a safe bridge for the rebuild.
- The generated normalization migration also makes specific FK and date columns nullable where the legacy snapshot uses `0` or zero-dates as "no value".
- Orphans are handled case by case: rows are deleted when the child record is meaningless without its parent, and FK columns are nulled when the child row should still be preserved.
- `job_card_work_categories` contains the six global closed-work categories; `job_card_pipelines` contains dealer-owned workflow pipelines.
- The foreign-key report includes `zero_value_rows`, orphan counts, cleanup actions, and temporal zero-date columns that required normalization.
- `opening_times.group_id` and `target_hours.group_id` are treated as logical event-group tokens from the legacy scheduler, not relational foreign keys.
- Only relationships that are structurally incompatible with strict constraints are skipped from the FK migration and listed in the report.
