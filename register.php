<?php
require_once 'db.php';
if (!empty($_GET['redirect'])) {
    $rawR = trim((string)$_GET['redirect']);
    if (!preg_match('#^(https?:)?//#i', $rawR) && !str_contains($rawR, "\n") && !str_contains($rawR, "\r")) {
        $_SESSION['login_redirect_url'] = ltrim($rawR, '/');
    }
}
require_once 'currency_helper.php';
require_once 'otp_helper.php';
require_once 'user_profile_helper.php';

ensureUserProfileColumns($pdo);

$error = '';
$success = '';
$step = $_GET['step'] ?? 'form';
$pendingUserId = (int)($_SESSION['pending_verify_user_id'] ?? 0);

// Step B: Verify 6-Digit Registration OTP
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_otp'])) {
    $uid = (int)($_POST['user_id'] ?? $pendingUserId);
    $enteredCode = trim($_POST['otp_code'] ?? '');

    $stmt = $pdo->prepare("SELECT user_id, full_name, username, profile_photo, role, otp_code, otp_expires FROM users WHERE user_id = ?");
    $stmt->execute([$uid]);
    $u = $stmt->fetch();

    if (!$u) {
        $error = "Registration session not found. Please register again.";
        $step = 'form';
    } elseif ($u['otp_code'] !== $enteredCode || strtotime($u['otp_expires']) < time()) {
        $error = "Invalid or expired 6-digit confirmation code. Please check and try again.";
        $step = 'verify';
        $pendingUserId = $uid;
    } else {
        $pdo->prepare("UPDATE users SET is_verified = 1, otp_code = NULL, otp_expires = NULL WHERE user_id = ?")->execute([$uid]);
        unset($_SESSION['pending_verify_user_id'], $_SESSION['otp_notice']);
        $_SESSION['user_id']       = $u['user_id'];
        $_SESSION['full_name']     = $u['full_name'];
        $_SESSION['username']      = $u['username'];
        $_SESSION['profile_photo'] = $u['profile_photo'];
        $_SESSION['role']          = $u['role'];
        $postRegDest = $_SESSION['login_redirect_url'] ?? 'index.php?registered=1'; unset($_SESSION['login_redirect_url']); header("Location: " . $postRegDest);
        exit;
    }
}

