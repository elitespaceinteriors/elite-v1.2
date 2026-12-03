# Elite MBOQ — BOQ & Quotations

A private Elite Space Interiors workspace for catalog rates, quotations, and purchase-order records. This repository is a clean redevelopment; `elite-mboq.md` records observed user-facing workflows, not hidden implementation details.

## Current status

Phase 1 planning and the UI/UX contract are being established. The application is not yet an operational Laravel deployment. See [development progress](docs/DEVELOPMENT_PROGRESS.md) and [project requirements](docs/PROJECT_REQUIREMENTS.md).

## Data handling

The root `export-data.xlsx` and `export-data.sql` are explicitly excluded from Git and are not application fixtures. Do not import, execute, edit, publish, or copy their business records into this project. Development data must be synthetic.

## Project documentation

- [UI/UX specification](docs/UI_UX_SPECIFICATION.md)
- [Design system](docs/DESIGN_SYSTEM.md)
- [Project requirements](docs/PROJECT_REQUIREMENTS.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Database schema](docs/DATABASE_SCHEMA.md)
- [Authorization matrix](docs/AUTHORIZATION_MATRIX.md)
- [Business rules](docs/BUSINESS_RULES.md)
- [Decision log](docs/DECISION_LOG.md)
- [Development progress](docs/DEVELOPMENT_PROGRESS.md)
- [Testing report](docs/TESTING_REPORT.md)
- [Deployment](docs/DEPLOYMENT.md)
- [Manual data migration](docs/MANUAL_DATA_MIGRATION.md)

## Local setup

Setup instructions will be finalized with the Laravel foundation. The current machine has PHP 8.4.28 and Node.js 24.21.0; Composer, an available SQL server/client, and required PHP extensions have not yet been configured. No `.env` or database connection to a business system is present.
