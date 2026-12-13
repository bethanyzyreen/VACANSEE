# VACANSEE

VACANSEE is a web-based classroom availability, scheduling, and reservation system. It allows students to view schedules, check room availability, and identify vacant classrooms. It also provides reservation tracking, status updates, and notifications to help prevent scheduling conflicts.

## Tech stack
- PHP 8+ (XAMPP)
- PostgreSQL (PDO `pgsql`)
- Bootstrap 5, Lucide icons

## Roles
| Role | Access |
|---|---|
| Guest | `rooms.php`, `rooms/room_details.php` (view only) |
| `class_rep` | Reservation form, my requests, report cancellation |
| `class_president` | Add/edit class schedule, cancellation reports |
| `admin` | Dashboard, reservation activity, rooms & schedules, records |

Role access is defined in the `$access` map in `shared/auth/user.php`.

## Folder structure
```
VACANSEE/
├── index.php            redirects to account/login.php
├── rooms.php            room list (entry point, includes rooms/room_list.php)
├── seed_schedule.php    seeds schedules (localhost only)
├── account/             login, logout, signup, change_password, notifications
├── admin/               admin pages
├── class_rep/           class representative pages
├── class_president/     class president pages
├── rooms/               room_list.php, room_details.php
├── shared/
│   ├── auth/            user.php (session, role check)
│   ├── core/            db.php, helpers.php, paths.php
│   ├── data/            rooms.php, courses.php
│   ├── layout/          head.php, sidebar.php, scripts.php
│   ├── rooms/           room_card.php
│   └── ui/              select_field.php
└── assets/              css, js, img
```

## Setup
1. Put the project in `xampp/htdocs/` and start Apache.
2. Install and start PostgreSQL, then create a database named `VACANSEE`.
3. Import the database schema and data.
4. Edit the credentials in `shared/core/db.php` (host, port, dbname, user, password).
5. Open `http://localhost/<folder>/` in the browser.
