<?php
/**
 * user/dashboard.php  —  User Dashboard
 * ----------------------------------------------------------
 * Shows a summary of the logged-in user's requests:
 *   • Request counts by status (stat cards)
 *   • Recent 5 requests in a table
 * ----------------------------------------------------------
 */

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/config/db.php';
require_once APP_ROOT . '/includes/session.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/helpers.php';

requireUser();   // ← redirects if not a regular user

$userId = (int) $_SESSION['user_id'];

try {
    $pdo = getDB();

    // Stat counts
    $statsStmt = $pdo->prepare(
        'SELECT status, COUNT(*) AS cnt
         FROM   book_requests
         WHERE  user_id = ?
         GROUP  BY status'
    );
    $statsStmt->execute([$userId]);
    $rawStats = $statsStmt->fetchAll();

    // Map to associative array
    $stats = [
        'pending'     => 0,
        'in_progress' => 0,
        'completed'   => 0,
        'cancelled'   => 0,
    ];
    foreach ($rawStats as $row) {
        $stats[$row['status']] = (int) $row['cnt'];
    }
    $stats['total'] = array_sum($stats);

    // API calls today
    $apiStmt = $pdo->prepare(
        'SELECT COUNT(*) AS cnt FROM api_call_log
         WHERE  user_id = ? AND called_at >= NOW() - INTERVAL 24 HOUR'
    );
    $apiStmt->execute([$userId]);
    $apiCallsToday = (int) $apiStmt->fetchColumn();

    // Recent 5 requests
    $recentStmt = $pdo->prepare(
        'SELECT r.id, b.title, b.authors, b.thumbnail, b.category,
                r.status, r.created_at
         FROM   book_requests r
         JOIN   books b ON b.id = r.book_id
         WHERE  r.user_id = ?
         ORDER  BY r.created_at DESC
         LIMIT  5'
    );
    $recentStmt->execute([$userId]);
    $recentRequests = $recentStmt->fetchAll();

} catch (RuntimeException $e) {
    error_log('[user/dashboard] ' . $e->getMessage());
    setFlash('error', 'Failed to load dashboard data.');
    $stats = ['total'=>0,'pending'=>0,'in_progress'=>0,'completed'=>0,'cancelled'=>0];
    $recentRequests = [];
    $apiCallsToday  = 0;
}

$pageTitle = 'My Dashboard';
require_once APP_ROOT . '/includes/header.php';
?>

<!-- ── Section heading ──────────────────────────────────── -->
<div class="section-header">
    <div>
        <h1 class="section-title">👋 Hello, <?= e($_SESSION['username']) ?>!</h1>
        <p class="section-subtitle">Here's an overview of your book requests</p>
    </div>
    <a href="<?= APP_URL ?>/user/books.php" class="btn btn-primary">Browse Books</a>
</div>

<!-- ── Stat Cards ──────────────────────────────────────── -->
<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-number"><?= $stats['total'] ?></span>
        <span class="stat-label">Total Requests</span>
    </div>
    <div class="stat-card">
        <span class="stat-number" style="color:var(--clr-pending)"><?= $stats['pending'] ?></span>
        <span class="stat-label">Pending</span>
    </div>
    <div class="stat-card">
        <span class="stat-number" style="color:var(--clr-inprogress)"><?= $stats['in_progress'] ?></span>
        <span class="stat-label">In Progress</span>
    </div>
    <div class="stat-card">
        <span class="stat-number" style="color:var(--clr-completed)"><?= $stats['completed'] ?></span>
        <span class="stat-label">Completed</span>
    </div>
    <div class="stat-card">
        <span class="stat-number" style="color:var(--clr-primary)">
            <?= API_CALLS_PER_DAY - $apiCallsToday ?> / <?= API_CALLS_PER_DAY ?>
        </span>
        <span class="stat-label">API Calls Remaining Today</span>
    </div>
</div>

<!-- ── Recent Requests ─────────────────────────────────── -->
<div class="card">
    <div class="flex-between mb-md">
        <h2 class="card-title" style="margin:0">Recent Requests</h2>
        <a href="<?= APP_URL ?>/user/requests.php" class="btn btn-ghost btn-sm">View All →</a>
    </div>

    <?php if (empty($recentRequests)): ?>
        <div class="empty-state">
            <div class="empty-icon">📭</div>
            <p>You haven't made any requests yet.</p>
            <a href="<?= APP_URL ?>/user/books.php" class="btn btn-primary mt-md">Browse Books Now</a>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Book</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentRequests as $req): ?>
                    <tr>
                        <td><?= e($req['id']) ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <?php if ($req['thumbnail']): ?>
                                    <img src="<?= e($req['thumbnail']) ?>" alt="" width="36" height="48" style="border-radius:4px;object-fit:cover;">
                                <?php endif; ?>
                                <div>
                                    <strong><?= e($req['title']) ?></strong><br>
                                    <small class="text-muted"><?= e($req['authors']) ?></small>
                                </div>
                            </div>
                        </td>
                        <td><?= e($req['category']) ?></td>
                        <td>
                            <span class="badge badge-<?= e(str_replace('_', '_', $req['status'])) ?>">
                                <?= e(ucwords(str_replace('_', ' ', $req['status']))) ?>
                            </span>
                        </td>
                        <td><?= e(formatDate($req['created_at'])) ?></td>
                        <td>
                            <?php if ($req['status'] === 'pending'): ?>
                                <button
                                    class="btn btn-danger btn-sm cancel-btn"
                                    data-id="<?= (int)$req['id'] ?>">
                                    Cancel
                                </button>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
// ── Cancel request buttons ──────────────────────────────────
document.querySelectorAll('.cancel-btn').forEach(btn => {
    btn.addEventListener('click', async () => {
        if (!confirm('Cancel this book request?')) return;

        const requestId = btn.dataset.id;
        btn.disabled = true;
        btn.textContent = 'Cancelling…';

        try {
            const res = await fetch('<?= APP_URL ?>/api/cancel_request.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ request_id: parseInt(requestId) }),
            });
            const data = await res.json();

            if (data.success) {
                // Update badge in the same row
                const row = btn.closest('tr');
                row.querySelector('.badge').textContent = 'Cancelled';
                row.querySelector('.badge').className   = 'badge badge-cancelled';
                btn.remove();
            } else {
                alert(data.error || 'Failed to cancel.');
                btn.disabled = false;
                btn.textContent = 'Cancel';
            }
        } catch {
            alert('Network error. Please try again.');
            btn.disabled = false;
            btn.textContent = 'Cancel';
        }
    });
});
</script>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
