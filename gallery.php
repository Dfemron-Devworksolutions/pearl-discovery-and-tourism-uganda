<?php
require 'db.php';
$isAdmin = (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin');
$activeAlbum = $_GET['album'] ?? 'public';

$adminAlbums = [
    'equipment' => "Company Equipment Gallery",
    'staff'     => "Company Staff's Album",
    'clients'   => "Client's Album"
];

// Strictly block non-admin access if they try to open an admin album URL directly
if (isset($adminAlbums[$activeAlbum]) && !$isAdmin) {
    header("Location: gallery.php");
    exit;
}

$vaultMsg = $_SESSION['vault_msg'] ?? '';
unset($_SESSION['vault_msg']);

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vault_upload'])) {
    $albumKey = $_POST['album_key'] ?? 'equipment';
    if (!isset($adminAlbums[$albumKey])) $albumKey = 'equipment';

    $uploadDir = __DIR__ . '/uploads/admin_vault/' . $albumKey . '/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $titles = $_POST['item_titles'] ?? [];
    $durations = $_POST['video_durations'] ?? [];
    $desc = trim($_POST['description'] ?? '');
    $uploadedCount = 0;
    $rejectedCount = 0;

    if (!empty($_FILES['vault_files']['name'][0])) {
        $totalFiles = count($_FILES['vault_files']['name']);
        for ($i = 0; $i < $totalFiles; $i++) {
            if ($_FILES['vault_files']['error'][$i] !== UPLOAD_ERR_OK) continue;

            $tStart   = microtime(true);
            $origName = basename($_FILES['vault_files']['name'][$i]);
            $tmpName  = $_FILES['vault_files']['tmp_name'][$i];
            $size     = (int)$_FILES['vault_files']['size'][$i];
            $mime     = mime_content_type($tmpName) ?: $_FILES['vault_files']['type'][$i];
            $isVideo  = str_starts_with($mime, 'video/') || preg_match('/\.(mp4|mov|avi|mkv|webm|3gp|wmv|flv|m4v)$/i', $origName);
            $durSec   = isset($durations[$i]) && $durations[$i] !== '' ? (float)$durations[$i] : null;

            // Enforce 10.0 second maximum limit for videos
            if ($isVideo && $durSec !== null && $durSec > 10.0) {
                $rejectedCount++;
                continue;
            }

            $safeName = time() . '_' . $i . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            $relPath  = 'uploads/admin_vault/' . $albumKey . '/' . $safeName;

            if (move_uploaded_file($tmpName, __DIR__ . '/' . $relPath)) {
                $elapsed   = max(0.001, microtime(true) - $tStart);
                $speedKbps = round(($size / 1024) / $elapsed, 2);
                $itemTitle = trim($titles[$i] ?? '') !== '' ? trim($titles[$i]) : pathinfo($origName, PATHINFO_FILENAME);

                $ins = $pdo->prepare("
                    INSERT INTO admin_media_vault
                    (album_key, title, description, media_type, file_name, file_path, mime_type, file_size_bytes, duration_seconds, upload_speed_kbps, uploaded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $ins->execute([
                    $albumKey, $itemTitle, $desc, $isVideo ? 'video' : 'image',
                    $origName, $relPath, $mime, $size, $durSec, $speedKbps, (int)$_SESSION['user_id']
                ]);
                $uploadedCount++;
            }
        }
    }

    $_SESSION['vault_msg'] = "Uploaded $uploadedCount file(s) to {$adminAlbums[$albumKey]}." .
        ($rejectedCount > 0 ? " ($rejectedCount video(s) skipped for exceeding the 10-second max limit)." : "");
    header("Location: gallery.php?album=" . urlencode($albumKey));
    exit;
}

// Admin Edit Metadata
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vault_edit'])) {
    $mId = (int)$_POST['media_id'];
    $newTitle = trim($_POST['edit_title'] ?? '');
    $newDesc = trim($_POST['edit_description'] ?? '');
    $retAlbum = $_POST['return_album'] ?? 'equipment';
    if ($newTitle !== '') {
        $upd = $pdo->prepare("UPDATE admin_media_vault SET title = ?, description = ? WHERE media_id = ?");
        $upd->execute([$newTitle, $newDesc, $mId]);
        $_SESSION['vault_msg'] = "Media item #$mId updated.";
    }
    header("Location: gallery.php?album=" . urlencode($retAlbum));
    exit;
}

// Admin Delete Media
if ($isAdmin && isset($_GET['delete_vault_id'])) {
    $delId = (int)$_GET['delete_vault_id'];
    $retAlbum = $_GET['album'] ?? 'equipment';
    $rowStmt = $pdo->prepare("SELECT file_path FROM admin_media_vault WHERE media_id = ?");
    $rowStmt->execute([$delId]);
    $fileRow = $rowStmt->fetch();
    if ($fileRow && !empty($fileRow['file_path']) && file_exists(__DIR__ . '/' . $fileRow['file_path'])) {
        @unlink(__DIR__ . '/' . $fileRow['file_path']);
    }
    $pdo->prepare("DELETE FROM admin_media_vault WHERE media_id = ?")->execute([$delId]);
    $_SESSION['vault_msg'] = "Media item #$delId permanently deleted.";
    header("Location: gallery.php?album=" . urlencode($retAlbum));
    exit;
}

$feedback = '';

// 1. Admin Upload Photo to Gallery
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_photo'])) {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        header("Location: login.php");
        exit;
    }

    $caption = trim($_POST['caption']);
    $packageId = !empty($_POST['package_id']) ? (int)$_POST['package_id'] : null;

    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExt, true)) {
            $feedback = "Error: Only JPG, PNG, and WEBP image files are allowed.";
        } else {
            if (!is_dir('uploads')) {
                mkdir('uploads', 0755, true);
            }
            $newFileName = 'safari_' . time() . '_' . rand(100, 999) . '.' . $ext;
            $targetPath = 'uploads/' . $newFileName;

            if (move_uploaded_file($_FILES['photo']['tmp_name'], $targetPath)) {
                $stmt = $pdo->prepare("INSERT INTO gallery (package_id, caption, image_path) VALUES (?, ?, ?)");
                $stmt->execute([$packageId, $caption, $targetPath]);
                $feedback = "Success! Photo uploaded to the gallery.";
            } else {
                $feedback = "Error: Failed to move uploaded image file.";
            }
        }
    } else {
        $feedback = "Error: Please select a valid image file to upload.";
    }
}

