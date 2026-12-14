<?php
require_once "config.php";

if (isset($_SESSION["user_id"])) {
    header("Location: " . ($_SESSION["role"] === "admin" ? "admin_dashboard.php" : "employee_dashboard.php"));
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    $stmt = $conn->prepare("SELECT id, username, password, full_name, role FROM users WHERE username = ? AND status = 'active' LIMIT 1");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user["password"])) {
        session_regenerate_id(true);

        $_SESSION["user_id"] = $user["id"];
        $_SESSION["username"] = $user["username"];
        $_SESSION["full_name"] = $user["full_name"];
        $_SESSION["role"] = $user["role"];

        $ip = $_SERVER["REMOTE_ADDR"] ?? "";
        $stmt = $conn->prepare("INSERT INTO login_logs (user_id, login_date, login_time, ip_address) VALUES (?, CURDATE(), CURTIME(), ?)");
        $stmt->bind_param("is", $user["id"], $ip);
        $stmt->execute();
        $stmt->close();

        log_activity($conn, $user["id"], "LOGIN", "User logged into the system.");

        header("Location: " . ($user["role"] === "admin" ? "admin_dashboard.php" : "employee_dashboard.php"));
        exit;
    }

    $error = "Invalid username or password.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Media Import & Export Tool System | Login</title>

<style>
*{margin:0;padding:0;box-sizing:border-box}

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
}

body{
    min-height:100vh;
    font-family:"Segoe UI",Inter,Arial,sans-serif;
    background:#f5f8fd;
    color:var(--text);
}

.page{
    min-height:100vh;
    position:relative;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:45px;
    overflow:hidden;
}

/* Background shapes */
.shape{
    position:absolute;
    pointer-events:none;
    border-radius:70px;
    transform:rotate(35deg);
}

.shape1{
    width:430px;height:430px;
    left:-220px;top:-110px;
    background:#c4d2f4;
}

.shape2{
    width:390px;height:390px;
    left:65px;top:-300px;
    background:#dce6ff;
}

.shape3{
    width:430px;height:430px;
    right:-205px;bottom:-205px;
    background:#315ed7;
}

.shape4{
    width:260px;height:260px;
    right:-100px;bottom:90px;
    background:#89a5ef;
}

/* Main container */
.login-shell{
    position:relative;
    z-index:2;
    width:min(1120px,100%);
    min-height:650px;
    display:grid;
    grid-template-columns:1.2fr .8fr;
    background:#fff;
    border-radius:25px;
    overflow:hidden;
    box-shadow:0 28px 80px rgba(30,55,115,.16);
}

