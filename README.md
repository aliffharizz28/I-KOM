<p align="center">
  <img src="docs/images/banner.png" alt="I-KOM banner with the logos of the eight Special Interest Groups" width="100%">
</p>

<h1 align="center">I-KOM</h1>

<p align="center">
  <b>A web system that runs a university course from student registration to final grade.</b><br>
  <i>Sistem Penilaian dan Pengurusan Kursus Inovasi Digital &amp; Komuniti Digital</i>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white" alt="PHP 8.2">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/MySQL-database-4479A1?logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/GitHub_Actions-deployment-2088FF?logo=githubactions&logoColor=white" alt="GitHub Actions">
</p>

<p align="center">
  <a href="#screenshots">Screenshots</a> ·
  <a href="#engineering-highlights">Engineering highlights</a> ·
  <a href="#architecture">Architecture</a> ·
  <a href="#how-a-grade-is-calculated">Grading</a> ·
  <a href="#data-model">Data model</a> ·
  <a href="#running-it-locally">Run it locally</a>
</p>

---

## Overview

I-KOM is my Final Year Project at the Faculty of Information Science and Technology (FTSM), Universiti Kebangsaan Malaysia.

**The problem.** The Digital Innovation and Digital Community courses are taught through eight Special Interest Groups (SIGs). Each SIG has its own coordinator, students, meetings, assignments and marking rubric, but every student must end up with one comparable mark out of 100.

**The solution.** I-KOM puts registration, assignments, attendance and assessment in one place. Coordinators choose how marks are weighted for their SIG, and the server combines rubric scores, assignment marks and attendance into the final grade.

| Who | What they do in I-KOM |
|---|---|
| **Administrator** (*Pentadbir*) | Opens and activates semesters, assigns SIG coordinators, views SIG reports and exports them as PDF |
| **SIG coordinator** (*Penyelaras SIG*) | Registers students (one by one or by CSV), builds the rubric, publishes assignments, marks work, verifies attendance, exports to Excel |
| **Student** (*Pelajar*) | Submits individual or group work, resubmits, and views released marks and comments |
| **Student leader** (*Majlis Tertinggi*) | A student with extra access to create meetings and record attendance |

## Screenshots

*The interface is in Malay. All names and marks shown are fictional demo data.*

**Marking a student.** The coordinator scores each rubric item, and the total and grade are shown on the page.

![Coordinator marking page with star ratings, a total of 82 out of 100 and grade A](docs/images/coord-grading.png)

| Rubric weights for one SIG | Administrator dashboard |
|---|---|
| ![Rubric page showing criteria and sub-criteria weights](docs/images/coord-rubric.png) | ![Dashboard with student totals and SIG overview](docs/images/admin-dashboard.png) |
| **Student: released marks** | **Student: assignments** |
| ![Student view of Phase 1 marks, 50 out of 60](docs/images/student-marks.png) | ![Student assignment list, submitted and not submitted](docs/images/student-assignments.png) |
| **Student leader: recording attendance** | **Administrator: SIG report** |
| ![Attendance form for a meeting awaiting verification](docs/images/mt-attendance.png) | ![SIG report table with overall marks](docs/images/admin-report.png) |

<details>
<summary>More screenshots</summary>

| Login | Coordinator: student list and mark release |
|---|---|
| ![Login page](docs/images/login.png) | ![Student list with search and mark release control](docs/images/coord-list.png) |

</details>

## Engineering highlights

- **Configurable grading engine.** Each SIG sets its own sub-criteria weights inside seven shared criteria. A mark can come from a rubric score, an assignment or attendance, and saving runs in one database transaction, so a failed save does not leave half a result.
- **Assignments feed the rubric.** Publishing an assignment creates a matching sub-criterion. Once a coordinator gives it a weight, its mark flows into the final grade without being typed again.
- **Semester scoping.** Only one course session is active at a time. Registration, assignments, meetings and marking work against that session, and earlier semesters stay stored.
- **Two-step attendance.** A student leader records attendance and the coordinator verifies it. Only verified meetings count towards marks.
- **Access control.** Route groups are protected by role middleware. Passwords are hashed with bcrypt, login and password reset are rate limited, and uploaded files are kept in private storage behind login.
- **Automatic deployment.** A push to `main` triggers a GitHub Actions workflow that updates the server over SSH, runs migrations and rebuilds the caches.

## Architecture

```mermaid
flowchart TB
    U["Browser"]

    subgraph APP["Laravel 12 application"]
        R["Routes"] --> M["Middleware: login and role check"]
        M --> C["Controllers: course and grading logic"]
        C --> V["Blade views"]
        C --> P["DomPDF reports"]
        C --> E["Eloquent models"]
        C --> Q["Queued email"]
    end

    U -->|request| R
    V -->|HTML| OUT["Response to browser"]
    P -->|PDF| OUT
    E <--> DB[("MySQL")]
    Q --> SMTP["SMTP server"]
    C <--> FS[("Private file storage")]
```

