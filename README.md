# ISMS: Integrated School Management System

ISMS is a web application for Yangon Adventist Seminary (YASIS), a kindergarten to Grade 12 school in Yangon. It brings the school's records into one place: students and guardians, classes, daily attendance, gradebooks and report cards, results and promotion, fee accounts imported from Sun Accounts, staff attendance and leave, and an audit log of every change.

It was built as the senior project (IT483 and IT484) of the BSc in Information Technology.

## Who it is for

Nine roles, each with its own pages: Admin, Principal, VP Academic, Registrar, Teacher, Treasurer, HR Office, Guardian and Student. Staff work in the system every day. Parents and students see their own results, attendance and fees, on a phone or a computer.

## Stack

- PHP 8.3 and Laravel 12
- MariaDB (MySQL compatible)
- Blade pages with Tailwind CSS and Alpine.js, built with Vite
- Spatie Laravel Permission for the roles
- dompdf for PDFs and Laravel Excel for spreadsheets
- PHPUnit for the tests

## Documentation

| Document | For |
|---|---|
| [User manual](docs/user-manual.md) ([Word copy](docs/user-manual/ISMS_User_Manual.docx)) | Everyone who uses the system, by role. It is also the Help page inside the system. |
| [Operations manual](docs/operations-manual.md) | The administrator: installing, hosting, backups, a new school year, mail, logs, updates |
| [Program documentation](docs/program-documentation.md) | A developer: architecture, modules, routes and permissions, database, the parts that need explaining |
| [Database schema](database/schema.sql) | The table structure, without data |
| [Final report](docs/report/ISMS_Final_Report.md) ([PDF](docs/report/ISMS_Final_Report.pdf), [Word](docs/report/ISMS_Final_Report.docx)) | The IT484 senior project report |
| [Defence presentation](docs/presentation/ISMS_IT484_Defence.pdf) ([PowerPoint](docs/presentation/ISMS_IT484_Defence.pptx)) | The IT484 defence slides |

## Running it locally

You need PHP 8.2 or later, Composer, Node.js and a MariaDB or MySQL server.

```bash
git clone https://github.com/MaC8O/yasis.git isms && cd isms
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
# create an empty database and set DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env
php artisan migrate --seed
php artisan serve
```

Then open http://localhost:8000. `--seed` fills the system with invented demo data and demo accounts, for trying it out only. For an empty system for real use, see "Installing on a local machine" in the [operations manual](docs/operations-manual.md).

Run the tests with `php artisan test` (they use a separate database, `yasis_test`).

## Data and privacy

The repository and the test site hold invented data only. No real student data, passwords or server credentials belong here.
