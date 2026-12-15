# HRMS migration plan

> Filled in by the AI agent (`/1-analyze-java`) and updated after each module. Review it before converting.

## Environment

| Item | Value |
| --- | --- |
| Local PHP version | _fill in (`php -v`)_ |
| Laravel version | _fill in (hrms-laravel/composer.json)_ |
| Production hosting PHP version | _fill in (ask IT / cPanel)_ |
| Database name | _fill in_ |

## Java project structure

_Agent: describe where JSPs, servlets, DAOs, models, utils, filters, CSS/JS and config files live._

## Login, sessions and roles (current Java behaviour)

_Agent: which servlet/filter handles login, which table, password storage/hashing, which session attributes are set, how roles are checked._

## Module status

| # | Module | Status | Notes |
| --- | --- | --- | --- |
| 1 | Foundation / Login | Not started | |
| 2 | Dashboard | Not started | |
| 3 | Attendance | Not started | |
| 4 | Leave | Not started | |
| 5 | KPI | Not started | |
| 6 | Staff Activity Monitoring | Not started | |
| 7 | Reports | Not started | |

Status values: Not started · In progress · Converted · Reviewed · Tested by user

## Module inventory

_Agent: one subsection per module, as below._

### Module: (name)

**Servlets → controllers**

| Java servlet | URL / action | Laravel controller@method | Route name |
| --- | --- | --- | --- |

**DAO / models → Eloquent**

| Java DAO / model | Tables | Laravel model / service |
| --- | --- | --- |

**JSP → Blade**

| JSP | Rendered by | Blade view |
| --- | --- | --- |

**JS / AJAX**

| JS file | Old URL | New route |
| --- | --- | --- |

**Business rules**

- _rule (source file:line)_

## Database tables

| Table | Used by module(s) | Eloquent model |
| --- | --- | --- |

## Risks and issues found

- _Agent: bugs, unsafe SQL, password hashing concerns, libraries without PHP equivalents, etc._

## Open questions for the user

- _Agent: anything ambiguous; don't guess._
