# Media Import and Export Tool System

## Included Features

- Admin and employee authentication
- Password hashing with `password_hash()` / `password_verify()`
- Login event handling using JavaScript
- Automatic login date/time logbook
- Logout time recording
- Admin dashboard
- Employee dashboard
- Admin video upload
- Assign videos to employees
- Employee video download
- Download logging
- Employee folder creation
- Completed-file upload
- Activity logging

## Installation

1. Install XAMPP/WAMP/Laragon.
2. Put this folder inside your web server directory, e.g. `htdocs/media_import_export_system`.
3. Start Apache and MySQL.
4. Open phpMyAdmin.
5. Import `database.sql`.
6. Check `db.php` and make sure your MySQL username/password are correct.
7. Open `seed_admin.php` once.
8. Login using:
   - Username: `admin`
   - Password: `admin123`
9. DELETE `seed_admin.php` after creating the admin.

## Employee Accounts

Employee accounts can be inserted into the `users` table using a PHP account-management page later. Passwords must always be generated with `password_hash()`.

## Event Handling Demonstrated

The login page demonstrates:

- `input` event
- `keydown` event
- `submit` event
- `click` behavior through the submit button
- Server-side login event recording

## Important

This is a functional school/project starter system. For production use, add CSRF protection, stricter MIME/file validation, antivirus scanning, pagination, account management, audit controls, and private object/file storage.


## Cloudinary Online Storage

MediaHub now stores newly uploaded videos in Cloudinary instead of saving the permanent video files in the local `uploads/` and `employee_files/` folders. MySQL continues to store the file information, Cloudinary delivery URL in `file_path`, and the Cloudinary `public_id` used for deletion.

### Setup

1. Create a Cloudinary account at https://cloudinary.com/.
2. Open the Cloudinary Dashboard and copy the Cloud Name, API Key, and API Secret.
3. Open `cloudinary_config.php` and replace:
   - `YOUR_CLOUD_NAME`
   - `YOUR_API_KEY`
   - `YOUR_API_SECRET`
4. Keep `cloudinary_config.php` on the server only. Do not put the API Secret in JavaScript or share it publicly.
5. In phpMyAdmin, select the existing `media_import_export` database and import `database_update_cloudinary.sql`. For a brand-new database, the updated `database.sql` already includes the Cloudinary column.
6. Make sure PHP cURL is enabled in `php.ini` (`extension=curl`) and restart Apache.
7. Test an administrator upload, employee completed-video submission, playback, download, and deletion.

### Existing local videos

Existing local files are not moved automatically. After setting the Cloudinary credentials and running the database update, sign in as an administrator and open `migrate_local_files_to_cloudinary.php` once. It uploads old local files referenced by `media_files` and `employee_uploads` and updates their database paths. It does not delete the original local files. Check the migration results and test the videos before removing any old local copies. Delete `migrate_local_files_to_cloudinary.php` from the project after the migration.

### Storage notes

- The Cloudinary API secret stays on the PHP server.
- Cloudinary's standard uploaded-video delivery URLs are accessible to anyone who has the URL. Do not use this default setup for confidential videos without adding authenticated delivery.
- Cloudinary upload size limits depend on the account plan. MediaHub keeps its existing 500 MB application limit, but Cloudinary may enforce a lower limit for the account.
- The existing interface, login, roles, assignments, folders, activity logs, and Activity 3 event handlers are kept.

## Upload multiple videos (administrator)

The administrator upload form now accepts multiple video files in one selection. Select several files (use Ctrl while choosing files on Windows), choose the employee assignment once, and click **Upload Video**. Each video is uploaded separately to Cloudinary and recorded as its own row in `media_files`. If one file fails, the other selected videos can still finish uploading; the result message lists successful and failed files.

For multiple large files in one request, check the PHP settings in `php.ini`:
- `file_uploads = On`
- `max_file_uploads = 20` (or another suitable number)
- `upload_max_filesize = 500M` (per-file PHP limit)
- `post_max_size = 2G` (total size of all selected files in one request; must be larger than the combined selection)
- `max_execution_time = 0`
- `max_input_time = 0`

Restart Apache after changing `php.ini`. The application's own per-file limit is still controlled by `MAX_FILE_SIZE` in `config.php`; this update does not increase that limit.
