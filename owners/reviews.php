<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

$filterRating = isset($_GET['rating']) && in_array((int)$_GET['rating'], [1, 2, 3, 4, 5], true) ? (int)$_GET['rating'] : 0;
$sortBy = isset($_GET['sort']) && in_array($_GET['sort'], ['newest', 'oldest', 'highest', 'lowest'], true) ? $_GET['sort'] : 'newest';

$reviews = [];
$stats = ['total' => 0, 'avg_rating' => 0, 'avg_cleanliness' => 0, 'avg_communication' => 0, 'avg_reliability' => 0];

if ($ownerId > 0) {
    try {
        // Get reviews about the owner (as subject_id)
        $query = 'SELECT r.review_id, r.booking_id, r.reviewer_id, r.rating_score, r.cleanliness_score, r.communication_score, r.reliability_score, r.comment, up.full_name AS reviewer_name, b.start_date, b.end_date, v.make, v.model FROM Reviews r JOIN Users cu ON cu.user_id = r.reviewer_id LEFT JOIN User_Profiles up ON up.user_id = cu.user_id JOIN Bookings b ON b.booking_id = r.booking_id JOIN Vehicles v ON v.vehicle_id = b.vehicle_id WHERE r.subject_id = :owner_id';
        
        $params = ['owner_id' => $ownerId];
        
        if ($filterRating > 0) {
            $query .= ' AND r.rating_score = :rating';
            $params['rating'] = $filterRating;
        }
        
        if ($sortBy === 'newest') {
            $query .= ' ORDER BY b.start_date DESC';
        } elseif ($sortBy === 'oldest') {
            $query .= ' ORDER BY b.start_date ASC';
        } elseif ($sortBy === 'highest') {
            $query .= ' ORDER BY r.rating_score DESC';
        } elseif ($sortBy === 'lowest') {
            $query .= ' ORDER BY r.rating_score ASC';
        }
        
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $reviews = $stmt->fetchAll();
        
        // Get statistics
        $statsStmt = $pdo->prepare('SELECT COUNT(*) as total, AVG(rating_score) as avg_rating, AVG(cleanliness_score) as avg_cleanliness, AVG(communication_score) as avg_communication, AVG(reliability_score) as avg_reliability FROM Reviews WHERE subject_id = :owner_id');
        $statsStmt->execute(['owner_id' => $ownerId]);
        $statsRow = $statsStmt->fetch();
        if ($statsRow) {
            $stats = [
                'total' => (int) ($statsRow['total'] ?? 0),
                'avg_rating' => round((float) ($statsRow['avg_rating'] ?? 0), 1),
                'avg_cleanliness' => round((float) ($statsRow['avg_cleanliness'] ?? 0), 1),
                'avg_communication' => round((float) ($statsRow['avg_communication'] ?? 0), 1),
                'avg_reliability' => round((float) ($statsRow['avg_reliability'] ?? 0), 1),
            ];
        }
    } catch (PDOException $e) {
        error_log("Reviews fetching failed: " . $e->getMessage());
    }
}

