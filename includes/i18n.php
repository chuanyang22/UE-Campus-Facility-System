<?php
/**
 * Internationalization (i18n) & Auto Device Language Detection Helper
 * Supports: English ('en'), Chinese ('zh'), Bahasa Melayu ('ms')
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class I18n {
    private static ?string $currentLang = null;

    private static array $supported = ['en', 'zh', 'ms'];

    private static array $translations = [
        'en' => [
            // Brand & Nav
            'brand_title' => 'UE Campus Facility Booking System',
            'nav_facilities' => 'Home',
            'nav_my_bookings' => 'My Bookings',
            'nav_equipment' => 'Equipment',
            'nav_maintenance' => 'Maintenance',
            'nav_feedback' => 'Feedback',
            'nav_report_defect' => 'Report Defect',
            'nav_profile' => 'My Profile',
            'nav_users' => 'User Accounts',
            'nav_facility_dir' => 'Facilities',
            'nav_floor_plan' => 'Campus Floor Plan',
            'sidebar_toggle' => 'Show / Hide Menu',
            'theme_toggle' => 'Toggle Light/Dark Theme',
            'lang_label' => 'Language',

            // Home Page
            'hero_badge' => 'TAR UMT Centralized Campus Facility Booking Portal',
            'hero_title' => 'UE Campus Facility Booking System',
            'hero_subtitle' => 'Reserve sports courts and academic discussion rooms in real time. Use your dynamic QR code for swift on-site entrance verification, or lodge maintenance defect reports and feedback to keep campus facilities in top condition.',
            'btn_browse_facilities' => 'Browse Available Facilities ↓',
            'btn_my_reservations' => 'My Reservations & QR Check-In ↓',
            'quick_actions' => 'Quick Actions',
            'btn_report_defect' => '+ Report Facility Defect',
            'btn_rate_completed' => '+ Rate Completed Session',
            'btn_view_reviews' => '★ View Facility Reviews',

            // Home Reservations & QR
            'sec_reservations' => 'My Active & Upcoming Reservations',
            'sec_reservations_sub' => 'Check in at the venue entrance using your dynamic QR code, or rate completed sessions.',
            'my_bookings_title' => 'My Bookings',
            'my_bookings_sub' => 'View all your active, upcoming, and past facility reservations.',
            'sec_past_bookings' => 'Past Bookings',
            'sec_past_bookings_sub' => 'Completed, expired no-show, or cancelled reservations.',
            'lbl_booking' => 'Booking',
            'lbl_location' => 'Location:',
            'lbl_date' => 'Date:',
            'lbl_time' => 'Time:',
            'lbl_purpose' => 'Purpose:',
            'lbl_today' => '(Today)',
            'status_confirmed' => 'Confirmed',
            'status_checked_in' => 'Checked-In',
            'status_completed' => 'Completed',
            'status_no_show' => 'No-Show',
            'msg_checked_in_at' => 'Attendance Verified: Checked in at',
            'msg_expired_noshow' => 'Expired No-Show: Check-in window passed (15-min limit). Facility released.',
            'btn_qr_checkin' => 'QR Check-In',
            'btn_view_qr' => 'View Pass / QR',
            'btn_rate_review' => 'Rate & Review',
            'btn_report_short' => 'Report Defect',
            'no_bookings_msg' => 'You currently have no active facility bookings.',
            'btn_book_now' => 'Book a Campus Facility Now',

            // Auto-Release Engine
            'uf_badge' => 'Unique Feature Demonstration (Student 2: Tie Sing Wee)',
            'uf_title' => '15-Minute No-Show Auto-Release Engine',
            'uf_desc' => 'Prevents venue hoarding and idle courts. If a student does not perform a QR check-in within 15 minutes of their reserved session start time, the auto-release engine cancels the reservation as No-Show and unlocks the time slot for other students.',
            'btn_seed_overdue' => '+ Seed Overdue Test Session',
            'btn_seed_2_overdue' => '+ Seed 2 Overdue Sessions',
            'btn_seed_3_overdue' => '+ Seed 3 Overdue Sessions',
            'btn_run_autorelease' => '⚡ Run Auto-Release Engine Now',
            'ban_title' => 'Booking Suspension Active (3-Day Penalty)',
            'ban_desc' => 'You have missed 3 or more bookings without checking in on time. New facility bookings are suspended until:',
            'ban_btn_disabled' => 'Booking Suspended (3-Day Penalty)',
            'strikes_label' => 'No-Show Strikes:',
            'btn_clear_penalty' => 'Reset Penalty (Demo)',

            // Home Facilities Directory
            'sec_facilities' => 'Browse Campus Facilities',
            'sec_facilities_sub' => 'Explore sports courts and academic study rooms. Check verified ratings and availability before booking.',
            'filter_all' => 'All Facilities',
            'filter_sports' => 'Sports Facilities',
            'filter_academic' => 'Academic Facilities',
            'search_facility_ph' => 'Search venue name or block...',
            'btn_search' => 'Search',
            'status_available' => 'Available',
            'status_maintenance' => 'Under Maintenance',
            'lbl_capacity' => 'Capacity:',
            'lbl_pax' => 'pax',
            'lbl_reviews_count' => 'reviews',
            'btn_quick_book' => 'Quick Book',
            'btn_locked_maint' => 'Locked for Maintenance',
            'btn_reviews' => 'Reviews',
            'btn_report' => 'Report',

            // Home Service Tiles
            'srv_defect_title' => 'Report Facility Defect',
            'srv_defect_desc' => 'Found broken equipment, faulty lighting, or an electrical issue? Lodge a maintenance ticket with category filtering and real-time technician tracking.',
            'srv_defect_btn' => 'Lodge Defect Ticket →',
            'srv_rate_title' => 'Rate & Review Session',
            'srv_rate_desc' => 'Completed your booking session? Share your feedback on venue quality and equipment condition to guide other students and campus facilities staff.',
            'srv_rate_btn' => 'Submit Session Review →',
            'srv_logs_title' => 'Facility Logs & Moderation',
            'srv_logs_desc' => 'Access the Maintenance Ticket Log to monitor repair progress, or inspect official administrator replies and review moderation records.',
            'srv_ticket_log' => 'Ticket Log',
            'srv_all_reviews' => 'All Reviews',

            // Maintenance Pages
            'maint_title' => 'Maintenance Ticket Log & Work Order Dashboard',
            'maint_sub' => 'Monitor reported facility defects, filter by urgency or repair status, and track technician assignments.',
            'btn_log_ticket' => '+ Log New Defect Ticket',
            'kpi_active' => 'Total Active Tickets',
            'kpi_locked' => 'Critical / Locked Venues',
            'kpi_progress' => 'In Progress Repairs',
            'kpi_resolved' => 'Resolved This Month',
            'btn_apply_filter' => 'Apply Filter',
            'col_ticket_id' => 'Ticket ID',
            'col_facility' => 'Facility',
            'col_category' => 'Defect Category',
            'col_urgency' => 'Urgency',
            'col_tech' => 'Assigned Technician',
            'col_status' => 'Status',
            'col_reported' => 'Reported At',
            'col_action' => 'Action',
            'btn_manage_update' => 'Manage / Update',
            'btn_view_details' => 'View Details',

            // Report Defect
            'report_title' => 'Report Facility Defect / Damage',
            'report_sub' => 'Submit a maintenance ticket for broken equipment, electrical faults, or safety hazards.',
            'lbl_affected_facility' => 'Affected Facility *',
            'lbl_defect_category' => 'Defect Category *',
            'lbl_severity' => 'Severity Level *',
            'lbl_defect_desc' => 'Defect Description *',
            'btn_submit_ticket' => 'Submit Defect Ticket',

            // Update Ticket
            'update_title' => 'Update Repair Status, Assign Technician & Close/Delete Ticket',
            'btn_back_ticket_log' => '← Back to Ticket Log',
            'btn_save_repair' => 'Save Repair Update',

            // Feedback Pages
            'fb_title' => 'Facility Reviews & Average Rating Summary',
            'fb_sub' => 'Browse verified student reviews and edit your own submitted feedback.',
            'btn_submit_feedback' => '+ Submit Feedback',
            'btn_admin_mod' => 'Admin Moderation →',
            'avg_rating_label' => 'Avg Facility Rating',
            'your_review_tag' => '(Your Review)',
            'btn_edit_my_review' => 'Edit My Review',
            'btn_moderate_reply' => 'Moderate / Reply',

            // Completed Sessions
            'comp_title' => 'Completed Sessions',
            'comp_sub' => 'Select a completed facility booking below to submit or update your session feedback.',
            'comp_empty' => 'You do not have any completed booking sessions yet.',
            'comp_browse' => 'Browse Campus Facilities',
            'comp_reviewed' => 'Reviewed',
            'btn_view_all_reviews' => 'View All Facility Reviews',
            'btn_back_home' => '← Back to Home',
            'btn_back' => '← Back',
            'btn_back_completed' => '← Back to Completed Sessions',
            'btn_back_reviews' => '← Back to Reviews',

            // Submit / Edit Feedback
            'sub_fb_title' => 'Submit Session Feedback & Star Rating',
            'sub_fb_sub' => 'Rate your completed facility booking experience to help improve campus spaces.',
            'edit_fb_title' => 'Edit Session Feedback & Star Rating',
            'lbl_star_rating' => 'Facility Star Rating *',
            'lbl_review_comment' => 'Review Comment *',
            'btn_submit_fb_action' => 'Submit Feedback',
            'btn_save_review' => 'Save Updated Review',
            'btn_cancel' => 'Cancel',

            // Footer
            'footer_maint' => 'Facility Maintenance & Damage Reporting',
            'footer_fb' => 'User Feedback & Reviews',
        ],
    ];

    public static function getLang(): string {
        return 'en';
    }

    public static function get(string $key): string {
        return self::$translations['en'][$key] ?? $key;
    }

    /**
     * Export English calendar labels for custom date picker widget.
     */
    public static function getClientConfig(): array {
        return [
            'lang' => 'en',
            'calendar' => [
                'months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                'monthsShort' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                'weekdays' => ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
                'selectDate' => 'Select date',
                'clear' => 'Clear',
                'today' => 'Today',
            ],
        ];
    }
}

function t(string $key): string {
    return I18n::get($key);
}
