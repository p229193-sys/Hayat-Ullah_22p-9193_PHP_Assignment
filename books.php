<?php
/**
 * user/books.php  —  Browse Books & Fetch from Google Books API
 * ----------------------------------------------------------
 * Three category tabs let the user fetch books from Google
 * Books API (via JavaScript → api/fetch_books.php).
 * Fetched books are displayed as cards and can be requested.
 * ----------------------------------------------------------
 */

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/config/db.php';
require_once APP_ROOT . '/includes/session.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/helpers.php';

requireUser();

$userId = (int) $_SESSION['user_id'];

// Load API calls remaining
try {
    $pdo     = getDB();
    $stmt    = $pdo->prepare('SELECT COUNT(*) FROM api_call_log WHERE user_id = ? AND called_at >= NOW() - INTERVAL 24 HOUR');
    $stmt->execute([$userId]);
    $callsUsed      = (int) $stmt->fetchColumn();
    $callsRemaining = API_CALLS_PER_DAY - $callsUsed;

    // IDs of books this user already requested (not cancelled)
    $rStmt = $pdo->prepare(
        'SELECT book_id FROM book_requests WHERE user_id = ? AND status != "cancelled"'
    );
    $rStmt->execute([$userId]);
    $requestedBookIds = $rStmt->fetchAll(PDO::FETCH_COLUMN);
} catch (RuntimeException $e) {
    $callsRemaining   = 0;
    $requestedBookIds = [];
}

$pageTitle = 'Browse Books';
require_once APP_ROOT . '/includes/header.php';
?>

<!-- ── Page header ─────────────────────────────────────── -->
<div class="section-header">
    <div>
        <h1 class="section-title">📚 Browse Books</h1>
        <p class="section-subtitle">
            Select a category then click <strong>Fetch Books</strong>.
            API calls remaining today:
            <span id="calls-remaining" style="color:var(--clr-primary);font-weight:700">
                <?= $callsRemaining ?>
            </span> / <?= API_CALLS_PER_DAY ?>
        </p>
    </div>
    <a href="<?= APP_URL ?>/user/requests.php" class="btn btn-ghost btn-sm">My Requests →</a>
</div>

<!-- ── Category tabs ──────────────────────────────────── -->
<div class="category-tabs" id="category-tabs">
    <?php foreach (BOOK_CATEGORIES as $cat): ?>
        <button class="category-tab" data-category="<?= e($cat) ?>">
            <?= e($cat) ?>
        </button>
    <?php endforeach; ?>
</div>

<!-- ── Fetch button + spinner ──────────────────────────── -->
<div style="margin-bottom:var(--sp-lg);display:flex;align-items:center;gap:var(--sp-md);">
    <button id="fetch-btn" class="btn btn-primary" disabled>
        ⬇ Fetch Books
    </button>
    <span id="spinner" class="spinner" style="display:none;"></span>
    <span id="fetch-msg" class="text-muted"></span>
</div>

<!-- ── Books grid (populated by JS) ───────────────────── -->
<div id="books-grid" class="book-grid"></div>

<!-- Requested book IDs passed to JS -->
<script>
const APP_URL    = '<?= APP_URL ?>';
const CATEGORIES = <?= json_encode(BOOK_CATEGORIES) ?>;

// Already-requested book IDs (so we can disable the button)
let requestedIds = new Set(<?= json_encode($requestedBookIds) ?>);

// ── Category selection ────────────────────────────────────
let selectedCategory = null;

