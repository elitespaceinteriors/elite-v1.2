# Manual data migration

## Current status

The export files are deliberately not inspected or transformed. No source worksheet/table/column mapping can be honestly documented yet. No automatic import or restore is part of the application plan.

## Required future procedure

After Phase 3 approval, inspect only the export structures needed for mapping and document source-to-destination columns, types, required fields, foreign-key order, legacy ID preservation, duplicates/nulls, historical versus approved rates, quote/revision/line and PO relationships, financial precision, dates, validation queries, and post-import reconciliation. Use an isolated database, explicit review, recoverable backups, and synthetic examples. Never use customer/pricing rows as development fixtures.

## Import boundary

The owner performs any actual production import manually. Do not execute `export-data.sql`, import `export-data.xlsx`, or create an unattended legacy import path without a separate request.
