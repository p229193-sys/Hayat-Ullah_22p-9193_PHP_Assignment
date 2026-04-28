<?php
/**
 * user/requests.php  —  All Requests (User view, paginated)
 * ----------------------------------------------------------
 * Shows all of the logged-in user's requests with status
 * filters and a cancel button for pending ones.
 * ----------------------------------------------------------
 */

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/config/db.php';
require_once APP_ROOT . '/includes/session.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/helpers.php';

requireUser();

$userId      = (int) $_SESSION['user_id'];
$statusFilter = $_GET['status']  ?? 'all';
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 10;

$allowedStatuses = ['all', 'pending', 'in_progress', 'completed', 'cancelled'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'all';
}

try {
    $pdo = getDB();

    // Build WHERE clause
    $where  = 'r.user_id = ?';
    $params = [$userId];
    if ($statusFilter !== 'all') {
        $where  .= ' AND r.status = ?';
        $params[] = $statusFilter;
    }

    // Total count for pagination
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM book_requests r WHERE $where");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $pg     = paginate($total, $perPage, $page);
    $params[] = $pg['per_page'];
    $params[] = $pg['offset'];

    // Paginated rows
    $stmt = $pdo->prepare(
        "SELECT r.id, b.title, b.authors, b.thumbnail, b.category,
                r.status, r.admin_notes, r.created_at, r.updated_at
         FROM   book_requests r
         JOIN   books b ON b.id = r.book_id
         WHERE  $where
         ORDER  BY r.created_at DESC
         LIMIT  ? OFFSET ?"
    );
    $stmt->execute($params);
    $requests = $stmt->fetchAll();

} catch (RuntimeException $e) {
    error_log('[user/requests] ' . $e->getMessage());
    setFlash('error', 'Could not load requests.');
    $requests = [];
    $pg = paginate(0, $perPage, 1);
}

$pageTitle = 'My Requests';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="section-header">
    <div>
        <h1 class="section-title">📋 My Book Requests</h1>
        <p class="section-subtitle"><?= $pg['total'] ?> total request(s)</p>
    </div>
    <a href="<?= APP_URL ?>/user/books.php" class="btn btn-primary">Browse Books</a>
</div>

<!-- ── Status filter pills ──────────────────────────────── -->
<div class="category-tabs" style="margin-bottom:var(--sp-lg)">
    <?php foreach ($allowedStatuses as $s): ?>
        <a href="?status=<?= e($s) ?>"
           class="category-tab <?= $statusFilter === $s ? 'active' : '' ?>">
            <?= e(ucwords(str_replace('_',' ',$s))) ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if (empty($requests)): ?>
    <div class="empty-state">
        <div class="empty-icon">📭</div>
        <p>No requests found<?= $statusFilter !== 'all' ? ' with status "' . e($statusFilter) . '"' : '' ?>.</p>
    </div>
<?php else: ?>
    <div class="card">
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Book</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th>Admin Notes</th>
                        <th>Submitted</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $req): ?>
                    <tr>
                        <td><?= (int) $req['id'] ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <?php if ($req['thumbnail']): ?>
                                    <img src="<?= e($req['thumbnail']) ?>" width="30" height="40"
                                         style="border-radius:3px;object-fit:cover;" alt="">
                                <?php endif; ?>
                                <div>
                                    <strong><?= e($req['title']) ?></strong><br>
                                    <small class="text-muted"><?= e($req['authors']) ?></small>
                                </div>
                            </div>
                        </td>
                        <td><?= e($req['category']) ?></td>
                        <td>
                            <span class="badge badge-<?= e($req['status']) ?>">
                                <?= e(ucwords(str_replace('_',' ',$req['status']))) ?>
                            </span>
                        </td>
                        <td class="text-muted" style="font-size:.8rem;max-width:180px;">
                            <?= $req['admin_notes'] ? e($req['admin_notes']) : '—' ?>
                        </td>
                        <td><?= e(formatDate($req['created_at'])) ?></td>
                        <td>
                            <?php if ($req['status'] === 'pending'): ?>
                                <button class="btn btn-danger btn-sm cancel-btn"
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
    </div>

    <!-- Pagination -->
    <?php if ($pg['last_page'] > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $pg['last_page']; $i++): ?>
            <a href="?status=<?= e($statusFilter) ?>&page=<?= $i ?>"
               class="<?= $i === $pg['current_page'] ? 'active' : '' ?>">
                <?= $i ?>
            </a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>

<script>
document.querySelectorAll('.cancel-btn').forEach(btn => {
    btn.addEventListener('click', async () => {
        if (!confirm('Cancel this request?')) return;
        btn.disabled = true;
        btn.textContent = '…';

        const res  = await fetch('<?= APP_URL ?>/api/cancel_request.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ request_id: parseInt(btn.dataset.id) }),
        });
        const data = await res.json();

        if (data.success) {
            const row  = btn.closest('tr');
            row.querySelector('.badge').className   = 'badge badge-cancelled';
            row.querySelector('.badge').textContent = 'Cancelled';
            btn.remove();
        } else {
            alert(data.error || 'Failed');
            btn.disabled = false;
            btn.textContent = 'Cancel';
        }
    });
});
</script>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
