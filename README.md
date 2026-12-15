# HRMS PHP Workspace (Java JSP/Servlet → PHP Laravel)

This folder is a ready-made VS Code workspace for converting the HRMS Java project into PHP (Laravel), with an AI agent in VS Code doing the conversion module by module.

```
hrms-php-workspace/
├── AGENTS.md                      ← rules the VS Code AI agent follows automatically
├── CLAUDE.md                      ← same rules, for Claude Code users
├── .github/
│   ├── copilot-instructions.md    ← short pointer for GitHub Copilot
│   └── prompts/                   ← ready prompts you run as /commands in chat
│       ├── 1-analyze-java.prompt.md
│       ├── 2-convert-module.prompt.md
│       └── 3-review-module.prompt.md
├── .vscode/                       ← recommended extensions + settings
├── setup/                         ← install + project creation scripts
├── db/                            ← put your database structure export here
├── docs/MIGRATION_PLAN.md         ← the agent fills this in as it works
├── hrms-java/                     ← PASTE YOUR JAVA PROJECT HERE (read-only reference)
└── hrms-laravel/                  ← created by the setup script (the new PHP app)
```

---

## Step 1 — Put the folder somewhere simple

Unzip to a short path without spaces, for example `C:\Projects\hrms-php-workspace`.

On Windows, if scripts are blocked because they were downloaded, open PowerShell in this folder and run:

```powershell
Get-ChildItem -Recurse | Unblock-File
```

## Step 2 — Install PHP and Composer

You keep using your existing **MySQL + phpMyAdmin** (e.g. XAMPP) for the database. Only PHP and Composer are new.

**Windows** — open PowerShell **as Administrator** in this folder:

```powershell
powershell -ExecutionPolicy Bypass -File .\setup\1-install-php-composer.ps1
```

Match the PHP version to your company hosting. Ask IT or check cPanel → "Select PHP Version". If the server runs PHP 8.3, use:

```powershell
powershell -ExecutionPolicy Bypass -File .\setup\1-install-php-composer.ps1 -PhpVersion 8.3
```

Close and reopen the terminal (and VS Code) afterwards, then check:

```powershell
powershell -ExecutionPolicy Bypass -File .\setup\check-environment.ps1
```

**macOS / Linux:**

```bash
bash setup/setup-mac-linux.sh 8.4
```

> **XAMPP users:** XAMPP has its own older PHP. If `php -v` shows the XAMPP version, remove `C:\xampp\php` from your PATH (or move it below the new PHP entry). XAMPP's MySQL and phpMyAdmin keep working normally.

## Step 3 — Install VS Code extensions

Open this folder in VS Code (**File → Open Folder → hrms-php-workspace**). VS Code will offer to install the recommended extensions. Click **Install All**. Or install them manually:

- PHP Intelephense (`bmewburn.vscode-intelephense-client`)
- Laravel (`laravel.vscode-laravel`)
- PHP Debug (`xdebug.php-debug`)
- DotENV (`mikestead.dotenv`)
- GitHub Copilot Chat (`github.copilot-chat`), or whichever AI agent you use

## Step 4 — Add your Java project

Copy your whole Java HRMS project **into** `hrms-java/`, so that you have, for example:

```
hrms-java/src/main/java/com/.../dao/...
hrms-java/src/main/java/com/.../controller/...
hrms-java/src/main/webapp/*.jsp
hrms-java/src/main/webapp/css/...
```

(Any layout works: NetBeans `web/`, Eclipse `WebContent/`, or Maven `src/main/webapp/`.)

`hrms-java/` is set to **read-only** in VS Code, so neither you nor the agent changes the original by accident.

## Step 5 — Export the database structure

In phpMyAdmin: select your HRMS database → **Export** → **Custom** → under "Output", choose **Structure** only (no data) → **Go**. Save the file as `db/schema.sql`.

Structure only keeps real employee data (names, IC, salaries) out of the AI tool.

## Step 6 — Create the Laravel project

In a normal (non-admin) terminal in this folder:

```powershell
powershell -ExecutionPolicy Bypass -File .\setup\2-create-laravel-project.ps1 -DbName hrms_db -DbUser root -DbPass ""
```

Use your real local database name and credentials. The script:

1. Creates `hrms-laravel/` (the new Laravel app)
2. Points `.env` at your existing MySQL database
3. Switches sessions/cache to files, so it doesn't need to create tables in your database
4. Copies your `css/`, `js/` and image folders from `hrms-java` into `hrms-laravel/public/`
5. Tests the database connection

If your company hosting only has **PHP 8.2**, add `-LaravelVersion 12` (Laravel 13 needs a newer PHP).

Start the app:

```powershell
cd hrms-laravel
php artisan serve
```

Open http://localhost:8000. You should see the Laravel welcome page.

**Optional but recommended — Laravel Boost** gives the AI agent Laravel-specific docs and tools:

```powershell
cd hrms-laravel
composer require laravel/boost --dev
php artisan boost:install
```

## Step 7 — Let the AI agent convert the code

Open the VS Code chat, switch it to **Agent** mode, and run the prompts in order. They appear as slash commands:

1. `/1-analyze-java`: the agent reads `hrms-java/` and `db/schema.sql`, then fills `docs/MIGRATION_PLAN.md` with every servlet, DAO, model, JSP and util, grouped by module. **Review this plan before continuing.**
2. `/2-convert-module`: the agent asks which module to convert (start with **Foundation + Login**, then Attendance, Leave, KPI, Staff Activity). It converts that one module only.
3. `/3-review-module`: the agent double-checks the module it just converted against the Java original (business rules, validations, role checks, SQL).

Then test in the browser, fix issues, and repeat steps 2–3 for the next module.

**Tips for good results**

- **One module per chat.** Start a new chat for each module. Converting the whole project in one prompt overflows the agent's context and it starts guessing.
- **Test before moving on.** Log in, click through every page of the module, and compare against the Java version running side by side.
- **Use git.** Run `git init` in this folder and commit after each module that works, so you can undo a bad AI change.
- **Watch the business logic.** KPI scoring, leave balance and attendance rules are where silent differences hurt most. Ask the agent to list every rule it ported.

## Step 8 — Deploy

See the "Migration order and deployment" section of the migration guide doc, or ask the agent:
"Prepare hrms-laravel for deployment to cPanel shared hosting with PHP X.X."
