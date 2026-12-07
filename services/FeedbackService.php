<?php
/**
 * Business Services Tier: User Feedback & Review Management Service
 * AMCS2194 Mini Project — Module 6: User Feedback & Review Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

class FeedbackService {
    private PDO $db;

    public function __construct() {
        $this->db = getDB();
        try {
            $this->db->exec("ALTER TABLE feedback ADD COLUMN IF NOT EXISTS RepliedByUserID VARCHAR(10) DEFAULT NULL");
        } catch (Throwable $e) {}
    }

    /**
     * Generate the next sequential FeedbackID (e.g., FB-6002)
     */
    public function generateNextFeedbackId(): string {
        $stmt = $this->db->query("SELECT FeedbackID FROM feedback WHERE FeedbackID REGEXP '^FB-[0-9]+$' ORDER BY CAST(SUBSTRING(FeedbackID, 4) AS UNSIGNED) DESC LIMIT 1");
        $lastId = $stmt->fetchColumn();

        $nextNum = 6001;
        if ($lastId && preg_match('/^FB-(\d+)$/', (string)$lastId, $matches)) {
            $nextNum = (int)$matches[1] + 1;
        }

        return sprintf('FB-%04d', $nextNum);
    }

    private function syncCompletedBookings(): void {
        try {
            $this->db->exec(
                "UPDATE booking
                 SET BookingStatus = 'Completed',
                     CheckOutTime = COALESCE(CheckOutTime, CONCAT(BookingDate, ' ', EndTime))
                 WHERE BookingStatus = 'Checked-In'
                   AND CONCAT(BookingDate, ' ', EndTime) <= NOW()"
            );
        } catch (Throwable $e) {
            // Ignore if schema differs
        }
    }

    /**
     * 6.1 Submit Session Feedback & Star Rating (Create)
     * 
     * @return array [success => bool, message => string, errors => array, id => string|null]
     */
    public function submitFeedback(array $data, ?string $actingUserId = null, bool $isAdmin = false): array {
        $this->syncCompletedBookings();
        // Default CleanlinessRating to ConditionRating when unified single-rating UI is used
        if ((!isset($data['CleanlinessRating']) || $data['CleanlinessRating'] === '') && isset($data['ConditionRating'])) {
            $data['CleanlinessRating'] = $data['ConditionRating'];
        }

        $errors = $this->validateFeedbackInput($data, $actingUserId, $isAdmin);
        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Please fix the feedback validation errors.',
                'errors'  => $errors,
                'id'      => null,
            ];
        }

        $bookingId    = trim($data['BookingID']);
        $cleanliness  = round((float)$data['CleanlinessRating'], 1);
        $condition    = round((float)$data['ConditionRating'], 1);
        $overallScore = round(($cleanliness + $condition) / 2.0, 1);
        $userComments = trim((string)$data['UserComments']);
        $feedbackId   = $this->generateNextFeedbackId();

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO feedback (FeedbackID, BookingID, CleanlinessRating, ConditionRating, OverallScore, UserComments, SubmissionDate)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())"
            );
            $stmt->execute([
                $feedbackId,
                $bookingId,
                $cleanliness,
                $condition,
                $overallScore,
                $userComments,
            ]);

            return [
                'success' => true,
                'message' => "Feedback {$feedbackId} submitted successfully with an overall score of {$overallScore}/5! Thank you for rating campus facilities.",
                'errors'  => [],
                'id'      => $feedbackId,
            ];
        } catch (PDOException $e) {
            error_log('Error saving feedback: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Could not record your feedback. Please try again.',
                'errors'  => ['general' => 'Could not record your feedback. Please try again.'],
                'id'      => null,
            ];
        }
    }

    /**
     * 6.2 View Facility Reviews & Average Ratings (Retrieve)
     */
    public function getReviews(array $filters = []): array {
        $sql = "SELECT fb.*, b.BookingDate, b.StartTime, b.EndTime, b.Purpose, b.UserID,
                       f.FacilityID, f.FacilityName, f.Category AS FacilityCategory, f.LocationBlock,
                       u.FullName AS ReviewerName, u.CampusEmail AS ReviewerEmail, u.UserRole AS ReviewerRole
                FROM feedback fb
                JOIN booking b ON fb.BookingID = b.BookingID
                JOIN facility f ON b.FacilityID = f.FacilityID
                JOIN user u ON b.UserID = u.UserID
                WHERE 1=1";
        $params = [];

        if (!empty($filters['facility_id'])) {
            $sql .= " AND f.FacilityID = ?";
            $params[] = $filters['facility_id'];
        }

        if (!empty($filters['min_score'])) {
            $sql .= " AND fb.OverallScore >= ?";
            $params[] = (float)$filters['min_score'];
        }

        if (!empty($filters['booking_id'])) {
            $sql .= " AND fb.BookingID = ?";
            $params[] = $filters['booking_id'];
        }

        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $sql .= " AND (fb.FeedbackID LIKE ? OR f.FacilityName LIKE ? OR u.FullName LIKE ? OR fb.UserComments LIKE ?)";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " ORDER BY fb.SubmissionDate DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get review by FeedbackID
     */
    public function getReviewById(string $feedbackId): ?array {
        $stmt = $this->db->prepare(
            "SELECT fb.*, b.BookingDate, b.StartTime, b.EndTime, b.Purpose, b.UserID,
                    f.FacilityID, f.FacilityName, f.Category AS FacilityCategory, f.LocationBlock,
                    u.FullName AS ReviewerName, u.CampusEmail AS ReviewerEmail, u.UserRole AS ReviewerRole
             FROM feedback fb
             JOIN booking b ON fb.BookingID = b.BookingID
             JOIN facility f ON b.FacilityID = f.FacilityID
             JOIN user u ON b.UserID = u.UserID
             WHERE fb.FeedbackID = ?"
        );
        $stmt->execute([$feedbackId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * 6.3 Edit Review / Post Admin Reply (Update)
     */
    public function updateReview(string $feedbackId, array $data, bool $isAdmin = false, ?string $actingUserId = null): array {
        $review = $this->getReviewById($feedbackId);
        if (!$review) {
            return ['success' => false, 'message' => 'Feedback record not found.'];
        }

        if (!$isAdmin && $actingUserId !== null && $review['UserID'] !== $actingUserId) {
            return ['success' => false, 'message' => 'Unauthorized: You can only edit your own reviews.'];
        }

        $errors = [];

        if ($isAdmin) {
            // Admin updating AdminRemarks
            $adminRemarks = trim((string)($data['AdminRemarks'] ?? ''));
            if (mb_strlen($adminRemarks) > 300) {
                $errors['AdminRemarks'] = 'Admin Remarks cannot exceed 300 characters.';
            }

            if (!empty($errors)) {
                return ['success' => false, 'message' => 'Validation error.', 'errors' => $errors];
            }

            try {
                $stmt = $this->db->prepare("UPDATE feedback SET AdminRemarks = ?, RepliedByUserID = ? WHERE FeedbackID = ?");
                $stmt->execute([$adminRemarks !== '' ? $adminRemarks : null, ($adminRemarks !== '' && $actingUserId !== null) ? $actingUserId : null, $feedbackId]);
                return ['success' => true, 'message' => "Admin response saved for feedback {$feedbackId}."];
            } catch (PDOException $e) {
                error_log('Feedback DB error: ' . $e->getMessage()); return ['success' => false, 'message' => 'A database error occurred. Please try again.'];
            }
        } else {
            // Student updating rating and UserComments (sync CleanlinessRating if unified single rating used)
            $condition   = filter_var($data['ConditionRating'] ?? null, FILTER_VALIDATE_FLOAT);
            $cleanliness = (isset($data['CleanlinessRating']) && $data['CleanlinessRating'] !== '')
                ? filter_var($data['CleanlinessRating'], FILTER_VALIDATE_FLOAT)
                : $condition;

            if ($cleanliness === false || $cleanliness < 1.0 || $cleanliness > 5.0) {
                $errors['CleanlinessRating'] = 'Rating must be between 1.0 and 5.0.';
            }
            if ($condition === false || $condition < 1.0 || $condition > 5.0) {
                $errors['ConditionRating'] = 'Facility Rating must be between 1.0 and 5.0.';
            }

            $comments = trim((string)($data['UserComments'] ?? ''));
            if ($comments === '') {
                $errors['UserComments'] = 'Review comment is required.';
            } elseif (mb_strlen($comments) < 5) {
                $errors['UserComments'] = 'Review comment must be at least 5 characters.';
            } elseif (mb_strlen($comments) > 300) {
                $errors['UserComments'] = 'Comments cannot exceed 300 characters.';
            }

            if (!empty($errors)) {
                return ['success' => false, 'message' => 'Validation error.', 'errors' => $errors];
            }

            $cleanliness = round((float)$cleanliness, 1);
            $condition   = round((float)$condition, 1);
            $overall     = round(($cleanliness + $condition) / 2.0, 1);

            try {
                $stmt = $this->db->prepare(
                    "UPDATE feedback 
                     SET CleanlinessRating = ?, ConditionRating = ?, OverallScore = ?, UserComments = ? 
                     WHERE FeedbackID = ?"
                );
                $stmt->execute([$cleanliness, $condition, $overall, $comments, $feedbackId]);
                return ['success' => true, 'message' => "Your review {$feedbackId} has been successfully updated with new score {$overall}/5."];
            } catch (PDOException $e) {
                error_log('Feedback DB error: ' . $e->getMessage()); return ['success' => false, 'message' => 'A database error occurred. Please try again.'];
            }
        }
    }

    /**
     * 6.4 Delete Invalid Review (Delete)
     */
    public function deleteReview(string $feedbackId): array {
        $review = $this->getReviewById($feedbackId);
        if (!$review) {
            return ['success' => false, 'message' => 'Feedback record not found.'];
        }

        try {
            $stmt = $this->db->prepare("DELETE FROM feedback WHERE FeedbackID = ?");
            $stmt->execute([$feedbackId]);
            return ['success' => true, 'message' => "Review {$feedbackId} has been successfully deleted by administrator."];
        } catch (PDOException $e) {
            error_log('Review delete error: ' . $e->getMessage()); return ['success' => false, 'message' => 'Could not delete the review. Please try again.'];
        }
    }

    /**
     * Get Facility Star Aggregates (Average overall score, Cleanliness, Condition, Total Reviews)
     */
    public function getFacilityRatingsSummary(): array {
        $sql = "SELECT f.FacilityID, f.FacilityName, f.Category, f.LocationBlock, f.AvailabilityStatus,
                       COUNT(fb.FeedbackID) AS TotalReviews,
                       ROUND(AVG(fb.CleanlinessRating), 2) AS AvgCleanliness,
                       ROUND(AVG(fb.ConditionRating), 2) AS AvgCondition,
                       ROUND(AVG(fb.OverallScore), 2) AS AvgOverallScore
                FROM facility f
                LEFT JOIN booking b ON f.FacilityID = b.FacilityID
                LEFT JOIN feedback fb ON b.BookingID = fb.BookingID
                GROUP BY f.FacilityID, f.FacilityName, f.Category, f.LocationBlock, f.AvailabilityStatus
                ORDER BY AvgOverallScore DESC, TotalReviews DESC";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll();
    }

    /**
     * Get bookings available for user to review
     * Checks completed bookings that have not yet been reviewed.
     */
    public function getCompletedBookingsWithoutFeedback(?string $userId = null): array {
        $this->syncCompletedBookings();
        $sql = "SELECT b.*, f.FacilityName, f.LocationBlock, u.FullName AS UserName
                FROM booking b
                JOIN facility f ON b.FacilityID = f.FacilityID
                JOIN user u ON b.UserID = u.UserID
                LEFT JOIN feedback fb ON b.BookingID = fb.BookingID
                WHERE b.BookingStatus = 'Completed' AND fb.FeedbackID IS NULL";
        $params = [];

        if ($userId !== null) {
            $sql .= " AND b.UserID = ?";
            $params[] = $userId;
        }

        $sql .= " ORDER BY b.BookingDate DESC, b.EndTime DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get all Completed bookings for a user (or all users for Admin) along with any existing feedback.
     */
    public function getCompletedBookingsWithFeedbackStatus(?string $userId = null): array {
        $this->syncCompletedBookings();
        $sql = "SELECT b.*, f.FacilityName, f.LocationBlock, f.Category AS FacilityCategory,
                       fb.FeedbackID, fb.OverallScore
                FROM booking b
                JOIN facility f ON b.FacilityID = f.FacilityID
                LEFT JOIN feedback fb ON b.BookingID = fb.BookingID
                WHERE b.BookingStatus = 'Completed'";
        $params = [];

        if ($userId !== null) {
            $sql .= " AND b.UserID = ?";
            $params[] = $userId;
        }

        $sql .= " ORDER BY b.BookingDate DESC, b.EndTime DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Input validation for Feedback submission
     */
    public function validateFeedbackInput(array $data, ?string $actingUserId = null, bool $isAdmin = false): array {
        $errors = [];

        // 1. BookingID presence & existence check
        $bookingId = trim((string)($data['BookingID'] ?? ''));
        if ($bookingId === '') {
            $errors['BookingID'] = 'Completed booking session must be selected.';
        } else {
            // Existence & ownership check
            $stmt = $this->db->prepare("SELECT BookingStatus, UserID FROM booking WHERE BookingID = ?");
            $stmt->execute([$bookingId]);
            $row = $stmt->fetch();

            if (!$row) {
                $errors['BookingID'] = "Booking ID '{$bookingId}' does not exist.";
            } elseif ($actingUserId !== null && $row['UserID'] !== $actingUserId) {
                $errors['BookingID'] = 'Unauthorized: You can only submit feedback for your own bookings.';
            } elseif ($row['BookingStatus'] !== 'Completed') {
                $errors['BookingID'] = "Reviews can only be submitted for completed sessions. Current status is '{$row['BookingStatus']}'.";
            } else {
                // Uniqueness check (1 feedback per booking)
                $dupStmt = $this->db->prepare("SELECT FeedbackID FROM feedback WHERE BookingID = ?");
                $dupStmt->execute([$bookingId]);
                $existing = $dupStmt->fetchColumn();
                if ($existing) {
                    $errors['BookingID'] = "Feedback ({$existing}) has already been submitted for booking {$bookingId}.";
                }
            }
        }

        // 2. CleanlinessRating range check (1.0 to 5.0)
        if (!isset($data['CleanlinessRating']) || $data['CleanlinessRating'] === '') {
            $errors['CleanlinessRating'] = 'Cleanliness Rating is mandatory.';
        } else {
            $cleanFloat = filter_var($data['CleanlinessRating'], FILTER_VALIDATE_FLOAT);
            if ($cleanFloat === false || $cleanFloat < 1.0 || $cleanFloat > 5.0) {
                $errors['CleanlinessRating'] = 'Cleanliness Rating must be between 1.0 and 5.0.';
            }
        }

        // 3. ConditionRating range check (1.0 to 5.0)
        if (!isset($data['ConditionRating']) || $data['ConditionRating'] === '') {
            $errors['ConditionRating'] = 'Facility Condition Rating is mandatory.';
        } else {
            $condFloat = filter_var($data['ConditionRating'], FILTER_VALIDATE_FLOAT);
            if ($condFloat === false || $condFloat < 1.0 || $condFloat > 5.0) {
                $errors['ConditionRating'] = 'Facility Condition Rating must be between 1.0 and 5.0.';
            }
        }

        // 4. UserComments presence & size check (1 to 300 chars)
        $comments = trim((string)($data['UserComments'] ?? ''));
        if ($comments === '') {
            $errors['UserComments'] = 'Review comment is required.';
        } elseif (mb_strlen($comments) < 5) {
                $errors['UserComments'] = 'Review comment must be at least 5 characters.';
            } elseif (mb_strlen($comments) > 300) {
            $errors['UserComments'] = 'Comments cannot exceed 300 characters.';
        }

        return $errors;
    }
}
