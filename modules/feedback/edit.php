<?php
/**
 * Module 6: Admin Feedback Moderation & Official Reply Panel / Edit Review
 * AMCS2194 Mini Project — Process 6.3 (Update) & Process 6.4 (Delete)
 * Matches UI Mockup UI 6.3 pixel-for-pixel
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
AuthService::enforceCsrf('edit.php');
require_once __DIR__ . '/../../services/FeedbackService.php';

$activeNav = 'feedback';

$service = new FeedbackService();
AuthService::requireLogin($_SERVER['REQUEST_URI'] ?? '');
$currentUser = AuthService::getCurrentUser();
$isAdmin = AuthService::isAdmin();
$pageTitle = $isAdmin ? 'Admin Feedback Moderation & Official Reply Panel' : 'Edit Session Feedback & Star Rating';
$csrfToken = AuthService::getCsrfToken();

if (AuthService::isTechnician()) {
    header('Location: ../maintenance/index.php');
    exit;
}

$feedbackId = trim((string)($_GET['id'] ?? ''));
$action     = trim((string)($_POST['action'] ?? ''));
$returnTo   = trim((string)($_GET['return_to'] ?? $_POST['return_to'] ?? ''));

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'update_admin_reply') {
        if (!$isAdmin) {
            AuthService::setFlash('danger', 'Unauthorized: Administrator access is required.');
            header('Location: index.php');
            exit;
        }
        $targetId = trim((string)($_POST['FeedbackID'] ?? ''));
        $adminReply = trim((string)($_POST['AdminRemarks'] ?? ''));
        $res = $service->updateReview($targetId, ['AdminRemarks' => $adminReply], true, $currentUser['UserID']);
        if ($res['success']) {
            AuthService::setFlash('success', "Official Admin reply updated successfully for {$targetId}! (FR-6.3)");
        } else {
            AuthService::setFlash('danger', $res['message'] ?? 'Failed to update admin reply.');
        }
        header('Location: edit.php' . ($feedbackId ? '?id=' . urlencode($feedbackId) : ''));
        exit;
    }

    if ($action === 'delete_review') {
        if (!$isAdmin) {
            AuthService::setFlash('danger', 'Unauthorized: Administrator access is required.');
            header('Location: index.php');
            exit;
        }
        if (!AuthService::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            AuthService::setFlash('danger', 'Invalid or expired security token. Please try again.');
            header('Location: edit.php');
            exit;
        }
        $targetId = trim((string)($_POST['FeedbackID'] ?? ''));
        $res = $service->deleteReview($targetId);
        if ($res['success']) {
            AuthService::setFlash('success', "Review {$targetId} permanently deleted from FEEDBACK table. (FR-6.4)");
        } else {
            AuthService::setFlash('danger', $res['message'] ?? 'Failed to delete review.');
        }
        header('Location: edit.php');
        exit;
    }

    if ($action === 'reset_demo_spam') {
        if (!$isAdmin) {
            AuthService::setFlash('danger', 'Unauthorized: Administrator access is required.');
            header('Location: index.php');
            exit;
        }
        $db = getDB();
        try {
            $check = $db->query("SELECT FeedbackID FROM feedback WHERE FeedbackID = 'FB-505'")->fetchColumn();
            if (!$check) {
                $seedUser = $db->query("SELECT UserID FROM user WHERE UserRole = 'Student' AND AccountStatus = 'Active' ORDER BY (UserID = 'S240112') DESC, UserID ASC LIMIT 1")->fetchColumn();
                $seedFac  = $db->query("SELECT FacilityID FROM facility ORDER BY (FacilityID = 'FAC-01') DESC, FacilityID ASC LIMIT 1")->fetchColumn();
                if (!$seedUser || !$seedFac) {
                    AuthService::setFlash('danger', 'Cannot seed demo review: no active student or facility exists.');
                    header('Location: edit.php');
                    exit;
                }
                $demoBookingId = 'BK-SPAM01';
                $bExists = $db->prepare("SELECT BookingID FROM booking WHERE BookingID = ?");
                $bExists->execute([$demoBookingId]);
                if (!$bExists->fetchColumn()) {
                    $db->prepare("INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus)
                                  VALUES (?, ?, ?, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:00:00', '10:00:00', 'Demo Session for Spam Moderation', 'Completed')")
                       ->execute([$demoBookingId, $seedUser, $seedFac]);
                }
                $db->prepare("INSERT INTO feedback (FeedbackID, BookingID, CleanlinessRating, ConditionRating, OverallScore, UserComments, AdminRemarks, SubmissionDate)
                              VALUES ('FB-505', ?, 1, 1, 1.0, 'Buy cheap exam notes at spam-link.example.com!!!', 'Flagged for irrelevant spam content.', NOW())")
                   ->execute([$demoBookingId]);
                AuthService::setFlash('info', 'Demo spam review #FB-505 re-seeded for testing FR-6.4.');
            }
        } catch (PDOException $e) {
            error_log('Demo spam seed error: ' . $e->getMessage());
            AuthService::setFlash('danger', 'Could not seed the demo spam review.');
        }
        header('Location: edit.php');
        exit;
    }

    if ($action === 'update_student_review') {
        $targetId = trim((string)($_POST['FeedbackID'] ?? ''));
        $targetReview = $service->getReviewById($targetId);
        $res = $service->updateReview($targetId, $_POST, false, $currentUser['UserID']);
        if ($res['success']) {
            AuthService::setFlash('success', $res['message']);
            $redirectTarget = ($returnTo === 'completed')
                ? 'completed.php'
                : ('index.php' . ($targetReview ? '?facility_id=' . urlencode($targetReview['FacilityID']) : ''));
            header('Location: ' . $redirectTarget);
            exit;
        } else {
            AuthService::setFlash('danger', $res['message'] ?? 'Validation error.');
        }
    }
}

$singleReview = $feedbackId !== '' ? $service->getReviewById($feedbackId) : null;

if (!$isAdmin) {
    if (!$singleReview || $singleReview['UserID'] !== $currentUser['UserID']) {
        AuthService::setFlash('danger', 'Unauthorized: You can only edit your own submitted reviews.');
        header('Location: index.php');
        exit;
    }
}

// Fetch all reviews for admin moderation panel
$allReviews = $isAdmin ? $service->getReviews() : [];
$review505 = null;
$otherReviews = [];

foreach ($allReviews as $r) {
    if ($singleReview && $r['FeedbackID'] === $singleReview['FeedbackID']) {
        continue;
    }
    if ($r['FeedbackID'] === 'FB-505' || str_contains(strtolower($r['UserComments'] ?? ''), 'spam')) {
        $review505 = $r;
    } else {
        $otherReviews[] = $r;
    }
}

$isStudentEditingOwn = (!$isAdmin && $singleReview !== null);

require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($isStudentEditingOwn && $singleReview): ?>
    <?php
        $backUrl = ($returnTo === 'completed')
            ? 'completed.php'
            : 'index.php?facility_id=' . urlencode($singleReview['FacilityID']);
        $backLabel = ($returnTo === 'completed') ? t('btn_back_completed') : t('btn_back_reviews');
    ?>
    <!-- Student Edit Form -->
    <div class="page-header-row">
        <div>
            <h1 class="page-title"><?= htmlspecialchars(t('edit_fb_title')) ?></h1>
            <p class="page-subtitle">Update your rating and comment for <?= htmlspecialchars($singleReview['FacilityName']) ?>.</p>
        </div>
        <a href="<?= $backUrl ?>" class="btn btn-cancel">
            <?= htmlspecialchars($backLabel) ?>
        </a>
    </div>

    <div class="ui-card" style="max-width: 800px; margin: 0 auto;">
        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 8px; padding: 1rem 1.25rem; margin-bottom: 1.5rem;">
            <div style="font-size: 0.85rem; color: #64748b; text-transform: uppercase; font-weight: 700; margin-bottom: 0.25rem;">Facility Session Details</div>
            <div style="font-size: 1.1rem; font-weight: 700; color: #0f172a;"><?= htmlspecialchars($singleReview['FacilityName']) ?> (<?= htmlspecialchars($singleReview['FacilityID']) ?>)</div>
            <div style="font-size: 0.9rem; color: #475569;">Date: <?= htmlspecialchars($singleReview['BookingDate']) ?></div>
        </div>

        <form method="POST" action="edit.php?id=<?= urlencode($singleReview['FeedbackID']) ?><?= $returnTo !== '' ? '&return_to=' . urlencode($returnTo) : '' ?>">
            <input type="hidden" name="action" value="update_student_review">
            <input type="hidden" name="FeedbackID" value="<?= htmlspecialchars($singleReview['FeedbackID']) ?>">
            <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">

            <?php $initialRating = max(1, min(5, (int)round((float)$singleReview['OverallScore']))); ?>
            <div class="rating-card-box" style="margin-bottom: 1.25rem;">
                <label style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); display: block; margin-bottom: 0.75rem;">
                    <?= htmlspecialchars(t('lbl_star_rating')) ?>
                </label>
                <div style="display: flex; align-items: center; gap: 0.75rem;">
                    <div class="stars-interactive" id="editStarsGroup">
                        <?php for ($s = 1; $s <= 5; $s++): ?>
                            <span class="star-span <?= $s <= $initialRating ? 'active' : '' ?>" data-val="<?= $s ?>">&#9733;</span>
                        <?php endfor; ?>
                    </div>
                    <strong id="editRatingText" style="font-size: 0.95rem; color: var(--text-heading);">(<?= $initialRating ?> / 5)</strong>
                    <input type="hidden" name="ConditionRating" id="EditRatingInput" value="<?= $initialRating ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="student_comments">Review Comment *</label>
                <textarea id="student_comments" name="UserComments" rows="4" class="form-control" required minlength="5" maxlength="300"><?= htmlspecialchars($singleReview['UserComments'] ?? '') ?></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                <a href="<?= $backUrl ?>" class="btn btn-cancel"><?= htmlspecialchars(t('btn_cancel')) ?></a>
                <button type="submit" class="btn btn-primary-blue"><?= htmlspecialchars(t('btn_save_review')) ?></button>
            </div>
        </form>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const groupEl = document.getElementById('editStarsGroup');
        const textEl  = document.getElementById('editRatingText');
        const inputEl = document.getElementById('EditRatingInput');
        if (!groupEl || !textEl || !inputEl) return;

        const stars = groupEl.querySelectorAll('.star-span');
        stars.forEach(function(star) {
            star.addEventListener('click', function() {
                const val = parseInt(this.getAttribute('data-val'), 10);
                inputEl.value = val;
                textEl.textContent = '(' + val + ' / 5)';
                stars.forEach(function(s) {
                    const sVal = parseInt(s.getAttribute('data-val'), 10);
                    s.classList.toggle('active', sVal <= val);
                });
            });
        });
    });
    </script>

<?php else: ?>
    <!-- Admin Feedback Moderation & Official Reply Panel -->
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Admin Feedback Moderation &amp; Official Reply Panel</h1>
            <p class="page-subtitle">Respond to student feedback or delete spam, abusive, or invalid review entries.</p>
        </div>

        <div style="display: flex; gap: 0.5rem; align-items: center;">
            <a href="index.php<?= $singleReview ? '?facility_id=' . urlencode($singleReview['FacilityID']) : '' ?>" class="btn btn-cancel" style="padding: 0.5rem 1rem; font-size: 0.88rem;">
                &larr; Back to Reviews
            </a>
            <?php if (!$review505): ?>
                <form method="POST" style="margin: 0;">
                    <input type="hidden" name="action" value="reset_demo_spam">
                    <button type="submit" class="btn btn-outline-blue" style="font-size: 0.82rem; padding: 0.45rem 0.75rem;">+ Restore Demo Spam #FB-505</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($singleReview): ?>
    <!-- Selected Review Official Admin Reply Form -->
    <div class="ui-card" style="margin-bottom: 1.5rem; padding: 1.5rem 1.75rem; border-left: 4px solid var(--primary-blue);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem; flex-wrap: wrap; gap: 0.5rem;">
            <div style="font-size: 1.05rem; font-weight: 700; color: var(--text-heading);">
                #<?= htmlspecialchars($singleReview['FeedbackID']) ?> | User: <?= htmlspecialchars($singleReview['UserID']) ?> | Facility: <?= htmlspecialchars($singleReview['FacilityName']) ?>
            </div>
            <div style="color: #d97706; font-weight: 700; font-size: 0.95rem;">
                Rating: <?= rtrim(rtrim(number_format((float)$singleReview['OverallScore'], 2, '.', ''), '0'), '.') ?>/5
            </div>
        </div>

        <p style="margin: 0 0 1.25rem 0; color: var(--text-body); font-size: 0.95rem; line-height: 1.5;">
            &ldquo;<?= htmlspecialchars($singleReview['UserComments'] ?? 'No comment.') ?>&rdquo;
        </p>

        <form method="POST" action="edit.php?id=<?= urlencode($singleReview['FeedbackID']) ?>" style="margin-bottom: 0.75rem;">
            <input type="hidden" name="action" value="update_admin_reply">
            <input type="hidden" name="FeedbackID" value="<?= htmlspecialchars($singleReview['FeedbackID']) ?>">

            <div class="form-group" style="margin-bottom: 0.5rem;">
                <label style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); margin-bottom: 0.4rem;">
                    Post / Update Official Admin Reply
                </label>
                <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;">
                    <input type="text" name="AdminRemarks"
                           value="<?= htmlspecialchars($singleReview['AdminRemarks'] ?? '') ?>"
                           class="form-control"
                           style="flex: 1; min-width: 320px;"
                           placeholder="Post official admin response..."
                           maxlength="300">
                    <button type="submit" class="btn btn-primary-blue" style="white-space: nowrap; padding: 0.65rem 1.25rem;">
                        Publish Admin Reply
                    </button>
                </div>
            </div>
        </form>

        <form method="POST" action="edit.php" onsubmit="return confirm('Permanently delete review #<?= htmlspecialchars($singleReview['FeedbackID'], ENT_QUOTES) ?>?');" style="margin: 0; text-align: right;">
            <input type="hidden" name="action" value="delete_review">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="FeedbackID" value="<?= htmlspecialchars($singleReview['FeedbackID']) ?>">
            <button type="submit" class="btn btn-danger-red" style="font-size: 0.82rem; padding: 0.45rem 0.9rem;">
                Delete Review
            </button>
        </form>
    </div>
    <?php endif; ?>

    <!-- Flagged Spam Entry Card (Red/Pink Card) -->
    <?php if ($review505): ?>
        <div style="background-color: #fff1f2; border: 1px solid #fecdd3; border-radius: 12px; padding: 1.5rem 1.75rem; margin-bottom: 1.5rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem; flex-wrap: wrap; gap: 0.5rem;">
                <div style="color: #991b1b; font-weight: 700; font-size: 1.05rem;">
                    #<?= htmlspecialchars($review505['FeedbackID']) ?> | Flagged Spam Entry | User: <?= htmlspecialchars($review505['UserID']) ?> | <?= htmlspecialchars($review505['FacilityName']) ?>
                </div>

                <form method="POST" action="edit.php" onsubmit="return confirm('Are you sure you want to permanently delete invalid review #<?= htmlspecialchars($review505['FeedbackID'], ENT_QUOTES) ?> from the database?');" style="margin: 0;">
                    <input type="hidden" name="action" value="delete_review">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="FeedbackID" value="<?= htmlspecialchars($review505['FeedbackID']) ?>">
                    <button type="submit" class="btn btn-danger-red" style="padding: 0.6rem 1.25rem; font-weight: 700;">
                        Delete Invalid Review
                    </button>
                </form>
            </div>

            <p style="margin: 0; color: #b91c1c; font-size: 0.95rem; font-style: italic;">
                &ldquo;<?= htmlspecialchars($review505['UserComments']) ?>&rdquo; &mdash; 
                <span style="font-weight: 600;">Flagged for irrelevant spam content.</span>
            </p>
        </div>
    <?php endif; ?>

    <!-- All Other Reviews -->
    <?php if (!empty($otherReviews)): ?>
        <div style="margin-top: 1.5rem;">
            <h3 style="font-size: 1.1rem; color: var(--text-heading); margin-bottom: 1rem;">Feedback Log Entries</h3>
            <?php foreach ($otherReviews as $o): ?>
                <div class="ui-card" style="padding: 1.25rem 1.5rem; margin-bottom: 1rem;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; flex-wrap: wrap; gap: 0.5rem;">
                        <strong>#<?= htmlspecialchars($o['FeedbackID']) ?> | <?= htmlspecialchars($o['FacilityName']) ?> &bull; Reviewer: <?= htmlspecialchars($o['ReviewerName']) ?></strong>
                        <div style="display: flex; align-items: center; gap: 0.75rem;">
                            <span style="color: #d97706; font-weight: 600;">Score: <?= rtrim(rtrim(number_format((float)$o['OverallScore'], 2, '.', ''), '0'), '.') ?>/5</span>
                            <form method="POST" action="edit.php" onsubmit="return confirm('Permanently delete review #<?= htmlspecialchars($o['FeedbackID'], ENT_QUOTES) ?>?');" style="margin: 0;">
                                <input type="hidden" name="action" value="delete_review">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="FeedbackID" value="<?= htmlspecialchars($o['FeedbackID']) ?>">
                                <button type="submit" class="btn btn-danger-red" style="font-size: 0.78rem; padding: 0.3rem 0.65rem;">Delete</button>
                            </form>
                        </div>
                    </div>
                    <p style="font-size: 0.9rem; color: var(--text-body); margin-bottom: 0.75rem;">&ldquo;<?= htmlspecialchars($o['UserComments'] ?? 'No comment.') ?>&rdquo;</p>
                    
                    <form method="POST" action="edit.php" style="display: flex; gap: 0.5rem; align-items: center;">
                        <input type="hidden" name="action" value="update_admin_reply">
                        <input type="hidden" name="FeedbackID" value="<?= htmlspecialchars($o['FeedbackID']) ?>">
                        <input type="text" name="AdminRemarks" value="<?= htmlspecialchars($o['AdminRemarks'] ?? '') ?>" class="form-control" maxlength="300" placeholder="Post official admin response..." style="font-size: 0.88rem;">
                        <button type="submit" class="btn btn-primary-blue" style="font-size: 0.82rem; white-space: nowrap;">Update Reply</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php elseif (!$singleReview && !$review505): ?>
        <div class="ui-card" style="text-align: center; padding: 2rem; color: var(--text-muted);">
            No feedback entries found in the database.
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
