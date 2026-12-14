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

// 2. Admin Edit Photo (Caption, Package, or Replacement Picture)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_photo'])) {
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
        header("Location: login.php");
        exit;
    }

    $photoId   = (int)$_POST['photo_id'];
    $caption   = trim($_POST['edit_caption'] ?? '');
    $packageId = !empty($_POST['edit_package_id']) ? (int)$_POST['edit_package_id'] : null;

    $stmt = $pdo->prepare("SELECT image_path FROM gallery WHERE photo_id = ?");
    $stmt->execute([$photoId]);
    $existing = $stmt->fetch();

    if ($existing) {
        $newImagePath = $existing['image_path'];

        if (isset($_FILES['edit_photo_file']) && $_FILES['edit_photo_file']['error'] === UPLOAD_ERR_OK) {
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($_FILES['edit_photo_file']['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $allowedExt, true)) {
                $feedback = "Error: Only JPG, PNG, and WEBP image files are allowed.";
            } else {
                if (!is_dir('uploads')) {
                    mkdir('uploads', 0755, true);
                }
                $newFileName = 'safari_' . time() . '_' . rand(100, 999) . '.' . $ext;
                $targetPath  = 'uploads/' . $newFileName;

                if (move_uploaded_file($_FILES['edit_photo_file']['tmp_name'], $targetPath)) {
                    if (!empty($existing['image_path']) && file_exists($existing['image_path'])) {
                        @unlink($existing['image_path']);
                    }
                    $newImagePath = $targetPath;
                } else {
                    $feedback = "Error: Failed to upload replacement image.";
                }
            }
        }

        if (!str_starts_with($feedback, 'Error:')) {
            $upd = $pdo->prepare("UPDATE gallery SET caption = ?, package_id = ?, image_path = ? WHERE photo_id = ?");
            $upd->execute([$caption, $packageId, $newImagePath, $photoId]);
            $feedback = "Success! Photo updated.";
        }
    }
}

// 3. Admin Delete Photo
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

