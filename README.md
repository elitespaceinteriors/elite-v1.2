# Elite MBOQ — BOQ & Quotations

A private Elite Space Interiors workspace for catalog rates, quotations, and purchase-order records. This is a clean redevelopment; `elite-mboq.md` records observed user-facing workflows, not hidden implementation details.

## Current status

Phase 1 foundation, UI/UX prototypes, Entra OIDC flow, and authorization foundation are implemented. Automated checks pass. Browser verification is blocked because the local PHP server process cannot load its SQLite driver. This is not a production deployment. See [development progress](docs/DEVELOPMENT_PROGRESS.md) and [project requirements](docs/PROJECT_REQUIREMENTS.md).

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
- [Authentication setup](docs/AUTHENTICATION.md)
- [Manual data migration](docs/MANUAL_DATA_MIGRATION.md)

## Local setup

Install dependencies with `composer install` and `npm install`, build assets with `npm run build`, configure `.env`, then migrate and run the Laravel development server. See [authentication setup](docs/AUTHENTICATION.md) for local flags and Entra configuration. Use synthetic data only in Phase 1.
