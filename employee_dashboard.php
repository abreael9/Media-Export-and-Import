<?php

require_once "config.php";
require_employee();

$id = (int)($_SESSION["user_id"] ?? 0);
$fullName = $_SESSION["full_name"] ?? "Employee";
$username = $_SESSION["username"] ?? "Employee";

/* =========================================================
   DELETE A COMPLETED FILE FROM THIS EMPLOYEE'S FOLDER
   The database row is removed only when it belongs to the
   signed-in employee. Cloudinary files need API credentials
   for permanent remote deletion, so this does not fake that.
   ========================================================= */

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete_folder_file") {

    $postedToken = $_POST["csrf_token"] ?? "";
    $postedFileId = (int)($_POST["file_id"] ?? 0);
    $postedFolderId = (int)($_POST["folder_id"] ?? 0);

    if (!hash_equals($_SESSION["csrf_token"], $postedToken)) {
        $_SESSION["folder_delete_message"] = "Security check failed. Please try again.";
    } elseif ($postedFileId < 1 || $postedFolderId < 1) {
        $_SESSION["folder_delete_message"] = "Invalid file selected.";
    } else {
        $deleteStmt = $conn->prepare(
            "DELETE FROM employee_uploads
             WHERE id = ? AND employee_id = ? AND folder_id = ?"
        );

        if ($deleteStmt) {
            $deleteStmt->bind_param("iii", $postedFileId, $id, $postedFolderId);
            $deleteStmt->execute();

            $_SESSION["folder_delete_message"] = $deleteStmt->affected_rows > 0
                ? "File removed from your folder."
                : "File was not found or you do not have permission to delete it.";

            $deleteStmt->close();
        } else {
            $_SESSION["folder_delete_message"] = "Unable to delete the file. Please try again.";
        }
    }

    header("Location: employee_dashboard.php?page=folders&folder_id=" . $postedFolderId);
    exit;
}


/* =========================================================
   PAGE NAVIGATION
   ========================================================= */

$allowedPages = [
    "dashboard",
    "videos",
    "folders",
    "completed",
    "activity"
];

$page = $_GET["page"] ?? "dashboard";

if (!in_array($page, $allowedPages, true)) {
    $page = "dashboard";
}


/* =========================================================
   ASSIGNED VIDEOS
   ONLY VIDEOS ASSIGNED TO THIS EMPLOYEE
   ========================================================= */

$videos = [];

$stmt = $conn->prepare(
    "SELECT
        m.*,
        u.full_name AS uploader_name
     FROM media_files m
     JOIN users u ON u.id = m.uploaded_by
     WHERE m.assigned_to = ?
     ORDER BY m.id DESC"
);

if ($stmt) {

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $videos[] = $row;
    }

    $stmt->close();
}


/* =========================================================
   EMPLOYEE FOLDERS
   ========================================================= */

$folders = [];

$stmt2 = $conn->prepare(
    "SELECT
        f.*,
        COUNT(eu.id) AS upload_count
     FROM employee_folders f
     LEFT JOIN employee_uploads eu
        ON eu.folder_id = f.id
     WHERE f.employee_id = ?
     GROUP BY f.id
     ORDER BY f.id DESC"
);

if ($stmt2) {

    $stmt2->bind_param("i", $id);
    $stmt2->execute();

    $result2 = $stmt2->get_result();

    while ($row = $result2->fetch_assoc()) {
        $folders[] = $row;
    }

    $stmt2->close();
}


/* =========================================================
   COMPLETED WORK
   ONLY THIS EMPLOYEE'S SUBMISSIONS
   ========================================================= */

$completed = [];

$stmt3 = $conn->prepare(
    "SELECT
        eu.*,
        f.folder_name,
        m.file_name AS original_file
     FROM employee_uploads eu
     LEFT JOIN employee_folders f
        ON f.id = eu.folder_id
     LEFT JOIN media_files m
        ON m.id = eu.original_media_id
     WHERE eu.employee_id = ?
     ORDER BY eu.id DESC"
);

if ($stmt3) {

    $stmt3->bind_param("i", $id);
    $stmt3->execute();

    $result3 = $stmt3->get_result();

    while ($row = $result3->fetch_assoc()) {
        $completed[] = $row;
    }

    $stmt3->close();
}


/* =========================================================
   EMPLOYEE ACTIVITY
   SAME LOGIN_LOGS STRUCTURE USED BY ADMIN DASHBOARD
   ========================================================= */

$activities = [];

$stmt4 = $conn->prepare(
    "SELECT
        id,
        login_date,
        login_time,
        logout_time
     FROM login_logs
     WHERE user_id = ?
     ORDER BY id DESC
     LIMIT 50"
);

if ($stmt4) {

    $stmt4->bind_param("i", $id);
    $stmt4->execute();

    $result4 = $stmt4->get_result();

    while ($row = $result4->fetch_assoc()) {
        $activities[] = $row;
    }

    $stmt4->close();
}


/* =========================================================
   TODAY'S EMPLOYEE ACTIVITY
   ========================================================= */

$todayActivities = [];

$stmt5 = $conn->prepare(
    "SELECT
        id,
        login_date,
        login_time,
        logout_time
     FROM login_logs
     WHERE user_id = ?
       AND login_date = CURDATE()
     ORDER BY login_time DESC
     LIMIT 5"
);

if ($stmt5) {

    $stmt5->bind_param("i", $id);
    $stmt5->execute();

    $result5 = $stmt5->get_result();

    while ($row = $result5->fetch_assoc()) {
        $todayActivities[] = $row;
    }

    $stmt5->close();
}


/* =========================================================
   COUNTS
   ========================================================= */

$assignedCount = count($videos);
$folderCount = count($folders);
$completedCount = count($completed);
$activityCount = count($activities);


/* =========================================================
   TODAY LOGIN COUNT
   ========================================================= */

$todayLoginCount = count($todayActivities);


/* =========================================================
   OPEN SELECTED EMPLOYEE FOLDER
   Only allow folders and submissions owned by this employee.
   ========================================================= */

$selectedFolderId = (int)($_GET["folder_id"] ?? 0);
$selectedFolder = null;
$folderFiles = [];

if ($selectedFolderId > 0) {

    $folderStmt = $conn->prepare(
        "SELECT id, folder_name
         FROM employee_folders
         WHERE id = ? AND employee_id = ?
         LIMIT 1"
    );

    if ($folderStmt) {
        $folderStmt->bind_param("ii", $selectedFolderId, $id);
        $folderStmt->execute();
        $selectedFolder = $folderStmt->get_result()->fetch_assoc();
        $folderStmt->close();
    }

    if ($selectedFolder) {
        $filesStmt = $conn->prepare(
            "SELECT id, file_name, file_path, file_type, file_size,
                    status, uploaded_at
             FROM employee_uploads
             WHERE employee_id = ? AND folder_id = ?
             ORDER BY id DESC"
        );

        if ($filesStmt) {
            $filesStmt->bind_param("ii", $id, $selectedFolderId);
            $filesStmt->execute();
            $filesResult = $filesStmt->get_result();

            while ($fileRow = $filesResult->fetch_assoc()) {
                $folderFiles[] = $fileRow;
            }

            $filesStmt->close();
        }
    }
}


/* =========================================================
   HELPER
   ========================================================= */

function format_file_size($bytes)
{
    $bytes = (int)$bytes;

    if ($bytes <= 0) {
        return "—";
    }

    $units = ["B", "KB", "MB", "GB", "TB"];

    $i = min(
        (int)floor(log($bytes, 1024)),
        count($units) - 1
    );

    return round(
        $bytes / pow(1024, $i),
        1
    ) . " " . $units[$i];
}

/* =========================================================
   ACTIVITY 3 EVENT DATA
   One completed-file submission is delivered to JavaScript after
   the server-side event handlers finish. The session value is then
   cleared so a browser refresh does not replay the event.
   ========================================================= */
