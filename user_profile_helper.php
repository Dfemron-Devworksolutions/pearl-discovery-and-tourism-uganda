<?php
if (!function_exists('ensureUserProfileColumns')) {
    function ensureUserProfileColumns(PDO $pdo): void {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        try {
            $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('username', $cols, true)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN username VARCHAR(50) NULL UNIQUE AFTER full_name");
            }
            if (!in_array('profile_photo', $cols, true)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL AFTER username");
            }

            $missing = $pdo->query("SELECT user_id, full_name, email FROM users WHERE username IS NULL OR username = ''")->fetchAll();
            foreach ($missing as $row) {
                if (!empty($row['email']) && str_contains($row['email'], '@')) {
                    $base = explode('@', $row['email'])[0];
                } else {
                    $base = $row['full_name'] ?? ('user' . $row['user_id']);
                }
                $clean = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $base)));
                if ($clean === '') $clean = 'traveler';
                $candidate = substr($clean, 0, 28) . '_' . (int)$row['user_id'];

                $upd = $pdo->prepare("UPDATE users SET username = ? WHERE user_id = ?");
                $upd->execute([$candidate, (int)$row['user_id']]);
            }
        } catch (Throwable $e) {
            // Silently ignore if table is not yet initialized
        }
    }
}

if (!function_exists('uploadUserAvatar')) {
    function uploadUserAvatar(array $fileInput, int $userId, ?string &$errorOut = null): ?string {
        if (!isset($fileInput['error']) || $fileInput['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($fileInput['error'] !== UPLOAD_ERR_OK) {
            $errorOut = "Photo upload failed (error code {$fileInput['error']}).";
            return null;
        }
        if ($fileInput['size'] > 5 * 1024 * 1024) {
            $errorOut = "Profile picture must be smaller than 5MB.";
            return null;
        }

        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($fileInput['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            $errorOut = "Profile picture must be JPG, PNG, or WEBP.";
            return null;
        }

        $dir = __DIR__ . '/uploads/avatars/';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $filename = 'avatar_' . $userId . '_' . time() . '_' . random_int(100, 999) . '.' . $ext;
        $relPath  = 'uploads/avatars/' . $filename;

        if (!move_uploaded_file($fileInput['tmp_name'], __DIR__ . '/' . $relPath)) {
            $errorOut = "Could not save profile picture to server.";
            return null;
        }
        return $relPath;
    }
}

if (!function_exists('renderUserAvatarHtml')) {
    function renderUserAvatarHtml(?string $photoPath, string $fullName, int $size = 34): string {
        $safeName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
        $initials = '';
        foreach (preg_split('/\s+/', trim($fullName)) as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1));
            }
            if (mb_strlen($initials) >= 2) break;
        }
        if ($initials === '') $initials = 'U';

        if (!empty($photoPath) && file_exists(__DIR__ . '/' . $photoPath)) {
            $src = htmlspecialchars($photoPath, ENT_QUOTES, 'UTF-8');
            return '<img src="' . $src . '" alt="' . $safeName . '" style="width:' . $size . 'px; height:' . $size . 'px; border-radius:50%; object-fit:cover; border:2px solid var(--accent-neon); flex-shrink:0;">';
        }

        $fontSize = max(11, (int)round($size * 0.42));
        return '<span title="' . $safeName . '" style="width:' . $size . 'px; height:' . $size . 'px; border-radius:50%; background:linear-gradient(135deg,#00f59b,#0284c7); color:#0b1310; font-weight:800; font-size:' . $fontSize . 'px; display:inline-flex; align-items:center; justify-content:center; border:2px solid var(--accent-neon); flex-shrink:0;">' . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</span>';
    }
}
