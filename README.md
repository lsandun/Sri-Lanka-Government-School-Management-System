# Sri Lanka Government School Management System

## Application interface preview

![School management dashboard preview](docs/images/school-management-dashboard-preview.svg)

> **Preview note:** This is an illustrative dashboard visual derived from the actual `Dashboard.vue` components (student, teacher, class and admission summaries; grade breakdown; quick actions). Displayed counts are placeholders, not live school data or a captured runtime screenshot.


Welcome to the School Management System! This guide will help you set up and run the project on your computer.

## Prerequisites (Requirements)
Before you begin, make sure you have installed the following software. These are standard tools required for web development.

1.  **Laragon** (Recommended for Windows users)
    *   This installs PHP, MySQL, and other necessary tools easily.
    *   [Download Laragon Here](https://laragon.org/download/)
    *   *Note:* Use PHP version 8.2 or higher.

2.  **Node.js**
    *   Required for the frontend (the visible part of the website).
    *   [Download Node.js Here](https://nodejs.org/en/download/) (Select "LTS" version).

3.  **Git**
    *   Required to download the project.
    *   [Download Git Here](https://git-scm.com/downloads)

---

## Installation Guide (Step-by-Step)

Follow these steps exactly in your terminal (Command Prompt or PowerShell).

### Step 1: Install PHP Dependencies
This downloads the backend libraries.
```bash
composer install
```

### Step 2: Install Frontend Dependencies
This downloads the frontend libraries.
```bash
npm install
```

### Step 3: Configure Environment
We need to create the configuration file.
```bash
copy .env.example .env
```
Now, generate the unique application key:
```bash
php artisan key:generate
```

### Step 4: Setup Database
1.  **Create the Database File:**
    *   Go to the `database` folder inside the project.
    *   Create a NEW empty file named `database.sqlite`.
    *   *(Alternatively, run in terminal: `New-Item database/database.sqlite`)*

2.  **Create Tables (Migrate):**
    ```bash
    php artisan migrate
    ```

3.  **Add Default Data (Seed):**
    *   This creates the default Admin user so you can log in.
    ```bash
    php artisan db:seed
    ```

---

## How to Run (Start the App)
You need to open **two separate terminals** and leave them running.

**Terminal 1 (Backend):**
```bash
php artisan serve
```

**Terminal 2 (Frontend):**
```bash
npm run dev
```

Now, open your browser and go to: `http://127.0.0.1:8000`

---

## Login Credentials (Default User)
Use these details to log in to the system:

*   **Email:** `admin@school.local`
*   **Password:** `password`

---

## Troubleshooting
*   **"Vite manifest not found"**: Make sure `npm run dev` is running.
*   **"Database not found"**: Ensure you created the `database.sqlite` file in the `database` folder.
