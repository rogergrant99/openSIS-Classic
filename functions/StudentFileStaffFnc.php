<?php
// Staff view of a student's file (2026-12-27): the « Informations générales » tab shows, under the
// openSIS identification fields, the same four blocks, in the same order and colors (2026-12-28), as
// the parents' « Compléter le dossier » page (modules/miscellaneous/CompleteStudentInfo.php):
// 1. Dossier (openSIS identification fields, sex, code permanent, health insurance card, previous
// school, home address, then the student's Portail access), 2. Tuteur 1 and Tuteur 2 (one block each),
// then the emergency contact (right after Tuteur 2, 2027-01-01), father and mother; then, for staff, « Cheminement scolaire » as the last block
// (2027-01-01). The « Parents » tab is no longer shown. « Adresses et contacts » was hidden too,
// and is shown again since 2026-12-28 (user request); the same data can also be edited here, including what only staff do (add, link or remove a contact, Portail
// access, contact type).
//
// Fields are posted as sfs[...] with the tab's own form and saved by its « Enregistrer » button
// (modules/students/Student.php calls SfsSave() before the openSIS fields are saved). Only values
// that changed are written, so a value already on file in an old format is not refused when the
// page is saved for something else. A wrong value is not stored and is listed at the top.
// GeneralInfoInc.php calls SfsRender(); read-only (plain text) when the user may not edit.

// Messages of the last save, shown by SfsRender() in the same request
$GLOBALS['SFS_FLASH'] = null;

function sfs_h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

// A posted value: sfs[a][b]... trimmed, tags removed; '' when absent
function sfs_post($path)
{
    $v = $_POST['sfs'] ?? null;
    foreach ((array) $path as $k) {
        if (!is_array($v) || !isset($v[$k]))
            return '';
        $v = $v[$k];
    }
    return is_array($v) ? '' : trim(strip_tags((string) $v));
}

function sfs_posted($path)
{
    $v = $_POST['sfs'] ?? null;
    foreach ((array) $path as $k) {
        if (!is_array($v) || !array_key_exists($k, $v))
            return false;
        $v = $v[$k];
    }
    return true;
}

function sfs_clean($v)
{
    return trim(preg_replace('/\s+/u', ' ', (string) $v));
}

