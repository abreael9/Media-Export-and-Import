<?php
require_once "config.php";
require_admin();

/* ---------------------------------------------------------
   SUMMARY COUNTS
--------------------------------------------------------- */
$totalEmployees = (int)$conn->query("SELECT COUNT(*) c FROM users WHERE role='employee' AND status='active'")->fetch_assoc()["c"];
$totalVideos = (int)$conn->query("SELECT COUNT(*) c FROM media_files")->fetch_assoc()["c"];
$totalCompleted = (int)$conn->query("SELECT COUNT(*) c FROM employee_uploads WHERE status='submitted'")->fetch_assoc()["c"];
$todayLogins = (int)$conn->query("SELECT COUNT(*) c FROM login_logs WHERE login_date=CURDATE()")->fetch_assoc()["c"];

/* ---------------------------------------------------------
   DATA FOR CLICKABLE CARD DETAILS
--------------------------------------------------------- */
$employees = $conn->query(
    "SELECT
        u.id, u.full_name, u.username, u.status, u.created_at,
        (SELECT COUNT(*) FROM media_files m WHERE m.assigned_to=u.id) AS assigned_media,
        (SELECT COUNT(*) FROM employee_uploads eu WHERE eu.employee_id=u.id AND eu.status='submitted') AS submissions,
        (SELECT MAX(CONCAT(l.login_date,' ',l.login_time)) FROM login_logs l WHERE l.user_id=u.id) AS last_login
     FROM users u
     WHERE u.role='employee'
     ORDER BY u.full_name"
);

$mediaFiles = $conn->query(
    "SELECT
        m.id, m.file_name, m.file_type, m.file_size, m.media_type,
        m.status, m.uploaded_at,
        uploader.full_name AS uploader_name,
        COALESCE(assignee.full_name,'Available to all') AS assigned_name,
        (SELECT COUNT(*) FROM download_logs d WHERE d.media_id=m.id) AS download_count
     FROM media_files m
     JOIN users uploader ON uploader.id=m.uploaded_by
     LEFT JOIN users assignee ON assignee.id=m.assigned_to
     ORDER BY m.id DESC"
);

$completedFiles = $conn->query(
    "SELECT
        eu.id, eu.file_name, eu.file_path, eu.file_type, eu.file_size, eu.status, eu.uploaded_at,
        u.full_name AS employee_name,
        f.folder_name,
        m.file_name AS original_file
     FROM employee_uploads eu
     JOIN users u ON u.id=eu.employee_id
     LEFT JOIN employee_folders f ON f.id=eu.folder_id
     LEFT JOIN media_files m ON m.id=eu.original_media_id
     WHERE eu.status='submitted'
     ORDER BY eu.id DESC"
);

$todayLoginDetails = $conn->query(
    "SELECT
        l.id, l.login_date, l.login_time, l.logout_time, l.ip_address,
        u.full_name, u.username, u.role
     FROM login_logs l
     JOIN users u ON u.id=l.user_id
     WHERE l.login_date=CURDATE()
     ORDER BY l.login_time DESC"
);

/* Existing dashboard tables */
$usersForUpload = $conn->query("SELECT id, full_name, username FROM users WHERE role='employee' AND status='active' ORDER BY full_name");

$logs = $conn->query(
    "SELECT l.login_date,l.login_time,l.logout_time,u.full_name,u.username
     FROM login_logs l JOIN users u ON u.id=l.user_id
     ORDER BY l.id DESC LIMIT 20"
);

$dashboardMedia = $conn->query(
    "SELECT m.id, m.file_name, m.file_size, m.status, m.uploaded_at,
            COALESCE(u.full_name,'Available to all') AS assigned_name
     FROM media_files m
     LEFT JOIN users u ON u.id=m.assigned_to
     ORDER BY m.id DESC LIMIT 4"
);

$dashboardLogins = $conn->query(
    "SELECT l.login_time, l.logout_time, u.full_name
     FROM login_logs l
     JOIN users u ON u.id=l.user_id
     WHERE l.login_date=CURDATE()
     ORDER BY l.login_time DESC LIMIT 5"
);

$videos = $conn->query(
    "SELECT m.*, u.full_name assigned_name
     FROM media_files m
     LEFT JOIN users u ON u.id=m.assigned_to
     ORDER BY m.id DESC LIMIT 20"
);

function format_file_size($bytes) {
    $bytes = (int)$bytes;
    if ($bytes <= 0) return '—';
    $units = ['B','KB','MB','GB','TB'];
    $i = min((int)floor(log($bytes, 1024)), count($units)-1);
    return round($bytes / pow(1024, $i), 1) . ' ' . $units[$i];
}

/*
 * Convert a database file path into a browser-accessible relative URL.
 * This also fixes older records that may contain a Windows filesystem path
 * such as C:\xampp\htdocs\Media Import and Export\uploads\video.mp4.
 */
function media_browser_url($path) {
    $path = trim((string)$path);
    if ($path === '') return '';

    $normalized = str_replace('\\', '/', $path);
    $filename = basename($normalized);

    if (preg_match('#^https?://#i', $normalized)) {
        return $normalized;
    }

    if (stripos($normalized, '/uploads/') !== false) {
        return 'uploads/' . $filename;
    }

    if (stripos($normalized, 'uploads/') === 0) {
        return $normalized;
    }

    return 'uploads/' . $filename;
}

/*
 * Convert an employee submission path into a browser URL.
 * Employee completed files are stored under employee_files/...,
 * while older records may contain Windows-style slashes.
 */