// Get rating distribution for the owner
$ratingDistribution = [];
if ($ownerId > 0) {
    try {
        $distStmt = $pdo->prepare('SELECT rating_score, COUNT(*) as count FROM Reviews WHERE subject_id = :owner_id GROUP BY rating_score ORDER BY rating_score DESC');
        $distStmt->execute(['owner_id' => $ownerId]);
        $distribution = $distStmt->fetchAll();
        foreach ($distribution as $row) {
            $ratingDistribution[(int)$row['rating_score']] = (int)$row['count'];
        }
    } catch (PDOException $e) {
        error_log("Rating distribution fetch failed: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Reviews | Smart Rental Partner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .star-rating {
            color: #facd05;
        }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex">

    <?php $sidebarActive = 'reviews'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <!-- Desktop Layout Integrated Header Component -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-12 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Customer Reviews & Reputation</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Monitor feedback and build your host profile credibility</p>
                </div>
                <div class="flex items-center gap-6">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <!-- Responsive Mobile Dashboard Header -->
            <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm">
                <div>
                    <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">OPERATIONS NODE</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </a>
                </div>
            </header>

            <main class="p-6 lg:p-12">
                
                <!-- Notification Injections -->
                <?php if ($owner_error !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <!-- Reviews Title Banner -->
                <header class="mb-10 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6">
                    <div>
                        <h2 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight">Your Reviews & Ratings</h2>
                        <p class="text-slate-500 text-sm font-medium">See what customers are saying about their rental experience with you.</p>
                    </div>
                </header>

                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-10">
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Overall Rating</p>
                        <div class="flex items-end gap-2">
                            <p class="text-3xl font-extrabold text-[#1b4b4b]"><?= number_format($stats['avg_rating'], 1) ?></p>
                            <p class="text-[#facd05] text-2xl mb-1">⭐</p>
                        </div>
                        <p class="text-xs text-slate-500 mt-2"><?= $stats['total'] ?> reviews</p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Cleanliness</p>
                        <p class="text-3xl font-extrabold text-[#1b4b4b]"><?= number_format($stats['avg_cleanliness'], 1) ?></p>
                        <div class="text-lg mt-2 star-rating"><?php for($i=0;$i<round($stats['avg_cleanliness']);$i++) echo '★'; ?></div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Communication</p>
                        <p class="text-3xl font-extrabold text-[#1b4b4b]"><?= number_format($stats['avg_communication'], 1) ?></p>
                        <div class="text-lg mt-2 star-rating"><?php for($i=0;$i<round($stats['avg_communication']);$i++) echo '★'; ?></div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Reliability</p>
                        <p class="text-3xl font-extrabold text-[#1b4b4b]"><?= number_format($stats['avg_reliability'], 1) ?></p>
                        <div class="text-lg mt-2 star-rating"><?php for($i=0;$i<round($stats['avg_reliability']);$i++) echo '★'; ?></div>
                    </div>

                    <div class="bg-gradient-to-br from-amber-50 to-yellow-50 rounded-2xl border border-amber-200 shadow-sm p-6">
                        <p class="text-[10px] font-bold uppercase text-amber-700 tracking-wider mb-2">Rating Distribution</p>
                        <div class="space-y-1">
                            <?php for($star=5; $star>=1; $star--): ?>
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-amber-700 w-6"><?= $star ?>★</span>
                                    <div class="flex-1 h-1.5 bg-amber-100 rounded-full overflow-hidden">
                                        <div class="bg-[#facd05] h-full" style="width: <?= $stats['total'] > 0 ? ((isset($ratingDistribution[$star]) ? $ratingDistribution[$star] : 0) / $stats['total'] * 100) : 0 ?>%"></div>
                                    </div>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>

                <!-- Filters Section -->
                <div class="mb-8 flex flex-col sm:flex-row gap-4 items-center">
                    <form method="GET" class="flex flex-wrap gap-3 items-center">
                        <select name="rating" onchange="this.form.submit()" class="px-4 py-2 border border-slate-200 rounded-lg text-sm font-semibold text-slate-700 hover:border-slate-300 focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]">
                            <option value="">All Ratings</option>
                            <option value="5" <?= $filterRating === 5 ? 'selected' : '' ?>>⭐⭐⭐⭐⭐ 5 Stars</option>
                            <option value="4" <?= $filterRating === 4 ? 'selected' : '' ?>>⭐⭐⭐⭐ 4 Stars</option>
                            <option value="3" <?= $filterRating === 3 ? 'selected' : '' ?>>⭐⭐⭐ 3 Stars</option>
                            <option value="2" <?= $filterRating === 2 ? 'selected' : '' ?>>⭐⭐ 2 Stars</option>
                            <option value="1" <?= $filterRating === 1 ? 'selected' : '' ?>>⭐ 1 Star</option>
                        </select>

                        <select name="sort" onchange="this.form.submit()" class="px-4 py-2 border border-slate-200 rounded-lg text-sm font-semibold text-slate-700 hover:border-slate-300 focus:outline-none focus:ring-2 focus:ring-[#1b4b4b]">
                            <option value="newest" <?= $sortBy === 'newest' ? 'selected' : '' ?>>Newest First</option>
                            <option value="oldest" <?= $sortBy === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                            <option value="highest" <?= $sortBy === 'highest' ? 'selected' : '' ?>>Highest Rated</option>
                            <option value="lowest" <?= $sortBy === 'lowest' ? 'selected' : '' ?>>Lowest Rated</option>
                        </select>

                        <?php if ($filterRating > 0 || $sortBy !== 'newest'): ?>
                            <a href="reviews.php" class="px-4 py-2 bg-white border border-slate-200 text-slate-700 rounded-lg text-sm font-semibold hover:bg-slate-50 transition">Clear Filters</a>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Reviews List -->
                <div class="space-y-4">
                    <?php if (!empty($reviews)): ?>
                        <?php foreach ($reviews as $review): ?>
                            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 hover:shadow-md transition">
                                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-4">
                                    <div class="flex items-center gap-4">
                                        <div class="w-12 h-12 bg-[#1b4b4b] rounded-full flex items-center justify-center text-white font-bold text-lg">
                                            <?= htmlspecialchars(substr($review['reviewer_name'] ?? 'R', 0, 1), ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                        <div>
                                            <h4 class="text-sm font-bold text-slate-800"><?= htmlspecialchars($review['reviewer_name'] ?? 'Anonymous Renter', ENT_QUOTES, 'UTF-8') ?></h4>
                                            <p class="text-[10px] text-slate-500"><?= htmlspecialchars($review['make'] . ' ' . $review['model'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars(date('M d, Y', strtotime($review['start_date'])), ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <div class="star-rating text-2xl"><?php for($i=0;$i<$review['rating_score'];$i++) echo '★'; for($i=$review['rating_score'];$i<5;$i++) echo '☆'; ?></div>
                                        <p class="text-[10px] font-bold text-slate-500 mt-1"><?= (int)$review['rating_score'] ?> out of 5</p>
                                    </div>
                                </div>

                                <?php if ($review['comment']): ?>
                                    <p class="text-sm text-slate-700 mb-4 leading-relaxed"><?= htmlspecialchars($review['comment'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php endif; ?>

                                <div class="grid grid-cols-3 gap-4 p-4 bg-slate-50 rounded-xl border border-slate-100 text-center">
                                    <div>
                                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Cleanliness</p>
                                        <div class="text-lg star-rating mt-1"><?php for($i=0;$i<$review['cleanliness_score'];$i++) echo '★'; ?></div>
                                    </div>
                                    <div>
                                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Communication</p>
                                        <div class="text-lg star-rating mt-1"><?php for($i=0;$i<$review['communication_score'];$i++) echo '★'; ?></div>
                                    </div>
                                    <div>
                                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Reliability</p>
                                        <div class="text-lg star-rating mt-1"><?php for($i=0;$i<$review['reliability_score'];$i++) echo '★'; ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border-2 border-dashed border-blue-200 p-12 text-center">
                            <div class="text-6xl mb-4 animate-bounce">⭐</div>
                            <h3 class="text-lg font-bold text-slate-900 mb-2">No reviews yet</h3>
                            <p class="text-slate-600 mb-4">Your reputation builds with every completed rental. <?= $filterRating > 0 ? 'Try adjusting your filters to see more reviews.' : 'Complete your first rental and ask customers to leave feedback.' ?></p>
                            <div class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-600">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                Pro Tip: Respond professionally to all feedback—even critical reviews show engagement
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>

        <!-- Global Dashboard Unified Sticky Footer Layout component -->
        <footer class="bg-white border-t border-slate-200 h-16 flex items-center px-6 lg:px-12">
            <div class="w-full flex flex-col md:flex-row justify-between items-center gap-2 text-center md:text-left">
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">&copy; 2026 Smart Rental Trust Network • Institutional Governance Node</p>
                <div class="flex gap-4 text-[10px] font-bold text-slate-400 uppercase tracking-wide">
                    <a href="#" class="hover:text-[#1b4b4b] transition">Terms</a>
                    <a href="#" class="hover:text-[#1b4b4b] transition">Insurance Core</a>
                </div>
            </div>
        </footer>
    </div>

    <script src="js/owner-app.js"></script>
    <script src="js/owner-ui.js"></script>
</body>
</html>
