<?php
require 'db.php';
require_once 'currency_helper.php';
if (file_exists(__DIR__ . '/user_profile_helper.php')) {
    require_once __DIR__ . '/user_profile_helper.php';
    ensureUserProfileColumns($pdo);
}

$feedback = '';

// 1. Handle New Review Submission (Tourists Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tourist') {
        header("Location: login.php");
        exit;
    }

    $package_id = (int)$_POST['package_id'];
    $rating = (int)$_POST['rating'];
    $comment = trim($_POST['comment']);

    if ($rating < 1 || $rating > 5) {
        $feedback = "Error: Please select a valid star rating between 1 and 5.";
    } elseif ($comment === '') {
        $feedback = "Error: Please write a short comment about your safari experience.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO reviews (user_id, package_id, rating, comment) VALUES (?, ?, ?, ?)");
        $stmt->execute([$_SESSION['user_id'], $package_id, $rating, $comment]);
        $feedback = "Thank you! Your " . $rating . "-star review has been published.";
    }
}

// Progressive 1-to-5 Star Color Helper (1=Yellow -> 3=Green -> 5=Gold)
function getStarRatingColor(float $rating): string {
    $r = max(1, min(5, (int)round($rating)));
    return match ($r) {
        1 => '#facc15', // Warm Yellow
        2 => '#a3e635', // Lime-Yellow
        3 => '#34d399', // Calm Emerald Green
        4 => '#c4d61d', // Rich Green-Gold Transition
        5 => '#ffb703', // Radiant Gold
    };
}

// 2. Fetch Tour Packages for Dropdown
$packages = $pdo->query("SELECT package_id, title, destination FROM tour_packages ORDER BY title ASC")->fetchAll();