// Contacts of a student, as the old « Adresses et contacts » tab showed them: the first Primary,
// the first Secondary (extra copies are ignored, see SicStudentContacts()) and every Other contact
function SfsContacts($student_id)
{
    $student_id = (int) $student_id;
    $rows = DBGet(DBQuery("SELECT sjp.ID AS LINK_ID,sjp.PERSON_ID,sjp.EMERGENCY_TYPE,sjp.RELATIONSHIP,p.FIRST_NAME,p.LAST_NAME,p.HOME_PHONE,p.WORK_PHONE,p.CELL_PHONE,p.EMAIL,p.CUSTODY,
        (SELECT la.USERNAME FROM login_authentication la WHERE la.USER_ID=p.STAFF_ID AND la.PROFILE_ID=4 ORDER BY la.USERNAME IS NULL,la.USERNAME='' LIMIT 1) AS USERNAME,
        (SELECT la.LAST_LOGIN FROM login_authentication la WHERE la.USER_ID=p.STAFF_ID AND la.PROFILE_ID=4 ORDER BY la.USERNAME IS NULL,la.USERNAME='' LIMIT 1) AS LAST_LOGIN,
        (SELECT COUNT(*) FROM login_authentication la WHERE la.USER_ID=p.STAFF_ID AND la.PROFILE_ID=4) AS HAS_LOGIN
        FROM students_join_people sjp JOIN people p ON p.STAFF_ID=sjp.PERSON_ID
        WHERE sjp.STUDENT_ID=$student_id
        ORDER BY FIELD(sjp.EMERGENCY_TYPE,'Primary','Secondary','Other'),sjp.ID"));
    $out = array();
    $seen_type = array();
    foreach ((array) $rows as $r) {
        $pid = (int) $r['PERSON_ID'];
        $t = in_array($r['EMERGENCY_TYPE'], array('Primary', 'Secondary'), true) ? $r['EMERGENCY_TYPE'] : 'Other';
        if (isset($out[$pid]) || ($t != 'Other' && isset($seen_type[$t])))
            continue;
        $seen_type[$t] = true;
        $r['TYPE'] = $t;
        $out[$pid] = $r;
    }
    return $out;
}

// The student's other children of a contact (brothers and sisters), for « Aussi contact de »
function sfs_other_children($person_id, $student_id)
{
    $rows = DBGet(DBQuery("SELECT DISTINCT s.FIRST_NAME,s.LAST_NAME FROM students_join_people sjp JOIN students s ON s.STUDENT_ID=sjp.STUDENT_ID
        WHERE sjp.PERSON_ID=" . (int) $person_id . " AND sjp.STUDENT_ID<>" . (int) $student_id . " AND (s.IS_DISABLE IS NULL OR s.IS_DISABLE<>'Y') ORDER BY s.FIRST_NAME"));
    $out = array();
    foreach ((array) $rows as $r)
        $out[] = trim($r['FIRST_NAME'] . ' ' . $r['LAST_NAME']);
    return $out;
}

function sfs_home_row($student_id)
{
    $rows = DBGet(DBQuery("SELECT * FROM student_address WHERE STUDENT_ID=" . (int) $student_id . " AND TYPE='Home Address' ORDER BY ID DESC LIMIT 1"));
    return empty($rows) ? array() : $rows[1];
}

// The address row of one contact of the student (TYPE Primary / Secondary / Other, PEOPLE_ID)
function sfs_contact_addr_row($student_id, $type, $person_id)
{
    if ($type != 'Other')
        return SicContactAddress($student_id, $type, $person_id);
    $rows = DBGet(DBQuery("SELECT ID,PEOPLE_ID,STREET_ADDRESS_1,STREET_ADDRESS_2,CITY,STATE,ZIPCODE FROM student_address WHERE STUDENT_ID=" . (int) $student_id . " AND TYPE='Other' AND PEOPLE_ID=" . (int) $person_id . " ORDER BY ID DESC LIMIT 1"));
    return empty($rows) ? array() : $rows[1];
}

function sfs_school_of($student_id)
{
    $r = DBGet(DBQuery("SELECT SCHOOL_ID FROM student_enrollment WHERE STUDENT_ID=" . (int) $student_id . " AND SYEAR=" . (int) UserSyear() . " ORDER BY START_DATE DESC,ID DESC LIMIT 1"));
    return !empty($r) && $r[1]['SCHOOL_ID'] ? (int) $r[1]['SCHOOL_ID'] : (int) UserSchool();
}

// Read an address posted under sfs[...path...][STREET] etc. Returns the columns; a wrong postal
// code is left out (the error is added to $errors).
function sfs_read_address($path, $label, &$errors, $on_file = array())
{
    $p = function ($k) use ($path) { return sfs_post(array_merge((array) $path, array($k))); };
    $a = array(
        'STREET_ADDRESS_1' => sfs_clean($p('STREET')),
        'STREET_ADDRESS_2' => sfs_clean($p('STREET2')),
        'CITY' => sfs_clean($p('CITY')),
        'STATE' => $p('STATE'),
        'ZIPCODE' => strtoupper(str_replace(' ', '', $p('ZIP'))),
    );
    $prov = SicProvinces();
    if ($a['STATE'] !== '' && !isset($prov[$a['STATE']]) && !sfs_posted(array_merge((array) $path, array('STATE_KEEP'))))
        $a['STATE'] = '';
    if ($a['ZIPCODE'] !== '' && $a['ZIPCODE'] === strtoupper(str_replace(' ', '', (string) ($on_file['ZIPCODE'] ?? ''))))
        $a['ZIPCODE'] = (string) $on_file['ZIPCODE']; // unchanged: kept as it is on file
    elseif ($a['ZIPCODE'] !== '' && !preg_match('/^[A-Z]\d[A-Z]\d[A-Z]\d$/', $a['ZIPCODE'])) {
        $errors[] = "$label : le code postal doit avoir la forme A1A 1A1.";
        unset($a['ZIPCODE']); // the rest of the address is saved, the postal code on file is kept
    }
    elseif ($a['ZIPCODE'] !== '')
        $a['ZIPCODE'] = substr($a['ZIPCODE'], 0, 3) . ' ' . substr($a['ZIPCODE'], 3);
    return $a;
}

function sfs_addr_blank($a)
{
    return empty($a) || ((string) ($a['STREET_ADDRESS_1'] ?? '') === '' && (string) ($a['CITY'] ?? '') === '' && (string) ($a['ZIPCODE'] ?? '') === '');
}

// Columns of $new that differ from $old, as "COL='value'" for an UPDATE
function sfs_changed_sql($new, $old)
{
    $set = array();
    foreach ($new as $k => $v) {
        $was = (string) ($old[$k] ?? '');
        if ($k == 'ZIPCODE' && strtoupper(str_replace(' ', '', $was)) === str_replace(' ', '', (string) $v))
            continue; // the same postal code, typed with or without the space
        if ($k == 'STATE' && $v !== '' && SicProvinceCode($was) === $v)
            continue; // a province on file by its name ("Québec") is the same as its code
        if ((string) $v !== sfs_clean($was))
            $set[] = "$k='" . SicEsc($v) . "'";
    }
    return $set;
}

// Write an address row: update the existing one (only what changed) or insert a new one
function sfs_write_address($row, $cols, $insert_sql)
{
    if (!empty($row)) {
        $set = sfs_changed_sql($cols, $row);
        if (!empty($set))
            DBQuery("UPDATE student_address SET " . implode(',', $set) . " WHERE ID=" . (int) $row['ID']);
    } elseif (!sfs_addr_blank($cols)) {
        $set = array();
        foreach ($cols as $k => $v)
            $set[] = "$k='" . SicEsc($v) . "'";
        DBQuery("INSERT INTO student_address SET $insert_sql," . implode(',', $set));
    }
}

function sfs_addr_cols($a)
{
    $out = array();
    foreach (array('STREET_ADDRESS_1', 'STREET_ADDRESS_2', 'CITY', 'STATE', 'ZIPCODE') as $k)
        $out[$k] = (string) ($a[$k] ?? '');
    return $out;
}

// Username of a Portail account: who already has it (another person, any profile)
function sfs_username_owner($username, $except_person = 0)
{
    $rows = DBGet(DBQuery("SELECT USER_ID,PROFILE_ID FROM login_authentication WHERE LOWER(USERNAME)=LOWER('" . SicEsc($username) . "') AND NOT (PROFILE_ID=4 AND USER_ID=" . (int) $except_person . ") LIMIT 1"));
    return empty($rows) ? null : $rows[1];
}

// What a username typed for a tutor means, for the live check (CheckPortalUser.php). $person_id 0 = a new
// tutor. state: ok, warn, link (new tutor: a parent on file will be linked, no password needed),
// known (same, but that person has no login yet) or error (refused by SfsSave()).
function SfsUsernameState($username, $person_id, $student_id)
{
    $u = strtolower(trim($username));
    $name = function ($id) {
        $r = DBGet(DBQuery('SELECT FIRST_NAME,LAST_NAME FROM people WHERE STAFF_ID=' . (int) $id));
        return sfs_clean(($r[1]['FIRST_NAME'] ?? '') . ' ' . ($r[1]['LAST_NAME'] ?? '')) ?: 'sans nom';
    };
    if (!filter_var($u, FILTER_VALIDATE_EMAIL))
        return array('state' => 'error', 'text' => 'Adresse non valide : la forme est nom@exemple.com.');
    $owner = sfs_username_owner($u, $person_id);
    if ($owner && (int) $owner['PROFILE_ID'] != 4)
        return array('state' => 'error', 'text' => 'Déjà utilisé par le compte d\'un étudiant ou d\'un membre du personnel.');
    if ($owner && $person_id)
        return array('state' => 'error', 'text' => 'Déjà utilisé par un autre parent : ' . $name($owner['USER_ID']) . '.');
    $known = $owner ? (int) $owner['USER_ID'] : 0;
    if (!$known) {
        $p = DBGet(DBQuery("SELECT STAFF_ID FROM people WHERE LOWER(EMAIL)=LOWER('" . SicEsc($u) . "') AND STAFF_ID<>" . (int) $person_id . ' ORDER BY STAFF_ID LIMIT 1'));
        $known = (int) ($p[1]['STAFF_ID'] ?? 0);
    }
    if (!$known)
        return array('state' => 'ok', 'text' => 'Disponible.');
    if ($person_id)
        return array('state' => 'warn', 'text' => 'Aucun compte ne l\'utilise, mais cette adresse est aussi dans la fiche de ' . $name($known) . '.');
    if (isset(SfsContacts($student_id)[$known]))
        return array('state' => 'error', 'text' => $name($known) . ' est déjà un tuteur de cet étudiant.');
    return $owner
        ? array('state' => 'link', 'text' => 'Parent déjà inscrit : ' . $name($known) . '. Ce compte sera relié et son mot de passe ne changera pas.')
        : array('state' => 'known', 'text' => 'Déjà inscrit, sans compte du Portail : ' . $name($known) . '. Cette personne sera reliée ; un mot de passe lui créera un compte.');
}

// Why a Portail password is refused, or ''. The page shows the same rules while typing (sfs_check_pass)
function sfs_pass_problem($pass, $username)
{
    if (mb_strlen($pass) < 8)
        return 'le mot de passe du Portail doit avoir au moins 8 caractères.';
    if ($pass !== trim($pass))
        return 'le mot de passe du Portail ne doit pas commencer ni finir par une espace.';
    if (strtolower($pass) === strtolower(trim($username)))
        return 'le mot de passe du Portail doit être différent du nom d\'utilisateur.';
    return '';
}

// ======================================================================== Save
// ---------------------------------------------------------------- Cheminement scolaire
// A single value per student in `students` (not per year), read by the report card
// (modules/grades/ReportCards.php, first character). Préscolaire students use field 23 (+ 25,
// the comment for « Autre »), the others field 24; Student.php showed tab 12 or 11 the same way.
define('SFS_CHEM_FIELD', 24);
define('SFS_CHEM_CAT', 11);
define('SFS_CHEM_PRE_FIELD', 23);
define('SFS_CHEM_PRE_COMMENT', 25);
define('SFS_CHEM_PRE_CAT', 12);

function sfs_chem_options($field_id)
{
    $f = DBGet(DBQuery('SELECT SELECT_OPTIONS,DEFAULT_SELECTION FROM custom_fields WHERE ID=' . (int) $field_id));
    $opts = array();
    foreach (preg_split("/\r\n|\r|\n/", (string) ($f[1]['SELECT_OPTIONS'] ?? '')) as $o)
        if (trim($o) !== '')
            $opts[] = $o;
    return array($opts, (string) ($f[1]['DEFAULT_SELECTION'] ?? ''));
}

function sfs_chem_is_prescolaire($student_id)
{
    $g = DBGet(DBQuery('SELECT g.TITLE FROM student_enrollment e JOIN school_gradelevels g ON g.ID=e.GRADE_ID WHERE e.STUDENT_ID=' . (int) $student_id . ' AND e.SYEAR=\'' . (int) UserSyear() . '\' ORDER BY e.START_DATE DESC,e.ID DESC LIMIT 1'));
    return !empty($g) && mb_stripos($g[1]['TITLE'], 'préscolaire') !== false; // as ReportCards.php
}

// The school year as "2026-2027", from its dates
function sfs_chem_year_label($syear, $school = null)
{
    $y = DBGet(DBQuery('SELECT YEAR(START_DATE) AS A,YEAR(END_DATE) AS B FROM school_years WHERE SYEAR=\'' . (int) $syear . '\'' . ($school ? ' AND SCHOOL_ID=\'' . (int) $school . '\'' : '') . ' ORDER BY SCHOOL_ID LIMIT 1'));
    if (empty($y))
        return $syear . '-' . ($syear + 1);
    return $y[1]['A'] == $y[1]['B'] ? (string) $y[1]['A'] : $y[1]['A'] . '-' . $y[1]['B'];
}

// Which field applies to this student, and what the signed-in user may do with it (the rights
// of the old tab: CAN_USE to see it, CAN_EDIT to change it)
function SfsChemInfo($student_id)
{
    $pre = sfs_chem_is_prescolaire($student_id);
    $cat = $pre ? SFS_CHEM_PRE_CAT : SFS_CHEM_CAT;
    $mod = 'students/Student.php&category_id=' . $cat;
    $profile = User('PROFILE_ID');
    if ($profile === '' || $profile === null) {
        $p = DBGet(DBQuery('SELECT PROFILE_ID FROM staff WHERE STAFF_ID=\'' . (int) User('STAFF_ID') . '\''));
        $profile = $p[1]['PROFILE_ID'] ?? '';
    }
    $r = DBGet(DBQuery('SELECT CAN_USE,CAN_EDIT FROM profile_exceptions WHERE PROFILE_ID=\'' . (int) $profile . '\' AND MODNAME=\'' . $mod . '\''));
    $use = !empty($r) && $r[1]['CAN_USE'] == 'Y';
    list($opts, $default) = sfs_chem_options($pre ? SFS_CHEM_PRE_FIELD : SFS_CHEM_FIELD);
    return array(
        'pre' => $pre, 'cat' => $cat, 'field' => $pre ? SFS_CHEM_PRE_FIELD : SFS_CHEM_FIELD,
        'comment' => $pre ? SFS_CHEM_PRE_COMMENT : 0, 'options' => $opts, 'default' => $default,
        'use' => $use, 'edit' => $use && !empty($r) && $r[1]['CAN_EDIT'] == 'Y' && AllowEdit(),
    );
}

function SfsChemHtml($student_id, $stu)
{
    $chem = SfsChemInfo($student_id);
    if (!$chem['use'])
        return '';
    $now = (string) $stu['CUSTOM_' . $chem['field']];
    $title = ($chem['pre'] ? 'Cheminement préscolaire ' : 'Cheminement scolaire ') . sfs_chem_year_label(UserSyear());
    $label = function ($o) { return sfs_h(preg_replace('/^\s*\d+\s*-\s*/u', '', $o)); };
    $h = sfs_card_open('chem', 'fa-graduation-cap', $title, '', 'cheminement') . '<div class="row"><div class="col-lg-12">';
    if (!$chem['edit']) {
        $h .= '<p class="form-control-static">' . ($now !== '' ? $label($now) : '<span class="text-muted">—</span>') . '</p>';
        if ($chem['comment'] && trim((string) $stu['CUSTOM_' . $chem['comment']]) !== '')
            $h .= '<p class="form-control-static">' . nl2br(sfs_h($stu['CUSTOM_' . $chem['comment']])) . '</p>';
        return $h . '</div></div>' . sfs_card_close();
    }
    $opts = $chem['options'];
    if (trim($now) !== '' && !in_array(trim($now), array_map('trim', $opts), true))
        $opts[] = $now; // a value on file that is no longer a choice stays as it is
    foreach ($opts as $o) {
        $h .= '<div class="radio" style="margin:2px 0"><label><input type="radio" name="sfs[CHEM]" value="' . sfs_h($o) . '"' . (trim($o) === trim($now) ? ' checked' : '') . '> ' . $label($o)
            . ($o === $chem['default'] ? ' <span class="text-muted" style="font-size:12px">(choix par défaut à la nouvelle année)</span>' : '') . '</label></div>';
    }
    if ($chem['comment'])
        $h .= '<div class="form-group" style="margin-top:6px"><label class="control-label">Précisez si « Autre »</label><textarea class="form-control" rows="2" name="sfs[CHEM_AUTRE]" maxlength="2000">' . sfs_h($stu['CUSTOM_' . $chem['comment']]) . '</textarea></div>';
    return $h . '</div></div>' . sfs_card_close();
}

// Rollover (RolloverShadow.php, « Élèves » step, after the students are rolled): keep a copy of
// this year's choices, put every student rolled into the new year back on the default choice and
// put the new year in the two tab titles. $from = the year being closed.
function SfsRolloverCheminement($from, $school)
{
    $from = (int) $from;
    $to = $from + 1;
    $school = (int) $school;
    DBQuery('CREATE TABLE IF NOT EXISTS student_cheminement_history (SYEAR INT NOT NULL, SCHOOL_ID INT NOT NULL, STUDENT_ID INT NOT NULL, CUSTOM_23 TEXT, CUSTOM_24 TEXT, CUSTOM_25 TEXT, SAVED_AT DATETIME, PRIMARY KEY (SYEAR,SCHOOL_ID,STUDENT_ID)) DEFAULT CHARSET=utf8mb4');
    DBQuery("REPLACE INTO student_cheminement_history (SYEAR,SCHOOL_ID,STUDENT_ID,CUSTOM_23,CUSTOM_24,CUSTOM_25,SAVED_AT) SELECT DISTINCT $from,$school,s.STUDENT_ID,s.CUSTOM_23,s.CUSTOM_24,s.CUSTOM_25,NOW() FROM students s JOIN student_enrollment e ON e.STUDENT_ID=s.STUDENT_ID WHERE e.SYEAR='$from' AND e.SCHOOL_ID='$school'");
    list(, $def) = sfs_chem_options(SFS_CHEM_FIELD);
    list(, $def_pre) = sfs_chem_options(SFS_CHEM_PRE_FIELD);
    $sets = array();
    if ($def !== '')
        $sets[] = "s.CUSTOM_" . SFS_CHEM_FIELD . "='" . SicEsc($def) . "'";
    if ($def_pre !== '')
        $sets[] = "s.CUSTOM_" . SFS_CHEM_PRE_FIELD . "='" . SicEsc($def_pre) . "'";
    $sets[] = "s.CUSTOM_" . SFS_CHEM_PRE_COMMENT . "=NULL";
    DBQuery("UPDATE students s SET " . implode(',', $sets) . " WHERE s.STUDENT_ID IN (SELECT STUDENT_ID FROM student_enrollment WHERE SYEAR='$to' AND SCHOOL_ID='$school')");
    $label = sfs_chem_year_label($to, $school);
    foreach (DBGet(DBQuery('SELECT ID,TITLE FROM student_field_categories WHERE ID IN (' . SFS_CHEM_CAT . ',' . SFS_CHEM_PRE_CAT . ')')) as $c) {
        $t = preg_replace('/\b\d{4}\s*-\s*\d{4}\b/', $label, $c['TITLE'], 1, $n);
        if ($n && $t !== $c['TITLE'])
            DBQuery("UPDATE student_field_categories SET TITLE='" . SicEsc($t) . "' WHERE ID=" . (int) $c['ID']);
    }
}

function SfsSave($student_id)
{
    global $connection;
    $sid = (int) $student_id;
    if ($sid <= 0 || !isset($_POST['sfs']) || !is_array($_POST['sfs']) || !AllowEdit())
        return;
    include_once(dirname(__FILE__) . '/PasswordHashFnc.php');
    $errors = array();
    $notes = array();
    $prov_list = SicProvinces();
    $rel_list = SicRelationshipOptions();
    $syear = (int) UserSyear();
    $school = sfs_school_of($sid);
    $stu = DBGet(DBQuery("SELECT * FROM students WHERE STUDENT_ID=$sid"));
    if (empty($stu))
        return;
    $stu = $stu[1];
    $first = $stu['FIRST_NAME'];

    mysqli_begin_transaction($connection);

    // ---- The child's file
    $set = array();
    if (sfs_posted('GENDER')) {
        $g = sfs_post('GENDER');
        if (in_array($g, array('', 'Male', 'Female'), true) && $g !== (string) $stu['GENDER'])
            $set[] = $g === '' ? "GENDER=NULL" : "GENDER='$g'";
    }
    if (sfs_posted('CODE')) {
        $code = strtoupper(str_replace(' ', '', sfs_post('CODE')));
        if ($code !== strtoupper(str_replace(' ', '', (string) $stu['ALT_ID']))) {
            if ($code === '')
                $set[] = "ALT_ID=''";
            elseif (!SicCodePermanentOk($code))
                $errors[] = "Code permanent : 4 lettres suivies de 8 chiffres (ex. ABCD12345678).";
            else {
                $taken = DBGet(DBQuery("SELECT STUDENT_ID,FIRST_NAME,LAST_NAME FROM students WHERE UPPER(ALT_ID)='" . SicEsc($code) . "' AND STUDENT_ID<>$sid LIMIT 1"));
                if (!empty($taken))
                    $errors[] = "Code permanent : déjà inscrit pour " . $taken[1]['FIRST_NAME'] . ' ' . $taken[1]['LAST_NAME'] . " (n° " . (int) $taken[1]['STUDENT_ID'] . ").";
                else
                    $set[] = "ALT_ID='" . SicEsc($code) . "'";
            }
        }
    }
    if (sfs_posted('RAMQ')) {
        $typed = sfs_post('RAMQ');
        $stored = (string) $stu['CUSTOM_' . SIC_RAMQ_FIELD];
        if (strtoupper(preg_replace('/[\s-]+/', '', $typed)) !== strtoupper(preg_replace('/[\s-]+/', '', $stored))) {
            if ($typed === '')
                $set[] = "CUSTOM_" . SIC_RAMQ_FIELD . "=''";
            elseif (SicRamqNumber($typed) === '')
                $errors[] = "Numéro d'assurance maladie : 4 lettres suivies de 8 chiffres (ex. ABCD 1234 5678).";
            else
                $set[] = "CUSTOM_" . SIC_RAMQ_FIELD . "='" . SicEsc(SicRamqNumber($typed)) . "'";
        }
    }
    if (sfs_posted('RAMQ_EXP')) {
        $typed = sfs_post('RAMQ_EXP');
        if ($typed !== trim((string) $stu['CUSTOM_' . SIC_RAMQ_EXPIRY_FIELD])) {
            if ($typed === '')
                $set[] = "CUSTOM_" . SIC_RAMQ_EXPIRY_FIELD . "=''";
            elseif (($err = SicRamqExpiryError($typed)) !== '')
                $errors[] = "Expiration de la carte d'assurance maladie : $err.";
            else
                $set[] = "CUSTOM_" . SIC_RAMQ_EXPIRY_FIELD . "='" . SicEsc(SicRamqExpiry($typed)) . "'";
        }
    }
    if (sfs_posted('PREV_SCHOOL')) {
        $typed = mb_substr(sfs_clean(sfs_post('PREV_SCHOOL')), 0, 255);
        if ($typed !== sfs_clean($stu['CUSTOM_' . SIC_PREV_SCHOOL_FIELD]))
            $set[] = "CUSTOM_" . SIC_PREV_SCHOOL_FIELD . "='" . SicEsc($typed) . "'";
    }
    // Emergency contact (same fields as the « Contact urgence » tab)
    $em_phones = array('CELL' => 'le cellulaire', 'MAISON' => 'le téléphone fixe', 'TRAVAIL' => 'le téléphone au travail');
    foreach (SicEmergencyFields() as $k => $id) {
        if (!sfs_posted('URG_' . $k))
            continue;
        $typed = mb_substr(sfs_clean(sfs_post('URG_' . $k)), 0, 255);
        if ($typed === sfs_clean($stu['CUSTOM_' . $id]))
            continue;
        if (isset($em_phones[$k]) && $typed !== '' && !SicPhoneOk($typed))
            $errors[] = "Contact d'urgence : " . $em_phones[$k] . ' doit être complet (10 chiffres).';
        else
            $set[] = "CUSTOM_$id='" . SicEsc($typed) . "'";
    }
    // Father / mother: name, country, province (Canada, a code) or region (elsewhere)
    foreach (SicBirthParentFields() as $key => $who) {
        if (!sfs_posted($key . '_NOM'))
            continue;
        $nom = mb_substr(sfs_clean(sfs_post($key . '_NOM')), 0, 255);
        $pays = mb_substr(sfs_clean(sfs_post($key . '_PAYS')), 0, 255);
        if (SicIsCanada($pays)) {
            if (SicIsCanada($stu['CUSTOM_' . $who['PAYS']]))
                $pays = sfs_clean($stu['CUSTOM_' . $who['PAYS']]); // "canada" on file is not rewritten
            else
                $pays = 'Canada';
            $prov = sfs_post($key . '_PROV');
            // a value on file that is not in the list (offered as an extra choice) is kept
            if (!isset($prov_list[$prov]) && $prov !== sfs_clean($stu['CUSTOM_' . $who['PROV']]))
                $prov = '';
            elseif (SicProvinceCode($stu['CUSTOM_' . $who['PROV']]) === $prov)
                $prov = sfs_clean($stu['CUSTOM_' . $who['PROV']]); // "Québec" on file = QC: not rewritten
        } else
            $prov = mb_substr(sfs_clean(sfs_post($key . '_REGION')), 0, 255);
        foreach (array('NAME' => $nom, 'PAYS' => $pays, 'PROV' => $prov) as $part => $v)
            if ($v !== sfs_clean($stu['CUSTOM_' . $who[$part]]))
                $set[] = "CUSTOM_" . $who[$part] . "='" . SicEsc($v) . "'";
    }
    // Cheminement scolaire / préscolaire (tabs 11 and 12 before), with the rights of those tabs
    $chem = SfsChemInfo($sid);
    if ($chem['edit'] && sfs_posted('CHEM')) {
        $v = (string) sfs_post('CHEM'); // trimmed: compare trimmed, store the option as written
        $now = (string) $stu['CUSTOM_' . $chem['field']];
        if ($v !== trim($now)) {
            $pick = null;
            foreach ($chem['options'] as $o)
                if (trim($o) === $v)
                    $pick = $o;
            if ($pick !== null)
                $set[] = "CUSTOM_" . $chem['field'] . "='" . SicEsc($pick) . "'";
            else
                $errors[] = 'Cheminement scolaire : choix inconnu.';
        }
        if ($chem['comment'] && sfs_posted('CHEM_AUTRE')) {
            $typed = mb_substr(trim(preg_replace("/\r\n?/", "\n", (string) sfs_post('CHEM_AUTRE'))), 0, 2000);
            if ($typed !== trim(str_replace("\r", '', (string) $stu['CUSTOM_' . $chem['comment']])))
                $set[] = "CUSTOM_" . $chem['comment'] . "='" . SicEsc($typed) . "'";
        }
    }
    if (!empty($set))
        DBQuery("UPDATE students SET " . implode(',', $set) . " WHERE STUDENT_ID=$sid");

    // ---- Home address and mailing address (the school bus fields are not shown since 2026-12-28; values on file are kept)
    $home = sfs_home_row($sid);
    $home_changed = false;
    if (sfs_posted('HOME')) {
        $a = sfs_read_address('HOME', 'Adresse du domicile', $errors, $home);
        if ($a !== null) {
            $home_changed = empty($home) ? !sfs_addr_blank($a) : !empty(sfs_changed_sql(sfs_addr_cols($a), $home));
            sfs_write_address($home, $a, "STUDENT_ID=$sid,SYEAR=$syear,SCHOOL_ID=$school,TYPE='Home Address'");
            $home = sfs_home_row($sid);
        }
    }
    $home_cols = sfs_addr_cols($home);
    // Mailing address: always the home address (user request, 2026-12-28), no field of its own
    if (sfs_posted('HOME'))
        SicMailFromHome($sid, $syear, $school);

    // ---- Contacts: what is asked first, then checked, then written
    $contacts = SfsContacts($sid);
    $types = array(); // person id => type after this save
    $removed = array();
    foreach ($contacts as $pid => $c) {
        if (sfs_post(array('C', $pid, 'REMOVE')) === 'Y') {
            $removed[$pid] = true;
            continue;
        }
        $t = sfs_post(array('C', $pid, 'TYPE'));
        // « Autre contact » is no longer offered (2026-12-28); one already on file keeps its type
        $types[$pid] = in_array($t, array('Primary', 'Secondary'), true) ? $t : $c['TYPE'];
    }
    // New contact
    $new = null;
    $nf = function ($k) { return sfs_post(array('NEW', $k)); };
    $new_pass = (string) ($_POST['sfs']['NEW']['PASSWORD'] ?? '');
    if (sfs_clean($nf('FIRST_NAME') . $nf('LAST_NAME') . $nf('USERNAME')) !== '') {
        $new = array('TYPE' => $nf('TYPE'), 'REL' => $nf('REL'), 'USERNAME' => strtolower($nf('USERNAME')), 'FIRST_NAME' => sfs_clean($nf('FIRST_NAME')), 'LAST_NAME' => sfs_clean($nf('LAST_NAME')), 'person_id' => null);
        $ok = true;
        if (!in_array($new['TYPE'], array('Primary', 'Secondary'), true)) {
            $errors[] = 'Nouveau contact : choisissez le type de contact.';
            $ok = false;
        }
        if (!isset($rel_list[$new['REL']])) {
            $errors[] = 'Nouveau contact : choisissez le lien avec l\'étudiant.';
            $ok = false;
        }
        if ($new['USERNAME'] !== '' && !filter_var($new['USERNAME'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Nouveau contact : le nom d\'utilisateur du Portail doit avoir la forme nom@exemple.com.';
            $ok = false;
        } elseif ($new['USERNAME'] !== '') {
            // a parent already known by this username, or by the email on file (for a brother or sister): link that person
            $owner = sfs_username_owner($new['USERNAME']);
            if ($owner && (int) $owner['PROFILE_ID'] != 4) {
                $errors[] = 'Nouveau contact : ce nom d\'utilisateur est celui d\'un compte qui n\'est pas un parent.';
                $ok = false;
            } elseif ($owner)
                $new['person_id'] = (int) $owner['USER_ID'];
            else {
                $p = DBGet(DBQuery("SELECT STAFF_ID FROM people WHERE LOWER(EMAIL)=LOWER('" . SicEsc($new['USERNAME']) . "') ORDER BY STAFF_ID LIMIT 1"));
                if (!empty($p))
                    $new['person_id'] = (int) $p[1]['STAFF_ID'];
            }
        }
        if ($ok && $new['person_id'] && isset($contacts[$new['person_id']]) && !isset($removed[$new['person_id']])) {
            $errors[] = 'Nouveau contact : cette personne est déjà un contact de ' . $first . '.';
            $ok = false;
        }
        if ($ok && !$new['person_id']) {
            if ($new['FIRST_NAME'] === '' || $new['LAST_NAME'] === '') {
                $errors[] = 'Nouveau contact : le prénom et le nom sont obligatoires.';
                $ok = false;
            }
            foreach (array('CELL_PHONE', 'HOME_PHONE', 'WORK_PHONE') as $k) {
                $v = $nf($k);
                if ($v !== '' && !SicPhoneOk($v)) {
                    $errors[] = 'Nouveau contact : chaque numéro de téléphone doit être complet (10 chiffres).';
                    $ok = false;
                    break;
                }
            }
            if ($new['USERNAME'] !== '' && ($bad = sfs_pass_problem($new_pass, $new['USERNAME'])) !== '') {
                $errors[] = 'Nouveau contact : ' . $bad;
                $ok = false;
            }
        }
        if ($ok)
            $types['new'] = $new['TYPE'];
        else
            $new = null;
    }
    $count = array_count_values($types);
    $types_ok = ($count['Primary'] ?? 0) <= 1 && ($count['Secondary'] ?? 0) <= 1;
    if (!$types_ok) {
        $errors[] = 'Contacts : un seul tuteur primaire et un seul tuteur secondaire. Les changements de type'
            . ($new ? ' et le nouveau contact' : '') . ' n\'ont pas été enregistrés.';
        $new = null;
    }

    foreach ($contacts as $pid => $c) {
        $pid = (int) $pid;
        $who = sfs_clean($c['FIRST_NAME'] . ' ' . $c['LAST_NAME']);
        if ($who === '')
            $who = 'Contact';
        if (isset($removed[$pid])) {
            DBQuery("DELETE FROM student_address WHERE STUDENT_ID=$sid AND PEOPLE_ID=$pid AND TYPE IN ('Primary','Secondary','Other')");
            DBQuery("DELETE FROM students_join_people WHERE STUDENT_ID=$sid AND PERSON_ID=$pid");
            $others = sfs_other_children($pid, $sid);
            $note = "$who n'est plus un contact de $first";
            if (sfs_post(array('C', $pid, 'DEL_LOGIN')) === 'Y' && (int) $c['HAS_LOGIN'] > 0) {
                // the login only (the person's name and phones stay), and never while another child is linked
                if (empty($others)) {
                    DBQuery("DELETE FROM login_authentication WHERE USER_ID=$pid AND PROFILE_ID=4");
                    $note .= ' et son compte du Portail (' . sfs_clean($c['USERNAME']) . ') a été supprimé.';
                } else {
                    $note .= '.';
                    $errors[] = "$who : le compte du Portail n'a pas été supprimé, car cette personne est aussi un contact de " . implode(', ', $others) . '.';
                }
            } else
                $note .= (int) $c['HAS_LOGIN'] > 0 ? '. Son compte du Portail est conservé.' : '.';
            $notes[] = $note;
            continue;
        }
        if (!sfs_posted(array('C', $pid, 'FIRST_NAME')))
            continue;
        $p = function ($k) use ($pid) { return sfs_post(array('C', $pid, $k)); };

        // people: name, phones (shared with brothers and sisters)
        $set = array();
        foreach (array('FIRST_NAME' => 'le prénom', 'LAST_NAME' => 'le nom') as $k => $label) {
            $v = mb_substr(sfs_clean($p($k)), 0, 100);
            if ($v === '' && !SicBlank($c[$k]))
                $errors[] = "$who : $label ne peut pas être effacé.";
            elseif ($v !== sfs_clean($c[$k]))
                $set[] = "$k='" . SicEsc($v) . "'";
        }
        foreach (array('CELL_PHONE' => 'le cellulaire', 'HOME_PHONE' => 'le téléphone fixe', 'WORK_PHONE' => 'le téléphone au travail') as $k => $label) {
            $v = $p($k);
            if ($v === trim((string) $c[$k]))
                continue;
            if ($v === '' || SicPhoneOk($v))
                $set[] = "$k='" . SicEsc($v) . "'";
            else
                $errors[] = "$who : $label doit être complet (10 chiffres).";
        }
        if (!empty($set))
            DBQuery("UPDATE people SET " . implode(',', $set) . " WHERE STAFF_ID=$pid");

        // link: relationship and type
        $rel = $p('REL');
        if ($rel !== '' && $rel !== (string) $c['RELATIONSHIP'] && isset($rel_list[$rel]))
            DBQuery("UPDATE students_join_people SET RELATIONSHIP='" . SicEsc($rel) . "' WHERE STUDENT_ID=$sid AND PERSON_ID=$pid");
        $type = $types_ok ? $types[$pid] : $c['TYPE'];
        if ($type !== $c['TYPE']) {
            DBQuery("UPDATE students_join_people SET EMERGENCY_TYPE='$type' WHERE ID=" . (int) $c['LINK_ID']);
            $ca = sfs_contact_addr_row($sid, $c['TYPE'], $pid);
            if (!empty($ca) && (int) $ca['PEOPLE_ID'] === $pid)
                DBQuery("UPDATE student_address SET TYPE='$type' WHERE ID=" . (int) $ca['ID']);
        }

        // Portail access. The email is always the username (user decision, 2026-12-28): it has no field
        // of its own, and people.EMAIL (used by openSIS, e.g. for a forgotten password) follows it
        $user = strtolower($p('USERNAME'));
        $pass = (string) ($_POST['sfs']['C'][$pid]['PASSWORD'] ?? '');
        if ((int) $c['HAS_LOGIN'] > 0) {
            $la_set = array();
            $login = strtolower(trim((string) $c['USERNAME']));
            if ($user !== strtolower(trim((string) $c['USERNAME']))) {
                if (!filter_var($user, FILTER_VALIDATE_EMAIL))
                    $errors[] = "$who : le nom d'utilisateur du Portail doit avoir la forme nom@exemple.com.";
                elseif (sfs_username_owner($user, $pid))
                    $errors[] = "$who : le nom d'utilisateur $user est déjà utilisé.";
                else {
                    $la_set[] = "USERNAME='" . SicEsc($user) . "'";
                    $login = $user;
                }
            }
            if (filter_var($login, FILTER_VALIDATE_EMAIL) && $login !== strtolower(trim((string) $c['EMAIL'])))
                DBQuery("UPDATE people SET EMAIL='" . SicEsc($login) . "' WHERE STAFF_ID=$pid");
            if ($pass !== '') {
                if (($bad = sfs_pass_problem($pass, $login)) !== '')
                    $errors[] = "$who : $bad";
                else
                    $la_set[] = "PASSWORD='" . SicEsc(GenerateNewHash($pass)) . "'";
            }
            if (!empty($la_set)) {
                DBQuery("UPDATE login_authentication SET " . implode(',', $la_set) . " WHERE USER_ID=$pid AND PROFILE_ID=4");
                if ($pass !== '' && $bad === '')
                    $notes[] = "$who : le mot de passe du Portail a été changé.";
            }
        } elseif ($p('PORTAL') === 'Y') {
            if (!filter_var($user, FILTER_VALIDATE_EMAIL))
                $errors[] = "$who : pour l'accès au Portail, le nom d'utilisateur doit avoir la forme nom@exemple.com.";
            elseif (sfs_username_owner($user, $pid))
                $errors[] = "$who : le nom d'utilisateur $user est déjà utilisé.";
            elseif (($bad = sfs_pass_problem($pass, $user)) !== '')
                $errors[] = "$who : $bad";
            else {
                DBQuery("INSERT INTO login_authentication (USER_ID,USERNAME,PASSWORD,PROFILE_ID) VALUES ($pid,'" . SicEsc($user) . "','" . SicEsc(GenerateNewHash($pass)) . "',4)");
                DBQuery("UPDATE people SET PROFILE='parent',PROFILE_ID=4,EMAIL='" . SicEsc($user) . "' WHERE STAFF_ID=$pid");
                $notes[] = "$who a maintenant accès au Portail ($user).";
            }
        }

        // the contact's address: the student's home address, or another one
        // "same as the student": a copy of the home address, made when the contact has none only if
        // the home address was just entered or changed (an untouched page writes nothing)
        $ca = sfs_contact_addr_row($sid, $type, $pid);
        $other = $p('ADDR_MODE') === 'other';
        $cols = $other ? sfs_read_address(array('C', $pid, 'ADDR'), "Adresse de $who", $errors, $ca) : (sfs_addr_blank($home_cols) || (sfs_addr_blank($ca) && !$home_changed) || (!sfs_addr_blank($ca) && SicSameAddress($ca, $home_cols)) ? null : $home_cols);
        if ($cols !== null) {
            if (!empty($ca) && (int) $ca['PEOPLE_ID'] !== $pid && !empty(sfs_changed_sql($cols, $ca)))
                DBQuery("UPDATE student_address SET PEOPLE_ID=$pid WHERE ID=" . (int) $ca['ID']);
            sfs_write_address($ca, $cols, "STUDENT_ID=$sid,SYEAR=$syear,SCHOOL_ID=$school,TYPE='$type',PEOPLE_ID=$pid");
        }
    }

    // New contact: link a parent already known by the username, or create the person
    if ($new) {
        $pid = $new['person_id'];
        if ($pid) {
            $known = DBGet(DBQuery("SELECT FIRST_NAME,LAST_NAME FROM people WHERE STAFF_ID=" . (int) $pid));
            $known_name = sfs_clean(($known[1]['FIRST_NAME'] ?? '') . ' ' . ($known[1]['LAST_NAME'] ?? ''));
            $has_login = DBGet(DBQuery('SELECT USER_ID FROM login_authentication WHERE PROFILE_ID=4 AND USER_ID=' . (int) $pid));
            $note = 'Nouveau contact : ' . $new['USERNAME'] . ' était déjà inscrit (' . $known_name . '). Cette personne a été reliée à ' . $first . ' telle quelle ; ';
            if (!empty($has_login))
                $note .= 'son mot de passe n\'a pas changé.';
            elseif (sfs_pass_problem($new_pass, $new['USERNAME']) === '') {
                // known, but without a Portail account (for example deleted when the contact was removed)
                DBQuery('INSERT INTO login_authentication (USER_ID,USERNAME,PASSWORD,PROFILE_ID) VALUES (' . (int) $pid . ",'" . SicEsc($new['USERNAME']) . "','" . SicEsc(GenerateNewHash($new_pass)) . "',4)");
                $note .= 'son accès au Portail a été créé.';
            } else
                $note .= 'elle n\'a pas d\'accès au Portail (aucun mot de passe valide n\'a été entré).';
            $notes[] = $note;
        } else {
            $ph = array();
            foreach (array('CELL_PHONE', 'HOME_PHONE', 'WORK_PHONE') as $k)
                $ph[$k] = SicEsc($nf($k));
            DBQuery("INSERT INTO people (CURRENT_SCHOOL_ID,FIRST_NAME,LAST_NAME,EMAIL,CELL_PHONE,HOME_PHONE,WORK_PHONE,PROFILE,PROFILE_ID) VALUES ($school,'" . SicEsc($new['FIRST_NAME']) . "','" . SicEsc($new['LAST_NAME']) . "','" . SicEsc($new['USERNAME']) . "','$ph[CELL_PHONE]','$ph[HOME_PHONE]','$ph[WORK_PHONE]','parent',4)");
            $pid = (int) mysqli_insert_id($connection);
            if ($new['USERNAME'] !== '') {
                if (sfs_username_owner($new['USERNAME'], $pid))
                    $errors[] = 'Nouveau contact : le nom d\'utilisateur ' . $new['USERNAME'] . ' est déjà utilisé; la personne a été ajoutée sans accès au Portail.';
                else {
                    DBQuery("INSERT INTO login_authentication (USER_ID,USERNAME,PASSWORD,PROFILE_ID) VALUES ($pid,'" . SicEsc($new['USERNAME']) . "','" . SicEsc(GenerateNewHash($new_pass)) . "',4)");
                    $notes[] = 'Nouveau contact : ' . $new['FIRST_NAME'] . ' ' . $new['LAST_NAME'] . ' a accès au Portail (' . $new['USERNAME'] . ').';
                }
            }
        }
        DBQuery("INSERT INTO students_join_people (STUDENT_ID,PERSON_ID,EMERGENCY_TYPE,RELATIONSHIP) VALUES ($sid," . (int) $pid . ",'" . $new['TYPE'] . "','" . SicEsc($new['REL']) . "')");
        $cols = $nf('ADDR_MODE') === 'other' ? sfs_read_address(array('NEW', 'ADDR'), 'Adresse du nouveau contact', $errors) : (sfs_addr_blank($home_cols) ? null : $home_cols);
        if ($cols !== null)
            sfs_write_address(array(), $cols, "STUDENT_ID=$sid,SYEAR=$syear,SCHOOL_ID=$school,TYPE='" . $new['TYPE'] . "',PEOPLE_ID=" . (int) $pid);
    }

    mysqli_commit($connection);

    // a file now complete is no longer held to the full rules
    if (empty(SicStudentGaps($sid, true)))
        SicMarkFullRules($sid, false);
    $GLOBALS['SFS_FLASH'] = array('errors' => $errors, 'notes' => $notes);
}

// ======================================================================== Display
// Every block folds when its header is clicked (2026-12-28). Only block 1 (kind child) starts open;
// the browser remembers under $key what was opened or closed for this student
function sfs_card_open($kind, $icon, $title, $sub, $key)
{
    $c = array('child' => array('#1565c0', '#dde9f8'), 'parents' => array('#d35400', '#fbe5d3'), 'birth' => array('#6a1b9a', '#eedff4'), 'emergency' => array('#c62828', '#f7dcdc'), 'chem' => array('#00796b', '#d6eeeb'))[$kind];
    // Every block starts folded, « Dossier » included (user request 2027-01-01); a block opened or
    // closed by hand stays so, for every student, for the rest of the browser session (sessionStorage,
    // see SfsRender()).
    $open = false;
    return '<div class="sfs-card" style="margin:0 0 20px;border:1px solid #c8c8c8;border-radius:3px;background:#fafafa;box-shadow:inset 0 1px 1px rgba(0,0,0,.05)">'
        . '<div class="sfs-head" data-sfs-fold="' . $key . '" role="button" tabindex="0" aria-expanded="' . ($open ? 'true' : 'false') . '" style="background:' . $c[1] . ';color:' . $c[0] . ';border-left:5px solid ' . $c[0] . ';border-bottom:1px solid #d5d5d5;padding:8px 15px 8px 11px;border-radius:3px 3px 0 0;font-size:14px;cursor:pointer">'
        . '<i class="fa ' . ($open ? 'fa-chevron-down' : 'fa-chevron-right') . ' sfs-chevron" style="display:inline-block;width:20px"></i>'
        . '<i class="fa ' . $icon . '"></i> <b>' . $title . '</b>' . ($sub !== '' ? ' <span style="color:#777;font-size:13px">' . $sub . '</span>' : '')
        . '</div><div class="sfs-body" style="padding:12px 15px 5px' . ($open ? '' : ';display:none') . '">';
}

function sfs_card_close()
{
    return '</div></div>';
}

function sfs_field($label, $html, $required = false, $width = 4)
{
    return '<div class="col-md-' . $width . '"><div class="form-group"><label class="control-label">' . $label . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>' . $html . '</div></div>';
}

// Same, with the label on the left like the openSIS fields (block 1), two per row
function sfs_field_h($label, $html, $required = false)
{
    return '<div class="col-lg-6"><div class="form-group"><label class="control-label col-lg-4 text-right">' . $label . ($required ? ' <span class="text-danger">*</span>' : '') . '</label><div class="col-lg-8">' . $html . '</div></div></div>';
}

function sfs_static($v)
{
    return '<p class="form-control-static">' . ((string) $v !== '' ? nl2br(sfs_h($v)) : '<span class="text-muted">—</span>') . '</p>';
}

function sfs_input($name, $value, $ro, $extra = '')
{
    if ($ro)
        return sfs_static($value);
    return '<input class="form-control" name="' . $name . '" value="' . sfs_h($value) . '" ' . $extra . '>';
}

function sfs_select($name, $options, $value, $ro, $extra = '')
{
    if ($ro)
        return sfs_static($options[$value] ?? $value);
    $h = '<select class="form-control" name="' . $name . '" ' . $extra . '><option value="">-- Choisir --</option>';
    if ((string) $value !== '' && !isset($options[$value]) && $value !== '---')
        $options = array($value => $value) + $options; // keep a value on file that is not in the list
    foreach ($options as $k => $v)
        $h .= '<option value="' . sfs_h($k) . '"' . ((string) $k === (string) $value ? ' selected' : '') . '>' . sfs_h($v) . '</option>';
    return $h . '</select>';
}

// Street / apartment / city / province / postal code. A province on file that is not in the list
// (an address abroad) stays as an extra choice and is kept (STATE_KEEP).
function sfs_address_fields($base, $a, $ro, $required = true, $horizontal = false)
{
    $prov = SicProvinces();
    $state = (string) ($a['STATE'] ?? '');
    $code = SicProvinceCode($state);
    $state_opts = $prov;
    $keep = '';
    if ($state !== '' && $code === '') {
        $state_opts = array($state => $state . ' (hors Canada)') + $prov;
        $keep = '<input type="hidden" name="' . $base . '[STATE_KEEP]" value="1">';
    }
    $f = array(
        array('Adresse (numéro et rue)', sfs_input($base . '[STREET]', $a['STREET_ADDRESS_1'] ?? '', $ro, 'maxlength="200"'), $required, 8),
        array('Appartement', sfs_input($base . '[STREET2]', $a['STREET_ADDRESS_2'] ?? '', $ro, 'maxlength="50"'), false, 4),
        array('Ville', sfs_input($base . '[CITY]', $a['CITY'] ?? '', $ro, 'maxlength="100"'), $required, 5),
        array('Province', ($ro ? sfs_static($code !== '' ? $prov[$code] : $state) : sfs_select($base . '[STATE]', $state_opts, $code !== '' ? $code : ($state !== '' ? $state : (sfs_addr_blank($a) ? 'QC' : '')), false) . $keep), $required, 4),
        array('Code postal', sfs_input($base . '[ZIP]', $a['ZIPCODE'] ?? '', $ro, 'maxlength="7" placeholder="A1A 1A1"'), $required, 3),
    );
    $h = '<div class="row">';
    foreach ($f as $i => $x) {
        if ($horizontal ? ($i == 2 || $i == 4) : $i == 2)
            $h .= '</div><div class="row">';
        $h .= $horizontal ? sfs_field_h($x[0], $x[1], $x[2]) : sfs_field($x[0], $x[1], $x[2], $x[3]);
    }
    return $h . '</div>';
}

// "Same as X" / "Autre adresse" radio, the fields shown only for "Autre adresse"
function sfs_address_choice($mode_name, $base, $label_same, $on_file, $same_as, $ro)
{
    $mode = (sfs_addr_blank($on_file) || SicSameAddress($on_file, $same_as)) ? 'same' : 'other';
    if ($ro)
        return $mode == 'same' ? '<p class="form-control-static">' . sfs_h($label_same) . '</p>' : sfs_address_fields($base, $on_file, true, false);
    $box = 'sfs_box_' . substr(md5($base), 0, 10);
    $h = '<div class="form-group" style="margin-bottom:8px">';
    $h .= '<label class="radio-inline"><input type="radio" name="' . $mode_name . '" value="same" onclick="sfs_toggle(\'' . $box . '\', false)"' . ($mode == 'same' ? ' checked' : '') . '> ' . sfs_h($label_same) . '</label> ';
    $h .= '<label class="radio-inline"><input type="radio" name="' . $mode_name . '" value="other" onclick="sfs_toggle(\'' . $box . '\', true)"' . ($mode == 'other' ? ' checked' : '') . '> Autre adresse</label>';
    $h .= '</div><div id="' . $box . '" style="' . ($mode == 'other' ? '' : 'display:none') . '">';
    $h .= sfs_address_fields($base, $mode == 'other' ? $on_file : array(), false, false);
    return $h . '</div>';
}

function sfs_type_label($t)
{
    return array('Primary' => 'Tuteur primaire', 'Secondary' => 'Tuteur secondaire', 'Other' => 'Autre contact')[$t] ?? $t;
}

// The fields of one contact (existing: sfs[C][pid]; new: sfs[NEW])
function sfs_contact_fields($base, $c, $ro, $is_new, $home)
{
    $rel = SicRelationshipOptions();
    $types = array('Primary' => 'Tuteur primaire', 'Secondary' => 'Tuteur secondaire');
    if (($c['TYPE'] ?? '') === 'Other')
        $types['Other'] = 'Autre contact'; // already on file
    $tel = 'type="tel" maxlength="30" placeholder="819-555-1234"';
    $h = '<div class="row">';
    $h .= sfs_field('Type de contact', sfs_select($base . '[TYPE]', $types, $c['TYPE'] ?? '', $ro), true, 3);
    $h .= sfs_field('Lien avec l\'étudiant', sfs_select($base . '[REL]', $rel, $c['RELATIONSHIP'] ?? '', $ro), true, 3);
    $h .= sfs_field('Prénom', sfs_input($base . '[FIRST_NAME]', $c['FIRST_NAME'] ?? '', $ro, 'maxlength="100"'), true, 3);
    $h .= sfs_field('Nom', sfs_input($base . '[LAST_NAME]', $c['LAST_NAME'] ?? '', $ro, 'maxlength="100"'), true, 3);
    $h .= '</div><div class="row">';
    $h .= sfs_field('Cellulaire', sfs_input($base . '[CELL_PHONE]', $c['CELL_PHONE'] ?? '', $ro, $tel), false, 4);
    $h .= sfs_field('Téléphone fixe', sfs_input($base . '[HOME_PHONE]', $c['HOME_PHONE'] ?? '', $ro, $tel), false, 4);
    $h .= sfs_field('Téléphone au travail', sfs_input($base . '[WORK_PHONE]', $c['WORK_PHONE'] ?? '', $ro, $tel), false, 4);
    $h .= '</div>';

    // Portail access
    $box = 'sfs_box_' . substr(md5($base . 'portal'), 0, 10);
    if ($is_new) {
        $h .= '<div class="row">';
        $h .= sfs_field('Accès au Portail : nom d\'utilisateur', '<input type="email" class="form-control" name="' . $base . '[USERNAME]" maxlength="100" placeholder="parent@exemple.com" autocomplete="off" data-sfs-user="0">', false, 6);
        $h .= sfs_field('Mot de passe <small class="text-muted">(8 caractères ou plus)</small>', '<input type="password" class="form-control" name="' . $base . '[PASSWORD]" autocomplete="new-password" minlength="8" data-sfs-pass="1">', false, 6);
        $h .= '</div><p class="help-block" style="margin-top:-8px">Laisser vide si cette personne n\'a pas besoin du Portail. Si ce nom d\'utilisateur est déjà celui d\'un parent inscrit (par exemple pour un frère ou une sœur), ce parent est relié tel quel : le nom, les téléphones et le mot de passe entrés ici sont alors ignorés.</p>';
    } elseif ((int) ($c['HAS_LOGIN'] ?? 0) > 0) {
        $last = trim((string) $c['LAST_LOGIN']) !== '' ? 'dernière connexion le ' . sfs_h(substr($c['LAST_LOGIN'], 0, 10)) : 'jamais connecté';
        $h .= '<div class="row">';
        $h .= sfs_field('Accès au Portail : nom d\'utilisateur <small class="text-muted">(' . $last . ')</small>', sfs_input($base . '[USERNAME]', $c['USERNAME'] ?? '', $ro, 'type="email" maxlength="100" data-sfs-login="1" data-sfs-user="' . (int) ($c['PERSON_ID'] ?? 0) . '"'), false, 6);
        if (!$ro)
            $h .= sfs_field('Nouveau mot de passe <small class="text-muted">(laisser vide pour ne pas le changer)</small>', '<input type="password" class="form-control" name="' . $base . '[PASSWORD]" autocomplete="new-password" minlength="8" data-sfs-pass="1">', false, 6);
        $h .= '</div>';
    } elseif (!$ro) {
        $h .= '<div class="checkbox" style="margin-top:0"><label><input type="checkbox" name="' . $base . '[PORTAL]" value="Y" onclick="sfs_toggle(\'' . $box . '\', this.checked)"> Donner accès au Portail</label></div>';
        $h .= '<div id="' . $box . '" style="display:none"><div class="row">';
        $h .= sfs_field('Nom d\'utilisateur', '<input type="email" class="form-control" name="' . $base . '[USERNAME]" maxlength="100" value="' . sfs_h($c['EMAIL'] ?? '') . '" data-sfs-user="' . (int) ($c['PERSON_ID'] ?? 0) . '">', true, 6);
        $h .= sfs_field('Mot de passe <small class="text-muted">(8 caractères ou plus)</small>', '<input type="password" class="form-control" name="' . $base . '[PASSWORD]" autocomplete="new-password" minlength="8" data-sfs-pass="1">', true, 6);
        $h .= '</div></div>';
    } else
        $h .= '<p class="text-muted">Pas d\'accès au Portail.</p>';

    // Address
    $h .= '<label class="control-label">Adresse</label>';
    $h .= sfs_address_choice($base . '[ADDR_MODE]', $base . '[ADDR]', 'Même adresse que l\'étudiant', $is_new ? array() : ($c['ADDR'] ?? array()), $home, $ro);
    return $h;
}

// Result of the last save and what is missing: shown at the top of the tab, above the
// identification section, so they are seen after « Enregistrer »
function SfsRenderMessages($student_id)
{
    $sid = (int) $student_id;
    if ($sid <= 0)
        return;
    $flash = $GLOBALS['SFS_FLASH'];
    if (is_array($flash)) {
        if (!empty($flash['errors'])) {
            echo '<div class="alert alert-danger"><b>Ces valeurs n\'ont pas été enregistrées, veuillez les corriger :</b><ul>';
            foreach ($flash['errors'] as $e)
                echo '<li>' . sfs_h($e) . '</li>';
            echo '</ul>Le reste a été enregistré.</div>';
        } else
            echo '<div class="alert alert-success">Le dossier a été enregistré.</div>';
        foreach ($flash['notes'] as $n)
            echo '<div class="alert alert-info">' . sfs_h($n) . '</div>';
    }

    // A parent sees what the completion page would ask (the new-student rules, health included) and a
    // « Compléter le dossier » button: from then on the file must be completed (SicParentGate()).
    $parent = User('PROFILE') == 'parent';
    $gaps = SicStudentGaps($sid, true, $parent ? true : null);
    if (!empty($gaps)) {
        echo '<div class="alert alert-warning"><b>Dossier incomplet.</b> Il manque : ' . sfs_h(implode(', ', array_unique($gaps))) . '.';
        if ($parent)
            echo '<div style="margin-top:10px"><a href="javascript:void(0)" onclick="check_content(\'Ajax.php?modname=miscellaneous/Portal.php&sic_optin=' . $sid . '\');" class="btn btn-warning btn-sm">'
                . '<i class="fa fa-pencil-square-o"></i> Compléter le dossier</a>'
                . ' <small style="margin-left:8px">Une fois commencé, toutes les informations devront être remplies avant de continuer sur le Portail.</small></div>';
        elseif (!empty(SicStudentGaps($sid)))
            echo '<br><small>Les parents/tuteurs seront invités à compléter le dossier à leur prochaine connexion au Portail.</small>';
        echo '</div>';
    }

}

// Opens block 1; GeneralInfoInc.php prints the openSIS identification fields in it, then calls
// SfsRender(), which adds our fields and closes it
function SfsOpenDossier($student_id)
{
    $stu = DBGet(DBQuery('SELECT FIRST_NAME,LAST_NAME FROM students WHERE STUDENT_ID=' . (int) $student_id));
    $name = trim(($stu[1]['FIRST_NAME'] ?? '') . ' ' . ($stu[1]['LAST_NAME'] ?? ''));
    echo sfs_card_open('child', 'fa-user', 'Dossier ' . (preg_match('/^[AEIOUYÀÂÄÉÈÊËÎÏÔÖÙÛÜ]/u', mb_strtoupper($name)) ? 'd\'' : 'de ') . sfs_h($name), '', 'dossier');
}

// $portal_html: the openSIS fields for the student's Portail access, shown at the end of block 1
function SfsRender($student_id, $portal_html = '')
{
    $sid = (int) $student_id;
    if ($sid <= 0)
        return;
    $ro = !AllowEdit();
    $stu = DBGet(DBQuery("SELECT * FROM students WHERE STUDENT_ID=$sid"));
    if (empty($stu))
        return;
    $stu = $stu[1];
    $first = $stu['FIRST_NAME'];
    $de = function ($name) { return preg_match('/^[AEIOUYÀÂÄÉÈÊËÎÏÔÖÙÛÜ]/u', mb_strtoupper(trim((string) $name))) ? 'd\'' . $name : 'de ' . $name; };
    $prov = SicProvinces();
    $home = sfs_home_row($sid);
    $contacts = SfsContacts($sid);
    foreach ($contacts as $pid => $c)
        $contacts[$pid]['ADDR'] = sfs_contact_addr_row($sid, $c['TYPE'], $pid);

    echo '<style>.sfs .form-group{margin-left:0;margin-right:0}.sfs .control-label{text-align:left!important;padding-top:0!important;margin-bottom:4px}.sfs h6{margin-top:15px}'
        // lines closer together (user request, 2026-12-28)
        . '.sfs-card .form-group{margin-bottom:4px}.sfs-card .form-control,.sfs-card .form-control-static{height:30px;min-height:30px;padding-top:4px;padding-bottom:4px}'
        . '.sfs .sfs-card .form-group{margin-bottom:10px}.sfs .sfs-card .control-label{display:block;margin:0!important;padding:0!important;line-height:1.3;min-height:0}.sfs .sfs-card .checkbox{margin-top:4px;margin-bottom:6px}'
        . '@media print{.sfs-card .sfs-body{display:block!important}}'
        . '.sfs-card textarea.form-control{height:auto}.sfs-card .form-horizontal .control-label{padding-top:5px;line-height:1.25}'
        . '.sfs-card h5.pt-20{padding-top:4px!important;margin-top:8px;margin-bottom:4px}.sfs-card .help-block{margin-top:2px!important;margin-bottom:6px}</style>';

    // ---------------------------------------------------------------- 1. Dossier (already open)
    echo '<input type="hidden" name="sfs[PRESENT]" value="1">';
    // same width and label position as the openSIS fields above
    echo '<div class="row"><div class="col-md-10"><div class="form-horizontal">';
    echo '<div class="row">';
    echo sfs_field_h('Sexe', sfs_select('sfs[GENDER]', array('Female' => 'Féminin', 'Male' => 'Masculin'), $stu['GENDER'], $ro), true);
    echo sfs_field_h('Code permanent', sfs_input('sfs[CODE]', $stu['ALT_ID'], $ro, 'maxlength="14" placeholder="ABCD12345678" style="text-transform:uppercase"'), true);
    echo '</div><div class="row">';
    echo sfs_field_h('Numéro d\'assurance maladie', sfs_input('sfs[RAMQ]', $stu['CUSTOM_' . SIC_RAMQ_FIELD], $ro, 'maxlength="16" placeholder="ABCD 1234 5678" style="text-transform:uppercase"'), true);
    echo sfs_field_h('Expiration de la carte', sfs_input('sfs[RAMQ_EXP]', $stu['CUSTOM_' . SIC_RAMQ_EXPIRY_FIELD], $ro, 'maxlength="7" inputmode="numeric" oninput="var d=this.value.replace(/\\D/g,\'\').slice(0,6);this.value=d.length>4?d.slice(0,4)+\'-\'+d.slice(4):d;" placeholder="AAAA-MM"'), true);
    echo '</div><div class="row">';
    echo sfs_field_h('École précédente', sfs_input('sfs[PREV_SCHOOL]', $stu['CUSTOM_' . SIC_PREV_SCHOOL_FIELD], $ro, 'maxlength="255" placeholder="Nom de l\'école et ville, ou « Aucune »"'), SicNewStudentRules($sid));
    echo '</div>';

    echo '<h5 class="pt-20 text-primary">Adresse du domicile</h5>';
    echo sfs_address_fields('sfs[HOME]', $home, $ro, true, true);
    echo '</div>' . $portal_html . '</div></div>';
    echo sfs_card_close();
    echo '<div class="sfs">';

    // ---------------------------------------------------------------- 3. Emergency contact
    // Same fields as the « Contact urgence » tab (2026-12-28); printed right after Tuteur 2, before any
    // « Autre contact » (user request 2027-01-01)
    ob_start();
    $em = array();
    foreach (SicEmergencyFields() as $k => $id)
        $em[$k] = $stu['CUSTOM_' . $id] ?? '';
    $tel = 'type="tel" maxlength="30" placeholder="819-555-1234"';
    echo sfs_card_open('emergency', 'fa-ambulance', 'Contact d\'urgence', '(autre que les tuteurs)', 'emergency');
    echo '<div class="row">';
    echo sfs_field('Nom', sfs_input('sfs[URG_NOM]', $em['NOM'], $ro, 'maxlength="255" placeholder="Prénom et nom"'), true, 6);
    echo sfs_field('Lien avec l\'étudiant', sfs_input('sfs[URG_LIEN]', $em['LIEN'], $ro, 'maxlength="255" list="sfs_liens" placeholder="ex. grand-mère"'), true, 6);
    echo '</div><div class="row">';
    echo sfs_field('Cellulaire', sfs_input('sfs[URG_CELL]', $em['CELL'], $ro, $tel), false, 4);
    echo sfs_field('Téléphone fixe', sfs_input('sfs[URG_MAISON]', $em['MAISON'], $ro, $tel), false, 4);
    echo sfs_field('Téléphone au travail', sfs_input('sfs[URG_TRAVAIL]', $em['TRAVAIL'], $ro, $tel), false, 4);
    echo '</div>';
    if (!$ro)
        echo '<p class="help-block">Au moins un numéro de téléphone.</p>';
    echo sfs_card_close();
    $emergency_html = ob_get_clean();

    // ---------------------------------------------------------------- 2. Tutors
    // One block each (2026-12-28): Tuteur 1 = Primary, Tuteur 2 = Secondary; an empty one offers to add
    // the person. A contact of type Other already on file gets a block after them.
    $by_type = array('Primary' => array(), 'Secondary' => array(), 'Other' => array());
    foreach ($contacts as $pid => $c)
        $by_type[isset($by_type[$c['TYPE']]) ? $c['TYPE'] : 'Other'][$pid] = $c;
    $can_add = !$ro; // the form for a new contact exists once: in the first empty block
    foreach (array('Primary' => 'Tuteur 1', 'Secondary' => 'Tuteur 2', 'Other' => 'Autre contact') as $type => $title) {
        if ($type == 'Other')
            echo $emergency_html;
        foreach ($by_type[$type] as $pid => $c) {
            $others = sfs_other_children($pid, $sid);
            echo sfs_card_open('parents', 'fa-user', $title . ' : ' . sfs_h(sfs_clean($c['FIRST_NAME'] . ' ' . $c['LAST_NAME'])), '', strtolower($type));
            if (!empty($others))
                echo '<p class="help-block">Aussi contact de ' . sfs_h(implode(', ', $others)) . ' : les changements de nom, de téléphone et de Portail valent aussi pour eux.</p>';
            echo sfs_contact_fields('sfs[C][' . (int) $pid . ']', $c, $ro, false, $home);
            if (!$ro)
                echo '<div class="checkbox"><label class="text-danger"><input type="checkbox" name="sfs[C][' . (int) $pid . '][REMOVE]" value="Y" onclick="sfs_toggle(\'sfs_del_' . (int) $pid . '\', this.checked)"> Retirer ce contact du dossier ' . sfs_h($de($first)) . '</label></div>'
                    . ((int) ($c['HAS_LOGIN'] ?? 0) == 0 ? '' : '<div id="sfs_del_' . (int) $pid . '" style="display:none;margin-left:28px">' . (empty($others)
                        ? '<div class="checkbox"><label class="text-danger"><input type="checkbox" name="sfs[C][' . (int) $pid . '][DEL_LOGIN]" value="Y"> Supprimer aussi son compte du Portail (définitif)</label></div>'
                        : '<p class="help-block">Son compte du Portail sera conservé : cette personne est aussi un contact de ' . sfs_h(implode(', ', $others)) . '.</p>') . '</div>')
                    . ($type != 'Other' ? '<p class="help-block">Pour le remplacer, retirez-le, enregistrez, puis ajoutez la nouvelle personne.</p>' : '');
            if ($type == 'Primary')
                echo '<p class="help-block">Cellulaire, fixe ou au travail : au moins un numéro pour l\'un des tuteurs.</p>';
            echo sfs_card_close();
        }
        if (!empty($by_type[$type]) || $type == 'Other')
            continue;
        echo sfs_card_open('parents', 'fa-user', $title, '', strtolower($type));
        echo '<p class="' . ($type == 'Primary' ? 'text-danger' : 'text-muted') . '">' . ($type == 'Primary' ? 'Aucun tuteur 1 : il est obligatoire.' : 'Aucun tuteur 2.') . (!$ro && !$can_add ? ' Ajoutez d\'abord le tuteur 1.' : '') . '</p>';
        if ($can_add) {
            $can_add = false;
            echo '<div style="margin:5px 0 10px"><a href="javascript:void(0)" class="btn btn-default btn-sm" onclick="sfs_toggle(\'sfs_new\', true); $(this).hide();"><i class="fa fa-plus"></i> Ajouter le ' . mb_strtolower($title) . '</a></div>';
            echo '<div id="sfs_new" style="display:none">';
            echo sfs_contact_fields('sfs[NEW]', array('TYPE' => $type), false, true, $home);
            echo '</div>';
        }
        echo sfs_card_close();
    }

    // ---------------------------------------------------------------- 4. Father and mother
    echo sfs_card_open('birth', 'fa-users', 'Renseignements sur le père et la mère', '', 'birth');
    foreach (SicBirthParentFields() as $key => $who) {
        $pays = (string) $stu['CUSTOM_' . $who['PAYS']];
        $pv = (string) $stu['CUSTOM_' . $who['PROV']];
        $is_ca = SicIsCanada($pays);
        $d = $who['LABEL'] == 'père' ? 'du père' : 'de la mère';
        $box = 'sfs_pm_' . $key;
        echo '<div class="row">';
        echo sfs_field('Nom ' . $d, sfs_input('sfs[' . $key . '_NOM]', $stu['CUSTOM_' . $who['NAME']], $ro, 'maxlength="255" placeholder="Prénom et nom"'), true, 4);
        echo sfs_field('Pays de naissance ' . $d, sfs_input('sfs[' . $key . '_PAYS]', $pays, $ro, 'list="sfs_pays" maxlength="100" placeholder="ex. Canada" oninput="sfs_pays(this, \'' . $box . '\')"'), true, 4);
        if ($ro)
            echo sfs_field($is_ca ? 'Province de naissance' : 'Région ou ville de naissance', sfs_static($is_ca && SicProvinceCode($pv) !== '' ? $prov[SicProvinceCode($pv)] : $pv), true, 4);
        else {
            echo '<div id="' . $box . '_ca"' . ($is_ca ? '' : ' style="display:none"') . '>' . sfs_field('Province de naissance', sfs_select('sfs[' . $key . '_PROV]', $prov, $is_ca ? (SicProvinceCode($pv) !== '' ? SicProvinceCode($pv) : sfs_clean($pv)) : '', false), true, 4) . '</div>';
            echo '<div id="' . $box . '_other"' . ($is_ca ? ' style="display:none"' : '') . '>' . sfs_field('Région ou ville de naissance', sfs_input('sfs[' . $key . '_REGION]', $is_ca ? '' : $pv, false, 'maxlength="255"'), true, 4) . '</div>';
        }
        echo '</div>';
    }
    echo sfs_card_close();

    echo '<datalist id="sfs_liens">';
    foreach (SicEmergencyRelations() as $lien_opt)
        echo '<option value="' . sfs_h($lien_opt) . '">';
    echo '</datalist>';
    echo '<datalist id="sfs_pays">';
    foreach (SicCountries() as $pays_opt)
        echo '<option value="' . sfs_h($pays_opt) . '">';
    echo '</datalist>';
    echo '</div>';
    // Cheminement scolaire / préscolaire: own block, the last one (user requests 2026-12-29, 2027-01-01)
    echo SfsChemHtml($sid, $stu);
    ?>
<script>
window.sfs_toggle = function (id, on) { $('#' + id).toggle(!!on); };
window.sfs_pays = function (input, box) {
    var ca = $.trim(input.value).toLowerCase() === 'canada';
    $('#' + box + '_ca').toggle(ca);
    $('#' + box + '_other').toggle(!ca);
};

// Blocks that fold when their header is clicked. Folded fields are still sent and saved.
(function () {
    function fold(head, closed) {
        $(head).attr('aria-expanded', closed ? 'false' : 'true').next('.sfs-body').toggle(!closed);
        $(head).find('.sfs-chevron').toggleClass('fa-chevron-down', !closed).toggleClass('fa-chevron-right', closed);
    }
    // One state per block for every student (user request 2027-01-01): a block opened on one student
    // stays open on the next and previous ones
    function key(head) { return 'sfs_bloc_' + $(head).data('sfs-fold'); }
    $('[data-sfs-fold]').each(function () {
        try {
            var kept = sessionStorage.getItem(key(this)); // 1 = closed, 0 = open, null = as sent by the server
            if (kept !== null) fold(this, kept === '1');
        } catch (e) {}
    });
    $(document).off('.sfsfold').on('click.sfsfold keydown.sfsfold', '[data-sfs-fold]', function (e) {
        if (e.type === 'keydown' && e.which !== 13 && e.which !== 32) return;
        e.preventDefault();
        var closed = $(this).attr('aria-expanded') === 'true';
        fold(this, closed);
        try { sessionStorage.setItem(key(this), closed ? '1' : '0'); } catch (e2) {}
    });
})();

// Live check of the tutors' usernames and passwords: a message under the box while filling it.
// It does not block « Enregistrer »: SfsSave() refuses a wrong value and saves the rest.
(function () {
    var color = {ok: '#2e7d32', link: '#1565c0', known: '#1565c0', warn: '#b26a00', error: '#c62828'};
    function say(input, state, text) {
        var m = $(input).next('.sfs-msg');
        if (!m.length) m = $('<div class="sfs-msg" role="status" style="font-size:12px;margin-top:3px"></div>').insertAfter(input);
        m.css('color', color[state] || '').text(text || '');
        $(input).css('border-color', state === 'error' ? color.error : '').data('state', state || '');
    }
    function partner(input, what) {
        return $('[name="' + input.name.replace(/\[(USERNAME|PASSWORD)\]$/, '[' + what + ']') + '"]');
    }
    function check_pass(input) {
        var v = input.value, user = partner(input, 'USERNAME'), u = $.trim(user.val() || '').toLowerCase(), state = user.data('state');
        if (state === 'link') return say(input, '', '');
        if (v === '') {
            // needed only to create an account
            var need = u !== '' && !user.data('sfs-login') && state !== 'known' && state !== 'error';
            return say(input, need ? 'error' : '', need ? 'Mot de passe obligatoire pour créer le compte.' : '');
        }
        if (Array.from(v).length < 8) return say(input, 'error', 'Au moins 8 caractères (' + Array.from(v).length + ' pour le moment).');
        if (v !== $.trim(v)) return say(input, 'error', 'Pas d\'espace au début ni à la fin.');
        if (v.toLowerCase() === u) return say(input, 'error', 'Doit être différent du nom d\'utilisateur.');
        say(input, 'ok', 'Mot de passe valide.');
    }
    function check_user(input) {
        var u = $.trim(input.value).toLowerCase(), pass = partner(input, 'PASSWORD')[0], twin = false;
        var done = function (state, text) {
            say(input, state, text);
            if (pass) check_pass(pass);
        };
        if (u === '') return done($(input).data('sfs-login') ? 'error' : '', $(input).data('sfs-login') ? 'Le nom d\'utilisateur ne peut pas être vide.' : '');
        if ($(input).data('sfs-login') && u === $.trim(input.defaultValue).toLowerCase()) return done('', '');
        // the other boxes on the page, except in a form that was not opened (a folded block still counts)
        $('[data-sfs-user]').not(input).filter(function () {
            return !$(this).closest('#sfs_new, [id^="sfs_box_"]').filter(function () { return this.style.display === 'none'; }).length;
        }).each(function () { twin = twin || $.trim(this.value).toLowerCase() === u; });
        if (twin) return done('error', 'Déjà entré pour l\'autre tuteur sur cette page.');
        $.post('CheckPortalUser.php', {username: u, person_id: $(input).data('sfs-user')}, null, 'json').done(function (r) {
            if ($.trim(input.value).toLowerCase() === u && r && r.state) done(r.state, r.text);
        });
    }
    $(document).off('.sfschk')
        .on('change.sfschk', '[data-sfs-user]', function () { check_user(this); })
        .on('input.sfschk', '[data-sfs-user]', function () { say(this, '', ''); })
        .on('input.sfschk change.sfschk', '[data-sfs-pass]', function () { check_pass(this); });
})();
</script>
<?php
}
