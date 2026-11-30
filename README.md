# Sri Lanka Government School Management System

A practical school administration system designed to make day-to-day school management work more organized and easier to handle.

Built with **Laravel, Vue.js, Inertia.js and Tailwind CSS**.

---

## 🌱 Why I Built This Project

This project has a personal story.

I developed the system after receiving a request from the principal of **AM/Rajagalathanna Maha Vidyalaya**, in the **Rajagalathanna area of Uhana, Ampara, Sri Lanka**. The goal was to help the school handle routine administration and management activities through one organized digital system.

As someone who has benefited from Sri Lanka's **free education system**, I wanted to use the software development knowledge and skills I had gained through my education to create something useful for a real community need.

**This project was not created as a product for sale.** It was developed as a voluntary contribution to support the school's administrative work. I also hope the experience and the approach can be useful to other schools that want to simplify similar management activities.

For me, this project is more than a coding exercise: it is a way to apply what I learned to solve a practical problem and give something back through technology.

---

## 🖥️ Application UI Gallery

The screens below are separate previews of key areas of the application. They are based on the actual Vue components and workflows in this repository.

> **Demo-data note:** Names, student index numbers, staff details, counts, grades, marks and timetable entries shown in these preview visuals are fictional examples created for documentation. They are not actual school records. These are source-based UI illustrations, not screenshots captured from a live school deployment.

### 1. Dashboard – School Overview

![School Management System dashboard UI preview](docs/images/school-management-dashboard-preview.svg)

The dashboard brings key school indicators together, including active students, active teachers, classes, recent admissions, student distribution by grade and shortcuts to frequently used modules.

### 2. Student Management – Student Directory

![Student management UI preview](docs/images/student-management-ui.svg)

The student directory provides search and grade/class filtering, current-student and past-pupil views, student profiles, and report options such as class lists, attendance sheets and parent-meeting sheets.

### 3. Teacher Management – Staff Directory

![Teacher management UI preview](docs/images/teacher-management-ui.svg)

The staff directory organizes teacher profiles, employment details, designations, service grades, subjects and contact information. It also includes search and printable staff reports.

### 4. Timetable Management – Weekly Schedule Builder

![Timetable management UI preview](docs/images/timetable-management-ui.svg)

The timetable module allows administrators to select a grade and class, configure subject period allocations, generate class or school-wide timetables, and work with weekly schedule slots. The source includes grade-specific weekly period structures based on Ministry of Education standards.

### 5. Examination Results – O/L Result Analysis

![O/L result analysis UI preview](docs/images/ol-result-analysis-ui.svg)

The result-analysis workflow supports CSV upload, column mapping, subject-code recognition and analysis views. The results interface presents qualification summaries and subject-wise grade distributions, with separate tabs for overview, student results, subject analysis and zonal reporting.

---

## ✨ Main Modules and Capabilities

### Student Management
- Maintain student records and profiles.
- Search and filter students by grade, class and status.
- Separate current students and past pupils.
- Support student leaver processing and soft-delete/restore workflows.
- Generate student-related PDF reports, including class lists, attendance sheets and parent-meeting sheets.

### Teacher and Staff Management
- Maintain teacher profiles and employment details.
- Record designations, service grades and subjects.
- Search staff records and manage active/trashed states.
- Generate configurable staff reports and bulk timetable printouts.

### Timetable and Subject Allocation
- Manage grade/class subject allocations.
- Configure subject period counts.
- Generate timetables for a selected class, a grade or the whole school.
- Apply grade-specific weekly period structures.
- Check teacher unavailability and work with timetable conflict constraints.
- Print individual, grade-level and school-wide timetables.

### Examinations and Results
- Manage examination records.
- Enter and import examination results.
- Upload CSV result sheets for O/L and A/L analysis.
- Map CSV columns and recognize supported subject codes.
- Review student, subject and zonal analysis views.

### School Administration
- Manage academic years and terms.
- Configure school settings and subjects.
- Integrate with Google Sheets for supported data workflows.
- Access database backup and restore functions.

---

## 🧰 Technology Stack

| Area | Technologies |
|---|---|
| Backend | PHP, Laravel |
| Frontend | Vue.js, Inertia.js |
| Styling | Tailwind CSS |
| Database | SQLite (local setup shown below); Laravel database configuration |
| Frontend tooling | Node.js, Vite |
| Additional libraries | Axios, Ziggy, Headless UI, Heroicons |

---

## 📋 Prerequisites

Before running the project, install:

1. **PHP 8.2 or later** and **Composer**.
2. **Node.js (LTS)** and npm.
3. **Git**.
4. A supported local database setup. The instructions below use SQLite.

For Windows, [Laragon](https://laragon.org/download/) is one option for setting up PHP and local development tools.

---

## ⚙️ Installation Guide

### 1. Clone the repository

```bash
git clone https://github.com/lsandun/Sri-Lanka-Government-School-Management-System.git
cd Sri-Lanka-Government-School-Management-System
```

### 2. Install backend dependencies

```bash
composer install
```

### 3. Install frontend dependencies

```bash
npm install
```

### 4. Configure the environment

Windows Command Prompt:

```bat
copy .env.example .env
```

PowerShell:

```powershell
Copy-Item .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

### 5. Set up the local SQLite database

Create an empty database file at `database/database.sqlite`.

PowerShell:

```powershell
New-Item database/database.sqlite -ItemType File
```

Then run migrations and seed the local database:

```bash
php artisan migrate
php artisan db:seed
```

### 6. Run the application

Open two terminals in the project directory.

Terminal 1 – Laravel backend:

```bash
php artisan serve
```

Terminal 2 – Vite frontend:

```bash
npm run dev
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000) in your browser.

---

## 🔐 Local Login Setup

The database seeder creates the initial local account used for development. Check the seeder configuration in your local copy for the account details.

For safety, change any default password before using the application beyond a local development environment. Do not publish real school account credentials or student records.

---

## 🧭 Project Structure

```text
.
├── app/
│   └── Http/Controllers/
├── database/
│   ├── migrations/
│   └── seeders/
├── docs/
│   └── images/
│       ├── school-management-dashboard-preview.svg
│       ├── student-management-ui.svg
│       ├── teacher-management-ui.svg
│       ├── timetable-management-ui.svg
│       └── ol-result-analysis-ui.svg
├── resources/
│   ├── js/
│   │   ├── Components/
│   │   ├── Layouts/
│   │   └── Pages/
│   └── views/
├── routes/
├── public/
├── composer.json
└── package.json
```

---

## 💡 Future Improvements

- Capture real application screenshots using a populated local demo database.
- Add more automated feature and UI tests for important school workflows.
- Continue improving reporting, usability and deployment documentation.
- Prepare a deployment checklist for schools that want to evaluate or adapt the system.

---

## 👨‍💻 Developer

**Lakshan Sandun**  
B.Sc. (Hons) in Computer Science – South Eastern University of Sri Lanka

- [GitHub](https://github.com/lsandun)
- [LinkedIn](https://www.linkedin.com/in/lakshan-sandun/)
- Email: [lsandun119@gmail.com](mailto:lsandun119@gmail.com)

---

*Built to turn software development knowledge into something useful for a real school community.*
