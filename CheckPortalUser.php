<?php
// Live check of a tutor's Portail username while it is typed in « Informations générales »
// (2026-12-28). Answers JSON {state, text}; the rules are in SfsUsernameState()
// (functions/StudentFileStaffFnc.php) and are applied again when the file is saved.
include 'RedirectRootInc.php';
include 'Warehouse.php';

while (ob_get_level())
    ob_end_clean();
header('Content-Type: application/json; charset=utf-8');
if (User('PROFILE') != 'admin') {
    http_response_code(403);
    echo '{}';
    exit;
}
echo json_encode(SfsUsernameState((string) ($_POST['username'] ?? ''), (int) ($_POST['person_id'] ?? 0), (int) UserStudentID()), JSON_UNESCAPED_UNICODE);
