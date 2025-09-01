<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

// if (!current_user_can('view_feedback')) {
//     require __DIR__ . '/../../errors/no-access.php';
//     exit;
// }

$per_page = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
$offset = ($page - 1) * $per_page;

// Fetch paginated results
$conn = db_connect();
$stmt = $conn->prepare("SELECT * FROM feedback ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$feedbacks = $stmt->fetchAll();

// Get total count
$total_stmt = $conn->query("SELECT COUNT(*) FROM feedback");
$total_feedback = (int) $total_stmt->fetchColumn();
$total_pages = ceil($total_feedback / $per_page);


$page_title = 'User Feedback';
?>

<div class="container mt-4">
    <h2 class="mb-4"><i class="fas fa-comments me-2"></i>User Feedback</h2>

    <?php if (empty($feedbacks)): ?>
        <div class="alert alert-info">No feedback has been submitted yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-secondary">
                    <tr>
                        <th>Submitted</th>
                        <th>User</th>
                        <th>Page</th>
                        <th>Message</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($feedbacks as $fb): ?>
                    <?php
                        $date = new DateTime($fb['created_at']);
                        $formatted = $date->format('F j, Y \@ g:i A');
                    ?>
                    <tr class="feedback-row"
                        data-message="<?= htmlspecialchars($fb['message'] ?? '') ?>"
                        data-user_name="<?= htmlspecialchars($fb['user_name'] ?: 'Anonymous') ?>"
                        data-page_url="<?= htmlspecialchars($fb['page_url'] ?? '') ?>"
                        data-date="<?= htmlspecialchars($formatted ?? '') ?>"
                        style="cursor: pointer;">
                        <td><?= htmlspecialchars($fb['created_at'] ?? '') ?></td>
                        <td><?= htmlspecialchars($fb['user_name'] ?? '') ?: '<em>Anonymous</em>' ?></td>
                        <td><code><?= htmlspecialchars($fb['page_url'] ?? '') ?></code></td>
                        <td><?= nl2br(htmlspecialchars(mb_strimwidth($fb['message'], 0, 100, '...'))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <nav>
                <ul class="pagination justify-content-center mt-4">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page - 1 ?>">← Prev</a>
                        </li>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page + 1 ?>">Next →</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<!-- Feedback Modal -->
<div class="modal fade" id="feedbackModal" tabindex="-1" aria-labelledby="feedbackModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content bg-dark">
            <div class="modal-header">
                <h5 class="modal-title">
                    Feedback from <span id="modalUserName"></span>
                </h5>
                <button type="button" class="btn-close bg-secondary" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p><strong>Page:</strong> <code id="modalPageUrl"></code></p>
                <p><strong>Date:</strong> <span id="modalDate"></span></p>
                <hr>
                <p id="modalMessage" class="white-space-pre-wrap"></p>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.feedback-row').forEach(row => {
    row.addEventListener('click', () => {
        document.getElementById('modalUserName').textContent = row.dataset.user_name;
        document.getElementById('modalPageUrl').textContent = row.dataset.page_url;
        document.getElementById('modalDate').textContent = row.dataset.date;
        document.getElementById('modalMessage').textContent = row.dataset.message;

        const feedbackModal = new bootstrap.Modal(document.getElementById('feedbackModal'));
        feedbackModal.show();
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
