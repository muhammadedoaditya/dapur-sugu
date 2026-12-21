<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';
require_once 'helpers.php';

if (isAdmin()) {
    redirectPage('dashboard');
}
if (isCustomer()) {
    redirectPage('pesanan_saya');
}

$error      = '';
$active_tab = (($_GET['mode'] ?? 'customer') === 'admin') ? 'admin' : 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_type = trim((string)($_POST['login_type'] ?? 'customer'));
    $active_tab = ($login_type === 'admin') ? 'admin' : 'customer';

    if ($login_type === 'admin') {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $env_user = getEnvVar('ADMIN_USER');
        $env_hash = getEnvVar('ADMIN_PASS_HASH');
        $env_pass = getEnvVar('ADMIN_PASS');

        if ($env_user === '' || ($env_hash === '' && $env_pass === '')) {
            $error = 'Akun admin belum dikonfigurasi di environment variable server.';
        } else {
            $user_ok = hash_equals($env_user, $username);
            $pass_ok = ($env_hash !== '')
                ? password_verify($password, $env_hash)
                : hash_equals($env_pass, $password);

            if ($user_ok && $pass_ok) {
                session_regenerate_id(true);
                $_SESSION = [];
                $_SESSION['role']        = 'admin';
                $_SESSION['username']    = $env_user;
                $_SESSION['nama_tampil'] = 'Admin Dapur Sugu';
                redirectPage('dashboard', notif('Berhasil masuk sebagai Admin.'));
            } else {
                $error = 'Username atau password admin tidak sesuai.';
            }
        }
    } else {
        $id_pelanggan = strtoupper(trim((string)($_POST['id_pelanggan'] ?? '')));
        $no_telepon   = normalizePhone($_POST['no_telepon'] ?? '');

        if ($id_pelanggan === '' || $no_telepon === '') {
            $error = 'ID Pelanggan dan Nomor Telepon wajib diisi.';
        } else {
            $res = pg_query_params($conn,
                "SELECT id_pelanggan, nama_pelanggan, no_telepon, status_member
                 FROM pelanggan
                 WHERE UPPER(TRIM(id_pelanggan)) = $1",
                array($id_pelanggan)
            );
            $row = $res ? pg_fetch_assoc($res) : null;
            $db_phone = $row ? normalizePhone($row['no_telepon']) : '';

            if ($row && $db_phone !== '' && hash_equals($db_phone, $no_telepon)) {
                session_regenerate_id(true);
                $_SESSION = [];
                $_SESSION['role']           = 'customer';
                $_SESSION['id_pelanggan']   = trim($row['id_pelanggan']);
                $_SESSION['nama_pelanggan'] = $row['nama_pelanggan'];
                $_SESSION['status_member']  = $row['status_member'];
                $_SESSION['nama_tampil']    = $row['nama_pelanggan'];
                redirectPage('pesanan_saya', notif('Selamat datang, ' . $row['nama_pelanggan'] . '.'));
            } else {
                $error = 'ID Pelanggan atau Nomor Telepon tidak ditemukan.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — Dapur Sugu</title>
    <link rel="stylesheet" href="style.css?v=3">
    <style>
        body.login-body {
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background: #f4f6f4;
        }
        .login-card {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            border: 1px solid #d7ded9;
            border-radius: 14px;
            border-top: 4px solid #16a34a;
            padding: 28px 26px;
            box-shadow: 0 10px 28px rgba(24, 28, 26, 0.06);
        }
        .login-brand {
            text-align: center;
            margin-bottom: 20px;
        }
        .login-brand h1 {
            margin: 0;
            font-size: 1.5rem;
            color: #181c1a;
        }
        .login-brand p {
            margin: 6px 0 0;
            font-size: 0.88rem;
            color: #5b635e;
        }
        .login-tabs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            padding: 4px;
            background: #eef1ef;
            border-radius: 10px;
            margin-bottom: 18px;
        }
        .login-tab {
            border: none;
            background: transparent;
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 0.88rem;
            font-weight: 600;
            color: #5b635e;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .login-tab.active {
            background: #ffffff;
            color: #181c1a;
            box-shadow: 0 1px 4px rgba(24, 28, 26, 0.08);
        }
        .login-form {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .login-form[hidden] {
            display: none;
        }
        .login-form .field {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .login-form label {
            font-size: 0.85rem;
            font-weight: 600;
            color: #181c1a;
        }
        .login-form input {
            padding: 10px 13px;
            border: 1px solid #d1d8d4;
            border-radius: 9px;
            font-size: 0.92rem;
            color: #181c1a;
            outline: none;
        }
        .login-form input:focus {
            border-color: #16a34a;
            box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
        }
        .login-submit {
            width: 100%;
            margin-top: 4px;
            padding: 11px 16px;
            border: none;
            border-radius: 999px;
            background: #16a34a;
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .login-submit:hover {
            background: #15803d;
        }
        .login-hint {
            margin: 14px 0 0;
            font-size: 0.8rem;
            color: #6b7280;
            text-align: center;
            line-height: 1.45;
        }
        .login-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            padding: 10px 12px;
            border-radius: 9px;
            font-size: 0.85rem;
            margin-bottom: 14px;
        }

        .login-demo-box {
            margin-top: 6px;
            padding: 12px 14px;
            background: #f0fdf4;
            border: 1px dashed #86efac;
            border-radius: 10px;
            font-size: 0.84rem;
            color: #181c1a;
        }

        .login-demo-title {
            font-weight: 700;
            color: #15803d;
            margin-bottom: 6px;
        }

        .login-demo-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 3px 0;
            color: #374151;
        }

        .login-demo-row code {
            background: #ffffff;
            border: 1px solid #bbf7d0;
            border-radius: 6px;
            padding: 2px 8px;
            font-weight: 700;
            color: #15803d;
        }
    </style>
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-brand">
            <h1>Dapur Sugu</h1>
            <p>Masuk untuk mengelola katering atau memantau pesanan Anda.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="login-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="login-tabs" role="tablist">
            <button type="button"
                    class="login-tab <?= ($active_tab === 'customer') ? 'active' : '' ?>"
                    onclick="switchTab('customer')"
                    id="tab-customer">Pelanggan</button>
            <button type="button"
                    class="login-tab <?= ($active_tab === 'admin') ? 'active' : '' ?>"
                    onclick="switchTab('admin')"
                    id="tab-admin">Admin</button>
        </div>

        <form method="POST" action="login.php" class="login-form" id="form-customer" <?= ($active_tab !== 'customer') ? 'hidden' : '' ?>>
            <input type="hidden" name="login_type" value="customer">
            <div class="field">
                <label for="id_pelanggan">ID Pelanggan</label>
                <input type="text" id="id_pelanggan" name="id_pelanggan" placeholder="Contoh: PLG001" maxlength="6"
                       value="<?= htmlspecialchars((string)($_POST['id_pelanggan'] ?? '')) ?>" required>
            </div>
            <div class="field">
                <label for="no_telepon">Nomor Telepon Terdaftar</label>
                <input type="tel" name="no_telepon" inputmode="numeric" pattern="[0-9]+" maxlength="15" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="081234567890" required>
            </div>
            <button type="submit" class="login-submit">Lihat Pesanan Saya</button>
            <p class="login-hint">Gunakan ID Pelanggan dan nomor telepon yang tercatat saat pemesanan.</p>
        </form>

        <form method="POST" action="login.php" class="login-form" id="form-admin" <?= ($active_tab !== 'admin') ? 'hidden' : '' ?>>
            <input type="hidden" name="login_type" value="admin">
            <div class="field">
                <label for="username">Username Admin</label>
                <input type="text" id="username" name="username" placeholder="Masukkan username" autocomplete="username" required>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
            </div>
            <button type="submit" class="login-submit">Masuk sebagai Admin</button>
            <div class="login-demo-box">
                <div class="login-demo-title">Akun Demo untuk Pengecekan Dosen</div>
                <div class="login-demo-row"><span>Username</span><code>admin</code></div>
                <div class="login-demo-row"><span>Password</span><code>admin</code></div>
            </div>
        </form>
    </div>

    <script>
        function switchTab(mode) {
            const isAdmin = (mode === 'admin');
            document.getElementById('tab-customer').classList.toggle('active', !isAdmin);
            document.getElementById('tab-admin').classList.toggle('active', isAdmin);
            document.getElementById('form-customer').hidden = isAdmin;
            document.getElementById('form-admin').hidden = !isAdmin;
        }
    </script>
</body>
</html>