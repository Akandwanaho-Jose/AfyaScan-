# AfyaScan AI

AfyaScan AI is a web-based tuberculosis screening workflow for managing sputum microscopy records, slide images, AI-assisted bacilli detection outputs, laboratory review, and operational reporting. It was built around the practical needs of a community TB screening environment: traceable specimens, accountable review decisions, and a clear separation between AI support and human laboratory approval.

The system is not presented as an autonomous diagnostic device. AfyaScan AI supports screening and prioritisation; final interpretation remains with trained laboratory personnel.

## What the System Does

- Registers patients, specimens, and microscopy slide records.
- Stores microscopy field images and links them to specimen records.
- Runs AI-assisted screening against uploaded slide images.
- Records detection confidence, bacilli counts, grades, annotated images, and model metadata.
- Supports laboratory review decisions: accept AI output, correct AI output, or reject it.
- Maintains dashboards for recent screening activity, pending review, reporting, and quality monitoring.
- Provides administrative user management with role-based access.
- Supports password reset by email through configurable SMTP settings.
- Includes architecture and workflow diagrams for documentation and submission review.

## Core Workflow

1. A user signs in through the secured AfyaScan AI workspace.
2. The patient is registered or located in the patient registry.
3. A specimen or slide is created and linked to that patient.
4. Microscopy images are uploaded for the specimen.
5. AI-assisted screening is run on the image.
6. The system stores the AI result, annotated output, confidence information, and metadata.
7. A laboratory reviewer approves, corrects, or rejects the AI output.
8. Reviewed results appear in reports, dashboards, and monitoring views.

## Technology Stack

- PHP 8+ with `mysqli`
- MySQL or MariaDB
- Apache/XAMPP for local deployment
- HTML, CSS, JavaScript, Bootstrap, and Font Awesome
- Python runtime scripts for AI inference integration
- SMTP email support for password reset

## Repository Layout

```text
assets/                 CSS, JavaScript, and interface imagery
config/                 Database, session, and mail configuration
includes/               Shared helpers, permissions, navigation, and mail utilities
modules/
  admin/                Administration and user management
  ai_analysis/          AI screening queue, run, review, and result views
  authentication/       Login, logout, forgot password, and reset password
  dashboard/            Operational overview
  images/               Image upload, listing, viewing, and deletion
  labelling/            Image labelling and dataset export utilities
  microscopy/           Microscopy result workflow screens
  patients/             Patient registry
  reports/              Screening and operational reports
  slides/               Specimen and slide records
ai_runtime/python/      Python inference entry points
ai_runtime/models/      Local model weights folder, excluded from Git
exports/architecture/   Editable system architecture and workflow diagrams
uploads/                Runtime uploads, excluded from Git except folder placeholders
tb_ai_platform.sql      Database schema and safe seed data
```

## Configuration

The public repository does not include local credentials, SMTP keys, uploaded microscopy images, generated reports, or model weight files.

### Database

Copy the example file and adjust it for your local environment:

```text
config/database.local.example.php -> config/database.local.php
```

For a standard XAMPP setup, create the database:

```sql
CREATE DATABASE tb_ai_platform CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
```

Then import:

```text
tb_ai_platform.sql
```

The schema includes one local administrator seed account:

```text
Username: admin
Password: password
```

Change this password immediately after installation.

### Mail

Password reset emails use SMTP when configured. Copy:

```text
config/mail.local.example.php -> config/mail.local.php
```

Add the SMTP host, username, SMTP key, sender email, and sender name in the local file. `config/mail.local.php` is intentionally ignored by Git.

### AI Runtime

Python inference scripts are included under `ai_runtime/python/`. Model weights are deployment artifacts and should be placed locally under:

```text
ai_runtime/models/
```

The repository excludes `.pt` model files so that large binaries and private model artifacts are not published unintentionally.

## Local Setup

1. Place the project in your web root, for example:

```text
C:\xampp\htdocs\AI_TB
```

2. Start Apache and MySQL from XAMPP.
3. Create and import the database using `tb_ai_platform.sql`.
4. Create `config/database.local.php` from the example file.
5. Optional: create `config/mail.local.php` from the example file to enable password reset emails.
6. Open:

```text
http://localhost/AI_TB/
```

The application currently uses `/AI_TB/` in web paths. Keep that folder name or update the base paths consistently before deployment under a different name.

## Security and Data Handling

- Passwords are stored using PHP password hashing.
- Sessions are managed server-side with inactivity timeout controls.
- Access is controlled by user role and module permissions.
- Password reset links are token-based, time-limited, and single-use.
- The SQL file has been cleaned for public review and does not include patient records, uploaded microscopy images, audit history, SMTP credentials, or local secrets.
- Runtime uploads, generated AI reports, and local model weights are excluded from source control.

## Documentation Assets

Architecture materials are included in:

```text
exports/architecture/
```

The SVG files can be opened in Adobe Illustrator, Inkscape, or a browser. The DOT files can be regenerated with Graphviz if layout changes are needed.

## Current Scope

AfyaScan AI is a submission-ready demonstration system for a supervised TB screening workflow. It is designed to show the operational architecture, review process, and human-in-the-loop AI support pattern. Before use in a production clinical environment, the system should undergo formal validation, security hardening, deployment review, and regulatory assessment.
