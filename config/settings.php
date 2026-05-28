<?php
// config/settings.php
// Academic year configuration

// Define current academic year (can be updated annually)
define('CURRENT_ACADEMIC_YEAR', '2025-2026');

// Function to get next academic year
function getNextAcademicYear($current_year) {
    $years = explode('-', $current_year);
    if (count($years) == 2) {
        $next_start = intval($years[0]) + 1;
        $next_end = intval($years[1]) + 1;
        return $next_start . '-' . $next_end;
    }
    return date('Y') . '-' . (date('Y') + 1); // Fallback
}
?>