**Deployment**

```mermaid
flowchart LR
    G["Push to main"] --> A["GitHub Actions"] -->|SSH| D["DigitalOcean server"] --> T["Pull, install, migrate, cache"]
```

| Layer | Technology |
|---|---|
| Backend | PHP 8.2, Laravel 12 |
| Frontend | Blade templates, custom CSS, JavaScript, Font Awesome |
| Database | MySQL / MariaDB with Eloquent ORM |
| Documents | DomPDF for PDF reports, Excel-compatible exports |
| Email | Laravel Mail over SMTP, queued |
| Deployment | GitHub Actions to a DigitalOcean server |

## Use cases

```mermaid
%%{init: {"flowchart": {"nodeSpacing": 14, "rankSpacing": 70, "subGraphTitleMargin": {"top": 6, "bottom": 18}, "wrappingWidth": 320}}}%%
flowchart LR
    AD(["Administrator"])
    CO(["SIG coordinator"])
    ST(["Student"])
    MT(["Student leader"])

    subgraph SYS["I-KOM"]
        direction TB
        A1("Manage and activate semesters")
        A2("Assign SIG coordinators")
        A3("View and export SIG reports")
        C1("Register students")
        C2("Build the rubric and weights")
        C3("Publish and mark assignments")
        C4("Verify and export attendance")
        C5("Assess students and release marks")
        S1("Submit individual or group work")
        S2("View released marks")
        L1("Create meetings")
        L2("Record attendance")
    end

    AD --- A1
    AD --- A2
    AD --- A3
    CO --- C1
    CO --- C2
    CO --- C3
    CO --- C4
    CO --- C5
    ST --- S1
    ST --- S2
    MT --- L1
    MT --- L2
    MT -.->|is also a| ST
```

All users log in, and can reset a forgotten password by email.

## How a grade is calculated

Only students registered in the SIG for the active semester can be marked. Every sub-criterion has a weight set by the SIG. The server picks the source of its mark, scales it to that weight, and adds everything up to a total out of 100.

```mermaid
%%{init: {"flowchart": {"nodeSpacing": 30, "rankSpacing": 35, "wrappingWidth": 320}}}%%
flowchart TD
    S["Coordinator saves an assessment"] --> CHK{"Registered in this SIG?"}
    CHK -->|No| X["Rejected"]
    CHK -->|Yes| L["For each weighted sub-criterion"]
    L --> T{"Mark source?"}
    T -->|Attendance| AT["Verified attendance % / 100 × weight"]
    T -->|Matching assignment| AS["Assignment mark / 10 × weight"]
    T -->|Rubric| RB["Points given / maximum points × weight"]
    AT --> SUM["Add up each of the 7 criteria"]
    AS --> SUM
    RB --> SUM
    SUM --> TOT["Total out of 100 and letter grade"]
    TOT --> SAVE[("Save criterion marks and result<br/>in one transaction")]
```

**Worked example** (the student in the screenshots):

| Criterion | Max | How the mark was made | Mark |
|---|:-:|---|:-:|
| Innovative idea and critical thinking | 15 | Rubric 4/5 on three items worth 5 | 12 |
| Project planning | 15 | Rubric 4/5 on three items worth 5 | 12 |
| Project implementation | 20 | Rubric 4 + 4, and 100% attendance worth 10 | 18 |
| Collaboration | 10 | Rubric 4/5 on two items worth 5 | 8 |
| **Phase 1 subtotal** | **60** | **Can be released to students early** | **50** |
| *Bicara Tuntas* (talk) | 10 | Rubric 4/5 on two items worth 5 | 8 |
| Digital innovation project | 20 | Rubric 4 + 4, and assignment 8/10 worth 10 | 16 |
| Documentation | 10 | Rubric 4/5 on two items worth 5 | 8 |
| **Total** | **100** | **Grade A** | **82** |

## From assignment to final mark

```mermaid
sequenceDiagram
    actor CO as SIG coordinator
    participant SYS as I-KOM
    actor ST as Student

    CO->>SYS: Create assignment (individual or group)
    CO->>SYS: Publish
    SYS->>SYS: Create matching sub-criterion
    SYS-->>ST: Email registered students
    ST->>SYS: Upload file and tag group members
    SYS->>SYS: Record the submission for every member
    CO->>SYS: Mark out of 10
    CO->>SYS: Save final assessment
    SYS->>SYS: Apply weights and calculate the grade
    CO->>SYS: Release Phase 1 marks
    ST->>SYS: View marks and comments
```

## Data model

A simplified view of the main tables. Table names are in Malay, as in the code, with the English meaning in brackets.