function completed_browser_url($path) {
    $path = trim((string)$path);
    if ($path === '') return '';

    $normalized = str_replace('\\', '/', $path);

    if (preg_match('#^https?://#i', $normalized)) {
        return $normalized;
    }

    /* Strip a local project filesystem prefix if an older record has one. */
    $marker = '/employee_files/';
    $pos = stripos($normalized, $marker);
    if ($pos !== false) {
        return 'employee_files/' . ltrim(substr($normalized, $pos + strlen($marker)), '/');
    }

    if (stripos($normalized, 'employee_files/') === 0) {
        return $normalized;
    }

    return ltrim($normalized, '/');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Media Import & Export</title>
    <link rel="stylesheet" href="style.css">

    <style>
        /* Friendly MediaHub dashboard styling — matches the login page font */
        :root{
            --blue-dark:#17388f;
            --blue:#2f5bd3;
            --blue-bright:#416ee8;
            --blue-soft:#edf3ff;
            --text:#17233d;
            --muted:#69758b;
            --border:#dce3ef;
            --white:#fff;
            --green:#20a56f;
            --page:#f5f8fd;
        }

        *{box-sizing:border-box}
        body{
            margin:0;
            min-height:100vh;
            background:var(--page);
            color:var(--text);
            font-family:"Segoe UI",Inter,Arial,sans-serif;
            font-size:14px;
            line-height:1.5;
        }
        button,input,select{font:inherit}

        .upload-alert{
            display:flex;align-items:center;gap:12px;margin-bottom:20px;padding:14px 16px;
            border-radius:12px;border:1px solid;box-shadow:0 4px 14px rgba(22,45,95,.06);font-size:13px;font-weight:600;
        }
        .upload-alert.success{background:#ecfbf3;border-color:#bcebd2;color:#177b52}
        .upload-alert.error{background:#fff2f2;border-color:#ffd2d2;color:#a53f3f}
        .upload-alert-icon{width:28px;height:28px;display:grid;place-items:center;border-radius:50%;background:rgba(255,255,255,.7);font-weight:800;flex:none}
        .upload-alert-close{margin-left:auto;border:0;background:transparent;color:inherit;font-size:21px;cursor:pointer;line-height:1}

        .nav{
            background:linear-gradient(135deg,var(--blue-dark),var(--blue));
            color:#fff;
            padding:16px 30px;
            min-height:64px;
            display:flex;
            justify-content:space-between;
            align-items:center;
            box-shadow:0 4px 18px rgba(23,56,143,.16);
        }
        .nav strong{font-size:16px;font-weight:700;letter-spacing:.1px}
        .nav div{font-size:13px}
        .nav a{color:#fff;text-decoration:none;font-weight:600}
        .nav a:hover{text-decoration:underline}

        .container{max-width:1180px;margin:0 auto;padding:32px 24px 45px}
        .dashboard-heading{margin-bottom:24px}
        .dashboard-heading h1{margin:0;font-size:28px;line-height:1.25;font-weight:700;letter-spacing:-.3px}
        .dashboard-heading p{margin:7px 0 0;color:var(--muted);font-size:14px}

        .summary-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px}
        .summary-card{
            position:relative;
            border:1px solid var(--border);
            background:var(--white);
            border-radius:16px;
            padding:20px;
            cursor:pointer;
            box-shadow:0 5px 18px rgba(22,45,95,.07);
            transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease;
            overflow:hidden;
        }
        .summary-card:hover{transform:translateY(-3px);box-shadow:0 12px 28px rgba(22,45,95,.13);border-color:#c4d2f3}
        .summary-card:focus{outline:3px solid rgba(47,91,211,.18);outline-offset:2px}
        .summary-icon{width:44px;height:44px;display:grid;place-items:center;border-radius:12px;background:var(--blue-soft);color:var(--blue);font-size:20px;margin-bottom:15px}
        .summary-card:nth-child(2) .summary-icon{background:#eef8ff;color:#1976b9}
        .summary-card:nth-child(3) .summary-icon{background:#ecfbf3;color:#1a9360}
        .summary-card:nth-child(4) .summary-icon{background:#fff7e9;color:#c77b00}
        .summary-label{font-size:13px;color:#66728a;font-weight:600}
        .summary-number{font-size:32px;font-weight:750;line-height:1.15;margin-top:4px;color:#14213d}
        .summary-action{font-size:12px;color:#5270bf;margin-top:10px;font-weight:600}
        .summary-card:after{content:'›';position:absolute;right:18px;bottom:15px;font-size:25px;color:#b5c0d4}

        .card{
            border:1px solid var(--border);
            border-radius:16px;
            box-shadow:0 5px 18px rgba(22,45,95,.06);
            padding:22px;
            margin-bottom:20px;
            background:#fff;
        }
        .card h2{font-size:20px;line-height:1.3;margin:0 0 18px;font-weight:700;color:var(--text)}
        .form-grid{display:grid;grid-template-columns:1.5fr .8fr auto;gap:14px;align-items:end}
        .form-grid .field{min-width:0}
        .form-grid .btn{height:43px;margin-bottom:14px}

        label{display:block;font-size:13px;font-weight:650;color:#34415a;margin-bottom:7px}
        input[type="text"],input[type="password"],input[type="file"],select{
            width:100%;
            min-height:43px;
            padding:10px 12px;
            border:1px solid var(--border);
            border-radius:9px;
            background:#fff;
            color:var(--text);
            outline:none;
            transition:border-color .2s,box-shadow .2s;
        }
        input:focus,select:focus{border-color:#7f9bea;box-shadow:0 0 0 3px rgba(47,91,211,.10)}

        .btn{border:0;background:linear-gradient(135deg,var(--blue),var(--blue-bright));color:#fff;border-radius:9px;padding:10px 16px;font-weight:700;cursor:pointer;box-shadow:0 5px 12px rgba(47,91,211,.18);transition:.2s}
        .btn:hover{background:linear-gradient(135deg,#274fbf,#355fd5);transform:translateY(-1px)}
        .btn.success{background:var(--green)}
        .btn-danger{border:0;background:#fff0f0;color:#b43d4b;border:1px solid #ffd2d8;border-radius:8px;padding:7px 10px;font-size:11px;font-weight:700;cursor:pointer;transition:.2s;white-space:nowrap}.btn-danger:hover{background:#ffe2e6;border-color:#ffbfc8;color:#9d2636}.delete-form{display:inline;margin:0}.action-cell{white-space:nowrap}

        table{width:100%;border-collapse:collapse;font-size:13px}
        th,td{padding:13px 11px;border-bottom:1px solid #edf0f5;text-align:left}
        th{font-size:11px;text-transform:uppercase;letter-spacing:.45px;color:#66728a;background:#f8faff;font-weight:700}
        td{color:#35425a}
        tbody tr:hover{background:#fbfcff}
        .table-wrap{overflow-x:auto;border:1px solid #edf0f5;border-radius:10px}
        .table-wrap table{min-width:720px}
        .badge{display:inline-block;padding:5px 10px;border-radius:20px;background:#edf1f7;color:#526078;font-size:11px;font-weight:700}
        .badge.green{background:#e8f8ef;color:#168253}.badge.blue{background:#eaf0ff;color:#2f5bd3}.badge.orange{background:#fff4df;color:#b86c00}
        .empty{padding:26px;text-align:center;color:#8a94a6;font-size:13px}
        .upload-help{margin:10px 0 0;color:#7c8799;font-size:12px}


        /* Media library grid — inspired by the user's file-browser reference */
        .media-library{
            display:grid;
            grid-template-columns:repeat(3,minmax(0,1fr));
            gap:18px;
        }
        .media-item{
            min-width:0;
            border:1px solid #e1e6ef;
            border-radius:12px;
            background:#fff;
            overflow:hidden;
            transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease;
        }
        .media-item:hover{
            transform:translateY(-2px);
            border-color:#bfd0f4;
            box-shadow:0 10px 24px rgba(22,45,95,.10);
        }
        .media-preview{
            position:relative;
            height:145px;
            background:#eef2f7;
            overflow:hidden;
        }
        .media-preview video{
            width:100%;
            height:100%;
            display:block;
            object-fit:cover;
            background:#dfe5ee;
        }
        .media-play{
            position:absolute;
            left:50%;
            top:50%;
            transform:translate(-50%,-50%);
            width:42px;
            height:42px;
            border-radius:50%;
            display:grid;
            place-items:center;
            background:rgba(23,56,143,.88);
            color:#fff;
            font-size:17px;
            box-shadow:0 5px 16px rgba(0,0,0,.18);
            pointer-events:none;
        }
        .media-type-badge{
            position:absolute;
            left:10px;
            top:10px;
            padding:4px 8px;
            border-radius:6px;
            background:rgba(255,255,255,.94);
            color:#34415a;
            font-size:10px;
            font-weight:800;
            text-transform:uppercase;
            box-shadow:0 2px 8px rgba(0,0,0,.08);
        }
        .media-item-body{
            padding:12px 13px 13px;
        }
        .media-name{
            color:#17233d;
            font-size:13px;
            line-height:1.35;
            font-weight:700;
            white-space:nowrap;
            overflow:hidden;
            text-overflow:ellipsis;
        }
        .media-meta{
            display:flex;
            justify-content:space-between;
            gap:8px;
            margin-top:6px;
            color:#69758b;
            font-size:11px;
        }
        .media-assigned{
            margin-top:8px;
            color:#7b879a;
            font-size:10px;
            white-space:nowrap;
            overflow:hidden;
            text-overflow:ellipsis;
        }
        .media-actions{
            display:flex;
            gap:7px;
            margin-top:11px;
        }
        .media-actions .btn-danger{
            flex:1;
            text-align:center;
        }
        .media-download{
            flex:1;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:7px 10px;
            border-radius:8px;
            border:1px solid #d7e0f2;
            background:#f4f7fd;
            color:#2f5bd3;
            font-size:11px;
            font-weight:700;
            text-decoration:none;
        }
        .media-download:hover{
            background:#eaf0ff;
        }
        .media-empty{
            grid-column:1/-1;
            padding:45px 20px;
            text-align:center;
            border:1px dashed #d7deea;
            border-radius:12px;
            color:#8a94a6;
            background:#fafbfe;
        }
        .media-empty-icon{
            font-size:30px;
            margin-bottom:8px;
        }

        .media-item{
            cursor:pointer;
        }
        .media-item:focus{
            outline:3px solid rgba(47,91,211,.18);
            outline-offset:2px;
        }
        .media-actions{
            position:relative;
            z-index:5;
        }
        .media-action-overlay{
            z-index:1000;
        }
        .media-action-card{
            position:relative;
            width:min(430px,calc(100vw - 36px));
            padding:30px;
            border-radius:20px;
            background:#fff;
            box-shadow:0 28px 70px rgba(18,40,90,.25);
            text-align:center;
        }
        .media-action-close{
            position:absolute;
            top:13px;
            right:13px;
            width:34px;
            height:34px;
            border:0;
            border-radius:10px;
            background:#f0f4fb;
            color:#52617a;
            font-size:20px;
            cursor:pointer;
        }
        .media-action-icon{
            width:64px;
            height:64px;
            margin:0 auto 16px;
            display:grid;
            place-items:center;
            border-radius:18px;
            background:#edf3ff;
            font-size:28px;
        }
        .media-action-card h2{
            margin:0;
            color:#17233d;
            font-size:22px;
        }
        .media-action-card p{
            margin:8px 0 22px;
            color:#748096;
            font-size:12px;
            white-space:nowrap;
            overflow:hidden;
            text-overflow:ellipsis;
        }
        .media-action-buttons{
            display:grid;
            gap:10px;
        }
        .media-action-buttons button,
        .media-action-buttons a{
            width:100%;
            min-height:46px;
            border-radius:10px;
            display:flex;
            align-items:center;
            justify-content:center;
            text-decoration:none;
            font-size:13px;
            font-weight:750;
            cursor:pointer;
        }
        .action-primary{
            border:0;
            color:#fff;
            background:linear-gradient(135deg,var(--blue),var(--blue-bright));
            box-shadow:0 8px 18px rgba(47,91,211,.22);
        }
        .action-secondary{
            border:1px solid #d5def0;
            color:#2f5bd3;
            background:#f5f8ff;
        }
        .action-secondary:hover{
            background:#eaf0ff;
        }
        .action-cancel{
            border:1px solid #e1e6ef;
            color:#5e6b80;
            background:#fff;
        }
        .action-cancel:hover{
            background:#f6f8fc;
        }

        .video-player-card{
            width:min(900px,calc(100vw - 36px));
            max-height:calc(100vh - 50px);
            display:flex;
            flex-direction:column;
            border-radius:18px;
            overflow:hidden;
            background:#101827;
            box-shadow:0 30px 80px rgba(0,0,0,.35);
        }
        .video-player-header{
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:15px;
            padding:17px 20px;
            background:#fff;
        }
        .video-player-header h2{
            margin:0;
            font-size:18px;
            color:#17233d;
        }
        .video-player-header p{
            margin:3px 0 0;
            color:#718097;
            font-size:11px;
            max-width:680px;
            white-space:nowrap;
            overflow:hidden;
            text-overflow:ellipsis;
        }
        .video-player-body{
            background:#070b12;
            min-height:300px;
            display:flex;
            align-items:center;
            justify-content:center;
        }
        .video-player-body video{
            display:block;
            width:100%;
            max-height:65vh;
            background:#000;
        }
        .video-player-footer{
            display:flex;
            justify-content:flex-end;
            gap:10px;
            padding:13px 18px;
            background:#fff;
        }
        .video-player-footer .action-cancel,
        .video-player-footer .action-secondary{
            width:auto;
            min-height:40px;
            padding:0 17px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            border-radius:9px;
            font-size:12px;
            font-weight:750;
            cursor:pointer;
            text-decoration:none;
        }

        @media(max-width:900px){
            .media-library{grid-template-columns:repeat(2,minmax(0,1fr))}
        }
        @media(max-width:560px){
            .media-library{grid-template-columns:1fr}
            .media-preview{height:175px}
        }

        /* Modal */
        .modal-overlay{position:fixed;inset:0;background:rgba(10,22,48,.56);display:none;align-items:center;justify-content:center;padding:25px;z-index:1000;backdrop-filter:blur(4px)}
        .modal-overlay.open{display:flex}
        .modal{width:min(1000px,100%);max-height:86vh;background:#fff;border-radius:18px;box-shadow:0 30px 80px rgba(5,18,48,.25);overflow:hidden;display:flex;flex-direction:column}
        .modal-header{padding:20px 23px;border-bottom:1px solid #e8ecf3;display:flex;justify-content:space-between;align-items:center;background:#fbfcff}
        .modal-header h2{margin:0;font-size:21px;line-height:1.3;font-weight:700}.modal-header p{margin:5px 0 0;color:#77839a;font-size:13px}
        .close-modal{width:36px;height:36px;border:0;border-radius:10px;background:#eef2f8;color:#536078;font-size:22px;line-height:1;cursor:pointer;transition:.2s}.close-modal:hover{background:#e2e8f1;color:#273550}
        .modal-body{padding:21px 23px;overflow:auto}.detail-table{width:100%;border-collapse:collapse}.detail-table th,.detail-table td{padding:12px 10px;border-bottom:1px solid #edf0f5;text-align:left}.detail-table th{background:#f8faff;position:sticky;top:0;z-index:1}.detail-table td{font-size:13px}.detail-muted{color:#7b879a}.detail-title{font-weight:700;color:#1b2944}.nowrap{white-space:nowrap}
        .mini-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:18px}.mini-stat{padding:14px;border-radius:12px;background:#f6f8fc;border:1px solid #e9edf5}.mini-stat b{font-size:21px;line-height:1.2;display:block;color:#17233d}.mini-stat span{font-size:12px;color:#7a8598}

        @media(max-width:900px){.summary-grid{grid-template-columns:repeat(2,1fr)}.form-grid{grid-template-columns:1fr}.form-grid .btn{margin-bottom:0}}

        /* Upload loading overlay */
        .upload-loading-overlay{
            position:fixed;
            inset:0;
            z-index:9999;
            display:none;
            align-items:center;
            justify-content:center;
            background:rgba(12,24,52,.34);
            backdrop-filter:blur(7px);
            -webkit-backdrop-filter:blur(7px);
            padding:24px;
        }
        .upload-loading-overlay.show{display:flex}
        .upload-loading-card{
            width:min(390px,100%);
            padding:30px 28px;
            background:rgba(255,255,255,.97);
            border:1px solid rgba(220,227,239,.95);
            border-radius:18px;
            box-shadow:0 24px 70px rgba(9,25,58,.25);
            text-align:center;
        }
        .upload-spinner{
            width:52px;
            height:52px;
            margin:0 auto 18px;
            border:5px solid #e4ebfa;
            border-top-color:#2f5bd3;
            border-radius:50%;
            animation:uploadSpin .8s linear infinite;
        }
        .upload-loading-card h3{margin:0;color:#17233d;font-size:20px}
        .upload-loading-card p{margin:7px 0 0;color:#69758b;font-size:13px}
        .upload-loading-file{
            margin-top:14px;
            padding:9px 12px;
            border-radius:9px;
            background:#f3f6fc;
            color:#526078;
            font-size:12px;
            white-space:nowrap;
            overflow:hidden;
            text-overflow:ellipsis;
        }
        @keyframes uploadSpin{to{transform:rotate(360deg)}}
        @media(max-width:560px){.container{padding:24px 14px 35px}.summary-grid{grid-template-columns:1fr}.summary-card{padding:18px}.nav{padding:14px 16px;gap:10px}.nav strong{font-size:14px}.nav div{font-size:11px}.dashboard-heading h1{font-size:24px}.card{padding:18px}.mini-stats{grid-template-columns:1fr}.modal-overlay{padding:12px}.modal-body{padding:16px}.modal-header{padding:16px}.modal-header h2{font-size:19px}}
    </style>

    <style>
        /* =========================================================
           CHAART-INSPIRED ADMIN WORKSPACE
           Keeps the existing PHP functionality, but changes the
           presentation to a sidebar + main workspace + calendar.
           ========================================================= */
        :root{
            --workspace:#f7f4ee;
            --panel:#fffdf9;
            --ink:#21172b;
            --sub:#8b7e8f;
            --purple:#713b7c;
            --purple-dark:#321f3c;
            --aqua:#9fd4d7;
            --orange:#ff7a4d;
            --peach:#fff0e8;
            --line:#eee7df;
            --soft-purple:#eee5f2;
            --green-soft:#e8f5ed;
        }

        html,body{min-height:100%;background:var(--workspace)}
        body{
            font-family:"Segoe UI",Inter,Arial,sans-serif;
            color:var(--ink);
            overflow-x:hidden;
        }

        .nav{display:none}
        .container{
            max-width:none;
            margin:0;
            padding:0;
        }

        .chaart-shell{
            min-height:100vh;
            display:grid;
            grid-template-columns:235px minmax(0,1fr) 285px;
            background:var(--workspace);
        }

        .chaart-sidebar{
            padding:30px 24px;
            background:#fffdfb;
            border-right:1px solid var(--line);
            min-height:100vh;
        }

        .brand{
            display:flex;
            align-items:center;
            gap:9px;
            font-size:19px;
            font-weight:800;
            color:#36213e;
            letter-spacing:-.3px;
            margin-bottom:36px;
        }
        .brand-bars{
            display:flex;
            align-items:flex-end;
            gap:3px;
            height:22px;
        }
        .brand-bars span{display:block;width:5px;border-radius:3px}
        .brand-bars span:nth-child(1){height:10px;background:#8fcbd0}
        .brand-bars span:nth-child(2){height:16px;background:#ff865e}
        .brand-bars span:nth-child(3){height:22px;background:#704077}

        .profile{
            text-align:center;
            padding-bottom:28px;
            border-bottom:1px solid var(--line);
            margin-bottom:25px;
        }
        .profile-avatar{
            width:72px;height:72px;border-radius:50%;
            margin:0 auto 10px;
            display:grid;place-items:center;
            background:linear-gradient(145deg,#a9dfe1,#f8c8b5);
            color:#3b2940;font-size:21px;font-weight:800;
            box-shadow:0 7px 20px rgba(88,55,95,.10);
        }
        .profile h3{margin:0;font-size:14px;color:#3c2843}
        .profile p{margin:5px 0 0;font-size:11px;color:var(--sub);word-break:break-all}
        .profile-time{
            display:inline-flex;align-items:center;gap:5px;
            margin-top:8px;padding:3px 9px;border-radius:12px;
            background:#fff0e8;color:#d8734f;font-size:10px;font-weight:700;
        }

        .side-nav{display:grid;gap:5px}
        .side-nav button{
            border:0;background:transparent;width:100%;
            display:flex;align-items:center;gap:12px;
            padding:11px 10px;border-radius:9px;
            color:#807384;font-size:13px;font-weight:600;
            text-align:left;cursor:pointer;transition:.18s;
        }
        .side-nav button:hover,.side-nav button.active{
            color:#35203e;background:#f3edf5;
        }
        .side-nav .nav-icon{
            width:22px;text-align:center;font-size:15px;
        }
        .side-bottom{
            margin-top:34px;padding-top:20px;border-top:1px solid var(--line);
        }
        .logout-link{
            display:flex;align-items:center;gap:12px;
            padding:10px;color:#807384;text-decoration:none;
            font-size:13px;font-weight:600;
        }
        .logout-link:hover{color:#35203e}

        .chaart-main{
            min-width:0;
            padding:34px 38px 45px;
        }

        .topbar{
            display:flex;align-items:center;justify-content:space-between;
            gap:20px;margin-bottom:26px;
        }
        .welcome h1{
            margin:0;font-size:25px;line-height:1.2;
            letter-spacing:-.5px;color:#24162e;
        }
        .welcome p{margin:6px 0 0;color:#9a8e9d;font-size:12px}
        .top-actions{display:flex;align-items:center;gap:10px}
        .search-btn,.primary-action{
            height:40px;border-radius:9px;border:1px solid var(--line);
            background:#fff;color:#34203e;cursor:pointer;
        }
        .search-btn{width:42px;font-size:17px}
        .primary-action{
            padding:0 16px;background:var(--purple-dark);color:#fff;
            border-color:var(--purple-dark);font-weight:700;font-size:12px;
        }
        .primary-action:hover{background:#4b2a58}

        .workspace-alert{
            margin-bottom:18px;
        }
        .workspace-alert .upload-alert{
            margin:0;
            background:#fff;
            border-color:#e9ddd5;
        }

        .project-grid{
            display:grid;
            grid-template-columns:repeat(3,minmax(0,1fr));
            gap:15px;margin-bottom:28px;
        }
        .project-card{
            min-height:158px;padding:20px;border-radius:14px;
            color:#fff;position:relative;overflow:hidden;
            cursor:pointer;box-shadow:0 10px 25px rgba(68,39,75,.08);
            transition:transform .2s,box-shadow .2s;
        }
        .project-card:hover{transform:translateY(-3px);box-shadow:0 16px 30px rgba(68,39,75,.14)}
        .project-card.purple{background:#713b7c}
        .project-card.aqua{background:#91ced1;color:#173e46}
        .project-card.orange{background:#ff7950}
        .project-card h2{font-size:20px;line-height:1.1;margin:23px 0 14px;max-width:150px}
        .project-card .project-count{font-size:11px;opacity:.85}
        .project-card .project-icon{
            position:absolute;right:17px;top:17px;font-size:17px;opacity:.8
        }
        .project-card .progress{
            position:absolute;left:20px;right:20px;bottom:18px;height:5px;
            background:rgba(255,255,255,.28);border-radius:5px;overflow:hidden;
        }
        .project-card .progress span{display:block;height:100%;background:#fff;border-radius:5px}
        .aqua .progress{background:rgba(32,85,92,.22)}
        .aqua .progress span{background:#fff}
        .project-card .corner{
            position:absolute;right:18px;bottom:13px;font-size:22px;opacity:.65
        }

        .content-grid{
            display:grid;
            grid-template-columns:minmax(0,1.2fr) minmax(260px,.8fr);
            gap:22px;align-items:start;
        }
        .section-title{
            display:flex;align-items:center;justify-content:space-between;
            margin-bottom:14px;
        }
        .section-title h2{margin:0;font-size:17px;color:#34203e}
        .section-title span{font-size:11px;color:#a194a4}

        .tasks{
            display:grid;gap:10px;
        }
        .task-row{
            display:flex;align-items:center;gap:12px;
            padding:14px 15px;background:#fff;border-radius:11px;
            border:1px solid #f0ebe5;box-shadow:0 4px 14px rgba(52,31,61,.04);
            min-width:0;
        }
        .task-accent{width:4px;height:43px;border-radius:4px;flex:none;background:#ff7b52}
        .task-row:nth-child(2) .task-accent{background:#704077}
        .task-row:nth-child(3) .task-accent{background:#91ced1}
        .task-info{min-width:0;flex:1}
        .task-info strong{
            display:block;font-size:12px;color:#34203e;
            white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
        }
        .task-info span{
            display:block;margin-top:3px;font-size:10px;color:#9b8f9f;
            white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
        }
        .task-status{
            width:20px;height:20px;border:1px solid #ddd4df;border-radius:50%;
            display:grid;place-items:center;flex:none;color:#704077;font-size:11px;
        }
        .task-status.done{background:#704077;color:#fff;border-color:#704077}

        .statistics{
            display:grid;grid-template-columns:repeat(3,1fr);gap:10px;
        }
        .stat-box{
            background:#fff;border:1px solid #f0ebe5;border-radius:11px;
            padding:15px;min-height:100px;
        }
        .stat-box strong{display:block;font-size:20px;color:#34203e}
        .stat-box span{display:block;margin-top:7px;color:#9a8e9d;font-size:10px;line-height:1.35}
        .stat-box.add{
            border:1px dashed #d9cbdc;background:transparent;
            cursor:pointer;
        }
        .stat-box.add strong{font-size:18px}

        .upload-card{
            margin-top:22px;background:#fff;border:1px solid #eee7df;
            border-radius:13px;padding:19px;box-shadow:0 5px 16px rgba(52,31,61,.04);
        }
        .upload-card h2{font-size:15px;margin:0 0 15px;color:#34203e}
        .upload-card .form-grid{grid-template-columns:1.4fr .75fr auto;gap:10px}
        .upload-card label{font-size:10px;color:#8d7f91}
        .upload-card input[type=file],.upload-card select{
            min-height:39px;border-radius:8px;border-color:#e7e0e8;font-size:11px
        }
        .upload-card .btn{
            height:39px;margin-bottom:14px;border-radius:8px;
            background:var(--purple-dark);box-shadow:none;font-size:11px
        }
        .upload-card .upload-help{font-size:10px;margin:8px 0 0;color:#a094a3}

        .chaart-right{
            min-height:100vh;background:#fffaf5;border-left:1px solid #f0e7df;
            padding:34px 24px;
        }
        .calendar-head{
            display:flex;justify-content:space-between;align-items:center;
            margin-bottom:25px;
        }
        .calendar-head h2{margin:0;font-size:18px;color:#35203e}
        .bell{
            width:38px;height:38px;border:0;border-radius:10px;
            background:#fff;color:#3d2745;cursor:pointer;
        }
        .calendar-month{
            display:flex;justify-content:space-between;align-items:center;
            margin-bottom:20px;color:#49354f;
        }
        .calendar-month strong{font-size:12px}
        .calendar-month span{color:#a093a0;font-size:12px}
        .calendar-grid{
            display:grid;grid-template-columns:repeat(7,1fr);gap:5px;
            margin-bottom:26px;
        }
        .calendar-grid .day-name{
            text-align:center;font-size:8px;color:#a396a3;font-weight:700;
            padding-bottom:4px;
        }
        .calendar-day{
            height:29px;display:grid;place-items:center;
            font-size:10px;color:#5f5262;border-radius:7px;
        }
        .calendar-day.muted{color:#c6bdc7}
        .calendar-day.today{background:#704077;color:#fff;font-weight:800}
        .calendar-day.has-event:after{
            content:'';position:absolute;width:4px;height:4px;
            margin-top:21px;border-radius:50%;background:#ff7950;
        }
        .calendar-day{position:relative}

        .schedule-title{
            font-size:15px;font-weight:750;color:#35203e;margin:0 0 18px;
        }
        .schedule-group{margin-bottom:23px}
        .schedule-date{font-size:10px;color:#a194a1;margin-bottom:13px}
        .schedule-item{
            display:grid;grid-template-columns:43px 5px minmax(0,1fr);
            gap:9px;align-items:start;margin-bottom:13px;
        }
        .schedule-time{font-size:11px;font-weight:800;color:#3c2843}
        .schedule-line{width:3px;min-height:31px;border-radius:4px;background:#9fd4d7}
        .schedule-item:nth-child(3n) .schedule-line{background:#ff7950}
        .schedule-item:nth-child(4n) .schedule-line{background:#704077}
        .schedule-info strong{
            display:block;font-size:10px;color:#8c7e8e;font-weight:500
        }
        .schedule-info span{
            display:block;margin-top:3px;font-size:11px;color:#3d2944;font-weight:700;
            white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
        }
        .right-note{
            margin-top:28px;padding:15px;border-radius:12px;background:#f6eee8;
            color:#806d79;font-size:10px;line-height:1.5;
        }
        .right-note strong{display:block;color:#4b354f;font-size:11px;margin-bottom:5px}

        /* Keep existing tables/modals functional, but hide the old table cards. */
        .legacy-dashboard-card{display:none}
        .modal-overlay{z-index:10000}
        .upload-loading-overlay{z-index:11000}

        @media(max-width:1150px){
            .chaart-shell{grid-template-columns:205px minmax(0,1fr)}
            .chaart-right{display:none}
        }
        @media(max-width:820px){
            .chaart-shell{display:block}
            .chaart-sidebar{min-height:auto;border-right:0;border-bottom:1px solid var(--line);padding:18px}
            .brand{margin-bottom:15px}
            .profile{display:none}
            .side-nav{display:flex;flex-wrap:wrap}
            .side-nav button{width:auto;padding:8px 10px}
            .side-bottom{display:none}
            .chaart-main{padding:24px 18px 35px}
            .project-grid{grid-template-columns:1fr}
            .content-grid{grid-template-columns:1fr}
        }
        @media(max-width:560px){
            .topbar{align-items:flex-start}
            .welcome h1{font-size:21px}
            .top-actions .primary-action{padding:0 10px}
            .content-grid{gap:18px}
            .statistics{grid-template-columns:1fr 1fr}
            .upload-card .form-grid{grid-template-columns:1fr}
            .upload-card .btn{margin-bottom:0}
        }
    </style>

    <style>
        /* =========================================================
           MEDIAHUB BLUE WORKSPACE — MATCHES THE LOGIN PAGE
           Larger cards + friendlier typography + responsive layout
           ========================================================= */
        :root{
            --workspace:#f5f8fd;
            --panel:#ffffff;
            --ink:#17233d;
            --sub:#69758b;
            --purple:#2447b3;
            --purple-dark:#17388f;
            --aqua:#dce6ff;
            --orange:#416ee8;
            --peach:#edf3ff;
            --line:#dce3ef;
            --soft-purple:#edf3ff;
            --green-soft:#e8f8ef;
            --blue-login:#2f5bd3;
            --blue-bright-login:#416ee8;
        }

        html,body{
            background:var(--workspace);
        }

        body{
            font-family:"Segoe UI",Inter,Arial,sans-serif;
            color:var(--ink);
        }

        .chaart-shell{
            grid-template-columns:250px minmax(0,1fr) 305px;
            background:var(--workspace);
        }

        .chaart-sidebar{
            background:#fff;
            border-right:1px solid #dfe6f1;
            padding:30px 24px;
        }

        .brand{
            color:#17388f;
            font-size:20px;
            letter-spacing:-.45px;
        }

        .brand-bars span:nth-child(1){background:#89a5ef}
        .brand-bars span:nth-child(2){background:#416ee8}
        .brand-bars span:nth-child(3){background:#17388f}

        .profile-avatar{
            background:linear-gradient(145deg,#c4d2f4,#dce6ff);
            color:#17388f;
            box-shadow:0 8px 22px rgba(47,91,211,.12);
        }

        .profile h3{color:#17233d}
        .profile-time{
            background:#edf3ff;
            color:#2f5bd3;
        }

        .side-nav button{
            color:#69758b;
            font-size:13px;
        }

        .side-nav button:hover,
        .side-nav button.active{
            color:#17388f;
            background:#edf3ff;
        }

        .logout-link{color:#69758b}
        .logout-link:hover{color:#17388f}

        .chaart-main{
            padding:38px 42px 55px;
        }

        .welcome h1{
            font-size:30px;
            color:#17233d;
            letter-spacing:-.65px;
        }

        .welcome p{
            color:#69758b;
            font-size:13px;
        }

        .search-btn{
            border-color:#dce3ef;
            background:#fff;
            color:#17388f;
            box-shadow:0 4px 12px rgba(22,45,95,.05);
        }

        .search-btn:hover{
            background:#edf3ff;
            border-color:#c4d2f4;
        }

        .primary-action{
            background:linear-gradient(135deg,#17388f,#416ee8);
            border-color:#2f5bd3;
            box-shadow:0 7px 18px rgba(47,91,211,.20);
        }

        .primary-action:hover{
            background:linear-gradient(135deg,#17388f,#2f5bd3);
        }

        /* Larger dashboard cards */
        .project-grid{
            gap:18px;
            margin-bottom:30px;
        }

        .project-card{
            min-height:205px;
            padding:26px;
            border-radius:18px;
            box-shadow:0 12px 30px rgba(22,45,95,.10);
            border:1px solid rgba(255,255,255,.18);
        }

        .project-card:hover{
            transform:translateY(-5px);
            box-shadow:0 20px 38px rgba(22,45,95,.16);
        }

        .project-card.purple{
            background:linear-gradient(135deg,#17388f,#315ed7);
            color:#fff;
        }

        .project-card.aqua{
            background:linear-gradient(135deg,#315ed7,#416ee8);
            color:#fff;
        }

        .project-card.orange{
            background:linear-gradient(135deg,#2447b3,#416ee8);
            color:#fff;
        }

        .project-card h2{
            font-size:25px;
            line-height:1.1;
            margin:42px 0 12px;
            max-width:220px;
            letter-spacing:-.35px;
        }

        .project-card .project-count{
            font-size:13px;
            opacity:.9;
        }

        .project-card .project-icon{
            right:23px;
            top:20px;
            font-size:19px;
        }

        .project-card .progress{
            left:26px;
            right:26px;
            bottom:23px;
            height:6px;
            background:rgba(255,255,255,.24);
        }

        .project-card .corner{
            right:25px;
            bottom:15px;
            font-size:24px;
        }

        .content-grid{
            gap:26px;
        }

        .section-title h2{
            font-size:19px;
            color:#17233d;
        }

        .section-title span{
            color:#69758b;
            font-size:12px;
        }

        .tasks{
            gap:12px;
        }

        .task-row{
            padding:17px 18px;
            min-height:72px;
            border-radius:13px;
            border-color:#dfe6f1;
            box-shadow:0 6px 18px rgba(22,45,95,.05);
        }

        .task-accent{
            height:48px;
            background:#416ee8;
        }

        .task-row:nth-child(2) .task-accent{background:#17388f}
        .task-row:nth-child(3) .task-accent{background:#89a5ef}

        .task-info strong{
            font-size:13px;
            color:#17233d;
        }

        .task-info span{
            font-size:11px;
            color:#69758b;
        }

        .task-status{
            width:24px;
            height:24px;
            color:#2f5bd3;
        }

        .statistics{
            gap:12px;
        }

        .stat-box{
            min-height:112px;
            padding:17px;
            border-color:#dfe6f1;
            box-shadow:0 5px 15px rgba(22,45,95,.04);
        }

        .stat-box strong{
            font-size:24px;
            color:#17388f;
        }

        .stat-box span{
            color:#69758b;
            font-size:11px;
        }

        .stat-box.add{
            border-color:#b8c8eb;
            background:#f7f9ff;
        }

        .upload-card{
            margin-top:26px;
            padding:24px;
            border-color:#dce3ef;
            border-radius:16px;
            box-shadow:0 8px 22px rgba(22,45,95,.06);
        }

        .upload-card h2{
            font-size:18px;
            color:#17233d;
        }

        .upload-card input[type=file],
        .upload-card select{
            min-height:44px;
            font-size:12px;
            border-color:#dce3ef;
        }

        .upload-card .btn{
            height:44px;
            background:linear-gradient(135deg,#17388f,#416ee8);
            box-shadow:0 7px 16px rgba(47,91,211,.18);
            font-size:12px;
        }

        .upload-card .upload-help{
            color:#69758b;
            font-size:11px;
        }

        .chaart-right{
            background:#fff;
            border-left:1px solid #dfe6f1;
            padding:38px 25px;
        }

        .calendar-head h2{
            color:#17388f;
            font-size:19px;
        }

        .bell{
            background:#edf3ff;
            color:#17388f;
        }

        .calendar-month{
            color:#17233d;
        }

        .calendar-day{
            color:#526078;
        }

        .calendar-day.today{
            background:linear-gradient(135deg,#17388f,#416ee8);
            box-shadow:0 5px 12px rgba(47,91,211,.20);
        }

        .calendar-day.has-event:after{
            background:#416ee8;
        }

        .schedule-title{
            color:#17233d;
            font-size:17px;
        }

        .schedule-time{
            color:#17388f;
        }

        .schedule-line{
            background:#89a5ef;
        }

        .schedule-item:nth-child(3n) .schedule-line{
            background:#416ee8;
        }

        .schedule-item:nth-child(4n) .schedule-line{
            background:#17388f;
        }

        .schedule-info strong{color:#69758b}
        .schedule-info span{color:#17233d}

        .right-note{
            background:#edf3ff;
            color:#69758b;
        }

        .right-note strong{
            color:#17388f;
        }

        /* Make the media/recent cards feel more like a modern workspace */
        .media-item{
            border-color:#dce3ef;
            box-shadow:0 7px 20px rgba(22,45,95,.06);
        }

        .media-item:hover{
            border-color:#b8c8eb;
            box-shadow:0 15px 30px rgba(22,45,95,.12);
        }

        .media-play{
            background:linear-gradient(135deg,#17388f,#416ee8);
        }

        /* Advanced visual feedback */
        .project-card.is-pressing{
            transform:scale(.985);
        }

        .stat-number-animate{
            display:inline-block;
        }

        .live-clock{
            display:inline-flex;
            align-items:center;
            gap:7px;
            margin-left:7px;
            padding:4px 9px;
            border-radius:9px;
            background:#edf3ff;
            color:#2f5bd3;
            font-weight:700;
        }

        .live-dot{
            width:6px;
            height:6px;
            border-radius:50%;
            background:#20a56f;
            box-shadow:0 0 0 4px rgba(32,165,111,.10);
        }

        .bell.has-notifications{
            position:relative;
        }

        .bell.has-notifications:after{
            content:'';
            position:absolute;
            width:7px;
            height:7px;
            right:7px;
            top:7px;
            border-radius:50%;
            background:#416ee8;
            box-shadow:0 0 0 4px rgba(65,110,232,.10);
        }

        .dashboard-toast{
            position:fixed;
            right:25px;
            bottom:25px;
            z-index:12000;
            max-width:350px;
            padding:13px 16px;
            border-radius:12px;
            background:#17388f;
            color:#fff;
            box-shadow:0 16px 35px rgba(23,56,143,.25);
            font-size:12px;
            font-weight:650;
            transform:translateY(20px);
            opacity:0;
            pointer-events:none;
            transition:.25s ease;
        }

        .dashboard-toast.show{
            transform:translateY(0);
            opacity:1;
        }

        @media(max-width:1200px){
            .chaart-shell{
                grid-template-columns:225px minmax(0,1fr) 270px;
            }
            .chaart-main{padding-left:30px;padding-right:30px}
        }

        @media(max-width:1050px){
            .chaart-shell{
                grid-template-columns:220px minmax(0,1fr);
            }
            .chaart-right{display:none}
        }

        @media(max-width:820px){
            .chaart-shell{display:block}
            .chaart-sidebar{
                min-height:auto;
                border-right:0;
                border-bottom:1px solid #dfe6f1;
            }
            .profile{display:none}
            .side-nav{display:flex;flex-wrap:wrap}
            .side-nav button{width:auto}
            .side-bottom{display:none}
            .chaart-main{padding:25px 18px 40px}
            .project-grid{grid-template-columns:1fr}
            .content-grid{grid-template-columns:1fr}
            .project-card{min-height:185px}
        }

        @media(max-width:560px){
            .topbar{align-items:flex-start}
            .top-actions{flex-wrap:wrap}
            .welcome h1{font-size:24px}
            .project-card{min-height:175px;padding:22px}
            .project-card h2{font-size:23px}
            .statistics{grid-template-columns:1fr 1fr}
            .dashboard-toast{left:15px;right:15px;bottom:15px;max-width:none}
        }
    </style>

    <style>
        /* =========================================================
           COMPLETED WORK VIDEO GALLERY
           ========================================================= */
        .completed-modal{width:min(1160px,100%);max-height:90vh}
        .completed-modal .modal-header{padding:22px 25px}
        .completed-gallery{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
        .completed-card{min-width:0;overflow:hidden;border:1px solid #dce3ef;border-radius:16px;background:#fff;box-shadow:0 7px 20px rgba(22,45,95,.07);transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease}
        .completed-card:hover{transform:translateY(-3px);border-color:#b8c8eb;box-shadow:0 16px 32px rgba(22,45,95,.13)}
        .completed-preview{position:relative;height:205px;overflow:hidden;background:#08101f;cursor:pointer}
        .completed-preview video{width:100%;height:100%;display:block;object-fit:cover;background:#050912}
        .completed-preview::after{content:'';position:absolute;inset:0;background:linear-gradient(to top,rgba(5,12,27,.62),rgba(5,12,27,.04) 55%);pointer-events:none}
        .completed-play{position:absolute;left:50%;top:50%;z-index:2;transform:translate(-50%,-50%);width:58px;height:58px;border:0;border-radius:50%;display:grid;place-items:center;background:rgba(23,56,143,.92);color:#fff;font-size:22px;padding-left:3px;box-shadow:0 9px 24px rgba(0,0,0,.28);cursor:pointer;transition:transform .18s ease,background .18s ease}
        .completed-preview:hover .completed-play{transform:translate(-50%,-50%) scale(1.08);background:linear-gradient(135deg,#17388f,#416ee8)}
        .completed-type{position:absolute;z-index:2;left:12px;top:12px;padding:5px 9px;border-radius:7px;background:rgba(255,255,255,.94);color:#17388f;font-size:10px;font-weight:800;text-transform:uppercase;box-shadow:0 3px 10px rgba(0,0,0,.08)}
        .completed-preview-bottom{position:absolute;z-index:2;left:13px;right:13px;bottom:11px;display:flex;align-items:center;justify-content:space-between;gap:10px;color:#fff;font-size:10px;font-weight:700}
        .completed-card-body{padding:15px}
        .completed-file-name{font-size:14px;font-weight:800;color:#17233d;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:12px}
        .completed-meta{display:grid;gap:9px}
        .completed-meta-row{display:flex;align-items:flex-start;gap:9px;min-width:0}
        .completed-meta-icon{width:26px;height:26px;flex:none;display:grid;place-items:center;border-radius:8px;background:#edf3ff;color:#2f5bd3;font-size:12px}
        .completed-meta-copy{min-width:0;line-height:1.25}
        .completed-meta-copy small{display:block;color:#8a95a8;font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.35px;margin-bottom:2px}
        .completed-meta-copy strong{display:block;color:#35425a;font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .completed-actions{display:flex;gap:8px;margin-top:14px;padding-top:13px;border-top:1px solid #edf0f5}
        .completed-play-button,.completed-download-button{flex:1;min-height:38px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;font-size:11px;font-weight:800;cursor:pointer}
        .completed-play-button{border:0;background:linear-gradient(135deg,#17388f,#416ee8);color:#fff;box-shadow:0 5px 13px rgba(47,91,211,.18)}
        .completed-download-button{border:1px solid #d7e0f2;background:#f5f8ff;color:#2f5bd3}
        .completed-download-button:hover{background:#eaf0ff}
        .completed-empty{grid-column:1/-1;padding:55px 20px;text-align:center;border:1px dashed #cfd9eb;border-radius:14px;background:#fafbfe;color:#7c8799}
        .completed-empty-icon{width:54px;height:54px;margin:0 auto 12px;display:grid;place-items:center;border-radius:15px;background:#edf3ff;color:#2f5bd3;font-size:24px}
        .completed-empty strong{display:block;color:#35425a;font-size:15px;margin-bottom:4px}
        .completed-empty span{font-size:11px}
        .completed-video-modal{width:min(1000px,100%);max-height:92vh;background:#0a0f19}
        .completed-video-header{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:17px 20px;background:#fff}
        .completed-video-header h2{margin:0;color:#17233d;font-size:18px}
        .completed-video-header p{margin:4px 0 0;color:#69758b;font-size:11px;max-width:760px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .completed-video-body{display:flex;align-items:center;justify-content:center;min-height:300px;background:#05080d}
        .completed-video-body video{display:block;width:100%;max-height:68vh;background:#000}
        .completed-video-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 18px;background:#fff}
        .completed-video-details{min-width:0;color:#69758b;font-size:11px}
        .completed-video-details strong{color:#17233d}
        .completed-video-footer-actions{display:flex;gap:8px;flex:none}
        .completed-video-footer-actions a,.completed-video-footer-actions button{min-height:38px;padding:0 15px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;font-size:11px;font-weight:800;cursor:pointer}
        .completed-video-download{border:1px solid #d7e0f2;background:#f5f8ff;color:#2f5bd3}
        .completed-video-close{border:1px solid #e1e6ef;background:#fff;color:#5e6b80}
        @media(max-width:950px){.completed-gallery{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:600px){
            .completed-gallery{grid-template-columns:1fr}.completed-preview{height:210px}
            .completed-video-footer{align-items:flex-start;flex-direction:column}
            .completed-video-footer-actions{width:100%}
            .completed-video-footer-actions a,.completed-video-footer-actions button{flex:1}
        }
    </style>

</head>
<body>

<div class="chaart-shell">

    <aside class="chaart-sidebar">
        <div class="brand">
            <div class="brand-bars"><span></span><span></span><span></span></div>
            MediaHub
        </div>

        <div class="profile">
            <div class="profile-avatar">
                <?= e(strtoupper(substr($_SESSION["full_name"] ?? "A", 0, 1))) ?>
            </div>
            <h3><?= e($_SESSION["full_name"]) ?></h3>
            <p><?= e($_SESSION["username"] ?? "Administrator") ?></p>
            <div class="profile-time">● Administrator</div>
        </div>

        <nav class="side-nav">
            <button type="button" class="active" onclick="window.scrollTo({top:0,behavior:'smooth'})">
                <span class="nav-icon">⌂</span> Dashboard
            </button>
            <button type="button" data-side-modal="employeesModal">
                <span class="nav-icon">♟</span> Employees
            </button>
            <button type="button" data-side-modal="mediaModal">
                <span class="nav-icon">▣</span> Media Library
            </button>
            <button type="button" data-side-modal="completedModal">
                <span class="nav-icon">✓</span> Completed Work
            </button>
            <button type="button" data-side-modal="todayLoginsModal">
                <span class="nav-icon">◷</span> Activity
            </button>
        </nav>

        <div class="side-bottom">
            <a class="logout-link" href="logout.php">
                <span class="nav-icon">↪</span> Logout
            </a>
        </div>
    </aside>

    <main class="chaart-main">

        <?php if (!empty($_SESSION["upload_message"])): ?>
            <div class="workspace-alert">
                <div class="upload-alert <?= ($_SESSION["upload_message_type"] ?? "error") === "success" ? "success" : "error" ?>">
                    <span class="upload-alert-icon"><?= ($_SESSION["upload_message_type"] ?? "error") === "success" ? "✓" : "!" ?></span>
                    <div><?= e($_SESSION["upload_message"]) ?></div>
                    <button type="button" class="upload-alert-close" onclick="this.parentElement.remove()">×</button>
                </div>
            </div>
            <?php unset($_SESSION["upload_message"], $_SESSION["upload_message_type"]); ?>
        <?php endif; ?>

        <div class="topbar">
            <div class="welcome">
                <h1>Hello, <?= e($_SESSION["full_name"]) ?></h1>
                <p>
    Today is <?= e(date("l, d F Y")) ?> · Here's your media workspace.
    <span class="live-clock"><span class="live-dot"></span><span id="liveClock">Live</span></span>
</p>
            </div>
            <div class="top-actions">
                <button class="primary-action" type="button" onclick="document.getElementById('videoUploadForm')?.scrollIntoView({behavior:'smooth',block:'center'});">＋ Upload New Video</button>
            </div>
        </div>

        <!-- Project-style overview cards inspired by the reference design -->
        <div class="project-grid">

            <div class="project-card purple summary-card" role="button" tabindex="0" data-modal="employeesModal">
                <span class="project-icon">•••</span>
                <h2>Employees</h2>
                <div class="project-count"><?= $totalEmployees ?> active accounts</div>
                <div class="progress"><span style="width:<?= min(100,max(8,$totalEmployees*20)) ?>%"></span></div>
                <span class="corner">›</span>
            </div>

            <div class="project-card aqua summary-card" role="button" tabindex="0" data-modal="mediaModal">
                <span class="project-icon">•••</span>
                <h2>Media Library</h2>
                <div class="project-count"><?= $totalVideos ?> uploaded files</div>
                <div class="progress"><span style="width:<?= min(100,max(8,$totalVideos ? 65 : 8)) ?>%"></span></div>
                <span class="corner">›</span>
            </div>

            <div class="project-card orange summary-card" role="button" tabindex="0" data-modal="completedModal">
                <span class="project-icon">•••</span>
                <h2>Completed Work</h2>
                <div class="project-count"><?= $totalCompleted ?> submissions</div>
                <div class="progress"><span style="width:<?= min(100,max(8,$totalCompleted ? 75 : 8)) ?>%"></span></div>
                <span class="corner">›</span>
            </div>

        </div>

        <div class="content-grid">

            <section>
                <div class="section-title">
                    <h2>Recent Media</h2>
                    <span><?= $totalVideos ?> total files</span>
                </div>

                <div class="tasks">
                    <?php if ($dashboardMedia->num_rows === 0): ?>
                        <div class="task-row">
                            <div class="task-accent"></div>
                            <div class="task-info">
                                <strong>No media uploaded yet</strong>
                                <span>Use “Upload New Video” to add your first file.</span>
                            </div>
                            <div class="task-status">＋</div>
                        </div>
                    <?php else: ?>
                        <?php while ($dm = $dashboardMedia->fetch_assoc()): ?>
                            <div class="task-row">
                                <div class="task-accent"></div>
                                <div class="task-info">
                                    <strong><?= e($dm["file_name"]) ?></strong>
                                    <span><?= e(format_file_size($dm["file_size"])) ?> · <?= e($dm["assigned_name"]) ?> · <?= e($dm["uploaded_at"]) ?></span>
                                </div>
                                <div class="task-status <?= $dm["status"] === "completed" ? "done" : "" ?>">
                                    <?= $dm["status"] === "completed" ? "✓" : "○" ?>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section>
                <div class="section-title">
                    <h2>Statistics</h2>
                    <span>Overview</span>
                </div>

                <div class="statistics">
                    <div class="stat-box">
                        <strong><?= $todayLogins ?></strong>
                        <span>Logins today</span>
                    </div>
                    <div class="stat-box">
                        <strong><?= $totalCompleted ?></strong>
                        <span>Finished submissions</span>
                    </div>
                    <div class="stat-box add" role="button" tabindex="0" data-side-modal="todayLoginsModal">
                        <strong>＋</strong>
                        <span>View activity</span>
                    </div>
                </div>
            </section>

        </div>

        <section class="upload-card">
            <div class="section-title">
                <h2>Upload Video / Assign Employee</h2>
                <span>MP4 · MOV · AVI · WebM</span>
            </div>

            <form action="admin_upload.php" method="POST" enctype="multipart/form-data" class="form-grid" id="videoUploadForm">
                <div class="field">
                    <label>Video Files</label>
                    <input type="file" name="media[]" accept="video/*" multiple required>
                </div>

                <div class="field">
                    <label>Assign To</label>
                    <select name="assigned_to">
                        <option value="">-- Available to all --</option>
                        <?php while ($employee = $usersForUpload->fetch_assoc()): ?>
                            <option value="<?= $employee["id"] ?>"><?= e($employee["full_name"]) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <button class="btn" type="submit" id="uploadVideoButton">Upload Video</button>
            </form>

            <p class="upload-help">
    Maximum application size: 2 GB. Your existing upload loading screen will appear automatically.
</p>
        </section>

    </main>

    <aside class="chaart-right">

        <div class="calendar-head">
            <h2>Calendar</h2>
            <button class="bell <?= $todayLogins > 0 ? "has-notifications" : "" ?>" type="button" title="Today's activity" data-side-modal="todayLoginsModal">♟</button>
        </div>

        <?php
            $monthStart = strtotime(date("Y-m-01"));
            $daysInMonth = (int)date("t", $monthStart);
            $firstWeekday = (int)date("N", $monthStart);
            $currentDay = (int)date("j");
        ?>

        <div class="calendar-month">
            <strong><?= e(date("M d, Y")) ?></strong>
            <span>•••</span>
        </div>

        <div class="calendar-grid">
            <?php foreach (["M","T","W","T","F","S","S"] as $dayName): ?>
                <div class="day-name"><?= $dayName ?></div>
            <?php endforeach; ?>

            <?php for ($blank=1; $blank<$firstWeekday; $blank++): ?>
                <div class="calendar-day muted"></div>
            <?php endfor; ?>

            <?php for ($day=1; $day<=$daysInMonth; $day++): ?>
                <?php
                    $hasEvent = ($day == $currentDay) || ($day % 5 === 0 && $todayLogins > 0);
                    $isToday = $day === $currentDay;
                ?>
                <div class="calendar-day <?= $isToday ? "today" : "" ?> <?= $hasEvent && !$isToday ? "has-event" : "" ?>">
                    <?= $day ?>
                </div>
            <?php endfor; ?>
        </div>

        <h3 class="schedule-title">Today's Activity</h3>

        <?php if ($dashboardLogins->num_rows === 0): ?>
            <div class="right-note">
                <strong>No activity yet</strong>
                There are no login records for today.
            </div>
        <?php else: ?>
            <?php while ($dl = $dashboardLogins->fetch_assoc()): ?>
                <div class="schedule-item">
                    <div class="schedule-time"><?= e(date("H:i", strtotime($dl["login_time"]))) ?></div>
                    <div class="schedule-line"></div>
                    <div class="schedule-info">
                        <strong>Login Activity</strong>
                        <span><?= e($dl["full_name"]) ?><?= empty($dl["logout_time"]) ? " · Online" : "" ?></span>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php endif; ?>

        <div class="right-note">
            <strong>Media workspace</strong>
            Upload videos, assign them to employees, review completed work, and manage activity from the dashboard.
        </div>

    </aside>

</div>

<!-- =========================================================
     EMPLOYEES MODAL
========================================================= -->
<div class="modal-overlay" id="employeesModal">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="employeesTitle">
        <div class="modal-header">
            <div><h2 id="employeesTitle">Employees</h2><p>Active employee accounts and their current activity.</p></div>
            <button class="close-modal" type="button" aria-label="Close">×</button>
        </div>
        <div class="modal-body">
            <div class="mini-stats">
                <div class="mini-stat"><b><?= $totalEmployees ?></b><span>Active Employees</span></div>
                <div class="mini-stat"><b><?= (int)$conn->query("SELECT COUNT(*) c FROM media_files WHERE assigned_to IS NOT NULL")->fetch_assoc()["c"] ?></b><span>Assigned Media</span></div>
                <div class="mini-stat"><b><?= $totalCompleted ?></b><span>Submitted Files</span></div>
            </div>
            <div class="table-wrap">
                <table class="detail-table">
                    <tr><th>Employee</th><th>Username</th><th>Status</th><th>Assigned Media</th><th>Submissions</th><th>Last Login</th><th>Action</th></tr>
                    <?php if ($employees->num_rows === 0): ?>
                        <tr><td colspan="7" class="empty">No active employees found.</td></tr>
                    <?php else: ?>
                        <?php while ($employee = $employees->fetch_assoc()): ?>
                        <tr>
                            <td class="detail-title"><?= e($employee["full_name"]) ?></td>
                            <td><?= e($employee["username"]) ?></td>
                            <td><span class="badge green"><?= e(ucfirst($employee["status"])) ?></span></td>
                            <td><?= (int)$employee["assigned_media"] ?></td>
                            <td><?= (int)$employee["submissions"] ?></td>
                            <td class="nowrap"><?= e($employee["last_login"] ?? "Never") ?></td>
                            <td class="action-cell">
                                <form class="delete-form" method="POST" action="admin_delete.php" onsubmit="return confirmDeleteEmployee(this);">
                                    <input type="hidden" name="action" value="delete_employee">
                                    <input type="hidden" name="id" value="<?= (int)$employee["id"] ?>">
                                    <button type="submit" class="btn-danger">Delete Employee</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- MEDIA MODAL -->
<div class="modal-overlay" id="mediaModal">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="mediaTitle">
        <div class="modal-header">
            <div>
                <h2 id="mediaTitle">Media Files</h2>
                <p>Browse uploaded videos in a simple file-library view.</p>
            </div>
            <button class="close-modal" type="button" aria-label="Close">×</button>
        </div>

        <div class="modal-body">
            <?php if ($mediaFiles->num_rows === 0): ?>
                <div class="media-empty">
                    <div class="media-empty-icon">🎬</div>
                    <strong>No media files found.</strong>
                    <div>Upload a video from the dashboard and it will appear here.</div>
                </div>
            <?php else: ?>
                <div class="media-library">
                    <?php while ($media = $mediaFiles->fetch_assoc()): ?>
                        <article
    class="media-item"
    tabindex="0"
    role="button"
    data-media-id="<?= (int)$media["id"] ?>"
    data-media-name="<?= e($media["file_name"]) ?>"
>
    <div class="media-preview">
        <video
            src="<?= e('stream.php?id=' . (int)$media["id"]) ?>"
            preload="metadata"
            muted
            playsinline
        ></video>

        <span class="media-type-badge">
            <?= e($media["media_type"] ?: "video") ?>
        </span>

        <span class="media-play">▶</span>
    </div>

    <div class="media-item-body">
        <div
            class="media-name"
            title="<?= e($media["file_name"]) ?>"
        >
            <?= e($media["file_name"]) ?>
        </div>

        <div class="media-meta">
            <span><?= e(format_file_size($media["file_size"])) ?></span>
            <span><?= (int)$media["download_count"] ?> downloads</span>
        </div>

        <div
            class="media-assigned"
            title="<?= e($media["assigned_name"]) ?>"
        >
            Assigned: <?= e($media["assigned_name"]) ?>
        </div>

        <div class="media-actions">
            <button
                type="button"
                class="media-download"
                onclick="event.stopPropagation(); openMediaActions(<?= (int)$media["id"] ?>, <?= htmlspecialchars(json_encode($media["file_name"]), ENT_QUOTES, 'UTF-8') ?>);"
            >
                Select Action
            </button>

            <form
                class="delete-form"
                method="POST"
                action="admin_delete.php"
                onsubmit="event.stopPropagation(); return confirmDeleteMedia(this);"
            >
                <input type="hidden" name="action" value="delete_media">
                <input type="hidden" name="id" value="<?= (int)$media["id"] ?>">
                <button type="submit" class="btn-danger" onclick="event.stopPropagation();">
                    Delete
                </button>
            </form>
        </div>
    </div>
</article>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- MEDIA ACTION CHOOSER -->
<div class="modal-overlay media-action-overlay" id="mediaActionModal">
    <div class="media-action-card" role="dialog" aria-modal="true" aria-labelledby="mediaActionTitle">
        <button class="media-action-close" type="button" onclick="closeMediaActions()" aria-label="Close">×</button>

        <div class="media-action-icon">🎬</div>
        <h2 id="mediaActionTitle">What would you like to do?</h2>
        <p id="mediaActionFile">Choose an action for this video.</p>

        <div class="media-action-buttons">
            <button type="button" class="action-primary" id="playMediaButton">
                ▶ Play Video
            </button>

            <a class="action-secondary" id="downloadMediaButton" href="#">
                ↓ Download Video
            </a>

            <button type="button" class="action-cancel" onclick="closeMediaActions()">
                Cancel
            </button>
        </div>
    </div>
</div>

<!-- VIDEO PLAYER MODAL -->
<div class="modal-overlay" id="videoPlayerModal">
    <div class="video-player-card" role="dialog" aria-modal="true" aria-labelledby="videoPlayerTitle">
        <div class="video-player-header">
            <div>
                <h2 id="videoPlayerTitle">Video Preview</h2>
                <p id="videoPlayerFile"></p>
            </div>
            <button class="close-modal" type="button" onclick="closeVideoPlayer()" aria-label="Close">×</button>
        </div>

        <div class="video-player-body">
            <video id="mediaPlayer" controls playsinline preload="metadata"></video>
        </div>

        <div class="video-player-footer">
            <button type="button" class="action-cancel" onclick="closeVideoPlayer()">Close</button>
            <a class="action-secondary" id="playerDownloadButton" href="#">↓ Download Video</a>
        </div>
    </div>
</div>


<div class="dashboard-toast" id="dashboardToast" role="status" aria-live="polite"></div>

<!-- UPLOAD LOADING OVERLAY -->
<div class="upload-loading-overlay" id="uploadLoadingOverlay" aria-hidden="true">
    <div class="upload-loading-card" role="status" aria-live="polite">
        <div class="upload-spinner" aria-hidden="true"></div>
        <h3>Uploading Video...</h3>
        <p>Please wait while your video is being uploaded. Do not close or refresh this page.</p>
        <div class="upload-loading-file" id="uploadLoadingFile">Preparing upload...</div>
    </div>
</div>

<!-- COMPLETED MODAL -->
<div class="modal-overlay" id="completedModal">
    <div class="modal completed-modal" role="dialog" aria-modal="true" aria-labelledby="completedTitle">
        <div class="modal-header">
            <div>
                <h2 id="completedTitle">Completed Work</h2>
                <p>Review submitted videos, see who submitted them, and play the completed work.</p>
            </div>
            <button class="close-modal" type="button" aria-label="Close">×</button>
        </div>
        <div class="modal-body">
            <div class="completed-gallery">
                <?php if ($completedFiles->num_rows === 0): ?>
                    <div class="completed-empty">
                        <div class="completed-empty-icon">✓</div>
                        <strong>No completed submissions yet</strong>
                        <span>Employee-submitted videos will appear here after they are submitted.</span>
                    </div>
                <?php else: ?>
                    <?php while ($completed = $completedFiles->fetch_assoc()): ?>
                        <?php
                            $completedVideoUrl = completed_browser_url($completed["file_path"] ?? "");
                            $submittedTimestamp = !empty($completed["uploaded_at"]) ? strtotime($completed["uploaded_at"]) : false;
                            $submittedDate = $submittedTimestamp ? date("M d, Y", $submittedTimestamp) : ($completed["uploaded_at"] ?? "—");
                            $submittedTime = $submittedTimestamp ? date("h:i A", $submittedTimestamp) : "";
                            $fileType = strtoupper(pathinfo($completed["file_name"] ?? "", PATHINFO_EXTENSION));
                            $completedDateTime = $submittedDate . ($submittedTime ? " • " . $submittedTime : "");
                        ?>
                        <article class="completed-card">
                            <div
                                class="completed-preview"
                                role="button"
                                tabindex="0"
                                title="Play <?= e($completed["file_name"]) ?>"
                                data-completed-url="<?= e($completedVideoUrl) ?>"
                                data-completed-name="<?= e($completed["file_name"]) ?>"
                                data-completed-employee="<?= e($completed["employee_name"]) ?>"
                                data-completed-folder="<?= e($completed["folder_name"] ?? "No folder") ?>"
                                data-completed-date="<?= e($completedDateTime) ?>"
                                onclick="openCompletedVideoFromElement(this)"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openCompletedVideoFromElement(this)}"
                            >
                                <?php if ($completedVideoUrl !== ""): ?>
                                    <video class="completed-thumb-video" src="<?= e($completedVideoUrl) ?>" muted autoplay loop playsinline preload="metadata"></video>
                                <?php else: ?>
                                    <div style="width:100%;height:100%;display:grid;place-items:center;color:#8da0c4;font-size:13px;">Video preview unavailable</div>
                                <?php endif; ?>

                                <span class="completed-type"><?= e($fileType ?: "VIDEO") ?></span>
                                <button type="button" class="completed-play" aria-label="Play completed video" onclick="event.stopPropagation();openCompletedVideoFromElement(this.closest('.completed-preview'))">▶</button>

                                <div class="completed-preview-bottom">
                                    <span>Submitted work</span>
                                    <span><?= e($submittedDate) ?></span>
                                </div>
                            </div>

                            <div class="completed-card-body">
                                <div class="completed-file-name" title="<?= e($completed["file_name"]) ?>"><?= e($completed["file_name"]) ?></div>

                                <div class="completed-meta">
                                    <div class="completed-meta-row">
                                        <div class="completed-meta-icon">👤</div>
                                        <div class="completed-meta-copy">
                                            <small>Submitted by</small>
                                            <strong title="<?= e($completed["employee_name"]) ?>"><?= e($completed["employee_name"]) ?></strong>
                                        </div>
                                    </div>

                                    <div class="completed-meta-row">
                                        <div class="completed-meta-icon">📁</div>
                                        <div class="completed-meta-copy">
                                            <small>Folder</small>
                                            <strong title="<?= e($completed["folder_name"] ?? "No folder") ?>"><?= e($completed["folder_name"] ?? "No folder") ?></strong>
                                        </div>
                                    </div>

                                    <div class="completed-meta-row">
                                        <div class="completed-meta-icon">📅</div>
                                        <div class="completed-meta-copy">
                                            <small>Date submitted</small>
                                            <strong><?= e($completedDateTime) ?></strong>
                                        </div>
                                    </div>

                                    <div class="completed-meta-row">
                                        <div class="completed-meta-icon">✓</div>
                                        <div class="completed-meta-copy">
                                            <small>Status</small>
                                            <strong><span class="badge green"><?= e($completed["status"]) ?></span></strong>
                                        </div>
                                    </div>
                                </div>

                                <div class="completed-actions">
                                    <button
                                        type="button"
                                        class="completed-play-button"
                                        data-completed-url="<?= e($completedVideoUrl) ?>"
                                        data-completed-name="<?= e($completed["file_name"]) ?>"
                                        data-completed-employee="<?= e($completed["employee_name"]) ?>"
                                        data-completed-folder="<?= e($completed["folder_name"] ?? "No folder") ?>"
                                        data-completed-date="<?= e($completedDateTime) ?>"
                                        onclick="openCompletedVideoFromElement(this)"
                                    >▶ Play Video</button>

                                    <?php if ($completedVideoUrl !== ""): ?>
                                        <a class="completed-download-button" href="<?= e($completedVideoUrl) ?>" download onclick="event.stopPropagation();">↓ Download</a>
                                    <?php else: ?>
                                        <span class="completed-download-button" style="opacity:.55;cursor:not-allowed;">Download unavailable</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- COMPLETED VIDEO PLAYER -->
<div class="modal-overlay" id="completedVideoModal">
    <div class="modal completed-video-modal" role="dialog" aria-modal="true" aria-labelledby="completedVideoTitle">
        <div class="completed-video-header">
            <div>
                <h2 id="completedVideoTitle">Completed Video</h2>
                <p id="completedVideoFile"></p>
            </div>
            <button class="close-modal" type="button" onclick="closeCompletedVideo()" aria-label="Close">×</button>
        </div>
        <div class="completed-video-body">
            <video id="completedVideoPlayer" controls playsinline preload="metadata"></video>
        </div>
        <div class="completed-video-footer">
            <div class="completed-video-details">
                <strong id="completedVideoEmployee"></strong>
                <span> · </span>
                <span id="completedVideoFolder"></span>
                <span> · Submitted </span>
                <span id="completedVideoDate"></span>
            </div>
            <div class="completed-video-footer-actions">
                <a id="completedVideoDownload" class="completed-video-download" href="#" download>↓ Download</a>
                <button type="button" class="completed-video-close" onclick="closeCompletedVideo()">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- TODAY'S LOGINS MODAL -->
<div class="modal-overlay" id="todayLoginsModal">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="todayLoginsTitle">
        <div class="modal-header">
            <div><h2 id="todayLoginsTitle">Today's Logins</h2><p>All login activity recorded for today.</p></div>
            <button class="close-modal" type="button" aria-label="Close">×</button>
        </div>
        <div class="modal-body">
            <div class="table-wrap">
                <table class="detail-table">
                    <tr><th>User</th><th>Username</th><th>Role</th><th>Date</th><th>Login Time</th><th>Logout</th><th>IP Address</th></tr>
                    <?php if ($todayLoginDetails->num_rows === 0): ?>
                        <tr><td colspan="7" class="empty">No one has logged in today.</td></tr>
                    <?php else: ?>
                        <?php while ($today = $todayLoginDetails->fetch_assoc()): ?>
                        <tr>
                            <td class="detail-title"><?= e($today["full_name"]) ?></td>
                            <td><?= e($today["username"]) ?></td>
                            <td><span class="badge <?= $today["role"] === 'admin' ? 'orange' : 'blue' ?>"><?= e(ucfirst($today["role"])) ?></span></td>
                            <td class="nowrap"><?= e(date("m/d/Y", strtotime($today["login_date"]))) ?></td>
                            <td class="nowrap"><?= e($today["login_time"]) ?></td>
                            <td class="nowrap"><?= e($today["logout_time"] ?? "Still logged in") ?></td>
                            <td><?= e($today["ip_address"] ?? "—") ?></td>
                        </tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<script>

/* =========================================================
   MediaHub Advanced Dashboard JavaScript
   - Live clock
   - Animated overview numbers
   - Keyboard shortcuts
   - Friendly toast notifications
   - Press feedback on cards
   ========================================================= */
(function(){
    const clock = document.getElementById('liveClock');

    function updateClock(){
        if(!clock) return;
        const now = new Date();
        clock.textContent = now.toLocaleTimeString([], {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        });
    }
    updateClock();
    setInterval(updateClock, 1000);

    function animateNumber(element){
        if(!element) return;

        const target = parseInt(element.textContent.replace(/[^\d]/g,''), 10);
        if(Number.isNaN(target)) return;

        const duration = 650;
        const start = performance.now();

        function tick(now){
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            element.textContent = Math.round(target * eased);

            if(progress < 1){
                requestAnimationFrame(tick);
            }
        }

        element.classList.add('stat-number-animate');
        element.textContent = '0';
        requestAnimationFrame(tick);
    }

    document.querySelectorAll('.project-count').forEach(function(item){
        item.dataset.original = item.textContent;
    });

    document.querySelectorAll('.project-card').forEach(function(card){
        card.addEventListener('pointerdown', function(){
            card.classList.add('is-pressing');
        });
        ['pointerup','pointercancel','pointerleave'].forEach(function(type){
            card.addEventListener(type, function(){
                card.classList.remove('is-pressing');
            });
        });
    });

    // Animate the visible dashboard statistics when the page loads.
    document.querySelectorAll('.stat-box strong').forEach(function(el){
        animateNumber(el);
    });

    // Keyboard shortcuts:
    // Alt+1 Employees, Alt+2 Media, Alt+3 Completed, Alt+4 Activity, Alt+U Upload.
    document.addEventListener('keydown', function(event){
        if(!event.altKey) return;

        const shortcuts = {
            '1':'employeesModal',
            '2':'mediaModal',
            '3':'completedModal',
            '4':'todayLoginsModal'
        };

        const key = event.key.toLowerCase();

        if(shortcuts[key]){
            event.preventDefault();
            const modal = document.getElementById(shortcuts[key]);
            if(modal){
                modal.classList.add('open');
                document.body.style.overflow = 'hidden';
            }
        }

        if(key === 'u'){
            event.preventDefault();
            document.getElementById('videoUploadForm')?.scrollIntoView({
                behavior:'smooth',
                block:'center'
            });
            document.querySelector('#videoUploadForm input[type="file"]')?.focus();
        }
    });

    // Expose a small toast helper for future dashboard actions.
    window.mediaHubToast = function(message){
        const toast = document.getElementById('dashboardToast');
        if(!toast) return;

        toast.textContent = message;
        toast.classList.add('show');

        clearTimeout(window.mediaHubToastTimer);
        window.mediaHubToastTimer = setTimeout(function(){
            toast.classList.remove('show');
        }, 2600);
    };

    // Friendly greeting toast after the dashboard settles.
    setTimeout(function(){
        window.mediaHubToast('MediaHub dashboard is ready.');
    }, 700);
})();

function confirmDeleteEmployee(form) {
    const row = form.closest('tr');
    const name = row ? row.querySelector('.detail-title')?.textContent.trim() : 'this employee';
    return window.confirm(
        'Remove ' + (name || 'this employee') + '?\n\n' +
        'This will permanently remove the employee account, folders, submitted files, download history, and login records associated with this employee.\n\n' +
        'Media assigned to the employee will remain in the system and become available to all employees. This action cannot be undone.'
    );
}

function confirmDeleteMedia(form) {
    const row = form.closest('tr');
    const name = row ? row.querySelector('.detail-title')?.textContent.trim() : 'this media file';
    return window.confirm(
        'Delete ' + (name || 'this media file') + '?\n\n' +
        'The media record and its physical uploaded file will be permanently removed. Employee submissions will remain, but their link to the original media will be cleared.\n\n' +
        'This action cannot be undone.'
    );
}


function openCompletedVideoFromElement(element) {
    if (!element) return;

    const url = element.dataset.completedUrl || '';
    const fileName = element.dataset.completedName || 'Completed Video';
    const employee = element.dataset.completedEmployee || 'Employee';
    const folder = element.dataset.completedFolder || 'No folder';
    const submittedDate = element.dataset.completedDate || '—';

    if (!url) {
        if (window.mediaHubToast) window.mediaHubToast('This completed video file could not be found.');
        else window.alert('This completed video file could not be found.');
        return;
    }

    openCompletedVideo(url, fileName, employee, folder, submittedDate);
}

function openCompletedVideo(url, fileName, employee, folder, submittedDate) {
    const modal = document.getElementById('completedVideoModal');
    const player = document.getElementById('completedVideoPlayer');
    const fileLabel = document.getElementById('completedVideoFile');
    const employeeLabel = document.getElementById('completedVideoEmployee');
    const folderLabel = document.getElementById('completedVideoFolder');
    const dateLabel = document.getElementById('completedVideoDate');
    const downloadButton = document.getElementById('completedVideoDownload');

    if (!modal || !player || !url) return;

    fileLabel.textContent = fileName || 'Completed Video';
    employeeLabel.textContent = employee || 'Employee';
    folderLabel.textContent = folder || 'No folder';
    dateLabel.textContent = submittedDate || '—';
    downloadButton.href = url;
    downloadButton.setAttribute('download', fileName || 'completed-video');

    player.pause();
    player.src = url;
    player.load();

    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
    player.play().catch(function(){});
}

function closeCompletedVideo() {
    const modal = document.getElementById('completedVideoModal');
    const player = document.getElementById('completedVideoPlayer');

    if (player) {
        player.pause();
        player.removeAttribute('src');
        player.load();
    }

    if (modal) modal.classList.remove('open');
    document.body.style.overflow = '';
}

function openMediaActions(id, fileName) {
    const modal = document.getElementById('mediaActionModal');
    const fileLabel = document.getElementById('mediaActionFile');
    const downloadButton = document.getElementById('downloadMediaButton');
    const playButton = document.getElementById('playMediaButton');

    if (!modal) return;

    fileLabel.textContent = fileName || 'Selected video';
    downloadButton.href = 'download.php?id=' + encodeURIComponent(id);

    playButton.onclick = function () {
        closeMediaActions();
        openVideoPlayer(id, fileName);
    };

    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeMediaActions() {
    const modal = document.getElementById('mediaActionModal');
    if (modal) modal.classList.remove('open');

    if (!document.getElementById('videoPlayerModal')?.classList.contains('open')) {
        document.body.style.overflow = '';
    }
}

function openVideoPlayer(id, fileName) {
    const modal = document.getElementById('videoPlayerModal');
    const player = document.getElementById('mediaPlayer');
    const title = document.getElementById('videoPlayerTitle');
    const fileLabel = document.getElementById('videoPlayerFile');
    const downloadButton = document.getElementById('playerDownloadButton');

    if (!modal || !player) return;

    title.textContent = 'Video Preview';
    fileLabel.textContent = fileName || 'Video';
    player.src = 'stream.php?id=' + encodeURIComponent(id);
    downloadButton.href = 'download.php?id=' + encodeURIComponent(id);

    modal.classList.add('open');
    document.body.style.overflow = 'hidden';

    player.load();
    player.play().catch(function(){});
}

function closeVideoPlayer() {
    const modal = document.getElementById('videoPlayerModal');
    const player = document.getElementById('mediaPlayer');

    if (player) {
        player.pause();
        player.removeAttribute('src');
        player.load();
    }

    if (modal) modal.classList.remove('open');

    document.body.style.overflow = '';
}

(function(){
    const uploadForm = document.getElementById('videoUploadForm');
    const uploadButton = document.getElementById('uploadVideoButton');
    const uploadOverlay = document.getElementById('uploadLoadingOverlay');
    const uploadFileInput = uploadForm ? uploadForm.querySelector('input[type="file"]') : null;
    const uploadLoadingFile = document.getElementById('uploadLoadingFile');

    if(uploadForm && uploadButton && uploadOverlay){
        uploadForm.addEventListener('submit', function(event){
            // Let the browser perform the normal POST upload, but show the
            // loading screen immediately while the server receives the file.
            if(!uploadFileInput || !uploadFileInput.files || !uploadFileInput.files.length){
                return;
            }

            const files = Array.from(uploadFileInput.files);
            uploadLoadingFile.textContent = files.length === 1 ? files[0].name : files.length + ' videos selected';
            uploadOverlay.classList.add('show');
            uploadOverlay.setAttribute('aria-hidden','false');
            uploadButton.disabled = true;
            uploadButton.textContent = 'Uploading...';
            document.body.style.overflow = 'hidden';
        });
    }

    const cards = document.querySelectorAll('.summary-card[data-modal]');
    const mediaItems = document.querySelectorAll('.media-item[data-media-id]');
    const overlays = document.querySelectorAll('.modal-overlay');
    const sideModalButtons = document.querySelectorAll('[data-side-modal]');

    sideModalButtons.forEach(button => {
        button.addEventListener('click', function(){
            const target = button.dataset.sideModal;
            const modal = document.getElementById(target);
            if (modal) openModal(target);
        });
    });

    mediaItems.forEach(item => {
        item.addEventListener('click', function(event) {
            if (event.target.closest('.media-actions') || event.target.closest('form')) {
                return;
            }

            openMediaActions(
                item.dataset.mediaId,
                item.dataset.mediaName
            );
        });

        item.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openMediaActions(
                    item.dataset.mediaId,
                    item.dataset.mediaName
                );
            }
        });
    });

    function openModal(id){
        const modal = document.getElementById(id);
        if(!modal) return;
        modal.classList.add('open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal(modal){
        modal.classList.remove('open');
        document.body.style.overflow = '';
    }

    cards.forEach(card => {
        card.addEventListener('click', () => openModal(card.dataset.modal));
        card.addEventListener('keydown', event => {
            if(event.key === 'Enter' || event.key === ' '){
                event.preventDefault();
                openModal(card.dataset.modal);
            }
        });
    });

    overlays.forEach(modal => {
        modal.addEventListener('click', event => {
            if(event.target === modal) {
                if (modal.id === 'mediaActionModal') closeMediaActions();
                else if (modal.id === 'videoPlayerModal') closeVideoPlayer();
                else if (modal.id === 'completedVideoModal') closeCompletedVideo();
                else closeModal(modal);
            }
        });

        const closeButton = modal.querySelector('.close-modal');
        if (closeButton) {
            closeButton.addEventListener('click', () => {
                if (modal.id === 'videoPlayerModal') closeVideoPlayer();
                else if (modal.id === 'completedVideoModal') closeCompletedVideo();
                else closeModal(modal);
            });
        }
    });

    document.addEventListener('keydown', event => {
        if(event.key === 'Escape'){
            const player = document.getElementById('videoPlayerModal');
            const actions = document.getElementById('mediaActionModal');
            const completedPlayer = document.getElementById('completedVideoModal');

            if (completedPlayer && completedPlayer.classList.contains('open')) {
                closeCompletedVideo();
                return;
            }

            if (player && player.classList.contains('open')) {
                closeVideoPlayer();
                return;
            }

            if (actions && actions.classList.contains('open')) {
                closeMediaActions();
                return;
            }

            overlays.forEach(modal => {
                if(modal.classList.contains('open')) closeModal(modal);
            });
        }
    });
})();
</script>

</body>
</html>