$activity3Event = $_SESSION["activity3_event"] ?? null;
unset($_SESSION["activity3_event"]);

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Employee Dashboard | MediaHub</title>

    <link
        rel="stylesheet"
        href="style.css"
    >

    <style>

        /* =========================================================
           MEDIAHUB BLUE WORKSPACE
           SAME VISUAL STYLE AS ADMIN DASHBOARD
           ========================================================= */

        :root {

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


        * {
            box-sizing:border-box;
        }


        html,
        body {

            margin:0;
            min-height:100%;

            background:var(--workspace);

        }


        body {

            font-family:
                "Segoe UI",
                Inter,
                Arial,
                sans-serif;

            color:var(--ink);

            font-size:14px;

            line-height:1.5;

            overflow-x:hidden;

        }


        button,
        input,
        select {

            font:inherit;

        }


        a {

            text-decoration:none;

        }


        /* =========================================================
           MAIN SHELL
           ========================================================= */

        html,
        body {

            height:100%;
            margin:0;

        }

        body {

            overflow:hidden;

        }

        .chaart-shell {

            height:100vh;
            min-height:0;
            overflow:hidden;

            display:grid;

            grid-template-columns:
                250px
                minmax(0,1fr)
                305px;

            background:var(--workspace);

        }


        /* =========================================================
           SIDEBAR
           ========================================================= */

        .chaart-sidebar {

            height:100vh;
            box-sizing:border-box;
            overflow:hidden;

            padding:30px 24px;

            background:#fff;

            border-right:1px solid #dfe6f1;

            min-height:100vh;

        }


        /* =========================================================
           BRAND
           ========================================================= */

        .brand {

            display:flex;

            align-items:center;

            gap:9px;

            font-size:20px;

            font-weight:800;

            color:#17388f;

            letter-spacing:-.45px;

            margin-bottom:36px;

        }


        .brand-bars {

            display:flex;

            align-items:flex-end;

            gap:3px;

            height:22px;

        }


        .brand-bars span {

            display:block;

            width:5px;

            border-radius:3px;

        }


        .brand-bars span:nth-child(1) {

            height:10px;

            background:#89a5ef;

        }


        .brand-bars span:nth-child(2) {

            height:16px;

            background:#416ee8;

        }


        .brand-bars span:nth-child(3) {

            height:22px;

            background:#17388f;

        }


        /* =========================================================
           PROFILE
           ========================================================= */

        .profile {

            text-align:center;

            padding-bottom:28px;

            border-bottom:1px solid var(--line);

            margin-bottom:25px;

        }


        .profile-avatar {

            width:72px;

            height:72px;

            border-radius:50%;

            margin:0 auto 10px;

            display:grid;

            place-items:center;

            background:
                linear-gradient(
                    145deg,
                    #c4d2f4,
                    #dce6ff
                );

            color:#17388f;

            font-size:21px;

            font-weight:800;

            box-shadow:
                0 8px 22px rgba(47,91,211,.12);

        }


        .profile h3 {

            margin:0;

            font-size:14px;

            color:#17233d;

        }


        .profile p {

            margin:5px 0 0;

            font-size:11px;

            color:var(--sub);

            word-break:break-all;

        }


        .profile-time {

            display:inline-flex;

            align-items:center;

            gap:5px;

            margin-top:8px;

            padding:3px 9px;

            border-radius:12px;

            background:#edf3ff;

            color:#2f5bd3;

            font-size:10px;

            font-weight:700;

        }


        /* =========================================================
           SIDEBAR NAVIGATION
           ========================================================= */

        .side-nav {

            display:grid;

            gap:5px;

        }


        .side-nav button {

            border:0;

            background:transparent;

            width:100%;

            display:flex;

            align-items:center;

            gap:12px;

            padding:11px 10px;

            border-radius:9px;

            color:#69758b;

            font-size:13px;

            font-weight:600;

            text-align:left;

            cursor:pointer;

            transition:.18s;

        }


        .side-nav button:hover,
        .side-nav button.active {

            color:#17388f;

            background:#edf3ff;

        }


        .side-nav .nav-icon {

            width:22px;

            text-align:center;

            font-size:15px;

        }


        /* =========================================================
           SIDEBAR BOTTOM
           ========================================================= */

        .side-bottom {

            margin-top:34px;

            padding-top:20px;

            border-top:1px solid var(--line);

        }


        .logout-link {

            display:flex;

            align-items:center;

            gap:12px;

            padding:10px;

            color:#69758b;

            text-decoration:none;

            font-size:13px;

            font-weight:600;

        }


        .logout-link:hover {

            color:#17388f;

        }


        /* =========================================================
           MAIN
           ========================================================= */

        .chaart-main {

            min-width:0;
            height:100vh;
            box-sizing:border-box;
            overflow-y:auto;
            overscroll-behavior:contain;

            padding:38px 42px 55px;

        }


        /* =========================================================
           TOP BAR
           ========================================================= */

        .topbar {

            display:flex;

            align-items:center;

            justify-content:space-between;

            gap:20px;

            margin-bottom:26px;

        }


        .welcome h1 {

            margin:0;

            font-size:30px;

            line-height:1.2;

            letter-spacing:-.65px;

            color:#17233d;

        }


        .welcome p {

            margin:6px 0 0;

            color:#69758b;

            font-size:13px;

        }


        .top-actions {

            display:flex;

            align-items:center;

            gap:10px;

        }


        .search-btn,
        .primary-action {

            height:40px;

            border-radius:9px;

            border:1px solid var(--line);

            background:#fff;

            color:#17388f;

            cursor:pointer;

        }


        .search-btn {

            width:42px;

            font-size:17px;

            box-shadow:
                0 4px 12px rgba(22,45,95,.05);

        }


        .search-btn:hover {

            background:#edf3ff;

            border-color:#c4d2f4;

        }


        .primary-action {

            padding:0 16px;

            background:
                linear-gradient(
                    135deg,
                    #17388f,
                    #416ee8
                );

            color:#fff;

            border-color:#2f5bd3;

            font-weight:700;

            font-size:12px;

            box-shadow:
                0 7px 18px rgba(47,91,211,.20);

        }


        .primary-action:hover {

            background:
                linear-gradient(
                    135deg,
                    #17388f,
                    #2f5bd3
                );

        }


        /* =========================================================
           VIEW SYSTEM
           ========================================================= */

        .employee-view {

            display:none;

        }


        .employee-view.active-view {

            display:block;

        }


        /* =========================================================
           PROJECT CARDS
           ========================================================= */

        .project-grid {

            display:grid;

            grid-template-columns:
                repeat(3,minmax(0,1fr));

            gap:18px;

            margin-bottom:30px;

        }


        .project-card {

            min-height:205px;

            padding:26px;

            border-radius:18px;

            color:#fff;

            position:relative;

            overflow:hidden;

            cursor:pointer;

            box-shadow:
                0 12px 30px rgba(22,45,95,.10);

            border:
                1px solid rgba(255,255,255,.18);

            transition:
                transform .2s,
                box-shadow .2s;

        }


        .project-card:hover {

            transform:translateY(-5px);

            box-shadow:
                0 20px 38px rgba(22,45,95,.16);

        }


        .project-card.purple {

            background:
                linear-gradient(
                    135deg,
                    #17388f,
                    #315ed7
                );

        }


        .project-card.aqua {

            background:
                linear-gradient(
                    135deg,
                    #315ed7,
                    #416ee8
                );

        }


        .project-card.orange {

            background:
                linear-gradient(
                    135deg,
                    #2447b3,
                    #416ee8
                );

        }


        .project-card h2 {

            font-size:25px;

            line-height:1.1;

            margin:42px 0 12px;

            max-width:220px;

            letter-spacing:-.35px;

        }


        .project-card .project-count {

            font-size:13px;

            opacity:.9;

        }


        .project-card .project-icon {

            position:absolute;

            right:23px;

            top:20px;

            font-size:19px;

            opacity:.8;

        }


        .project-card .progress {

            position:absolute;

            left:26px;

            right:26px;

            bottom:23px;

            height:6px;

            background:rgba(255,255,255,.24);

            border-radius:5px;

            overflow:hidden;

        }


        .project-card .progress span {

            display:block;

            height:100%;

            background:#fff;

            border-radius:5px;

        }


        .project-card .corner {

            position:absolute;

            right:25px;

            bottom:15px;

            font-size:24px;

            opacity:.65;

        }


        /* =========================================================
           CONTENT GRID
           ========================================================= */

        .content-grid {

            display:grid;

            grid-template-columns:
                minmax(0,1.2fr)
                minmax(260px,.8fr);

            gap:26px;

            align-items:start;

        }


        .section-title {

            display:flex;

            align-items:center;

            justify-content:space-between;

            margin-bottom:14px;

        }


        .section-title h2 {

            margin:0;

            font-size:19px;

            color:#17233d;

        }


        .section-title span {

            color:#69758b;

            font-size:12px;

        }


        /* =========================================================
           TASK / RECENT ROW
           ========================================================= */

        .tasks {

            display:grid;

            gap:12px;

        }


        .task-row {

            display:flex;

            align-items:center;

            gap:12px;

            padding:17px 18px;

            min-height:72px;

            background:#fff;

            border-radius:13px;

            border:1px solid #dfe6f1;

            box-shadow:
                0 6px 18px rgba(22,45,95,.05);

            min-width:0;

        }


        .task-accent {

            width:4px;

            height:48px;

            border-radius:4px;

            flex:none;

            background:#416ee8;

        }


        .task-row:nth-child(2) .task-accent {

            background:#17388f;

        }


        .task-row:nth-child(3) .task-accent {

            background:#89a5ef;

        }


        .task-info {

            min-width:0;

            flex:1;

        }


        .task-info strong {

            display:block;

            font-size:13px;

            color:#17233d;

            white-space:nowrap;

            overflow:hidden;

            text-overflow:ellipsis;

        }


        .task-info span {

            display:block;

            margin-top:3px;

            font-size:11px;

            color:#69758b;

            white-space:nowrap;

            overflow:hidden;

            text-overflow:ellipsis;

        }


        .task-status {

            width:24px;

            height:24px;

            border:1px solid #dce3ef;

            border-radius:50%;

            display:grid;

            place-items:center;

            flex:none;

            color:#2f5bd3;

            font-size:11px;

        }


        .task-status.done {

            background:#17388f;

            color:#fff;

            border-color:#17388f;

        }


        /* =========================================================
           STATISTICS
           ========================================================= */

        .statistics {

            display:grid;

            grid-template-columns:
                repeat(3,1fr);

            gap:12px;

        }


        .stat-box {

            background:#fff;

            border:1px solid #dfe6f1;

            border-radius:11px;

            padding:17px;

            min-height:112px;

            box-shadow:
                0 5px 15px rgba(22,45,95,.04);

        }


        .stat-box strong {

            display:block;

            font-size:24px;

            color:#17388f;

        }


        .stat-box span {

            display:block;

            margin-top:7px;

            color:#69758b;

            font-size:11px;

            line-height:1.35;

        }


        .stat-box.add {

            border-color:#b8c8eb;

            background:#f7f9ff;

            cursor:pointer;

        }


        /* =========================================================
           UPLOAD CARD
           ========================================================= */

        .upload-card {

            margin-top:26px;

            padding:24px;

            background:#fff;

            border:1px solid #dce3ef;

            border-radius:16px;

            box-shadow:
                0 8px 22px rgba(22,45,95,.06);

        }


        .upload-card h2 {

            font-size:18px;

            color:#17233d;

        }


        .upload-card form {

            display:grid;

            grid-template-columns:
                1.4fr
                .75fr
                auto;

            gap:10px;

            align-items:end;

        }


        .field {

            min-width:0;

        }


        .upload-card label {

            display:block;

            font-size:11px;

            color:#69758b;

            margin-bottom:7px;

            font-weight:650;

        }


        .upload-card input,
        .upload-card select {

            width:100%;

            min-height:44px;

            padding:10px 12px;

            font-size:12px;

            border:1px solid #dce3ef;

            border-radius:8px;

            background:#fff;

            color:#17233d;

            outline:none;

        }


        .upload-card input:focus,
        .upload-card select:focus {

            border-color:#7f9bea;

            box-shadow:
                0 0 0 3px rgba(47,91,211,.10);

        }


        .upload-card .btn {

            height:44px;

            margin-bottom:0;

        }


        .upload-help {

            color:#69758b;

            font-size:11px;

            margin:10px 0 0;

        }


        /* =========================================================
           BUTTONS
           ========================================================= */

        .btn {

            display:inline-flex;

            align-items:center;

            justify-content:center;

            gap:7px;

            border:0;

            min-height:40px;

            padding:0 15px;

            border-radius:9px;

            background:
                linear-gradient(
                    135deg,
                    #17388f,
                    #416ee8
                );

            color:#fff;

            font-size:12px;

            font-weight:700;

            cursor:pointer;

            text-decoration:none;

            box-shadow:
                0 7px 16px rgba(47,91,211,.18);

            transition:.2s;

        }


        .btn:hover {

            background:
                linear-gradient(
                    135deg,
                    #17388f,
                    #2f5bd3
                );

            transform:translateY(-1px);

        }


        .btn.secondary {

            background:#edf3ff;

            color:#17388f;

            border:1px solid #dce3ef;

            box-shadow:none;

        }


        .btn.secondary:hover {

            background:#e3ebff;

        }


        .btn.success {

            background:#20a56f;

        }


        /* =========================================================
           TABLE CARDS
           ========================================================= */

        .employee-card {

            background:#fff;

            border:1px solid #dce3ef;

            border-radius:16px;

            padding:24px;

            box-shadow:
                0 8px 22px rgba(22,45,95,.06);

            margin-bottom:20px;

        }


        .table-wrap {

            width:100%;

            overflow-x:auto;

            border:1px solid #edf0f5;

            border-radius:10px;

        }


        table {

            width:100%;

            border-collapse:collapse;

            font-size:13px;

        }


        th,
        td {

            padding:13px 11px;

            border-bottom:1px solid #edf0f5;

            text-align:left;

        }


        th {

            font-size:11px;

            text-transform:uppercase;

            letter-spacing:.45px;

            color:#66728a;

            background:#f8faff;

            font-weight:700;

        }


        td {

            color:#35425a;

        }


        tbody tr:hover {

            background:#fbfcff;

        }


        tbody tr:last-child td {

            border-bottom:0;

        }


        .detail-title {

            font-weight:700;

            color:#1b2944;

        }


        .nowrap {

            white-space:nowrap;

        }


        /* =========================================================
           BADGES
           ========================================================= */

        .badge {

            display:inline-block;

            padding:5px 10px;

            border-radius:20px;

            background:#edf1f7;

            color:#526078;

            font-size:11px;

            font-weight:700;

        }


        .badge.green {

            background:#e8f8ef;

            color:#168253;

        }


        .badge.blue {

            background:#eaf0ff;

            color:#2f5bd3;

        }


        .badge.orange {

            background:#fff4df;

            color:#b86c00;

        }


        .badge.red {

            background:#fff0f0;

            color:#b43d4b;

        }


        /* =========================================================
           EMPTY
           ========================================================= */

        .empty {

            padding:45px 20px;

            text-align:center;

            color:#8a94a6;

            font-size:13px;

        }


        .empty-icon {

            font-size:34px;

            margin-bottom:10px;

            color:#aeb8c8;

        }


        .empty strong {

            display:block;

            color:#526078;

            font-size:14px;

            margin-bottom:5px;

        }


        /* =========================================================
           FOLDERS
           ========================================================= */

        .folder-grid {

            display:grid;

            grid-template-columns:
                repeat(3,minmax(0,1fr));

            gap:15px;

        }


        .folder-card {

            display:block;
            color:inherit;
            text-decoration:none;
            cursor:pointer;
            background:#fff;

            border:1px solid #dce3ef;

            border-radius:13px;

            padding:19px;

            box-shadow:
                0 6px 18px rgba(22,45,95,.05);

            transition:.2s;

        }


        .folder-card:hover {

            transform:translateY(-3px);

            border-color:#b8c8eb;

            box-shadow:
                0 12px 25px rgba(22,45,95,.10);

        }


        .folder-icon {

            width:46px;

            height:46px;

            display:grid;

            place-items:center;

            border-radius:12px;

            background:#edf3ff;

            color:#2f5bd3;

            font-size:20px;

            margin-bottom:13px;

        }


        .folder-name {

            font-size:14px;

            font-weight:700;

            color:#17233d;

            word-break:break-word;

        }


        .folder-count {

            margin-top:5px;

            color:#69758b;

            font-size:11px;

        }


        .folder-file-actions {
            display:flex;
            align-items:center;
            gap:8px;
            flex-wrap:wrap;
        }

        .delete-file-form {
            display:inline;
            margin:0;
        }

        .delete-file-button {
            border:1px solid #f0c7cc;
            background:#fff3f4;
            color:#b42332;
            border-radius:8px;
            padding:9px 12px;
            font:inherit;
            font-size:11px;
            font-weight:700;
            cursor:pointer;
        }

        .delete-file-button:hover {
            background:#ffe5e8;
            border-color:#e7aab1;
        }

        .folder-delete-notice {
            margin:14px 0;
            padding:12px 15px;
            border-radius:9px;
            background:#edf8f1;
            color:#176b3a;
            border:1px solid #c9ead4;
            font-size:12px;
        }

        /* =========================================================
           ACTIVITY
           ========================================================= */

        .activity-list {

            display:grid;

            gap:10px;

        }


        .activity-item {

            display:flex;

            align-items:flex-start;

            gap:13px;

            padding:15px;

            background:#fff;

            border:1px solid #dfe6f1;

            border-radius:12px;

            box-shadow:
                0 5px 15px rgba(22,45,95,.04);

        }


        .activity-icon {

            width:38px;

            height:38px;

            border-radius:50%;

            display:grid;

            place-items:center;

            background:#edf3ff;

            color:#17388f;

            flex:none;

        }


        .activity-text {

            min-width:0;

            flex:1;

        }


        .activity-text strong {

            display:block;

            font-size:13px;

            color:#17233d;

        }


        .activity-text span {

            display:block;

            margin-top:4px;

            color:#69758b;

            font-size:11px;

        }


        /* =========================================================
           RIGHT SIDEBAR
           ========================================================= */

        .chaart-right {

            height:100vh;
            box-sizing:border-box;
            overflow:hidden;

            background:#fff;

            border-left:1px solid #dfe6f1;

            padding:38px 25px;

        }


        .calendar-head {

            display:flex;

            justify-content:space-between;

            align-items:center;

            margin-bottom:25px;

        }


        .calendar-head h2 {

            margin:0;

            color:#17388f;

            font-size:19px;

        }


        .bell {

            width:38px;

            height:38px;

            border:0;

            border-radius:10px;

            background:#edf3ff;

            color:#17388f;

            cursor:pointer;

        }


        .bell:hover {

            background:#e2eaff;

        }


        .calendar-month {

            display:flex;

            justify-content:space-between;

            align-items:center;

            margin-bottom:20px;

            color:#17233d;

        }


        .calendar-month strong {

            font-size:12px;

        }


        .calendar-month span {

            color:#a093a0;

            font-size:12px;

        }


        .calendar-grid {

            display:grid;

            grid-template-columns:
                repeat(7,1fr);

            gap:5px;

            margin-bottom:26px;

        }


        .calendar-grid .day-name {

            text-align:center;

            font-size:8px;

            color:#a396a3;

            font-weight:700;

            padding-bottom:4px;

        }


        .calendar-day {

            height:29px;

            display:grid;

            place-items:center;

            font-size:10px;

            color:#526078;

            border-radius:7px;

            position:relative;

        }


        .calendar-day.muted {

            color:#c6bdc7;

        }


        .calendar-day.today {

            background:
                linear-gradient(
                    135deg,
                    #17388f,
                    #416ee8
                );

            color:#fff;

            font-weight:800;

            box-shadow:
                0 5px 12px rgba(47,91,211,.20);

        }


        .calendar-day.has-event:after {

            content:'';

            position:absolute;

            width:4px;

            height:4px;

            margin-top:21px;

            border-radius:50%;

            background:#416ee8;

        }


        .schedule-title {

            color:#17233d;

            font-size:17px;

            margin:0 0 18px;

            font-weight:750;

        }


        .schedule-item {

            display:grid;

            grid-template-columns:
                43px
                5px
                minmax(0,1fr);

            gap:9px;

            align-items:start;

            margin-bottom:13px;

        }


        .schedule-time {

            font-size:11px;

            font-weight:800;

            color:#17388f;

        }


        .schedule-line {

            width:3px;

            min-height:31px;

            border-radius:4px;

            background:#89a5ef;

        }


        .schedule-info strong {

            display:block;

            font-size:10px;

            color:#69758b;

            font-weight:500;

        }


        .schedule-info span {

            display:block;

            margin-top:3px;

            font-size:11px;

            color:#17233d;

            font-weight:700;

            white-space:nowrap;

            overflow:hidden;

            text-overflow:ellipsis;

        }


        .right-note {

            margin-top:28px;

            padding:15px;

            border-radius:12px;

            background:#edf3ff;

            color:#69758b;

            font-size:10px;

            line-height:1.5;

        }


        .right-note strong {

            display:block;

            color:#17388f;

            font-size:11px;

            margin-bottom:5px;

        }


        /* =========================================================
           LIVE CLOCK
           ========================================================= */

        .live-clock {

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


        .live-dot {

            width:6px;

            height:6px;

            border-radius:50%;

            background:#20a56f;

            box-shadow:
                0 0 0 4px rgba(32,165,111,.10);

        }


        /* =========================================================
           ALERT
           ========================================================= */

        .workspace-alert {

            margin-bottom:18px;

        }


        .upload-alert {

            display:flex;

            align-items:center;

            gap:12px;

            padding:14px 16px;

            border-radius:12px;

            border:1px solid;

            background:#fff;

            box-shadow:
                0 4px 14px rgba(22,45,95,.06);

            font-size:13px;

            font-weight:600;

        }


        .upload-alert.success {

            border-color:#bcebd2;

            color:#177b52;

        }


        .upload-alert.error {

            border-color:#ffd2d2;

            color:#a53f3f;

        }


        .upload-alert-icon {

            width:28px;

            height:28px;

            display:grid;

            place-items:center;

            border-radius:50%;

            background:#edf3ff;

            flex:none;

        }


        .upload-alert-close {

            margin-left:auto;

            border:0;

            background:transparent;

            color:inherit;

            font-size:21px;

            cursor:pointer;

        }


        /* =========================================================
           RESPONSIVE
           ========================================================= */

        @media(max-width:1200px) {

            .chaart-shell {

                grid-template-columns:
                    225px
                    minmax(0,1fr)
                    270px;

            }

            .chaart-main {

                padding-left:30px;

                padding-right:30px;

            }

        }


        @media(max-width:1050px) {

            .chaart-shell {

                grid-template-columns:
                    220px
                    minmax(0,1fr);

            }

            .chaart-right {

                display:none;

            }

        }


        @media(max-width:900px) {

            .project-grid {

                grid-template-columns:
                    repeat(2,minmax(0,1fr));

            }

            .content-grid {

                grid-template-columns:1fr;

            }

            .folder-grid {

                grid-template-columns:
                    repeat(2,minmax(0,1fr));

            }

        }


        @media(max-width:820px) {

            html,
            body {
                height:auto;
            }

            body {
                overflow:auto;
            }

            .chaart-shell {
                height:auto;
                min-height:100vh;
                overflow:visible;
                display:block;
            }

            .chaart-main {
                height:auto;
                overflow:visible;
            }

            .chaart-sidebar,
            .chaart-right {
                height:auto;
                overflow:visible;
            }

            .chaart-shell {

                display:block;

            }

            .chaart-sidebar {

                min-height:auto;

                border-right:0;

                border-bottom:1px solid #dfe6f1;

                padding:18px;

            }

            .profile {

                display:none;

            }

            .brand {

                margin-bottom:15px;

            }

            .side-nav {

                display:flex;

                flex-wrap:wrap;

            }

            .side-nav button {

                width:auto;

            }

            .side-bottom {

                display:none;

            }

            .chaart-main {

                padding:25px 18px 40px;

            }

            .project-grid {

                grid-template-columns:1fr;

            }

            .project-card {

                min-height:185px;

            }

        }


        @media(max-width:560px) {

            .topbar {

                align-items:flex-start;

            }

            .top-actions {

                flex-wrap:wrap;

            }

            .welcome h1 {

                font-size:24px;

            }

            .project-card {

                min-height:175px;

                padding:22px;

            }

            .project-card h2 {

                font-size:23px;

            }

            .statistics {

                grid-template-columns:
                    1fr 1fr;

            }

            .upload-card form {

                grid-template-columns:1fr;

            }

            .folder-grid {

                grid-template-columns:1fr;

            }

            .employee-card {

                padding:18px;

            }

            .chaart-main {

                padding:22px 14px 35px;

            }

        }

    </style>

</head>


<body>


<div class="chaart-shell">


    <!-- =========================================================
         SIDEBAR
         ========================================================= -->

    <aside class="chaart-sidebar">


        <!-- BRAND -->

        <div class="brand">

            <div class="brand-bars">

                <span></span>
                <span></span>
                <span></span>

            </div>

            MediaHub

        </div>


        <!-- PROFILE -->

        <div class="profile">

            <div class="profile-avatar">

                <?= e(
                    strtoupper(
                        substr($fullName, 0, 1)
                    )
                ) ?>

            </div>


            <h3>

                <?= e($fullName) ?>

            </h3>


            <p>

                <?= e($username) ?>

            </p>


            <div class="profile-time">

                ● Employee

            </div>

        </div>


        <!-- SIDEBAR NAVIGATION -->

        <nav class="side-nav">


            <button
                type="button"
                class="<?= $page === "dashboard" ? "active" : "" ?>"
                data-page="dashboard"
            >

                <span class="nav-icon">⌂</span>

                Dashboard

            </button>


            <button
                type="button"
                class="<?= $page === "videos" ? "active" : "" ?>"
                data-page="videos"
            >

                <span class="nav-icon">▣</span>

                Assigned Videos

            </button>


            <button
                type="button"
                class="<?= $page === "folders" ? "active" : "" ?>"
                data-page="folders"
            >

                <span class="nav-icon">▰</span>

                My Folders

            </button>


            <button
                type="button"
                class="<?= $page === "completed" ? "active" : "" ?>"
                data-page="completed"
            >

                <span class="nav-icon">✓</span>

                Completed Work

            </button>


            <button
                type="button"
                class="<?= $page === "activity" ? "active" : "" ?>"
                data-page="activity"
            >

                <span class="nav-icon">◷</span>

                Activity

            </button>


        </nav>


        <!-- LOGOUT -->

        <div class="side-bottom">

            <a
                class="logout-link"
                href="logout.php"
            >

                <span class="nav-icon">↪</span>

                Logout

            </a>

        </div>


    </aside>



    <!-- =========================================================
         MAIN WORKSPACE
         ========================================================= -->

    <main class="chaart-main">

        <?php if (!empty($_SESSION["folder_delete_message"])): ?>
            <div class="folder-delete-notice">
                <?= e($_SESSION["folder_delete_message"]) ?>
            </div>
            <?php unset($_SESSION["folder_delete_message"]); ?>
        <?php endif; ?>


        <!-- SESSION MESSAGE -->

        <?php if (!empty($_SESSION["upload_message"])): ?>

            <div class="workspace-alert">

                <div
                    class="upload-alert
                    <?= ($_SESSION["upload_message_type"] ?? "error") === "success"
                        ? "success"
                        : "error" ?>"
                >

                    <span class="upload-alert-icon">

                        <?= ($_SESSION["upload_message_type"] ?? "error") === "success"
                            ? "✓"
                            : "!" ?>

                    </span>


                    <div>

                        <?= e($_SESSION["upload_message"]) ?>

                    </div>


                    <button
                        type="button"
                        class="upload-alert-close"
                        onclick="this.parentElement.remove()"
                    >

                        ×

                    </button>

                </div>

            </div>

            <?php
                unset($_SESSION["upload_message"]);
                unset($_SESSION["upload_message_type"]);
            ?>

        <?php endif; ?>



        <!-- =====================================================
             TOP BAR
             ===================================================== -->

        <div class="topbar">


            <div class="welcome">

                <h1 id="pageTitle">

                    <?php if ($page === "dashboard"): ?>

                        Hello, <?= e($fullName) ?>

                    <?php elseif ($page === "videos"): ?>

                        Assigned Videos

                    <?php elseif ($page === "folders"): ?>

                        My Folders

                    <?php elseif ($page === "completed"): ?>

                        Completed Work

                    <?php elseif ($page === "activity"): ?>

                        My Activity

                    <?php endif; ?>

                </h1>


                <p id="pageSubtitle">

                    <?php if ($page === "dashboard"): ?>

                        Today is
                        <?= e(date("l, d F Y")) ?>
                        · Here's your media workspace.

                    <?php elseif ($page === "videos"): ?>

                        Videos assigned to you by the administrator.

                    <?php elseif ($page === "folders"): ?>

                        Folders created by your employee account.

                    <?php elseif ($page === "completed"): ?>

                        Upload and manage your completed work.

                    <?php elseif ($page === "activity"): ?>

                        Your recent account activity.

                    <?php endif; ?>


                    <span class="live-clock">

                        <span class="live-dot"></span>

                        <span id="liveClock">
                            Live
                        </span>

                    </span>

                </p>

            </div>


            <div class="top-actions">


                <button
                    class="search-btn"
                    type="button"
                    title="Assigned Videos"
                    data-page-button="videos"
                >

                    ⌕

                </button>


                <button
                    class="primary-action"
                    type="button"
                    data-page-button="completed"
                >

                    ＋ Submit Completed Work

                </button>


            </div>


        </div>



        <!-- =====================================================
             DASHBOARD VIEW
             ===================================================== -->

        <section
            id="dashboard-view"
            class="employee-view
                <?= $page === "dashboard" ? "active-view" : "" ?>"
        >


            <!-- PROJECT CARDS -->

            <div class="project-grid">


                <div
                    class="project-card purple"
                    data-page-card="videos"
                    role="button"
                    tabindex="0"
                >

                    <span class="project-icon">
                        •••
                    </span>


                    <h2>
                        Assigned Videos
                    </h2>


                    <div class="project-count">

                        <?= $assignedCount ?>
                        assigned files

                    </div>


                    <div class="progress">

                        <span
                            style="width:
                            <?= $assignedCount > 0 ? 75 : 8 ?>%"
                        ></span>

                    </div>


                    <span class="corner">
                        ›
                    </span>

                </div>



                <div
                    class="project-card aqua"
                    data-page-card="folders"
                    role="button"
                    tabindex="0"
                >

                    <span class="project-icon">
                        •••
                    </span>


                    <h2>
                        My Folders
                    </h2>


                    <div class="project-count">

                        <?= $folderCount ?>
                        folders

                    </div>


                    <div class="progress">

                        <span
                            style="width:
                            <?= $folderCount > 0 ? 65 : 8 ?>%"
                        ></span>

                    </div>


                    <span class="corner">
                        ›
                    </span>

                </div>



                <div
                    class="project-card orange"
                    data-page-card="completed"
                    role="button"
                    tabindex="0"
                >

                    <span class="project-icon">
                        •••
                    </span>


                    <h2>
                        Completed Work
                    </h2>


                    <div class="project-count">

                        <?= $completedCount ?>
                        submissions

                    </div>


                    <div class="progress">

                        <span
                            style="width:
                            <?= $completedCount > 0 ? 75 : 8 ?>%"
                        ></span>

                    </div>


                    <span class="corner">
                        ›
                    </span>

                </div>


            </div>



            <!-- CONTENT -->

            <div class="content-grid">


                <!-- RECENT ASSIGNED VIDEOS -->

                <section>

                    <div class="section-title">

                        <h2>
                            Recent Assigned Videos
                        </h2>

                        <span>

                            <?= $assignedCount ?>
                            total files

                        </span>

                    </div>


                    <div class="tasks">


                        <?php if ($assignedCount === 0): ?>


                            <div class="task-row">

                                <div class="task-accent"></div>


                                <div class="task-info">

                                    <strong>
                                        No assigned videos
                                    </strong>

                                    <span>
                                        The administrator has not assigned
                                        any videos to you yet.
                                    </span>

                                </div>


                                <div class="task-status">
                                    ○
                                </div>

                            </div>


                        <?php else: ?>


                            <?php
                                $recentVideos =
                                    array_slice(
                                        $videos,
                                        0,
                                        5
                                    );
                            ?>


                            <?php foreach ($recentVideos as $video): ?>


                                <div class="task-row">

                                    <div class="task-accent"></div>


                                    <div class="task-info">

                                        <strong>

                                            <?= e(
                                                $video["file_name"]
                                            ) ?>

                                        </strong>


                                        <span>

                                            <?= e(
                                                format_file_size(
                                                    $video["file_size"] ?? 0
                                                )
                                            ) ?>

                                            ·

                                            <?= e(
                                                $video["uploader_name"]
                                            ) ?>

                                            ·

                                            <?= e(
                                                $video["uploaded_at"]
                                            ) ?>

                                        </span>

                                    </div>


                                    <div
                                        class="task-status
                                        <?= strtolower(
                                            $video["status"] ?? ""
                                        ) === "completed"
                                            ? "done"
                                            : "" ?>"
                                    >

                                        <?= strtolower(
                                            $video["status"] ?? ""
                                        ) === "completed"
                                            ? "✓"
                                            : "○" ?>

                                    </div>

                                </div>


                            <?php endforeach; ?>


                        <?php endif; ?>


                    </div>

                </section>



                <!-- STATISTICS -->

                <section>

                    <div class="section-title">

                        <h2>
                            Statistics
                        </h2>

                        <span>
                            My Overview
                        </span>

                    </div>


                    <div class="statistics">


                        <div class="stat-box">

                            <strong>
                                <?= $assignedCount ?>
                            </strong>

                            <span>
                                Assigned videos
                            </span>

                        </div>


                        <div class="stat-box">

                            <strong>
                                <?= $completedCount ?>
                            </strong>

                            <span>
                                Completed submissions
                            </span>

                        </div>


                        <div
                            class="stat-box add"
                            role="button"
                            tabindex="0"
                            data-page-card="activity"
                        >

                            <strong>
                                ＋
                            </strong>

                            <span>
                                View activity
                            </span>

                        </div>


                    </div>

                </section>


            </div>



            <!-- QUICK SUBMISSION -->

            <section class="upload-card">

                <div class="section-title">

                    <h2>
                        Submit Completed Work
                    </h2>

                    <span>
                        Employee Submission
                    </span>

                </div>


                <form
                    action="employee_upload.php?page=completed"
                    method="POST"
                    enctype="multipart/form-data"
                >


                    <div class="field">

                        <label>
                            Folder
                        </label>


                        <select
                            name="folder_id"
                            required
                        >

                            <option value="">
                                -- Select Folder --
                            </option>


                            <?php foreach ($folders as $folder): ?>

                                <option
                                    value="<?= (int)$folder["id"] ?>"
                                >

                                    <?= e(
                                        $folder["folder_name"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>


                        </select>

                    </div>



                    <div class="field">

                        <label>
                            Completed File
                        </label>


                        <input
                            type="file"
                            name="completed_file"
                            required
                        >

                    </div>



                    <div class="field">

                        <button
                            class="btn"
                            type="submit"
                        >

                            Submit Work

                        </button>

                    </div>


                </form>


                <p class="upload-help">

                    Your completed file will be submitted
                    under your employee account.

                </p>

            </section>


        </section>



        <!-- =====================================================
             ASSIGNED VIDEOS VIEW
             ===================================================== -->

        <section
            id="videos-view"
            class="employee-view
                <?= $page === "videos" ? "active-view" : "" ?>"
        >


            <div class="employee-card">


                <div class="section-title">

                    <h2>
                        Assigned Videos
                    </h2>

                    <span>

                        <?= $assignedCount ?>
                        assigned files

                    </span>

                </div>


                <?php if ($assignedCount === 0): ?>


                    <div class="empty">

                        <div class="empty-icon">
                            🎬
                        </div>

                        <strong>
                            No assigned videos
                        </strong>

                        <div>
                            The administrator has not assigned
                            any videos to your account yet.
                        </div>

                    </div>


                <?php else: ?>


                    <div class="table-wrap">

                        <table>

                            <thead>

                                <tr>

                                    <th>
                                        Video
                                    </th>

                                    <th>
                                        Uploaded By
                                    </th>

                                    <th>
                                        File Size
                                    </th>

                                    <th>
                                        Uploaded
                                    </th>

                                    <th>
                                        Status
                                    </th>

                                    <th>
                                        Action
                                    </th>

                                </tr>

                            </thead>


                            <tbody>


                                <?php foreach ($videos as $video): ?>


                                    <tr>


                                        <td class="detail-title">

                                            🎬

                                            <?= e(
                                                $video["file_name"]
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= e(
                                                $video["uploader_name"]
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= e(
                                                format_file_size(
                                                    $video["file_size"] ?? 0
                                                )
                                            ) ?>

                                        </td>


                                        <td class="nowrap">

                                            <?= e(
                                                $video["uploaded_at"]
                                            ) ?>

                                        </td>


                                        <td>


                                            <?php
                                                $videoStatus =
                                                    strtolower(
                                                        trim(
                                                            $video["status"]
                                                            ?? ""
                                                        )
                                                    );
                                            ?>


                                            <?php if (
                                                $videoStatus === "completed"
                                            ): ?>

                                                <span class="badge green">
                                                    Completed
                                                </span>

                                            <?php elseif (
                                                $videoStatus === "assigned"
                                            ): ?>

                                                <span class="badge blue">
                                                    Assigned
                                                </span>

                                            <?php elseif (
                                                $videoStatus === "pending"
                                            ): ?>

                                                <span class="badge orange">
                                                    Pending
                                                </span>

                                            <?php else: ?>

                                                <span class="badge">
                                                    <?= e(
                                                        $video["status"]
                                                        ?? "Assigned"
                                                    ) ?>
                                                </span>

                                            <?php endif; ?>


                                        </td>


                                        <td>


                                            <a
                                                class="btn"
                                                href="download.php?id=<?= (int)$video["id"] ?>"
                                            >

                                                ↓

                                                Download

                                            </a>


                                        </td>


                                    </tr>


                                <?php endforeach; ?>


                            </tbody>

                        </table>

                    </div>


                <?php endif; ?>


            </div>


        </section>



        <!-- =====================================================
             MY FOLDERS VIEW
             ===================================================== -->

        <section
            id="folders-view"
            class="employee-view
                <?= $page === "folders" ? "active-view" : "" ?>"
        >


            <!-- CREATE FOLDER -->

            <div class="upload-card">


                <div class="section-title">

                    <h2>
                        Create Employee Folder
                    </h2>

                    <span>
                        My Folders
                    </span>

                </div>


                <form
                    action="create_folder.php?page=folders"
                    method="POST"
                >


                    <div class="field">

                        <label>
                            Folder Name
                        </label>


                        <input
                            type="text"
                            name="folder_name"
                            placeholder="Example: HVAC Job 001"
                            required
                        >

                    </div>


                    <div class="field"></div>


                    <div class="field">

                        <button
                            class="btn"
                            type="submit"
                        >

                            ＋ Create Folder

                        </button>

                    </div>


                </form>


            </div>



            <!-- FOLDER LIST -->

            <div class="employee-card">


                <div class="section-title">

                    <h2>
                        My Folders
                    </h2>

                    <span>

                        <?= $folderCount ?>
                        folders

                    </span>

                </div>


                <?php if ($selectedFolder): ?>

                    <div class="section-title" style="margin-top:18px;">
                        <div>
                            <h2>📁 <?= e($selectedFolder["folder_name"]) ?></h2>
                            <span><?= count($folderFiles) ?> file(s) in this folder</span>
                        </div>

                        <a class="btn" href="employee_dashboard.php?page=folders">
                            ← Back to My Folders
                        </a>
                    </div>

                    <?php if (count($folderFiles) === 0): ?>

                        <div class="empty">
                            <div class="empty-icon">📂</div>
                            <strong>This folder is empty</strong>
                            <div>Submit completed work and select this folder to add files.</div>
                        </div>

                    <?php else: ?>

                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>File</th>
                                        <th>Type</th>
                                        <th>Size</th>
                                        <th>Status</th>
                                        <th>Submitted</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($folderFiles as $folderFile): ?>
                                        <?php
                                            $fileType = $folderFile["file_type"] ?? "application/octet-stream";
                                            $fileUrl = $folderFile["file_path"] ?? "";
                                            $isVideo = strpos($fileType, "video/") === 0;
                                            $isImage = strpos($fileType, "image/") === 0;
                                        ?>
                                        <tr>
                                            <td class="detail-title">
                                                <?= $isVideo ? "🎬" : ($isImage ? "🖼️" : "📄") ?>
                                                <?= e($folderFile["file_name"]) ?>
                                            </td>
                                            <td><?= e($fileType) ?></td>
                                            <td><?= e(format_file_size($folderFile["file_size"] ?? 0)) ?></td>
                                            <td>
                                                <span class="badge green">
                                                    <?= e(ucfirst($folderFile["status"] ?? "submitted")) ?>
                                                </span>
                                            </td>
                                            <td class="nowrap">
                                                <?= !empty($folderFile["uploaded_at"])
                                                    ? e(date("M d, Y · h:i A", strtotime($folderFile["uploaded_at"])))
                                                    : "—" ?>
                                            </td>
                                            <td>
                                                <?php if ($fileUrl !== ""): ?>
                                                    <div class="folder-file-actions">
                                                        <a class="btn"
                                                           href="<?= e($fileUrl) ?>"
                                                           target="_blank"
                                                           rel="noopener noreferrer">
                                                            ↗ Open / Download
                                                        </a>

                                                        <form class="delete-file-form"
                                                              method="POST"
                                                              action="employee_dashboard.php?page=folders&amp;folder_id=<?= (int)$selectedFolderId ?>"
                                                              onsubmit="return confirm('Are you sure you want to delete this file from your folder? This action cannot be undone.');">
                                                            <input type="hidden" name="action" value="delete_folder_file">
                                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                                                            <input type="hidden" name="file_id" value="<?= (int)$folderFile["id"] ?>">
                                                            <input type="hidden" name="folder_id" value="<?= (int)$selectedFolderId ?>">
                                                            <button class="delete-file-button" type="submit">🗑 Delete</button>
                                                        </form>
                                                    </div>
                                                <?php else: ?>
                                                    <span>File link unavailable</span>
                                                    <form class="delete-file-form"
                                                          method="POST"
                                                          action="employee_dashboard.php?page=folders&amp;folder_id=<?= (int)$selectedFolderId ?>"
                                                          onsubmit="return confirm('Are you sure you want to delete this file from your folder? This action cannot be undone.');">
                                                        <input type="hidden" name="action" value="delete_folder_file">
                                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
                                                        <input type="hidden" name="file_id" value="<?= (int)$folderFile["id"] ?>">
                                                        <input type="hidden" name="folder_id" value="<?= (int)$selectedFolderId ?>">
                                                        <button class="delete-file-button" type="submit">🗑 Delete</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                        <?php if ($isVideo && $fileUrl !== ""): ?>
                                            <tr>
                                                <td colspan="6">
                                                    <video controls preload="metadata"
                                                           style="width:100%;max-width:560px;border-radius:10px;background:#111;"
                                                           src="<?= e($fileUrl) ?>">
                                                        Your browser does not support video playback.
                                                    </video>
                                                </td>
                                            </tr>
                                        <?php elseif ($isImage && $fileUrl !== ""): ?>
                                            <tr>
                                                <td colspan="6">
                                                    <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener noreferrer">
                                                        <img src="<?= e($fileUrl) ?>"
                                                             alt="<?= e($folderFile["file_name"]) ?>"
                                                             loading="lazy"
                                                             style="max-width:220px;max-height:160px;object-fit:contain;border-radius:8px;">
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <?php endif; ?>

                <?php elseif ($selectedFolderId > 0): ?>

                    <div class="empty">
                        <div class="empty-icon">⚠️</div>
                        <strong>Folder not found</strong>
                        <div>This folder does not exist or you do not have permission to view it.</div>
                        <a class="btn" href="employee_dashboard.php?page=folders">Back to My Folders</a>
                    </div>

                <?php elseif ($folderCount === 0): ?>

                    <div class="empty">
                        <div class="empty-icon">📁</div>
                        <strong>No folders yet</strong>
                        <div>Create your first employee folder above.</div>
                    </div>

                <?php else: ?>

                    <div class="folder-grid">
                        <?php foreach ($folders as $folder): ?>
                            <a class="folder-card"
                               href="employee_dashboard.php?page=folders&amp;folder_id=<?= (int)$folder["id"] ?>"
                               aria-label="Open folder <?= e($folder["folder_name"]) ?>">
                                <div class="folder-icon">📁</div>
                                <div class="folder-name">
                                    <?= e($folder["folder_name"]) ?>
                                </div>
                                <div class="folder-count">
                                    <?= (int)$folder["upload_count"] ?> completed file(s)
                                </div>
                                <div class="folder-count" style="color:#315bd5;font-weight:600;margin-top:10px;">
                                    Open folder →
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>

                <?php endif; ?>


            </div>


        </section>



        <!-- =====================================================
             COMPLETED WORK VIEW
             ===================================================== -->

        <section
            id="completed-view"
            class="employee-view
                <?= $page === "completed" ? "active-view" : "" ?>"
        >


            <!-- UPLOAD -->

            <div class="upload-card">


                <div class="section-title">

                    <h2>
                        Upload Completed Work
                    </h2>

                    <span>
                        Employee Submission
                    </span>

                </div>


                <form
                    action="employee_upload.php?page=completed"
                    method="POST"
                    enctype="multipart/form-data"
                >


                    <div class="field">

                        <label>
                            Folder
                        </label>


                        <select
                            name="folder_id"
                            required
                        >

                            <option value="">
                                -- Select Folder --
                            </option>


                            <?php foreach ($folders as $folder): ?>

                                <option
                                    value="<?= (int)$folder["id"] ?>"
                                >

                                    <?= e(
                                        $folder["folder_name"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>


                        </select>

                    </div>



                    <div class="field">

                        <label>
                            Completed File
                        </label>


                        <input
                            type="file"
                            name="completed_file"
                            required
                        >

                    </div>



                    <div class="field">

                        <button
                            class="btn"
                            type="submit"
                        >

                            ↑ Submit Work

                        </button>

                    </div>


                </form>


                <p class="upload-help">

                    The file will be recorded under your employee account.

                </p>

            </div>



            <!-- COMPLETED FILES -->

            <div class="employee-card">


                <div class="section-title">

                    <h2>
                        My Completed Files
                    </h2>

                    <span>

                        <?= $completedCount ?>
                        submissions

                    </span>

                </div>


                <?php if ($completedCount === 0): ?>


                    <div class="empty">

                        <div class="empty-icon">
                            ✓
                        </div>

                        <strong>
                            No completed work
                        </strong>

                        <div>
                            You have not submitted any completed
                            files yet.
                        </div>

                    </div>


                <?php else: ?>


                    <div class="table-wrap">

                        <table>

                            <thead>

                                <tr>

                                    <th>
                                        Completed File
                                    </th>

                                    <th>
                                        Folder
                                    </th>

                                    <th>
                                        Original Media
                                    </th>

                                    <th>
                                        Status
                                    </th>

                                    <th>
                                        Submitted
                                    </th>

                                </tr>

                            </thead>


                            <tbody>


                                <?php foreach ($completed as $file): ?>


                                    <tr>


                                        <td class="detail-title">

                                            📄

                                            <?= e(
                                                $file["file_name"]
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= e(
                                                $file["folder_name"]
                                                ?? "No folder"
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= e(
                                                $file["original_file"]
                                                ?? "Not linked"
                                            ) ?>

                                        </td>


                                        <td>


                                            <?php
                                                $status =
                                                    strtolower(
                                                        trim(
                                                            $file["status"]
                                                            ?? ""
                                                        )
                                                    );
                                            ?>


                                            <?php if (
                                                $status === "submitted"
                                            ): ?>

                                                <span class="badge green">
                                                    Submitted
                                                </span>

                                            <?php elseif (
                                                $status === "approved"
                                            ): ?>

                                                <span class="badge green">
                                                    Approved
                                                </span>

                                            <?php elseif (
                                                $status === "rejected"
                                            ): ?>

                                                <span class="badge red">
                                                    Rejected
                                                </span>

                                            <?php else: ?>

                                                <span class="badge">
                                                    <?= e(
                                                        $file["status"]
                                                        ?? "Pending"
                                                    ) ?>
                                                </span>

                                            <?php endif; ?>


                                        </td>


                                        <td class="nowrap">

                                            <?= e(
                                                $file["uploaded_at"]
                                            ) ?>

                                        </td>


                                    </tr>


                                <?php endforeach; ?>


                            </tbody>

                        </table>

                    </div>


                <?php endif; ?>


            </div>


        </section>



        <!-- =====================================================
             ACTIVITY VIEW
             ===================================================== -->

        <section
            id="activity-view"
            class="employee-view
                <?= $page === "activity" ? "active-view" : "" ?>"
        >


            <div class="employee-card">


                <div class="section-title">

                    <h2>
                        My Activity
                    </h2>

                    <span>

                        <?= $activityCount ?>
                        recent sessions

                    </span>

                </div>


                <?php if ($activityCount === 0): ?>


                    <div class="empty">

                        <div class="empty-icon">
                            ◷
                        </div>

                        <strong>
                            No activity yet
                        </strong>

                        <div>
                            Your login activity will appear here.
                        </div>

                    </div>


                <?php else: ?>


                    <div class="activity-list">


                        <?php foreach ($activities as $activity): ?>


                            <div class="activity-item">


                                <div class="activity-icon">
                                    ↪
                                </div>


                                <div class="activity-text">


                                    <strong>
                                        Employee logged in
                                    </strong>


                                    <span>

                                        <?= e(
                                            date(
                                                "F d, Y",
                                                strtotime(
                                                    $activity["login_date"]
                                                )
                                            )
                                        ) ?>

                                        ·

                                        Login:
                                        <?= e(
                                            $activity["login_time"]
                                        ) ?>


                                        <?php if (
                                            !empty(
                                                $activity["logout_time"]
                                            )
                                        ): ?>

                                            ·

                                            Logout:
                                            <?= e(
                                                $activity["logout_time"]
                                            ) ?>

                                        <?php else: ?>

                                            ·

                                            <b style="color:#20a56f;">
                                                Online
                                            </b>

                                        <?php endif; ?>

                                    </span>


                                </div>


                            </div>


                        <?php endforeach; ?>


                    </div>


                <?php endif; ?>


            </div>


        </section>


    </main>



    <!-- =========================================================
         RIGHT SIDEBAR
         ========================================================= -->

    <aside class="chaart-right">


        <div class="calendar-head">

            <h2>
                Calendar
            </h2>


            <button
                class="bell"
                type="button"
                title="My Activity"
                data-page-button="activity"
            >

                ◷

            </button>

        </div>



        <?php

            $monthStart =
                strtotime(
                    date("Y-m-01")
                );

            $daysInMonth =
                (int)date(
                    "t",
                    $monthStart
                );

            $firstWeekday =
                (int)date(
                    "N",
                    $monthStart
                );

            $currentDay =
                (int)date("j");

        ?>



        <div class="calendar-month">

            <strong>

                <?= e(
                    date(
                        "M d, Y"
                    )
                ) ?>

            </strong>


            <span>
                •••
            </span>

        </div>



        <div class="calendar-grid">


            <?php
                foreach (
                    ["M","T","W","T","F","S","S"]
                    as $dayName
                ):
            ?>

                <div class="day-name">

                    <?= $dayName ?>

                </div>

            <?php endforeach; ?>



            <?php
                for (
                    $blank = 1;
                    $blank < $firstWeekday;
                    $blank++
                ):
            ?>

                <div class="calendar-day muted"></div>

            <?php endfor; ?>



            <?php
                for (
                    $day = 1;
                    $day <= $daysInMonth;
                    $day++
                ):
            ?>


                <?php

                    $hasEvent =
                        (
                            $day == $currentDay
                        );

                    $isToday =
                        (
                            $day === $currentDay
                        );

                ?>


                <div
                    class="calendar-day
                    <?= $isToday ? "today" : "" ?>
                    <?= $hasEvent && !$isToday
                        ? "has-event"
                        : "" ?>"
                >

                    <?= $day ?>

                </div>


            <?php endfor; ?>


        </div>



        <!-- TODAY'S ACTIVITY -->

        <h3 class="schedule-title">

            Today's Activity

        </h3>



        <?php if ($todayLoginCount === 0): ?>


            <div class="right-note">

                <strong>
                    No activity yet
                </strong>

                You have no login activity recorded today.

            </div>


        <?php else: ?>


            <?php foreach (
                $todayActivities as $activity
            ): ?>


                <div class="schedule-item">


                    <div class="schedule-time">

                        <?= e(
                            date(
                                "H:i",
                                strtotime(
                                    $activity["login_time"]
                                )
                            )
                        ) ?>

                    </div>


                    <div class="schedule-line"></div>


                    <div class="schedule-info">

                        <strong>
                            Login Activity
                        </strong>


                        <span>

                            <?= !empty(
                                $activity["logout_time"]
                            )
                                ? "Session completed"
                                : "Currently Online" ?>

                        </span>

                    </div>


                </div>


            <?php endforeach; ?>


        <?php endif; ?>



        <!-- INFORMATION -->

        <div class="right-note">


            <strong>
                Employee workspace
            </strong>


            View videos assigned by the administrator,
            manage your folders, submit completed work,
            and review your own activity.

        </div>


    </aside>


</div>



<!-- =========================================================
     JAVASCRIPT
     SIDEBAR VIEW SWITCHING
     ========================================================= -->

<script>

        /* =========================================================
           ACTIVITY 3 - DELEGATES & EVENTS
           Event: completedFileSubmitted
           One event -> multiple handlers -> anonymous/lambda handler
           ========================================================= */

        const activity3EventData = <?= json_encode(
            $activity3Event,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ) ?>;

        // Delegate/callback list. Each registered function receives the event data.
        const completedFileEventHandlers = [];

        function addCompletedFileEventHandler(handler) {
            if (typeof handler === "function") {
                completedFileEventHandlers.push(handler);
            }
        }

        function emitCompletedFileSubmitted(eventData) {
            const event = new CustomEvent("completedFileSubmitted", {
                detail: eventData
            });

            console.log("========================================");
            console.log("Activity 3 Event: completedFileSubmitted");
            console.log("Event Data:", event.detail);

            completedFileEventHandlers.forEach(function (handler) {
                handler(event);
            });

            document.dispatchEvent(event);
        }

        // Handler 1 - show that the submission was saved.
        addCompletedFileEventHandler(function (event) {
            console.log("Handler 1: Submission saved");
            console.log("Submission ID:", event.detail.submission_id);
        });

        // Handler 2 - show that activity logging was completed.
        addCompletedFileEventHandler(function (event) {
            console.log("Handler 2: Activity log recorded");
            console.log("Employee ID:", event.detail.employee_id);
        });

        // Handler 3 - show the user-facing response.
        addCompletedFileEventHandler(function (event) {
            console.log("Handler 3: Submission confirmation displayed");
            console.log("File:", event.detail.file_name);
            console.log("Folder:", event.detail.folder_name);
            console.log("Status:", event.detail.status);

            const message = document.createElement("div");
            message.style.cssText =
                "position:fixed;right:24px;bottom:24px;z-index:9999;" +
                "background:#17388f;color:#fff;padding:14px 18px;" +
                "border-radius:12px;box-shadow:0 12px 30px rgba(22,45,95,.20);" +
                "font:600 13px Segoe UI,Arial,sans-serif;";
            message.textContent = "Completed work submitted successfully: " + event.detail.file_name;
            document.body.appendChild(message);

            setTimeout(function () {
                message.remove();
            }, 4500);
        });

        // Anonymous/Lambda handler - intentionally written as an arrow function.
        addCompletedFileEventHandler((event) => {
            console.log("Lambda: New completed submission detected!");
            console.log("Event:", event.type);
            console.log("Employee:", event.detail.employee_name);
            console.log("Date/Time:", event.detail.submitted_at);
        });

        // Normal DOM listener receiving the same event.
        document.addEventListener("completedFileSubmitted", function (event) {
            console.log("Listener: completedFileSubmitted event received by the document.");
        });

        if (activity3EventData) {
            emitCompletedFileSubmitted(activity3EventData);
        }


document.addEventListener(
    "DOMContentLoaded",
    function () {


        const navButtons =
            document.querySelectorAll(
                ".side-nav button[data-page]"
            );


        const pageButtons =
            document.querySelectorAll(
                "[data-page-button]"
            );


        const pageCards =
            document.querySelectorAll(
                "[data-page-card]"
            );


        const views =
            document.querySelectorAll(
                ".employee-view"
            );


        const pageTitle =
            document.getElementById(
                "pageTitle"
            );


        const pageSubtitle =
            document.getElementById(
                "pageSubtitle"
            );


        const pageInformation = {

            dashboard: {

                title:
                    "Hello, <?= addslashes($fullName) ?>",

                subtitle:
                    "Today is <?= addslashes(date("l, d F Y")) ?> · Here's your media workspace."

            },

            videos: {

                title:
                    "Assigned Videos",

                subtitle:
                    "Videos assigned to you by the administrator."

            },

            folders: {

                title:
                    "My Folders",

                subtitle:
                    "Folders created by your employee account."

            },

            completed: {

                title:
                    "Completed Work",

                subtitle:
                    "Upload and manage your completed work."

            },

            activity: {

                title:
                    "My Activity",

                subtitle:
                    "Your recent account activity."

            }

        };


        function showPage(
            page,
            updateUrl = true
        ) {


            const allowedPages = [

                "dashboard",
                "videos",
                "folders",
                "completed",
                "activity"

            ];


            if (
                !allowedPages.includes(page)
            ) {

                page = "dashboard";

            }


            /* ---------------------------------------------
               Hide all views
               --------------------------------------------- */

            views.forEach(
                function (view) {

                    view.classList.remove(
                        "active-view"
                    );

                }
            );


            /* ---------------------------------------------
               Remove sidebar active
               --------------------------------------------- */

            navButtons.forEach(
                function (button) {

                    button.classList.remove(
                        "active"
                    );

                }
            );


            /* ---------------------------------------------
               Show selected view
               --------------------------------------------- */

            const selectedView =
                document.getElementById(
                    page + "-view"
                );


            if (selectedView) {

                selectedView.classList.add(
                    "active-view"
                );

            }


            /* ---------------------------------------------
               Activate sidebar
               --------------------------------------------- */

            navButtons.forEach(
                function (button) {

                    if (
                        button.dataset.page ===
                        page
                    ) {

                        button.classList.add(
                            "active"
                        );

                    }

                }
            );


            /* ---------------------------------------------
               Update top title
               --------------------------------------------- */

            if (
                pageInformation[page]
            ) {

                pageTitle.textContent =
                    pageInformation[
                        page
                    ].title;


                /*
                 * Keep live clock in dashboard subtitle.
                 */

                if (
                    page === "dashboard"
                ) {

                    pageSubtitle.innerHTML =
                        pageInformation[
                            page
                        ].subtitle +
                        ' <span class="live-clock">' +
                        '<span class="live-dot"></span>' +
                        '<span id="liveClock">Live</span>' +
                        '</span>';

                } else {

                    pageSubtitle.textContent =
                        pageInformation[
                            page
                        ].subtitle;

                }

            }


            /* ---------------------------------------------
               Update URL
               --------------------------------------------- */

            if (updateUrl) {

                const newUrl =
                    window.location.pathname +
                    "?page=" +
                    encodeURIComponent(page);

                window.history.pushState(
                    {
                        page: page
                    },
                    "",
                    newUrl
                );

            }


            /*
             * Scroll to top of workspace.
             */

            window.scrollTo({
                top:0,
                behavior:"smooth"
            });


            updateLiveClock();

        }



        /* =====================================================
           SIDEBAR
           ===================================================== */

        navButtons.forEach(
            function (button) {

                button.addEventListener(
                    "click",
                    function () {

                        showPage(
                            this.dataset.page
                        );

                    }
                );

            }
        );



        /* =====================================================
           TOP BUTTONS
           ===================================================== */

        pageButtons.forEach(
            function (button) {

                button.addEventListener(
                    "click",
                    function () {

                        showPage(
                            this.dataset.pageButton
                        );

                    }
                );

            }
        );



        /* =====================================================
           DASHBOARD CARDS
           ===================================================== */

        pageCards.forEach(
            function (card) {

                card.addEventListener(
                    "click",
                    function () {

                        showPage(
                            this.dataset.pageCard
                        );

                    }
                );


                card.addEventListener(
                    "keydown",
                    function (event) {

                        if (
                            event.key === "Enter" ||
                            event.key === " "
                        ) {

                            event.preventDefault();

                            showPage(
                                this.dataset.pageCard
                            );

                        }

                    }
                );

            }
        );



        /* =====================================================
           BROWSER BACK / FORWARD
           ===================================================== */

        window.addEventListener(
            "popstate",
            function () {

                const params =
                    new URLSearchParams(
                        window.location.search
                    );


                const page =
                    params.get("page") ||
                    "dashboard";


                showPage(
                    page,
                    false
                );

            }
        );



        /* =====================================================
           LIVE CLOCK
           ===================================================== */

        function updateLiveClock() {


            const clock =
                document.getElementById(
                    "liveClock"
                );


            if (!clock) {

                return;

            }


            const now =
                new Date();


            let hours =
                now.getHours();


            let minutes =
                now.getMinutes();


            let seconds =
                now.getSeconds();


            const ampm =
                hours >= 12
                    ? "PM"
                    : "AM";


            hours =
                hours % 12;


            hours =
                hours || 12;


            minutes =
                String(minutes)
                    .padStart(2, "0");


            seconds =
                String(seconds)
                    .padStart(2, "0");


            clock.textContent =
                hours +
                ":" +
                minutes +
                ":" +
                seconds +
                " " +
                ampm;

        }


        updateLiveClock();


        setInterval(
            updateLiveClock,
            1000
        );


    }
);

</script>


</body>

</html>