document.querySelectorAll('.category-tab').forEach(tab => {
    tab.addEventListener('click', () => {
        document.querySelectorAll('.category-tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        selectedCategory = tab.dataset.category;
        document.getElementById('fetch-btn').disabled = false;
        document.getElementById('books-grid').innerHTML = '';
        document.getElementById('fetch-msg').textContent = '';
    });
});

// ── Fetch books ───────────────────────────────────────────
document.getElementById('fetch-btn').addEventListener('click', async () => {
    if (!selectedCategory) return;

    const btn     = document.getElementById('fetch-btn');
    const spinner = document.getElementById('spinner');
    const msg     = document.getElementById('fetch-msg');
    const grid    = document.getElementById('books-grid');

    btn.disabled     = true;
    spinner.style.display = 'inline-block';
    msg.textContent  = 'Fetching from Google Books…';
    grid.innerHTML   = '';

    try {
        const res  = await fetch(`${APP_URL}/api/fetch_books.php?category=${encodeURIComponent(selectedCategory)}`);
        const data = await res.json();

        spinner.style.display = 'none';

        if (!res.ok || data.error) {
            msg.textContent = data.message || data.error || 'An error occurred.';
            msg.style.color = 'var(--clr-danger)';
            btn.disabled    = false;
            return;
        }

        // Update remaining calls counter
        document.getElementById('calls-remaining').textContent = data.calls_remaining;
        msg.textContent = `Found ${data.total} books.`;
        msg.style.color = 'var(--clr-accent)';

        if (data.books.length === 0) {
            grid.innerHTML = '<p class="text-muted">No books found for this category.</p>';
            btn.disabled = (data.calls_remaining <= 0);
            return;
        }

        // Render book cards
        data.books.forEach(book => {
            const alreadyRequested = requestedIds.has(book.id);
            const placeholder = `${APP_URL}/assets/images/no-cover.png`;
            const img         = book.thumbnail || placeholder;

            grid.insertAdjacentHTML('beforeend', `
                <div class="book-card" data-book-id="${book.id}">
                    <img src="${img}" alt="${escHtml(book.title)}"
                         onerror="this.src='${placeholder}'">
                    <div class="book-card-body">
                        <div class="book-title">${escHtml(book.title)}</div>
                        <div class="book-author">✍ ${escHtml(book.authors)}</div>
                        <div class="text-muted" style="font-size:.78rem;flex:1">
                            ${escHtml(book.description)}
                        </div>
                        <button
                            class="btn btn-sm ${alreadyRequested ? 'btn-ghost' : 'btn-success'} request-btn"
                            data-id="${book.id}"
                            ${alreadyRequested ? 'disabled' : ''}>
                            ${alreadyRequested ? '✓ Requested' : '+ Request Book'}
                        </button>
                    </div>
                </div>
            `);
        });

        // Attach request handlers
        attachRequestHandlers();

        btn.disabled = (data.calls_remaining <= 0);

    } catch (err) {
        spinner.style.display = 'none';
        msg.textContent = 'Network error. Please try again.';
        msg.style.color = 'var(--clr-danger)';
        btn.disabled    = false;
    }
});

// ── Submit request ────────────────────────────────────────
function attachRequestHandlers() {
    document.querySelectorAll('.request-btn:not([disabled])').forEach(btn => {
        btn.addEventListener('click', async () => {
            const bookId = parseInt(btn.dataset.id);
            btn.disabled    = true;
            btn.textContent = 'Submitting…';

            try {
                const res  = await fetch(`${APP_URL}/api/submit_request.php`, {
                    method:  'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body:    JSON.stringify({ book_id: bookId }),
                });
                const data = await res.json();

                if (data.success) {
                    btn.textContent = '✓ Requested';
                    btn.className   = 'btn btn-sm btn-ghost request-btn';
                    requestedIds.add(bookId);
                    showToast(data.message, 'success');
                } else {
                    btn.textContent = '+ Request Book';
                    btn.disabled    = false;
                    showToast(data.error || 'Failed.', 'error');
                }
            } catch {
                btn.textContent = '+ Request Book';
                btn.disabled    = false;
                showToast('Network error.', 'error');
            }
        });
    });
}

// ── Utility: HTML escape ──────────────────────────────────
function escHtml(str) {
    return String(str)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Toast notifications ───────────────────────────────────
function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type}`;
    toast.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:999;max-width:360px;';
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3500);
}
</script>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