/* LEFT PANEL */
.media-panel{
    position:relative;
    overflow:hidden;
    padding:50px;
    color:#fff;
    background:
        radial-gradient(circle at 90% 15%,rgba(255,255,255,.17),transparent 24%),
        linear-gradient(145deg,#17398f,#315ed8 55%,#5f7fe3);
}

.media-panel:before{
    content:"";
    position:absolute;
    width:520px;
    height:520px;
    right:-250px;
    top:-180px;
    border:55px solid rgba(255,255,255,.08);
    border-radius:50%;
}

.media-panel:after{
    content:"";
    position:absolute;
    width:450px;
    height:450px;
    left:-270px;
    bottom:-250px;
    border:1px solid rgba(255,255,255,.13);
    border-radius:50%;
}

.brand{
    position:relative;
    z-index:3;
    display:flex;
    align-items:center;
    gap:14px;
}

.brand-icon{
    width:50px;
    height:50px;
    display:grid;
    place-items:center;
    border-radius:14px;
    background:rgba(255,255,255,.15);
    border:1px solid rgba(255,255,255,.25);
    font-size:22px;
}

.brand-title{
    font-size:18px;
    font-weight:800;
}

.brand-sub{
    margin-top:4px;
    font-size:10px;
    letter-spacing:1.4px;
    color:#dce6ff;
}

.hero{
    position:relative;
    z-index:3;
    margin-top:70px;
    max-width:590px;
}

.eyebrow{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:9px 14px;
    border-radius:25px;
    background:rgba(255,255,255,.13);
    border:1px solid rgba(255,255,255,.17);
    color:#fff;
    font-size:11px;
    font-weight:700;
}

.live-dot{
    width:7px;
    height:7px;
    border-radius:50%;
    background:#baffd8;
    box-shadow:0 0 9px #baffd8;
}

.hero h1{
    margin-top:24px;
    font-size:58px;
    line-height:1.02;
    letter-spacing:-2px;
    font-weight:800;
}

.hero h1 span{
    color:#dce6ff;
}

.hero p{
    margin-top:22px;
    max-width:510px;
    color:#e1e8ff;
    font-size:16px;
    line-height:1.75;
}

/* RIGHT LOGIN PANEL */
.login-panel{
    display:flex;
    align-items:center;
    justify-content:center;
    padding:55px;
    background:#fff;
}

.login-card{
    width:100%;
    max-width:390px;
}

.login-logo{
    width:62px;
    height:62px;
    display:grid;
    place-items:center;
    margin-bottom:25px;
    border-radius:18px;
    background:var(--blue-soft);
    color:var(--blue);
    font-size:25px;
}

.login-card h2{
    color:#111c34;
    font-size:32px;
    font-weight:800;
    letter-spacing:-.8px;
}

.intro{
    margin-top:9px;
    margin-bottom:31px;
    color:var(--muted);
    font-size:14px;
    line-height:1.6;
}

/* Error */
.alert{
    margin-bottom:19px;
    padding:13px 14px;
    border-radius:10px;
    background:#fff1f1;
    border:1px solid #ffd5d5;
    color:#a83c3c;
    font-size:12px;
}

/* Form */
.field{
    margin-bottom:20px;
}

.field label{
    display:block;
    margin-bottom:8px;
    color:#354158;
    font-size:11px;
    font-weight:800;
    letter-spacing:.6px;
}

.input-wrap{
    position:relative;
}

.field-icon{
    position:absolute;
    z-index:2;
    left:15px;
    top:50%;
    transform:translateY(-50%);
    color:#8995aa;
    font-size:14px;
}

.input-wrap input{
    width:100%;
    height:52px;
    padding:0 46px;
    border:1px solid var(--border);
    border-radius:10px;
    outline:none;
    background:#fff;
    color:var(--text);
    font-size:14px;
    transition:.2s;
}

.input-wrap input::placeholder{
    color:#a6afbd;
}

.input-wrap input:focus{
    border-color:var(--blue-bright);
    box-shadow:0 0 0 4px rgba(65,110,232,.11);
}

.toggle{
    position:absolute;
    right:13px;
    top:50%;
    transform:translateY(-50%);
    border:0;
    background:transparent;
    color:#63718a;
    cursor:pointer;
    font-size:11px;
    font-weight:700;
}

/* Login button */
.login-button{
    width:100%;
    height:52px;
    border:0;
    border-radius:10px;
    color:#fff;
    background:linear-gradient(135deg,#2447b3,#416ee8);
    box-shadow:0 10px 22px rgba(47,91,211,.24);
    cursor:pointer;
    font-size:14px;
    font-weight:800;
    letter-spacing:.2px;
    transition:.2s;
}

.login-button:hover{
    transform:translateY(-2px);
    box-shadow:0 14px 28px rgba(47,91,211,.3);
}

.login-button:active{
    transform:translateY(0);
}

.login-button:disabled{
    opacity:.7;
    cursor:wait;
    transform:none;
}

/* Footer */
.security{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    margin-top:23px;
    color:#7f8b9e;
    font-size:11px;
}

.security-dot{
    width:7px;
    height:7px;
    border-radius:50%;
    background:var(--green);
    box-shadow:0 0 8px rgba(32,165,111,.4);
}

.footer{
    margin-top:20px;
    text-align:center;
    color:#9aa3b1;
    font-size:10px;
    line-height:1.7;
}

/* Responsive */
@media(max-width:900px){
    .page{padding:20px}
    .login-shell{
        grid-template-columns:1fr;
        max-width:550px;
    }
    .media-panel{
        min-height:470px;
    }
    .hero{
        margin-top:48px;
    }
}

@media(max-width:560px){
    .login-shell{
        border-radius:18px;
    }

    .media-panel{
        padding:30px;
        min-height:500px;
    }

    .hero h1{
        font-size:43px;
    }

    .hero p{
        font-size:14px;
    }

    .login-panel{
        padding:35px 27px;
    }

    .login-card h2{
        font-size:28px;
    }
}
</style>
</head>

<body>

<div class="page">

    <div class="shape shape1"></div>
    <div class="shape shape2"></div>
    <div class="shape shape3"></div>
    <div class="shape shape4"></div>

    <main class="login-shell">

        <!-- MEDIA BRANDING -->
        <section class="media-panel">

            <div class="brand">
                <div class="brand-icon">▶</div>

                <div>
                    <div class="brand-title">MediaHub</div>
                    <div class="brand-sub">
                        MEDIA IMPORT & EXPORT TOOL SYSTEM
                    </div>
                </div>
            </div>

            <div class="hero">

                <div class="eyebrow">
                    <span class="live-dot"></span>
                    Media Operations Workspace
                </div>

                <h1>
                    Import.<br>
                    Edit.<br>
                    <span>Export.</span>
                </h1>

                <p>
                    Your simple workspace for managing video footage,
                    editing assignments, downloads, and completed
                    media submissions.
                </p>

            </div>

        </section>

        <!-- LOGIN -->
        <section class="login-panel">

            <div class="login-card">

                <div class="login-logo">▶</div>

                <h2>User Login</h2>

                <p class="intro">
                    Welcome back! Sign in to continue to your
                    Media Import & Export workspace.
                </p>

                <?php if ($error): ?>
                    <div class="alert">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" id="loginForm">

                    <div class="field">

                        <label for="username">
                            USERNAME
                        </label>

                        <div class="input-wrap">

                            <span class="field-icon">♙</span>

                            <input
                                type="text"
                                name="username"
                                id="username"
                                placeholder="Enter your username"
                                autocomplete="username"
                                required
                            >

                        </div>

                    </div>

                    <div class="field">

                        <label for="password">
                            PASSWORD
                        </label>

                        <div class="input-wrap">

                            <span class="field-icon">●</span>

                            <input
                                type="password"
                                name="password"
                                id="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                class="toggle"
                                id="togglePassword"
                            >
                                Show
                            </button>

                        </div>

                    </div>

                    <button
                        class="login-button"
                        id="loginButton"
                        type="submit"
                    >
                        <span id="buttonText">
                            LOGIN
                        </span>
                    </button>

                </form>

                <div class="footer">
                    Media Import & Export Tool System<br>
                </div>

            </div>

        </section>

    </main>
</div>

<script>
const form = document.getElementById("loginForm");
const username = document.getElementById("username");
const password = document.getElementById("password");
const togglePassword = document.getElementById("togglePassword");
const loginButton = document.getElementById("loginButton");
const buttonText = document.getElementById("buttonText");

/* INPUT EVENT */
username.addEventListener("input", function () {

    username.style.borderColor =
        username.value.trim().length >= 3
            ? "#20a56f"
            : "#dce3ef";

});

/* KEYBOARD EVENT */
password.addEventListener("keydown", function (event) {

    if (event.key === "Enter") {
        form.requestSubmit();
    }

});

/* CLICK EVENT */
togglePassword.addEventListener("click", function () {

    const hidden = password.type === "password";

    password.type = hidden ? "text" : "password";
    togglePassword.textContent = hidden ? "Hide" : "Show";

});

/* FORM SUBMISSION EVENT */
form.addEventListener("submit", function (event) {

    if (
        username.value.trim() === "" ||
        password.value === ""
    ) {

        event.preventDefault();

        alert("Please enter both username and password.");

        return;
    }

    loginButton.disabled = true;
    buttonText.textContent = "LOGGING IN...";

});
</script>

</body>
</html>