// Step A: Submit Registration Form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_user'])) {
    $fullName      = trim($_POST['full_name'] ?? '');
    $rawUsername   = trim($_POST['username'] ?? '');
    $username      = strtolower($rawUsername);
    $dob           = trim($_POST['dob'] ?? '');
    $nationality   = trim($_POST['nationality'] ?? 'Ugandan');
    $idNumber      = trim($_POST['id_number'] ?? '');
    $gender        = trim($_POST['gender'] ?? '');
    $maritalStatus = trim($_POST['marital_status'] ?? '');
    $regChoice     = $_POST['reg_choice'] ?? 'email';
    $rawEmail      = trim($_POST['email'] ?? '');
    $rawPhone      = normalizeUgandaPhone($_POST['phone'] ?? '');
    $password      = $_POST['password'] ?? '';
    $confirmPass   = $_POST['confirm_password'] ?? '';

    $email = ($rawEmail !== '') ? strtolower($rawEmail) : null;
    $phone = ($rawPhone !== '') ? $rawPhone : null;

    if ($fullName === '' || $username === '' || $password === '') {
        $error = "Full Name, Username, and Password are required.";
    } elseif (!preg_match('/^[a-z0-9_.@]{3,60}$/', $username)) {
        $error = "Username must be 3–60 characters using letters, numbers, underscores, dots, or @.";
    } elseif ($regChoice === 'email' && !$email) {
        $error = "Please enter a valid Email Address to register with Email.";
    } elseif ($regChoice === 'phone' && !$phone) {
        $error = "Please enter a valid Mobile Phone Number to register with Phone.";
    } elseif (!$email && !$phone) {
        $error = "Please provide either an Email Address or a Mobile Phone Number.";
    } elseif ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email format (e.g., name@gmail.com).";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirmPass) {
        $error = "Passwords do not match.";
    } else {
        $chkUser = $pdo->prepare("SELECT user_id FROM users WHERE username = ?");
        $chkUser->execute([$username]);
        if ($chkUser->fetch()) {
            $error = "Username @$username is already taken. Please choose another.";
        }

        if (!$error && $email) {
            $chkEmail = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
            $chkEmail->execute([$email]);
            if ($chkEmail->fetch()) {
                $error = "This email address is already registered. Please log in or reset your password.";
            }
        }
        if (!$error && $phone) {
            $chkPhone = $pdo->prepare("SELECT user_id FROM users WHERE phone = ?");
            $chkPhone->execute([$phone]);
            if ($chkPhone->fetch()) {
                $error = "This mobile phone number is already registered. Please log in or reset your password.";
            }
        }

        if (!$error) {
            $otpCode = (string)random_int(100000, 999999);
            $otpExpires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $ins = $pdo->prepare("INSERT INTO users (full_name, username, email, phone, dob, nationality, id_number, gender, marital_status, password_hash, role, otp_code, otp_expires, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'tourist', ?, ?, 0)");
            $ins->execute([
                $fullName,
                $username,
                $email,
                $phone,
                $dob !== '' ? $dob : null,
                $nationality,
                $idNumber,
                $gender,
                $maritalStatus,
                $hash,
                $otpCode,
                $otpExpires
            ]);

            $newUserId = (int)$pdo->lastInsertId();
            if (function_exists('logSystemActivityEvent')) { logSystemActivityEvent($pdo, 'REGISTER', (int)$newUserId, 'New Account Registration'); }

            if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
                $uploadErr = null;
                $savedPhoto = uploadUserAvatar($_FILES['profile_photo'], $newUserId, $uploadErr);
                if ($savedPhoto) {
                    $pdo->prepare("UPDATE users SET profile_photo = ? WHERE user_id = ?")->execute([$savedPhoto, $newUserId]);
                }
            }

            $target = ($regChoice === 'phone' && $phone) ? $phone : $email;
            $channel = ($regChoice === 'phone' && $phone) ? 'phone' : 'email';
            $dispatch = sendVerificationCode($channel, $target, $otpCode, 'Account Confirmation');

            $_SESSION['pending_verify_user_id'] = $newUserId;
            $_SESSION['otp_notice'] = $dispatch['notice'];
            header("Location: register.php?step=verify");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tourist &amp; Client Registration - Pearl Trails Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:760px;">
    <div class="card" style="background:#13201b; border:1px solid var(--border-color); border-radius:12px; padding:24px;">
        <h2 style="margin-top:0; text-align:center;">Tourist &amp; Client Registration</h2>
        <p style="color:var(--text-muted); text-align:left;">Create your account with a unique <strong>Username</strong>, <strong>Profile Picture</strong>, and your <strong>Email Address</strong> or <strong>Mobile Phone Number</strong>.</p>

        <?php if ($error): ?>
            <div style="background:rgba(255,77,77,0.15); border-left:4px solid #ff4d4d; color:#ff8080; padding:12px; border-radius:6px; margin-bottom:16px;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($step === 'verify' && $pendingUserId > 0): ?>
            <div style="background:rgba(0,245,155,0.12); border-left:4px solid #00f59b; color:#00f59b; padding:12px; border-radius:6px; margin-bottom:16px;">
                <?= htmlspecialchars($_SESSION['otp_notice'] ?? 'Enter the 6-digit confirmation code sent to your contact.') ?>
            </div>
            <form method="POST">
                <input type="hidden" name="user_id" value="<?= $pendingUserId ?>">
                <label><strong>Enter 6-Digit Confirmation Code *</strong></label>
                <input type="text" name="otp_code" maxlength="6" pattern="[0-9]{6}" placeholder="e.g., 482910" required style="font-size:20px; letter-spacing:4px; text-align:center;">
                <button type="submit" name="verify_otp" class="btn" style="width:100%; margin-top:12px;">✅ Confirm &amp; Activate Account</button>
            </form>
        <?php else: ?>
            <form method="POST" enctype="multipart/form-data" autocomplete="off">
                <div style="background:#0b1310; border:1px solid var(--border-color); padding:12px; border-radius:8px; margin-bottom:16px;">
                    <label style="display:block; margin-bottom:10px; color:#ffb703; text-align:center;"><strong>Choose Registration &amp; Verification Method *</strong></label>
                    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:20px;">
                        <label style="display:inline-flex; align-items:center; gap:8px; margin:0; cursor:pointer;">
                            <input type="radio" name="reg_choice" value="email" checked onclick="toggleRegMethod('email')" style="width:auto; margin:0;">
                            <span>📧 Register with Email Address</span>
                        </label>
                        <label style="display:inline-flex; align-items:center; gap:8px; margin:0; cursor:pointer;">
                            <input type="radio" name="reg_choice" value="phone" onclick="toggleRegMethod('phone')" style="width:auto; margin:0;">
                            <span>📱 Register with Mobile Phone Number</span>
                        </label>
                    </div>
                </div>

                <!-- 2-Column Split: Left = Form Fields, Right = Live Uploaded Photo Preview + Credentials -->
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:16px; align-items:start;">
                    <!-- Left Column -->
                    <div style="display:flex; flex-direction:column; gap:10px;">
                        <div>
                            <label>Full Names *</label>
                            <input type="text" name="full_name" placeholder="e.g., Drake Dennis Niwamanya" required value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label>Username * (letters, numbers, _)</label>
                            <input type="text" name="username" placeholder="e.g., admin@pearldiscoverytourism.ug" autocomplete="off" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                        </div>
                        <div>
                            <label>Date of Birth</label>
                            <input type="date" name="dob" value="<?= htmlspecialchars($_POST['dob'] ?? '') ?>">
                        </div>
                        <div>
                            <label>Nationality</label>
                            <input type="text" name="nationality" value="<?= htmlspecialchars($_POST['nationality'] ?? 'Ugandan') ?>">
                        </div>
                        <div>
                            <label>NIN Number or Passport Number</label>
                            <input type="text" name="id_number" placeholder="e.g., CM95012345678A or B1234567" value="<?= htmlspecialchars($_POST['id_number'] ?? '') ?>">
                        </div>
                        <div>
                            <label>Gender</label>
                            <select name="gender">
                                <option value="">-- Select Gender --</option>
                                <option value="Female" <?= (($_POST['gender'] ?? '') === 'Female') ? 'selected' : '' ?>>Female</option>
                                <option value="Male" <?= (($_POST['gender'] ?? '') === 'Male') ? 'selected' : '' ?>>Male</option>
                            </select>
                        </div>
                        <div>
                            <label>Marital Status (Optional)</label>
                            <select name="marital_status">
                                <option value="">-- Optional --</option>
                                <option value="Single" <?= (($_POST['marital_status'] ?? '') === 'Single') ? 'selected' : '' ?>>Single</option>
                                <option value="Married" <?= (($_POST['marital_status'] ?? '') === 'Married') ? 'selected' : '' ?>>Married</option>
                            </select>
                        </div>
                    </div>

                    <!-- Right Column: Uploaded Photo Preview Card + Contact & Password -->
                    <div style="display:flex; flex-direction:column; gap:10px;">
                        <div style="background:#0b1310; border:1px dashed var(--accent-neon); border-radius:10px; padding:22px 16px; min-height:228px; box-sizing:border-box; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; gap:10px;">
                            <img id="regAvatarPreview"
                                 src="icon-192.png"
                                 alt="Profile Preview"
                                 style="width:104px; height:104px; border-radius:50%; object-fit:cover; border:3px solid var(--accent-neon); background:#13201b; box-shadow:0 4px 16px rgba(0,245,155,0.2);">
                            <label for="regPhotoInput" style="display:block; color:var(--accent-neon); font-weight:700; font-size:13.5px; margin:0; cursor:pointer;">
                                📷 Upload Profile Picture / Photo
                            </label>
                            <input type="file" id="regPhotoInput" name="profile_photo" accept=".jpg,.jpeg,.png,.webp" onchange="previewRegPhoto(this)" style="font-size:12.5px; max-width:240px; margin:0 auto;">
                            <small style="color:var(--text-muted); font-size:11.5px;">JPG, PNG, or WEBP &bull; Preview updates immediately</small>
                        </div>

                        <div>
                            <label id="emailLabel">Email Address *</label>
                            <input type="email" id="emailInput" name="email" placeholder="e.g., name@gmail.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                        </div>
                        <div>
                            <label id="phoneLabel">Mobile Contact (Optional)</label>
                            <input type="text" id="phoneInput" name="phone" placeholder="e.g., 0785884677 or +256785884677" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                        </div>
                        <div>
                            <label>Create Password *</label>
                            <input type="password" name="password" placeholder="Minimum 6 characters" autocomplete="new-password" required>
                        </div>
                        <div>
                            <label>Confirm Password *</label>
                            <input type="password" name="confirm_password" placeholder="Re-enter password" autocomplete="new-password" required>
                        </div>
                    </div>
                </div>

                <!-- Compact, Reasonable Submit Button Outside the Grid -->
                <div style="display:flex; justify-content:center; margin-top:20px; padding-top:14px; border-top:1px solid var(--border-color);">
                    <button type="submit" name="register_user" class="btn" style="width:auto; min-width:260px; max-width:100%; padding:11px 26px; font-size:14.5px; border-radius:8px;">
                        📩 Send Confirmation Code &amp; Register
                    </button>
                </div>
            </form>

            <p style="margin-top:16px; text-align:center; font-size:14px;">
                Already have an account? <a href="login.php" style="color:#00f59b; font-weight:bold;">Login Here</a> &bull;
                <a href="forgot_password.php" style="color:#ffb703;">🔑 Forgot Password?</a>
            </p>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleRegMethod(mode) {
    const emailLabel = document.getElementById('emailLabel');
    const phoneLabel = document.getElementById('phoneLabel');
    const emailInput = document.getElementById('emailInput');
    const phoneInput = document.getElementById('phoneInput');
    if (mode === 'phone') {
        phoneLabel.textContent = 'Mobile Contact *';
        emailLabel.textContent = 'Email Address (Optional)';
        phoneInput.required = true;
        emailInput.required = false;
    } else {
        emailLabel.textContent = 'Email Address *';
        phoneLabel.textContent = 'Mobile Contact (Optional)';
        emailInput.required = true;
        phoneInput.required = false;
    }
}
function previewRegPhoto(input) {
    const preview = document.getElementById('regAvatarPreview');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

</script>

<?php include 'footer.php'; ?>
</body>
</html>
