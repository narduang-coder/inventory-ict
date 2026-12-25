<?php
require_once __DIR__ . '/includes/config.php';

// ກວດສອບວ່າເຂົ້າສູ່ລະບົບແລ້ວຫຼືບໍ່
if (isLoggedIn()) {
    if ($_SESSION['role'] == 'admin') {
        header('Location: admin.php?admin=dashboard');
    } else {
        header('Location: user.php?user=dashboard');
    }
    exit();
}

// ດຶງຂໍ້ມູນຝ່າຍ
$stmt = $pdo->prepare("SELECT * FROM settings LIMIT 1");
$stmt->execute();
$school = $stmt->fetch();

// ໃຊ້ໂລໂກ້ໃໝ່ສຳລັບທັງ Favicon ແລະ ໂລໂກ້ໃນກ່ອງ Login (ໃຊ້ໄດ້ທັງ Localhost ແລະ Server)
$logoRel = 'assets/uploads/logos/ict-inventory-logo.png';
$logoDiskPath = __DIR__ . '/' . $logoRel;

if (is_file($logoDiskPath)) {
    $ver = filemtime($logoDiskPath);
    $logoUrl = assetUrl($logoRel) . '?v=' . $ver;
} else {
    $logoUrl = '';
}

// ປະມວນຜົນຟອມເຂົ້າສູ່ລະບົບ
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'ຂໍ້ມູນບໍ່ປອດໄພ';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '' || !enforceLoginRateLimit($username)) {
            $error = 'ຊື່ຜູ້ໃຊ້ ຫຼື ລະຫັດຜ່ານບໍ່ຖືກຕ້ອງ';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                clearFailedLogins($username);
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['fullname'] = $user['fullname'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['department'] = $user['department'] ?? '';
                $_SESSION['dept_id'] = $user['dept_id'] ?? null;
                logActivity("ຜູ້ໃຊ້ {$user['username']} ເຂົ້າສູ່ລະບົບ");
                header($user['role'] === 'admin' ? 'Location: admin.php?admin=dashboard' : 'Location: user.php?user=dashboard');
                exit();
            }
            recordFailedLogin($username);
            $error = 'ຊື່ຜູ້ໃຊ້ ຫຼື ລະຫັດຜ່ານບໍ່ຖືກຕ້ອງ';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="lo">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ລະບົບຄຸ້ມຄອງສາງ ICT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@100..900&display=swap" rel="stylesheet">
    <?php if ($logoUrl !== ''): ?>
        <link rel="icon" type="image/png" sizes="32x32" href="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>">
        <link rel="shortcut icon" href="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>">
        <link rel="apple-touch-icon" sizes="180x180" href="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }
        body {
            font-family: 'Noto Sans Lao', sans-serif;
            margin: 0;
            min-width: 320px;
            min-height: 100vh;
            color: #0b3477;
            background: #f3f8ff;
        }
        .login-page {
            position: relative;
            display: flex;
            min-height: 100vh;
            flex-direction: column;
            overflow: hidden;
            isolation: isolate;
            background:
                radial-gradient(ellipse at 50% 50%, rgba(255,255,255,.92) 0%, rgba(255,255,255,.7) 48%, transparent 76%),
                linear-gradient(180deg, #d9efff 0%, #f8fbff 48%, #e8f4ff 100%);
        }
        .login-page::before,
        .login-page::after {
            position: absolute;
            z-index: -1;
            right: 0;
            left: 0;
            content: "";
            pointer-events: none;
        }
        .login-page::before {
            top: 0;
            height: 34%;
            background:
                radial-gradient(ellipse at 78% 57%, rgba(62,183,255,.46), transparent 36%),
                linear-gradient(120deg, #063783 0%, #0756b5 58%, #08a0ef 100%);
            clip-path: polygon(0 0, 100% 0, 100% 74%, 87% 90%, 72% 100%, 55% 89%, 40% 83%, 25% 93%, 12% 84%, 0 69%);
        }
        .login-page::after {
            bottom: 0;
            height: 13%;
            background:
                linear-gradient(174deg, transparent 0 25%, #41b6ff 25.5% 38%, #0879db 38.5% 51%, #063b91 51.5% 100%);
            clip-path: polygon(0 46%, 16% 12%, 35% 20%, 54% 40%, 73% 32%, 88% 12%, 100% 0, 100% 100%, 0 100%);
        }
        .brand-hero {
            position: relative;
            display: flex;
            width: min(100% - 48px, 1080px);
            min-height: 238px;
            align-items: center;
            gap: 28px;
            margin: 0 auto;
            padding: 30px 0 42px;
            color: #fff;
        }
        .brand-hero::before,
        .brand-hero::after {
            position: absolute;
            z-index: -1;
            color: rgba(209, 238, 255, .16);
            pointer-events: none;
        }
        .brand-hero::before {
            right: 0;
            bottom: 7px;
            content: "\f1b3";
            font: 200px/1 "Font Awesome 6 Free";
            font-weight: 900;
        }
        .brand-hero::after {
            top: 28px;
            left: -48px;
            width: 48px;
            height: 48px;
            background-image: radial-gradient(circle, #d6efff 2px, transparent 3px);
            background-size: 18px 18px;
            content: "";
        }
        .brand-logo {
            display: flex;
            width: 180px;
            min-width: 180px;
            height: 112px;
            align-items: center;
            justify-content: center;
            border-right: 1px solid rgba(255,255,255,.75);
            padding-right: 26px;
        }
        .brand-logo img {
            display: block;
            width: 150px;
            max-height: 106px;
            object-fit: contain;
            filter: brightness(0) invert(1) drop-shadow(0 2px 3px rgba(0, 20, 70, .2));
        }
        .brand-copy {
            position: relative;
            z-index: 1;
            text-shadow: 0 2px 12px rgba(0, 35, 100, .2);
        }
        .brand-copy h1 {
            margin: 0;
            font-size: clamp(20px, 3vw, 29px);
            font-weight: 800;
            line-height: 1.5;
        }
        .brand-copy p {
            display: flex;
            align-items: center;
            gap: 14px;
            margin: 4px 0 0;
            color: rgba(255,255,255,.82);
            font-size: 18px;
        }
        .brand-copy p::before,
        .brand-copy p::after {
            width: 55px;
            height: 1px;
            background: rgba(255,255,255,.52);
            content: "";
        }
        .login-card {
            position: relative;
            width: min(100% - 40px, 584px);
            margin: -2px auto 90px;
            border: 1px solid rgba(255,255,255,.9);
            border-radius: 28px;
            background: rgba(255,255,255,.91);
            box-shadow: 0 18px 42px rgba(13, 93, 185, .23), 0 3px 8px rgba(13, 93, 185, .08);
            backdrop-filter: blur(14px);
        }
        .login-badge {
            position: absolute;
            top: -52px;
            left: 50%;
            display: grid;
            width: 96px;
            height: 96px;
            place-items: center;
            transform: translateX(-50%);
            border: 4px solid rgba(255,255,255,.86);
            border-radius: 50%;
            background: linear-gradient(145deg, #0879ed, #063c98 76%);
            box-shadow: 0 7px 17px rgba(3, 73, 164, .3);
            color: #fff;
            font-size: 42px;
        }
        .login-badge .badge-shield {
            position: absolute;
            right: 17px;
            bottom: 19px;
            padding: 2px;
            border-radius: 50%;
            background: #06449f;
            font-size: 20px;
        }
        .login-body {
            padding: 54px 34px 22px;
        }
        .login-title {
            margin: 0;
            color: #082f77;
            font-size: 32px;
            font-weight: 800;
            line-height: 1.45;
            text-align: center;
        }
        .login-subtitle {
            margin: 0;
            color: #506997;
            font-size: 18px;
            text-align: center;
        }
        .title-divider {
            position: relative;
            height: 1px;
            margin: 16px 0 18px;
            background: #e2eaf7;
        }
        .title-divider::after {
            position: absolute;
            top: -2px;
            left: 50%;
            width: 58px;
            height: 5px;
            transform: translateX(-50%);
            border-radius: 5px;
            background: linear-gradient(90deg, #0878ed, #39a7ff);
            content: "";
        }
        .login-field {
            margin-bottom: 16px;
        }
        .login-field label {
            display: block;
            margin: 0 0 6px 56px;
            color: #102f70;
            font-size: 17px;
            font-weight: 600;
        }
        .form-input {
            width: 100%;
            height: 58px;
            padding: 12px 52px 12px 58px;
            border: 1.5px solid #cfdaee;
            border-radius: 17px;
            background: rgba(255,255,255,.6);
            transition: border-color .2s, box-shadow .2s, background .2s;
            font-family: 'Noto Sans Lao', sans-serif;
            font-size: 17px;
            color: #1f2937;
        }
        .form-input::placeholder {
            color: #8c9bbb;
            opacity: 1;
        }
        .form-input:focus {
            border-color: #1683ed;
            outline: none;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(22, 131, 237, .12);
        }
        .input-icon {
            position: absolute;
            top: 50%;
            left: 22px;
            transform: translateY(-50%);
            color: #0566ce;
            font-size: 25px;
            pointer-events: none;
        }
        .input-wrap {
            position: relative;
        }
        .password-toggle {
            position: absolute;
            top: 50%;
            right: 17px;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #8798b9;
            cursor: pointer;
            font-size: 19px;
        }
        .password-toggle:hover,
        .password-toggle:focus-visible {
            color: #0759b5;
        }
        .btn-login {
            width: 100%;
            min-height: 64px;
            margin-top: 6px;
            border: 0;
            border-radius: 18px;
            background: linear-gradient(110deg, #0876eb 0%, #0754c2 55%, #06439f 100%);
            box-shadow: 0 10px 18px rgba(3, 84, 191, .24);
            color: #fff;
            font-family: 'Noto Sans Lao', sans-serif;
            font-size: 21px;
            font-weight: 700;
            cursor: pointer;
            transition: transform .2s, box-shadow .2s;
        }
        .btn-login i {
            margin-right: 10px;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 13px 22px rgba(3, 84, 191, .32);
        }
        .btn-login:focus-visible {
            outline: 3px solid rgba(8, 118, 235, .35);
            outline-offset: 3px;
        }
        .login-hint {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 18px;
            margin: 20px 0 0;
            color: #315aab;
            font-size: 15px;
        }
        .login-hint::before,
        .login-hint::after {
            width: 72px;
            height: 1px;
            background: #c5d3eb;
            content: "";
        }
        .login-footer {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            margin: auto 0 22px;
            padding: 16px 20px 0;
            color: #fff;
            font-size: 14px;
            text-shadow: 0 1px 5px rgba(0, 35, 100, .32);
        }
        .login-footer i {
            font-size: 25px;
        }
        .alert {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: -10px 0 18px;
            padding: 12px 16px;
            border: 1px solid #fecaca;
            border-radius: 12px;
            background: #fef2f2;
            color: #dc2626;
        }
        @media (max-width: 600px) {
            .login-page::before {
                height: 31%;
            }
            .login-page::after {
                height: 11%;
            }
            .brand-hero {
                width: min(100% - 32px, 500px);
                min-height: 200px;
                gap: 16px;
                padding: 22px 0 34px;
            }
            .brand-hero::before {
                right: -25px;
                font-size: 130px;
            }
            .brand-logo {
                width: 112px;
                min-width: 112px;
                height: 88px;
                padding-right: 14px;
            }
            .brand-logo img {
                width: 96px;
                max-height: 82px;
            }
            .brand-copy h1 {
                font-size: clamp(16px, 4vw, 21px);
                line-height: 1.45;
            }
            .brand-copy p {
                gap: 7px;
                font-size: 13px;
            }
            .brand-copy p::before,
            .brand-copy p::after {
                width: 20px;
            }
            .login-card {
                width: min(100% - 28px, 480px);
                margin: 0 auto 70px;
                border-radius: 24px;
            }
            .login-body {
                padding: 56px 22px 22px;
            }
            .login-title {
                font-size: 28px;
            }
            .login-subtitle {
                font-size: 16px;
            }
            .title-divider {
                margin: 16px 0 20px;
            }
            .login-field {
                margin-bottom: 16px;
            }
            .login-field label {
                font-size: 15px;
            }
            .form-input {
                height: 54px;
                font-size: 15px;
            }
            .input-icon {
                font-size: 22px;
            }
            .btn-login {
                min-height: 60px;
                font-size: 19px;
            }
            .login-hint {
                gap: 10px;
                font-size: 13px;
            }
            .login-hint::before,
            .login-hint::after {
                width: 38px;
            }
            .login-footer {
                margin-bottom: 18px;
                font-size: 12px;
            }
        }
        @media (max-width: 360px) {
            .brand-hero {
                gap: 10px;
            }
            .brand-logo {
                width: 96px;
                min-width: 96px;
            }
            .brand-logo img {
                width: 82px;
            }
            .brand-copy p::before,
            .brand-copy p::after {
                display: none;
            }
            .login-body {
                padding-right: 17px;
                padding-left: 17px;
            }
        }
    </style>
</head>

<body>
    <div class="login-page">
        <header class="brand-hero">
            <div class="brand-logo">
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="ICT Inventory Logo">
                <?php else: ?>
                    <i class="fas fa-server text-white text-5xl" aria-hidden="true"></i>
                <?php endif; ?>
            </div>
            <div class="brand-copy">
                <h1><?php echo $school ? htmlspecialchars($school['school_name']) : 'ຝ່າຍເຕັກໂນໂລຊີ ການສື່ສານ ຂໍ້ມູນຂ່າວສານ'; ?></h1>
                <p>ລະບົບຄຸ້ມຄອງສາງ ICT</p>
            </div>
        </header>

        <main class="login-card">
            <div class="login-badge" aria-hidden="true">
                <i class="fas fa-user"></i>
                <i class="fas fa-shield-alt badge-shield"></i>
            </div>
            <div class="login-body">
                <h2 class="login-title">ເຂົ້າສູ່ລະບົບ</h2>
                <p class="login-subtitle">Login to ICT Inventory</p>
                <div class="title-divider" aria-hidden="true"></div>

                <?php if ($error !== null): ?>
                    <div class="alert" role="alert">
                        <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="login-field">
                        <label for="username">ຊື່ຜູ້ໃຊ້</label>
                        <div class="input-wrap">
                            <span class="input-icon" aria-hidden="true">
                                <i class="fas fa-user"></i>
                            </span>
                            <input type="text" id="username" name="username" class="form-input" placeholder="ປ້ອນຊື່ຜູ້ໃຊ້..." autocomplete="username" required>
                        </div>
                    </div>

                    <div class="login-field">
                        <label for="password">ລະຫັດຜ່ານ</label>
                        <div class="input-wrap">
                            <span class="input-icon" aria-hidden="true">
                                <i class="fas fa-lock"></i>
                            </span>
                            <input type="password" name="password" id="password" class="form-input" placeholder="ປ້ອນລະຫັດຜ່ານ..." autocomplete="current-password" required>
                            <button type="button" onclick="togglePassword()" class="password-toggle" aria-label="ສະແດງ ຫຼື ຊ່ອນລະຫັດຜ່ານ">
                                <i class="fas fa-eye" id="toggleIcon" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn-login">
                        <i class="fas fa-sign-in-alt" aria-hidden="true"></i>
                        ເຂົ້າສູ່ລະບົບ
                    </button>
                </form>

                <p class="login-hint">ກະລຸນາປ້ອນຊື່ຜູ້ໃຊ້</p>
            </div>
        </main>

        <footer class="login-footer">
            <i class="fas fa-shield-alt" aria-hidden="true"></i>
            <span>ICT Inventory System&nbsp; | &nbsp;EDL</span>
        </footer>
    </div>

    <script>
        function togglePassword() {
            const password = document.getElementById('password');
            const icon = document.getElementById('toggleIcon');
            if (password.type === 'password') {
                password.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                password.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }
    </script>
</body>
</html>