**People, enrolment and activities**

```mermaid
erDiagram
    PENGGUNA["pengguna (user)"]
    PELAJAR["pelajar (student)"]
    PENYELARAS["penyelarassig (coordinator)"]
    SIG["sig"]
    DAFTAR["pendaftaran_pelajar (enrolment)"]
    KURSUS["kursus (semester)"]
    TUGASAN["tugasan (assignment)"]
    HANTAR["penghantaran (submission)"]
    MEET["perjumpaan (meeting)"]
    HADIR["kehadiran (attendance)"]

    PENGGUNA ||--o| PELAJAR : "is a"
    PENGGUNA ||--o| PENYELARAS : "is a"
    PENYELARAS }o--|| SIG : "leads"
    PELAJAR ||--o{ DAFTAR : "has"
    SIG ||--o{ DAFTAR : "has"
    KURSUS ||--o{ DAFTAR : "has"
    SIG ||--o{ TUGASAN : "sets"
    TUGASAN ||--o{ HANTAR : "receives"
    PELAJAR ||--o{ HANTAR : "submits"
    SIG ||--o{ MEET : "holds"
    MEET ||--o{ HADIR : "records"
    PELAJAR ||--o{ HADIR : "has"
```

**Rubric and results**

```mermaid
erDiagram
    SIG["sig"]
    KRITERIA["kriteria (criterion)"]
    SUB["subkriteria (sub-criterion)"]
    PELAJAR["pelajar (student)"]

    SIG ||--o{ WEIGHT : "sets"
    KRITERIA ||--o{ WEIGHT : "groups"
    SUB ||--o{ WEIGHT : "weighted in"
    KRITERIA ||--o{ NILAI : "scored in"
    PELAJAR ||--o{ NILAI : "receives"
    PELAJAR ||--o{ KEPUTUSAN : "receives"

    WEIGHT["sig_subkriteria (weight per SIG)"] {
        string fld_sig_id FK
        bigint fld_krit_id FK
        bigint fld_sub_id FK
        decimal fld_sub_markah
    }
    NILAI["penilaian (criterion mark)"] {
        string fld_pel_nomat FK
        bigint fld_krit_id FK
        string fld_nilai_markah
        json fld_markah_detail
    }
    KEPUTUSAN["keputusan (final result)"] {
        string fld_pel_nomat FK
        decimal fld_total_markah
        string fld_nilai_gred
        text fld_nilai_komen
    }
```

`tugasan`, `perjumpaan`, `kehadiran`, `penilaian` and `keputusan` also link to `kursus`, so each record belongs to a semester. Student leader positions, rubric descriptions, the course administrator link and Laravel's own tables are left out.

## Running it locally

You need PHP 8.2 or newer, Composer, and MySQL or MariaDB (XAMPP works).

```bash
git clone https://github.com/aliffharizz28/I-KOM.git
cd I-KOM/ikom
composer install
cp .env.example .env
php artisan key:generate
```

Create an empty database named `ikom`, check the `DB_*` values in `.env`, then run:

```bash
php artisan migrate
php artisan serve
```

Open <http://localhost:8000> to see the login page. Emails are written to the log by default. To send them, set the `MAIL_*` values and run `php artisan queue:work`.

> **Note:** a fresh install has no demo accounts, SIGs or criteria. The migrations are also behind the live database in a few places, such as the SIG names and the assignment mark column, so this setup starts the app but does not yet give a full working demo. A complete seeder is on the list below.

## Project structure

```text
I-KOM/
├── .github/workflows/     Deployment workflow
├── docs/images/           README images
└── ikom/                  Laravel application
    ├── app/Http/          Controllers and role middleware
    ├── app/Models/        Eloquent models
    ├── database/          Migrations
    ├── public/css/        Page styles
    ├── resources/views/   Blade templates
    └── routes/web.php     Routes grouped by role
```

## What I learned

- **Role-based architecture.** Using middleware and route groups to separate what each type of user can reach.
- **Relational modelling.** Working with Eloquent relationships across a normalised database, including weights that differ for each SIG.
- **Semester scoping.** Linking enrolment, assignments, attendance and marks to a course session, not only to a student.
- **Weighted scoring.** Combining rubric scores, assignments and attendance into one mark.
- **Files and email.** Handling private uploads and notifying students when an assignment is published.

## Next steps

- [ ] Bring the migrations in line with the live database and add a demo seeder
- [ ] Add automated tests, starting with the grading engine
- [ ] Move permission checks into Laravel policies
- [ ] Keep a history of changes to marks and attendance
- [ ] Add grade distribution and attendance charts

---

<p align="center">
  Developed by <b>Ahmad Aliff Hariz bin Azmi</b> · <a href="https://github.com/aliffharizz28">GitHub</a>
</p>