// 2. Admin Delete Photo
if (isset($_GET['delete_photo']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    $photoId = (int)$_GET['delete_photo'];
    $stmt = $pdo->prepare("SELECT image_path FROM gallery WHERE photo_id = ?");
    $stmt->execute([$photoId]);
    $photo = $stmt->fetch();

    if ($photo) {
        if (file_exists($photo['image_path'])) {
            unlink($photo['image_path']);
        }
        $del = $pdo->prepare("DELETE FROM gallery WHERE photo_id = ?");
        $del->execute([$photoId]);
        $feedback = "Photo removed from gallery.";
    }
}

// Fetch Packages for Dropdown & Filter
$packages = $pdo->query("SELECT package_id, title FROM tour_packages ORDER BY title ASC")->fetchAll();

// Filter Gallery by Package if requested
$filterPkg = (int)($_GET['package_id'] ?? 0);
if ($filterPkg > 0) {
    $galStmt = $pdo->prepare("
        SELECT g.*, t.title AS package_title, t.destination
        FROM gallery g
        LEFT JOIN tour_packages t ON g.package_id = t.package_id
        WHERE g.package_id = ?
        ORDER BY g.uploaded_at DESC
    ");
    $galStmt->execute([$filterPkg]);
} else {
    $galStmt = $pdo->query("
        SELECT g.*, t.title AS package_title, t.destination
        FROM gallery g
        LEFT JOIN tour_packages t ON g.package_id = t.package_id
        ORDER BY g.uploaded_at DESC
    ");
}
$photos = $galStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Safari & Product Gallery - Pearl Trails Uganda</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .gallery-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 18px; margin-top: 20px; }
        .photo-card { border: 1px solid #ddd; border-radius: 8px; overflow: hidden; background: #fff; box-shadow: 0 2px 5px rgba(0,0,0,0.06); }
        .photo-card img { width: 100%; height: 200px; object-fit: cover; cursor: pointer; display: block; transition: transform 0.2s; }
        .photo-card img:hover { transform: scale(1.03); }
        .photo-info { padding: 12px; }
        /* Lightbox Modal */
        #lightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); justify-content: center; align-items: center; flex-direction: column; z-index: 1000; padding: 20px; }
        #lightbox img { max-width: 90%; max-height: 80vh; border-radius: 6px; }
        #lightbox p { color: #fff; margin-top: 12px; font-size: 16px; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
    <strong>Pearl Trails Uganda — Safari Gallery</strong>
    <?php if ($isAdmin): ?>
<div style="display:flex; gap:10px; flex-wrap:wrap; margin:14px 0; padding:12px; background:#0b1310; border:1px solid #243b32; border-radius:10px;">
    <a href="gallery.php?album=public" class="btn <?= $activeAlbum === 'public' ? '' : 'btn-edit' ?>">Public Safari Gallery</a>
    <a href="gallery.php?album=equipment" class="btn <?= $activeAlbum === 'equipment' ? '' : 'btn-edit' ?>">&#128665; Company Equipment Gallery</a>
    <a href="gallery.php?album=staff" class="btn <?= $activeAlbum === 'staff' ? '' : 'btn-edit' ?>">&#128101; Company Staff's Album</a>
    <a href="gallery.php?album=clients" class="btn <?= $activeAlbum === 'clients' ? '' : 'btn-edit' ?>">&#129523; Client's Album</a>
</div>
<?php endif; ?>

<?php if ($isAdmin && isset($adminAlbums[$activeAlbum])): ?>
    <?php
        $vaultStmt = $pdo->prepare("SELECT * FROM admin_media_vault WHERE album_key = ? ORDER BY updated_at DESC");
        $vaultStmt->execute([$activeAlbum]);
        $vaultItems = $vaultStmt->fetchAll();
    ?>
    <?php if ($vaultMsg !== ''): ?>
        <div class="alert"><?= htmlspecialchars($vaultMsg) ?></div>
    <?php endif; ?>

    <div class="card" style="border:1px solid #00f59b; margin-bottom:18px;">
        <h3>&#128274; Admin Vault: <?= htmlspecialchars($adminAlbums[$activeAlbum]) ?> (Unlimited Photos &amp; Max 10s Videos)</h3>
        <form method="POST" enctype="multipart/form-data" id="vaultUploadForm">
            <input type="hidden" name="album_key" value="<?= htmlspecialchars($activeAlbum) ?>">
            <label>Select Unlimited Images &amp; Videos (All formats accepted; videos max 10 seconds):</label>
            <input type="file" name="vault_files[]" id="vaultFileInput" accept="image/*,video/*" multiple required>
            <div id="vaultDurationInputs"></div>
            <div id="vaultClientWarning" style="color:#ffb703; font-size:13px; margin:6px 0;"></div>
            <input type="text" name="description" placeholder="Optional batch caption or notes...">
            <button type="submit" name="vault_upload" id="vaultSubmitBtn">&#11014; Upload to <?= htmlspecialchars($adminAlbums[$activeAlbum]) ?></button>
        </form>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:14px;">
        <?php foreach ($vaultItems as $v): ?>
        <div class="card" style="padding:12px;">
            <?php if ($v['media_type'] === 'video'): ?>
                <video src="<?= htmlspecialchars($v['file_path']) ?>" controls style="width:100%; height:190px; object-fit:cover; border-radius:6px; background:#000;"></video>
            <?php else: ?>
                <img src="<?= htmlspecialchars($v['file_path']) ?>" alt="<?= htmlspecialchars($v['title']) ?>" style="width:100%; height:190px; object-fit:cover; border-radius:6px;">
            <?php endif; ?>

            <form method="POST" style="margin-top:8px;">
                <input type="hidden" name="media_id" value="<?= (int)$v['media_id'] ?>">
                <input type="hidden" name="return_album" value="<?= htmlspecialchars($activeAlbum) ?>">
                <input type="text" name="edit_title" value="<?= htmlspecialchars($v['title']) ?>" style="margin:4px 0; padding:6px;">
                <input type="text" name="edit_description" value="<?= htmlspecialchars($v['description'] ?? '') ?>" placeholder="Caption..." style="margin:4px 0; padding:6px;">
                <div style="font-size:11.5px; color:#94a3b8; margin:6px 0;">
                    Size: <strong><?= number_format($v['file_size_bytes'] / 1024, 1) ?> KB</strong>
                    <?= $v['duration_seconds'] ? ' | Length: ' . $v['duration_seconds'] . 's' : '' ?><br>
                    Up: <?= $v['upload_speed_kbps'] ?> KB/s | Down: <?= $v['download_speed_kbps'] ?> KB/s<br>
                    Updated: <?= htmlspecialchars($v['updated_at']) ?>
                </div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                    <button type="submit" name="vault_edit" style="padding:5px 10px;">Save Edit</button>
                    <a href="download_vault_media.php?id=<?= (int)$v['media_id'] ?>" class="btn btn-edit" style="padding:5px 10px;">Download</a>
                    <a href="?album=<?= urlencode($activeAlbum) ?>&delete_vault_id=<?= (int)$v['media_id'] ?>" class="btn btn-danger" style="padding:5px 10px;" onclick="return confirm('Delete this item permanently?')">Delete</a>
                </div>
            </form>
        </div>
        <?php endforeach; ?>
    </div>

    <script>
    document.getElementById('vaultFileInput').addEventListener('change', async function () {
        const files = Array.from(this.files || []);
        const container = document.getElementById('vaultDurationInputs');
        const warnEl = document.getElementById('vaultClientWarning');
        const submitBtn = document.getElementById('vaultSubmitBtn');
        container.innerHTML = '';
        warnEl.textContent = '';
        submitBtn.disabled = false;

        let blockedVideos = [];
        for (let i = 0; i < files.length; i++) {
            const f = files[i];
            const durInput = document.createElement('input');
            durInput.type = 'hidden';
            durInput.name = 'video_durations[' + i + ']';
            durInput.value = '';
            container.appendChild(durInput);

            if (f.type.startsWith('video/')) {
                const duration = await new Promise(resolve => {
                    const vid = document.createElement('video');
                    vid.preload = 'metadata';
                    vid.onloadedmetadata = () => { URL.revokeObjectURL(vid.src); resolve(vid.duration); };
                    vid.onerror = () => resolve(0);
                    vid.src = URL.createObjectURL(f);
                });
                durInput.value = duration.toFixed(2);
                if (duration > 10.0) {
                    blockedVideos.push(f.name + ' (' + duration.toFixed(1) + 's)');
                }
            }
        }

        if (blockedVideos.length > 0) {
            warnEl.textContent = 'Blocked (exceeds 10-second max video length): ' + blockedVideos.join(', ');
            submitBtn.disabled = true;
        }
    });
    </script>
<?php else: ?>
    <!-- Keep your existing Public Safari Gallery display inside this else block -->
<?php endif; ?>

    <nav>
        <a href="index.php">Packages</a>
        <a href="gallery.php">Gallery</a>
        <a href="reviews.php">Feedback</a>
        <?php if (isset($_SESSION['user_id'])): ?>
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <a href="admin_dashboard.php">Records Manager</a>
                <a href="manage_users.php">Users</a>
                <a href="reports.php">Reports</a>
            <?php else: ?>
                <a href="my_bookings.php">My Bookings</a>
            <?php endif; ?>
            <a href="logout.php">Logout (<?= htmlspecialchars($_SESSION['full_name']) ?>)</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a href="register.php">Register</a>
        <?php endif; ?>
    </nav>


<div class="container">
    <h2>Uganda Safari & Tour Product Gallery</h2>
    <p>Click any photograph to view full screen.</p>

    <?php if ($feedback): ?>
        <div class="alert <?= strpos($feedback, 'Error') === 0 ? 'error' : '' ?>"><?= htmlspecialchars($feedback) ?></div>
    <?php endif; ?>

    <!-- Admin Upload Form -->
    <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        <div class="card" style="margin-bottom: 20px;">
            <h3>Upload New Safari / Product Picture</h3>
            <form method="POST" enctype="multipart/form-data" class="grid">
                <div>
                    <label>Select Image (JPG, PNG, WEBP)</label>
                    <input type="file" name="photo" accept="image/*" required>
                </div>
                <div>
                    <label>Photo Caption / Description</label>
                    <input type="text" name="caption" placeholder="e.g., Silverback Gorilla in Bwindi Mist" required>
                </div>
                <div>
                    <label>Link to Safari Package (Optional)</label>
                    <select name="package_id">
                        <option value="">-- General Showcase --</option>
                        <?php foreach ($packages as $pkg): ?>
                            <option value="<?= (int)$pkg['package_id'] ?>"><?= htmlspecialchars($pkg['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:flex; align-items:flex-end;">
                    <button type="submit" name="upload_photo">Upload Picture</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Filter by Package -->
    <form method="GET" style="display:flex; gap:10px; align-items:center;">
        <select name="package_id" style="max-width:320px; margin:0;">
            <option value="0">All Safari Destinations & Products</option>
            <?php foreach ($packages as $pkg): ?>
                <option value="<?= (int)$pkg['package_id'] ?>" <?= $filterPkg === (int)$pkg['package_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($pkg['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Filter Gallery</button>
    </form>

    <!-- Gallery Grid -->
    <div class="gallery-grid">
        <?php if (empty($photos)): ?>
            <p>No pictures uploaded yet. Log in as Admin to upload safari photos.</p>
        <?php else: ?>
            <?php foreach ($photos as $ph): ?>
                <div class="photo-card">
                    <img src="<?= htmlspecialchars($ph['image_path']) ?>" alt="<?= htmlspecialchars($ph['caption']) ?>" onclick="openLightbox(this.src, '<?= htmlspecialchars(addslashes($ph['caption'])) ?>')">
                    <div class="photo-info">
                        <strong><?= htmlspecialchars($ph['caption']) ?></strong>
                        <?php if (!empty($ph['package_title'])): ?>
                            <p style="margin:5px 0; font-size:13px; color:#2d6a4f;">
                                Package: <?= htmlspecialchars($ph['package_title']) ?>
                            </p>
                        <?php endif; ?>
                        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                            <a href="?delete_photo=<?= (int)$ph['photo_id'] ?>" class="btn btn-danger" style="padding:5px 10px; font-size:12px; margin-top:6px;" onclick="return confirm('Delete this photo?')">Delete</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Lightbox Fullscreen Viewer -->
<div id="lightbox" onclick="this.style.display='none'">
    <img id="lightboxImg" src="" alt="Full View">
    <p id="lightboxCaption"></p>
</div>

<script>
function openLightbox(src, caption) {
    document.getElementById('lightboxImg').src = src;
    document.getElementById('lightboxCaption').textContent = caption;
    document.getElementById('lightbox').style.display = 'flex';
}
</script>
</body>
</html>
