# ElimuHub Digital Library

Responsive admin workspace for uploading, organizing and managing educational resources
(Primary, O-Level and A-Level) in PHP + MySQL.

## Features

* Upload PDF, DOC, DOCX and PPTX files (up to 50 MB) by drag-and-drop or file browser, with a live progress bar.
* Uploaded files are saved on the server, recorded in MySQL and shown immediately in **Uploaded resources**.
* Search by title, author or subject; filter by level, subject and resource type; paginated results.
* Book covers: PDFs get a cover automatically (first page, created in the browser with pdf.js, so an internet connection is needed). For DOC, DOCX and PPTX, or to replace the automatic cover, upload your own JPG, PNG or WebP image.
* View PDFs in the browser, download any resource, delete with confirmation.
* Server-side validation: field rules, extension, size, real file signature (not just the name), CSRF token.
* Files are stored under random names in `uploads/resources/`, which is blocked from direct web access and served only through `api/download.php`.

## Install in XAMPP

1. Copy the `elimuhub` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open phpMyAdmin and import `database/elimuhub_db.sql` (creates `elimuhub_db`).
4. Check `config/database.php` (default XAMPP: user `root`, empty password).
5. Open `http://localhost/elimuhub/`.

Existing installs: the `cover_filename` column is added to the table automatically on first use (or run `database/migrations/001_add_cover.sql`).

Optional connection test: `php database/test_connection.php`

## Upload size limit

XAMPP's default `upload_max_filesize` is 40M, below the 50 MB limit. The bundled `.htaccess` raises it to 64M.
If uploads of large files still fail with a size message, edit `php.ini` (XAMPP Control Panel → Apache → Config → `PHP (php.ini)`):

    upload_max_filesize = 64M
    post_max_size = 70M

then restart Apache.

## Project structure

    index.php               Student dashboard (start page)
    admin.php               Admin upload and library (login required)
    admin/login/, logout.php Admin session (/elimuhub/admin/login)
    reader.php              Online flip reader for students
    api/upload.php          Validate and store an upload
    api/resources.php       List / search / filter / paginate
    api/download.php        Stream a file (view PDF inline or download)
    api/cover.php           Serve a resource cover image
    api/delete.php          Delete a resource, its file and its cover
    config/                 App constants and database connection
    includes/               Shared helpers, header and footer
    assets/                 CSS and JavaScript
    database/               MySQL schema and connection test
    uploads/resources/      Stored files (no direct access)
    uploads/covers/         Cover images (no direct access)

## Before going public