// Fetch Admin Vault items if viewing an admin album
$vaultItems = [];
if ($isAdmin && isset($adminAlbums[$activeAlbum])) {
    $vStmt = $pdo->prepare("SELECT * FROM admin_media_vault WHERE album_key = ? ORDER BY created_at DESC");
    $vStmt->execute([$activeAlbum]);
    $vaultItems = $vStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Safari & Product Gallery - Pearl Trails Uganda</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .gallery-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 18px; margin-top: 20px; }
        .photo-card { background: #fff; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.08); display: flex; flex-direction: column; }
        .photo-card img, .photo-card video { width: 100%; height: 210px; object-fit: cover; cursor: pointer; display: block; }
        .photo-info { padding: 14px; flex: 1; display: flex; flex-direction: column; justify-content: space-between; }
        .photo-info strong { color: #111827; font-size: 15px; display: block; }
        .card-actions { display: flex; align-items: center; gap: 8px; margin-top: 10px; }
        .btn-edit { background: #2563eb; color: #fff; border: none; padding: 6px 12px; border-radius: 5px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .btn-edit:hover { background: #1d4ed8; }
        .album-tabs { display: flex; flex-wrap: wrap; gap: 10px; margin: 18px 0; }
        .album-tab { padding: 8px 16px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 14px; background: #e5e7eb; color: #1f2937; }
        .album-tab.active { background: #1b4332; color: #fff; }
        .admin-box { background: #ffffff; color: #111827; padding: 18px; border-radius: 10px; margin-bottom: 20px; box-shadow: 0 3px 10px rgba(0,0,0,0.06); }
        .admin-box label { display: block; font-weight: 600; font-size: 13px; margin: 10px 0 4px; color: #111827; }
        .admin-box input[type="text"], .admin-box select, .admin-box textarea { width: 100%; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 6px; box-sizing: border-box; }
        #lightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.88); z-index: 9999; flex-direction: column; align-items: center; justify-content: center; padding: 20px; }
        #lightbox img { max-width: 90%; max-height: 80vh; border-radius: 8px; }
        #lightboxCaption { color: #fff; margin-top: 12px; font-size: 16px; }
        .modal-backdrop { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.65); z-index: 10000; align-items: center; justify-content: center; padding: 16px; }
        .modal-box { background: #ffffff; color: #111827; width: 100%; max-width: 440px; border-radius: 10px; padding: 22px; box-shadow: 0 15px 35px rgba(0,0,0,0.3); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
        .modal-header h3 { margin: 0; font-size: 18px; color: #111827; }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: #6b7280; }
        .modal-box label { display: block; font-weight: 600; font-size: 13px; margin: 10px 0 4px; color: #111827; }
        .modal-box input[type="text"], .modal-box select, .modal-box textarea { width: 100%; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 6px; box-sizing: border-box; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px; }
    </style>
</head>
<body>
<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>

<div class="container" style="max-width: 1180px; margin: 24px auto; padding: 0 16px;">
    <h2>Safari & Product Gallery</h2>

    <?php if (!empty($feedback)): ?>
        <div style="padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; background: <?= str_starts_with($feedback, 'Error:') ? '#fee2e2' : '#dcfce7' ?>; color: <?= str_starts_with($feedback, 'Error:') ? '#991b1b' : '#166534' ?>;">
            <?= htmlspecialchars($feedback) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($vaultMsg)): ?>
        <div style="padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; background: #dcfce7; color: #166534;">
            <?= htmlspecialchars($vaultMsg) ?>
        </div>
    <?php endif; ?>

    <?php if ($isAdmin): ?>
        <div class="album-tabs">
            <a href="gallery.php?album=public" class="album-tab <?= $activeAlbum === 'public' ? 'active' : '' ?>">Public Safari Gallery</a>
            <?php foreach ($adminAlbums as $key => $label): ?>
                <a href="gallery.php?album=<?= urlencode($key) ?>" class="album-tab <?= $activeAlbum === $key ? 'active' : '' ?>">
                    <?= htmlspecialchars($label) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($isAdmin && isset($adminAlbums[$activeAlbum])): ?>
        <!-- Private Admin Vault View -->
        <div class="admin-box">
            <h3 style="margin-top:0;">Upload to <?= htmlspecialchars($adminAlbums[$activeAlbum]) ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="vault_upload" value="1">
                <input type="hidden" name="album_key" value="<?= htmlspecialchars($activeAlbum) ?>">

                <label>Select Photos or Videos (Videos max 10s):</label>
                <input type="file" name="vault_files[]" multiple required accept="image/*,video/*">

                <label>Description (Optional):</label>
                <textarea name="description" rows="2" placeholder="Notes about these files..."></textarea>

                <button type="submit" class="btn btn-primary" style="margin-top:12px;">Upload to Vault</button>
            </form>
        </div>

        <div class="gallery-grid">
            <?php if (empty($vaultItems)): ?>
                <p>No media items in this private album yet.</p>
            <?php else: ?>
                <?php foreach ($vaultItems as $item): ?>
                    <div class="photo-card">
                        <?php if ($item['media_type'] === 'video'): ?>
                            <video src="<?= htmlspecialchars($item['file_path']) ?>" controls></video>
                        <?php else: ?>
                            <img src="<?= htmlspecialchars($item['file_path']) ?>" alt="<?= htmlspecialchars($item['title']) ?>" onclick="openLightbox(this.src, <?= htmlspecialchars(json_encode($item['title']), ENT_QUOTES, 'UTF-8') ?>)">
                        <?php endif; ?>
                        <div class="photo-info">
                            <div>
                                <strong><?= htmlspecialchars($item['title']) ?></strong>
                                <?php if (!empty($item['description'])): ?>
                                    <p style="margin:5px 0; font-size:13px; color:#4b5563;"><?= htmlspecialchars($item['description']) ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="card-actions">
                                <button type="button" class="btn-edit" onclick='openVaultEditModal(<?= (int)$item["media_id"] ?>, <?= json_encode($item["title"]) ?>, <?= json_encode($item["description"] ?? "") ?>)'>Edit</button>
                                <a href="?album=<?= urlencode($activeAlbum) ?>&delete_vault_id=<?= (int)$item['media_id'] ?>" class="btn btn-danger" style="padding:6px 12px; font-size:12px; margin:0;" onclick="return confirm('Permanently delete this media item?')">Delete</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <!-- Public Gallery View -->
        <?php if ($isAdmin): ?>
            <div class="admin-box">
                <h3 style="margin-top:0;">Upload New Safari Photo</h3>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="upload_photo" value="1">

                    <label>Photo (JPG, PNG, WEBP)</label>
                    <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" required>

                    <label>Caption</label>
                    <input type="text" name="caption" placeholder="e.g. Mountain Gorilla at Bwindi NP" required>

                    <label>Tour Package (Optional)</label>
                    <select name="package_id">
                        <option value="">-- General Gallery --</option>
                        <?php foreach ($packages as $pkg): ?>
                            <option value="<?= (int)$pkg['package_id'] ?>"><?= htmlspecialchars($pkg['title']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="btn btn-primary" style="margin-top:12px;">Upload Photo</button>
                </form>
            </div>
        <?php endif; ?>

        <!-- Package Filter -->
        <form method="GET" style="margin-bottom: 14px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <label for="filterPackage" style="font-weight:600;">Filter by Package:</label>
            <select name="package_id" id="filterPackage" onchange="this.form.submit()" style="padding: 6px 10px; border-radius: 6px; border: 1px solid #d1d5db;">
                <option value="0">All Safari Photos</option>
                <?php foreach ($packages as $pkg): ?>
                    <option value="<?= (int)$pkg['package_id'] ?>" <?= $filterPkg === (int)$pkg['package_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($pkg['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="gallery-grid">
            <?php if (empty($photos)): ?>
                <p>No pictures uploaded yet. Log in as Admin to upload safari photos.</p>
            <?php else: ?>
                <?php foreach ($photos as $ph): ?>
                    <div class="photo-card">
                        <img src="<?= htmlspecialchars($ph['image_path']) ?>" alt="<?= htmlspecialchars($ph['caption']) ?>" onclick="openLightbox(this.src, <?= htmlspecialchars(json_encode($ph['caption']), ENT_QUOTES, 'UTF-8') ?>)">
                        <div class="photo-info">
                            <div>
                                <strong><?= htmlspecialchars($ph['caption']) ?></strong>
                                <?php if (!empty($ph['package_title'])): ?>
                                    <p style="margin:5px 0; font-size:13px; color:#2d6a4f;">
                                        Package: <?= htmlspecialchars($ph['package_title']) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <?php if ($isAdmin): ?>
                                <div class="card-actions">
                                    <button type="button" class="btn-edit" onclick='openEditPhotoModal(<?= (int)$ph["photo_id"] ?>, <?= json_encode($ph["caption"]) ?>, <?= json_encode($ph["package_id"] ?? "") ?>, <?= json_encode($ph["image_path"]) ?>)'>Edit</button>
                                    <a href="?delete_photo=<?= (int)$ph['photo_id'] ?><?= $filterPkg > 0 ? '&package_id=' . $filterPkg : '' ?>" class="btn btn-danger" style="padding:6px 12px; font-size:12px; margin:0;" onclick="return confirm('Delete this photo?')">Delete</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Lightbox Fullscreen Viewer -->
<div id="lightbox" onclick="this.style.display='none'">
    <img id="lightboxImg" src="" alt="Full View">
    <p id="lightboxCaption"></p>
</div>

<?php if ($isAdmin): ?>
<!-- Edit Safari Photo Modal -->
<div id="editPhotoModal" class="modal-backdrop">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Edit Safari Photo</h3>
            <button type="button" class="modal-close" onclick="closeEditPhotoModal()">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="edit_photo" value="1">
            <input type="hidden" name="photo_id" id="modalPhotoId">

            <div style="text-align:center; margin-bottom:10px;">
                <img id="modalCurrentPreview" src="" alt="Preview" style="max-height:130px; border-radius:6px; border:1px solid #e5e7eb;">
            </div>

            <label for="modalCaption">Caption</label>
            <input type="text" name="edit_caption" id="modalCaption" required>

            <label for="modalPackageId">Tour Package (Optional)</label>
            <select name="edit_package_id" id="modalPackageId">
                <option value="">-- General Gallery --</option>
                <?php foreach ($packages as $pkg): ?>
                    <option value="<?= (int)$pkg['package_id'] ?>"><?= htmlspecialchars($pkg['title']) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="modalPhotoFile">Replace Picture (Leave empty to keep current)</label>
            <input type="file" name="edit_photo_file" id="modalPhotoFile" accept=".jpg,.jpeg,.png,.webp">

            <div class="modal-footer">
                <button type="button" onclick="closeEditPhotoModal()" style="padding:8px 14px; border:1px solid #d1d5db; background:#f9fafb; border-radius:6px; cursor:pointer;">Cancel</button>
                <button type="submit" style="padding:8px 16px; border:none; background:#16a34a; color:#fff; font-weight:600; border-radius:6px; cursor:pointer;">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Vault Media Modal -->
<div id="editVaultModal" class="modal-backdrop">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Edit Vault Media</h3>
            <button type="button" class="modal-close" onclick="closeVaultEditModal()">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="vault_edit" value="1">
            <input type="hidden" name="media_id" id="vaultModalMediaId">
            <input type="hidden" name="return_album" value="<?= htmlspecialchars($activeAlbum) ?>">

            <label for="vaultModalTitle">Title</label>
            <input type="text" name="edit_title" id="vaultModalTitle" required>

            <label for="vaultModalDesc">Description</label>
            <textarea name="edit_description" id="vaultModalDesc" rows="3"></textarea>

            <div class="modal-footer">
                <button type="button" onclick="closeVaultEditModal()" style="padding:8px 14px; border:1px solid #d1d5db; background:#f9fafb; border-radius:6px; cursor:pointer;">Cancel</button>
                <button type="submit" style="padding:8px 16px; border:none; background:#16a34a; color:#fff; font-weight:600; border-radius:6px; cursor:pointer;">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function openLightbox(src, caption) {
    document.getElementById('lightboxImg').src = src;
    document.getElementById('lightboxCaption').textContent = caption;
    document.getElementById('lightbox').style.display = 'flex';
}

function openEditPhotoModal(photoId, caption, packageId, imagePath) {
    document.getElementById('modalPhotoId').value = photoId;
    document.getElementById('modalCaption').value = caption;
    document.getElementById('modalPackageId').value = packageId ? String(packageId) : '';
    document.getElementById('modalCurrentPreview').src = imagePath;
    document.getElementById('modalPhotoFile').value = '';
    document.getElementById('editPhotoModal').style.display = 'flex';
}

function closeEditPhotoModal() {
    document.getElementById('editPhotoModal').style.display = 'none';
}

function openVaultEditModal(mediaId, title, desc) {
    document.getElementById('vaultModalMediaId').value = mediaId;
    document.getElementById('vaultModalTitle').value = title;
    document.getElementById('vaultModalDesc').value = desc;
    document.getElementById('editVaultModal').style.display = 'flex';
}

function closeVaultEditModal() {
    document.getElementById('editVaultModal').style.display = 'none';
}
</script>
<?php if (file_exists('footer.php')) include 'footer.php'; ?>
</body>
</html>