// 3. Fetch Average Ratings Summary per Package
$averages = $pdo->query("
    SELECT t.title, ROUND(AVG(r.rating), 1) AS avg_rating, COUNT(r.review_id) AS total_reviews
    FROM tour_packages t
    LEFT JOIN reviews r ON t.package_id = r.package_id
    GROUP BY t.package_id
    ORDER BY avg_rating DESC
")->fetchAll();

// 4. Fetch All Tourist Reviews
$allReviews = $pdo->query("
    SELECT r.*, u.full_name, u.username, u.profile_photo, t.title AS package_title
    FROM reviews r
    JOIN users u ON r.user_id = u.user_id
    JOIN tour_packages t ON r.package_id = t.package_id
    ORDER BY r.created_at DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tourist Reviews &amp; Ratings - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
    <style>
        /* Calm, low-glare dark-emerald cards and gentle hover effect */
        .review-card, .card, .review-box {
            background: #13201b !important;
            color: #f0fdf4 !important;
            border: 1px solid var(--border-color) !important;
            border-left: 4px solid rgba(0, 245, 155, 0.55) !important;
            border-radius: 10px;
            padding: 16px 18px;
            margin-bottom: 14px;
            transition: background-color 0.25s ease, border-color 0.25s ease, transform 0.2s ease, box-shadow 0.25s ease;
        }
        .review-card:hover, .card:hover, .review-box:hover {
            background: #162620 !important;
            border-color: rgba(0, 245, 155, 0.42) !important;
            border-left-color: var(--accent-neon) !important;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.28);
            transform: translateY(-1px);
        }
        .review-box p, .card p {
            color: #e2f1ec !important;
        }
        .review-box small, .card small {
            color: var(--text-muted) !important;
        }
        .stars-badge {
            font-size: 16px;
            letter-spacing: 1.5px;
            font-weight: 700;
        }
        /* Interactive Progressive Star Picker */
        .star-picker-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 8px 0 14px;
            flex-wrap: wrap;
        }
        .star-pick-btn {
            background: #0b1310 !important;
            border: 1px solid var(--border-color) !important;
            border-radius: 8px;
            padding: 7px 13px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.2s ease, border-color 0.2s ease, transform 0.15s ease;
        }
        .star-pick-btn:hover {
            background: #172721 !important;
            transform: translateY(-1px);
        }
        .star-pick-btn.active {
            background: #182b24 !important;
            box-shadow: 0 0 0 1px currentColor;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container">
    <h2>Safari Package Ratings &amp; Tourist Reviews</h2>

    <?php if ($feedback): ?>
        <div class="alert <?= str_starts_with($feedback, 'Error') ? 'error' : '' ?>">
            <?= htmlspecialchars($feedback) ?>
        </div>
    <?php endif; ?>

    <!-- Average Rating Summary Table -->
    <h3>Package Rating Summary</h3>
    <table>
        <tr><th>Safari Package</th><th>Average Rating</th><th>Total Reviews</th></tr>
        <?php foreach ($averages as $avg): ?>
        <tr>
            <td><?= htmlspecialchars($avg['title']) ?></td>
            <td>
                <?php if ($avg['avg_rating']): ?>
                    <?php
                        $avgNum = (float)$avg['avg_rating'];
                        $avgCol = getStarRatingColor($avgNum);
                        $filled = (int)round($avgNum);
                    ?>
                    <span class="stars-badge" style="color:<?= $avgCol ?>;">
                        <?= str_repeat('★', $filled) . str_repeat('☆', max(0, 5 - $filled)) ?>
                    </span>
                    <span style="color:<?= $avgCol ?>; font-weight:700;">(<?= $avg['avg_rating'] ?> / 5.0)</span>
                <?php else: ?>
                    <span style="color:var(--text-muted);">No ratings yet</span>
                <?php endif; ?>
            </td>
            <td><?= (int)$avg['total_reviews'] ?></td>
        </tr>
        <?php endforeach; ?>
    </table>

    <!-- Tourist Review Submission Form -->
    <?php if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'tourist'): ?>
        <div id="writeReviewSection" class="card" style="margin-top: 25px;">
            <h3 style="margin-top:0; color:#f0fdf4;">Write a Safari Review</h3>
            <form method="POST">
                <label>Select Safari Package</label>
                <select name="package_id" required>
                    <?php foreach ($packages as $p): ?>
                        <option value="<?= (int)$p['package_id'] ?>">
                            <?= htmlspecialchars($p['title']) ?> (<?= htmlspecialchars($p['destination']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Star Rating (1★ Yellow &rarr; 3★ Green &rarr; 5★ Gold)</label>
                <input type="hidden" name="rating" id="selectedRatingInput" value="5" required>
                <div class="star-picker-row" id="starPickerRow">
                    <button type="button" class="star-pick-btn" data-val="1" data-color="#facc15" style="color:#facc15;" onclick="pickStarRating(1)">★☆☆☆☆ (1 - Poor)</button>
                    <button type="button" class="star-pick-btn" data-val="2" data-color="#a3e635" style="color:#a3e635;" onclick="pickStarRating(2)">★★☆☆☆ (2 - Fair)</button>
                    <button type="button" class="star-pick-btn" data-val="3" data-color="#34d399" style="color:#34d399;" onclick="pickStarRating(3)">★★★☆☆ (3 - Good)</button>
                    <button type="button" class="star-pick-btn" data-val="4" data-color="#c4d61d" style="color:#c4d61d;" onclick="pickStarRating(4)">★★★★☆ (4 - Very Good)</button>
                    <button type="button" class="star-pick-btn active" data-val="5" data-color="#ffb703" style="color:#ffb703;" onclick="pickStarRating(5)">★★★★★ (5 - Excellent)</button>
                </div>

                <label>Your Experience &amp; Feedback</label>
                <textarea name="comment" rows="3" placeholder="Share what you enjoyed about the safari, guide, and destination..." required></textarea>

                <button type="submit" name="submit_review" style="margin-top:6px;">Submit Review</button>
            </form>
        </div>
    <?php elseif (!isset($_SESSION['user_id'])): ?>
        <p style="margin-top:20px;"><a href="login.php?redirect=reviews.php%23writeReviewSection" class="btn">Login as a Tourist to Leave a Review</a></p>
    <?php endif; ?>

    <!-- Display All Reviews -->
    <h3 style="margin-top: 28px;">Recent Traveller Feedback</h3>
    <?php foreach ($allReviews as $rev): ?>
        <?php
            $rVal = max(1, min(5, (int)$rev['rating']));
            $rCol = getStarRatingColor($rVal);
        ?>
        <div class="review-box" style="border-left-color: <?= $rCol ?> !important;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                <strong style="color:#f0fdf4; font-size:15.5px;"><?= htmlspecialchars($rev['package_title']) ?></strong>
                <span class="stars-badge" style="color:<?= $rCol ?>;" title="<?= $rVal ?> out of 5 Stars">
                    <?= str_repeat('★', $rVal) . str_repeat('☆', 5 - $rVal) ?>
                </span>
            </div>
            <p style="margin: 10px 0; line-height:1.5;"><?= htmlspecialchars($rev['comment']) ?></p>
            <div style="display:flex; align-items:center; gap:8px; margin-top:6px;">
                <?php if (function_exists('renderUserAvatarHtml')): ?>
                    <?= renderUserAvatarHtml($rev['profile_photo'] ?? null, $rev['full_name'] ?? 'Guest', 28) ?>
                    <?= renderUserAvatarHtml($rev['profile_photo'] ?? null, $rev['full_name'] ?? 'Guest', 28) ?>
                <?php endif; ?>
                <small>
                    Reviewed by <strong><?= htmlspecialchars($rev['full_name']) ?></strong>
                    <?php if (!empty($rev['username'])): ?>
                        <span style="color:var(--accent-neon);">(@<?= htmlspecialchars($rev['username']) ?>)</span>
                    <?php endif; ?>
                    on <?= date('d/m/Y', strtotime($rev['created_at'])) ?>
                </small>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
function pickStarRating(val) {
    document.getElementById('selectedRatingInput').value = val;
    document.querySelectorAll('#starPickerRow .star-pick-btn').forEach(function(btn) {
        const bVal = parseInt(btn.getAttribute('data-val'), 10);
        if (bVal === val) {
            btn.classList.add('active');
        } else {
            btn.classList.remove('active');
        }
    });
}
</script>

<?php include 'footer.php'; ?>
</body>
</html>