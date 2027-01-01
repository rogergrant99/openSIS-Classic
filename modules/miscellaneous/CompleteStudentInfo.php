<?php
// "Compléter le dossier" page for parents (2026-12-25).
//
// A parent whose child's file is incomplete is sent here at sign-in (SicParentGate() in
// functions/StudentInfoCompletionFnc.php) and cannot reach the rest of the Portail until every
// field is filled. Rules for "complete" are in SicStudentGaps().
//
// A summary at the top lists all the parent's children and what is missing for each. Then four
// blocks (2026-12-28, order chosen by the user):
//   1. Dossier: one per child with something to fill (identity, health insurance, previous school,
//      language, home address, required custom fields). With several children, or a second tutor,
//      the family address is entered once, in the first child's block.
//   2. Tuteurs: each contact person (name, phones), entered once for all brothers and sisters, with
//      the relationship to each child and the second tutor's address.
//   3. Father and mother (birth information), per child.
//   4. Emergency contact, per child.
// A child missing only a tutor's phone or name has nothing in blocks 1, 3 and 4: its line in the
// summary points to block 2.

include('../../RedirectModulesInc.php');
include_once('lang/language.php');

if (User('PROFILE') != 'parent') {
    echo '<div class="alert alert-danger">Cette page est réservée aux parents/tuteurs.</div>';
    return;
}

$sic_parent = (int) UserID();
$sic_syear = (int) UserSyear();
$sic_rel = SicRelationshipOptions();
$sic_provinces = SicProvinces();
$sic_ethnicities = SicEthnicities();
$sic_languages = SicLanguages();

// One card per block (2026-12-27; same look as « Santé et allergies » since 2026-12-29): white card,
// header tinted with the block's color, its step number, the block's sub-sections as small titles.
// The children's « Dossier » blocks share the same number. Colors and styles: sic_page_css().
$sic_steps = array();
/** Cards at the top of the form: each child and what is still missing. */
function sic_kids_html($children, $students)
{
    $h = '<div class="sic-kids">';
    foreach ($children as $sid => $ch) {
        $h .= '<div class="sic-kid"><span class="fa-stack"><i class="fa fa-circle fa-stack-2x" style="color:#eceff1"></i><i class="fa fa-user fa-stack-1x"></i></span><div>';
        $h .= '<div class="sic-kid-name">' . sic_h($ch['FIRST_NAME'] . ' ' . $ch['LAST_NAME']) . '</div>'
            . ($ch['GRADE'] !== null && $ch['GRADE'] !== '' ? '<div class="sic-kid-grade">' . sic_h($ch['GRADE']) . '</div>' : '');
        if (empty($ch['GAPS']))
            $h .= '<span class="sic-tag ok"><i class="fa fa-check"></i> Complet</span>';
        else {
            $h .= '<span class="sic-tag todo"><i class="fa fa-pencil"></i> À compléter</span>';
            $h .= '<div class="sic-kid-gaps">' . sic_h(ucfirst(implode(', ', array_unique(array_map('sic_gap_text', $ch['GAPS']))))) . '.<br><span class="text-muted">'
                . (!empty($students[$sid]['CONTACT_ONLY']) ? 'Voir l\'étape « Tuteurs » plus bas.' : 'Voir les étapes plus bas.') . '</span></div>';
        }
        $h .= '</div></div>';
    }
    return $h . '</div>';
}

function sic_card_open($kind, $icon, $title, $sub = '')
{
    global $sic_steps;
    if (!isset($sic_steps[$kind]))
        $sic_steps[$kind] = count($sic_steps) + 1;
    return '<div class="sic-card sic-k-' . $kind . '"><div class="sic-card-h">'
        . '<span class="sic-step">Étape ' . $sic_steps[$kind] . '</span>'
        . '<i class="fa ' . $icon . '"></i> <b>' . $title . '</b>' . ($sub !== '' ? ' <span class="sic-sub">' . $sub . '</span>' : '')
        . '</div><div class="sic-card-b">';
}

// The page's styles, scoped to .sicp
function sic_page_css()
{
    return '<style>'
        . '.sicp{max-width:1100px}'
        . '.sicp .sic-k-child{--c:#1565c0;--t:#eef4fc}.sicp .sic-k-parents{--c:#d35400;--t:#fdf1e7}.sicp .sic-k-birth{--c:#6a1b9a;--t:#f5ecf8}'
        . '.sicp .sic-k-emergency{--c:#c62828;--t:#fcecec}.sicp .sic-k-health{--c:#00796b;--t:#eef6f5}'
        . '.sicp .sic-intro{background:#f7fafc;border:1px solid #e1e8ee;border-left:4px solid #1565c0;border-radius:4px;padding:12px 16px;margin-bottom:18px;font-size:14px}'
        . '.sicp .sic-kids{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:20px}'
        . '.sicp .sic-kid{flex:1 1 300px;background:#fff;border:1px solid #e1e5e8;border-radius:6px;padding:10px 14px;display:flex;gap:12px;align-items:flex-start}'
        . '.sicp .sic-kid .fa-stack{color:#90a4ae}.sicp .sic-kid-name{font-weight:bold;font-size:14px}.sicp .sic-kid-grade{color:#888;font-size:12px}'
        . '.sicp .sic-tag{display:inline-block;border-radius:12px;padding:2px 10px;font-size:12px;font-weight:bold;margin:4px 0 3px}'
        . '.sicp .sic-tag.ok{background:#e8f5e9;color:#2e7d32}.sicp .sic-tag.todo{background:#fff3e0;color:#e65100}'
        . '.sicp .sic-kid-gaps{font-size:12px;color:#555}'
        . '.sicp .sic-card{background:#fff;border:1px solid #dfe3e6;border-radius:6px;margin:0 0 22px;box-shadow:0 1px 2px rgba(0,0,0,.05);overflow:hidden}'
        . '.sicp .sic-card-h{background:var(--t);color:var(--c);border-bottom:1px solid #e3e7ea;border-left:5px solid var(--c);padding:11px 16px;font-size:15px}'
        . '.sicp .sic-card-h i{margin:0 4px 0 2px}'
        . '.sicp .sic-step{display:inline-block;background:var(--c);color:#fff;border-radius:12px;padding:1px 10px;margin-right:8px;font-size:12px;font-weight:bold}'
        . '.sicp .sic-sub{color:#777;font-size:13px}'
        . '.sicp .sic-card-b{padding:14px 18px 6px}'
        . '.sicp .sic-card-b>p.text-muted:first-child{margin-bottom:14px}'
        . '.sicp .sic-card h6.text-primary{color:var(--c)!important;font-size:12px;font-weight:bold;text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid #eceff1;padding-bottom:5px;margin:18px 0 12px}'
        . '.sicp .sic-card h6.text-primary small{text-transform:none;letter-spacing:0;font-weight:normal}'
        . '.sicp .sic-card .control-label{font-weight:600;color:#444;margin-bottom:4px}'
        . '.sicp .sic-card .form-control{border-radius:4px;border-color:#cfd6db}'
        . '.sicp .sic-card .form-control:focus{border-color:var(--c);box-shadow:0 0 0 2px var(--t)}'
        . '.sicp .sic-card .help-block{font-size:12px;color:#888;margin-top:3px}'
        . '.sicp .sic-choice{display:inline-block;margin:2px 6px 6px 0;font-weight:normal;cursor:pointer;position:relative;padding:0}'
        . '.sicp .sic-choice input{position:absolute;opacity:0;width:1px;height:1px;margin:0;left:0;top:0}'
        . '.sicp .sic-choice span{display:inline-block;padding:4px 14px;border:1px solid #cfd6db;border-radius:15px;background:#fff;color:#555;font-size:13px;line-height:1.4}'
        . '.sicp .sic-choice:hover span{border-color:var(--c)}'
        . '.sicp .sic-choice input:focus+span{box-shadow:0 0 0 2px var(--t)}'
        . '.sicp .sic-choice input:checked+span{border-color:var(--c);background:var(--t);color:var(--c);font-weight:bold}'
        . '.sicp .sic-card .sich-sec{border-color:#e3e7ea}'
        . '.sicp .sic-req{font-size:18px;font-weight:bold;line-height:0;vertical-align:-3px;margin-left:1px}'
        . '.sicp .sic-missing>.control-label{color:#c62828}'
        . '.sicp .form-group.sic-missing .form-control,.sicp .form-control.sic-missing{border-color:#e53935!important;background:#fff5f5}'
        . '.sicp .sich-q.sic-missing{background:#fff5f5;box-shadow:inset 3px 0 0 #e53935}'
        . '.sicp .sich-q.sic-missing .sich-opt span{border-color:#e57373}'
        . '.sicp .help-block.sic-missing-note,.sicp .sic-bad .help-block{color:#c62828}'
        . '.sicp .sic-bad>.control-label{color:#c62828}'
        . '.sicp .sic-left{color:#c62828;font-weight:bold;font-size:13px}'
        . '.sicp .sic-left.done{color:#2e7d32}'
        . '.sicp .sic-status{font-size:12px;color:#777}.sicp .sic-status.ok{color:#2e7d32}.sicp .sic-status.err{color:#c62828;font-weight:bold}'
        . '.sicp .sic-err{clear:both;display:block;width:100%;color:#c62828;font-size:12px;margin:-8px 0 10px;padding-left:2px}'
        . '.sicp .sic-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap;background:#f7fafc;border:1px solid #e1e8ee;border-radius:6px;padding:12px 16px;margin-top:6px}'
        . '.sicp .sic-sticky{position:-webkit-sticky;position:sticky;top:0;z-index:50;margin:0 0 16px}'
        . '.sicp .sic-top{background:#fff;padding:0 0 8px;box-shadow:0 6px 8px -6px rgba(0,0,0,.15)}'
        . '.sicp .sic-top .sic-kids{margin:8px 0 0;gap:8px}'
        . '.sicp .sic-top .sic-kid{flex:1 1 220px;padding:6px 12px;align-items:center}'
        . '.sicp .sic-top .sic-kid .fa-stack,.sicp .sic-top .sic-kid-grade,.sicp .sic-top .sic-kid-gaps br,.sicp .sic-top .sic-kid-gaps .text-muted{display:none}'
        . '.sicp .sic-top .sic-kid>div{display:flex;flex-wrap:wrap;align-items:center;gap:2px 8px}'
        . '.sicp .sic-top .sic-tag{margin:0}.sicp .sic-top .sic-kid-gaps{flex-basis:100%}'
        . '.sicp .sic-actions .btn-primary{padding:8px 26px;font-size:15px}'
        . '.sicp .sic-actions .note{color:#777;font-size:12px;flex:1 1 250px}'
        . '</style>';
}
function sic_card_close()
{
    return '</div></div>';
}

$sic_custom = SicRequiredCustomFields();
$sic_errors = array();

function sic_h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function sic_post($path)
{
    $v = $_POST['sic'] ?? null;
    foreach ($path as $k) {
        if (!is_array($v) || !isset($v[$k]))
            return '';
        $v = $v[$k];
    }
    return is_array($v) ? '' : trim(strip_tags((string) $v));
}

// "17 novembre 2012"
function sic_date_fr($ymd)
{
    $m = array(1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre');
    $d = DateTime::createFromFormat('!Y-m-d', substr((string) $ymd, 0, 10));
    return $d ? ($d->format('j') == '1' ? '1er' : $d->format('j')) . ' ' . $m[(int) $d->format('n')] . ' ' . $d->format('Y') : '';
}

// "de Jacob" / "d'Antoine", "que Jacob" / "qu'Antoine" (elision before a vowel)
function sic_de($name, $word = 'de')
{
    $vowel = preg_match('/^[AEIOUYÀÂÄÉÈÊËÎÏÔÖÙÛÜ]/u', mb_strtoupper(trim((string) $name)));
    return ($vowel ? substr($word, 0, -1) . '\'' : $word . ' ') . $name;
}

// The gaps of SicStudentGaps() as the parent reads them in the summary
function sic_gap_text($gap)
{
    $map = array('Sexe' => 'sexe', 'Code permanent' => 'code permanent', 'Adresse du domicile' => 'adresse du domicile',
        'Téléphone (au moins un parent/tuteur)' => 'un numéro de téléphone',
        'Tuteur primaire' => 'tuteur primaire (communiquez avec l\'école)');
    if (isset($map[$gap]))
        return $map[$gap];
    if (substr($gap, -6) === ' : nom')
        return 'nom du ' . mb_strtolower(substr($gap, 0, -6));
    if (strpos($gap, ' : lien avec l\'étudiant') !== false)
        return 'lien du ' . mb_strtolower(str_replace(' : lien avec l\'étudiant', '', $gap));
    return mb_strtolower($gap);
}

// "Antoine", "Antoine et Jacob", "Antoine, Jacob et Léa"
function sic_list_fr($items)
{
    $items = array_values($items);
    if (count($items) <= 1)
        return implode('', $items);
    $last = array_pop($items);
    return implode(', ', $items) . ' et ' . $last;
}

function sic_name($c)
{
    $n = trim($c['FIRST_NAME'] . ' ' . $c['LAST_NAME']);
    return $n !== '' ? $n : SicContactEmail($c);
}

// Read an address posted under sic[S][sid][<prefix>STREET] etc. Returns the student_address columns
// to store, even when some are still blank; null when nothing was typed (street, city and postal
// code all blank: the province always has a value). A wrong postal code or province is left out
// (the value on file is kept) and listed in $errors.
// $root 'S' = a child's fields (sic[S][sid]), 'P' = a contact person's (sic[P][pid]); the family
// address is sic[S][0][FAM_...].
function sic_read_address($sid, $prefix, $label, &$errors, $root = 'S')
{
    global $sic_provinces;
    $a = array(
        'STREET_ADDRESS_1' => sic_post(array($root, $sid, $prefix . 'STREET')),
        'STREET_ADDRESS_2' => sic_post(array($root, $sid, $prefix . 'STREET2')),
        'CITY' => sic_post(array($root, $sid, $prefix . 'CITY')),
        'STATE' => sic_post(array($root, $sid, $prefix . 'STATE')),
        'ZIPCODE' => strtoupper(str_replace(' ', '', sic_post(array($root, $sid, $prefix . 'ZIP')))),
    );
    if ($a['STREET_ADDRESS_1'] === '' && $a['CITY'] === '' && $a['ZIPCODE'] === '')
        return null;
    if (!isset($sic_provinces[$a['STATE']]))
        unset($a['STATE']);
    if ($a['ZIPCODE'] !== '' && !preg_match('/^[A-Z]\d[A-Z]\d[A-Z]\d$/', $a['ZIPCODE'])) {
        $errors[] = "$label : le code postal doit avoir la forme A1A 1A1.";
        unset($a['ZIPCODE']);
    } elseif ($a['ZIPCODE'] !== '')
        $a['ZIPCODE'] = substr($a['ZIPCODE'], 0, 3) . ' ' . substr($a['ZIPCODE'], 3);
    return $a;
}

function sic_address_sql($a)
{
    $set = array();
    foreach (array('STREET_ADDRESS_1', 'STREET_ADDRESS_2', 'CITY', 'STATE', 'ZIPCODE') as $k)
        if (array_key_exists($k, $a))
            $set[] = "$k='" . SicEsc($a[$k]) . "'";
    return implode(',', $set);
}

// Children to complete, and the contact people attached to them
// Also returns every child of the parent (for the summary and the "same address as" buttons) and,
// for each contact, the children they are a contact of.
function sic_load($parent, $syear)
{
    $students = array();
    $people = array();
    $children = array();
    $roles = array();
    foreach (SicStudentsForParent($parent, $syear) as $sid) {
        $row = DBGet(DBQuery("SELECT s.STUDENT_ID,s.FIRST_NAME,s.LAST_NAME,s.BIRTHDATE,
            (SELECT g.TITLE FROM student_enrollment se JOIN school_gradelevels g ON g.ID=se.GRADE_ID
             WHERE se.STUDENT_ID=s.STUDENT_ID AND se.SYEAR=" . (int) $syear . " ORDER BY se.START_DATE DESC LIMIT 1) AS GRADE
            FROM students s WHERE s.STUDENT_ID=" . (int) $sid));
        $ch = $row[1];
        $ch['GAPS'] = SicStudentGaps($sid);
        // A child whose own section is shown (a basic rule is not met, not only a contact's phone or
        // name) must now be completed with the full rules (SicFullRules()); a complete file is forgotten.
        if (empty($ch['GAPS'])) {
            SicMarkFullRules($sid, false);
            SicMarkOptIn($sid, false);
        }
        elseif (count(array_filter($ch['GAPS'], 'SicGapIsContactOnly')) < count($ch['GAPS']) && !SicFullRules($sid)) {
            SicMarkFullRules($sid);
            $ch['GAPS'] = SicStudentGaps($sid, true);
        }
        $ch['ADDRESS'] = SicHomeAddress($sid);
        $children[$sid] = $ch;
        foreach (SicStudentContacts($sid) as $c)
            $roles[$c['PERSON_ID']][$c['EMERGENCY_TYPE']][] = $ch['FIRST_NAME'];
    }
    foreach ($children as $sid => $ch) {
        $gaps = $ch['GAPS'];
        if (empty($gaps))
            continue;
        $stu = DBGet(DBQuery("SELECT STUDENT_ID,FIRST_NAME,LAST_NAME,GENDER,ALT_ID,ETHNICITY_ID,LANGUAGE_ID FROM students WHERE STUDENT_ID=" . (int) $sid));
        $stu = $stu[1];
        $stu['GAPS'] = $gaps;
        $stu['GRADE'] = $ch['GRADE'];
        $stu['BIRTHDATE'] = $ch['BIRTHDATE'];
        // only a phone number or a contact's name is missing: nothing to fill in the child's own part
        $stu['CONTACT_ONLY'] = count(array_filter($gaps, 'SicGapIsContactOnly')) == count($gaps);
        $stu['STRICT'] = SicNewStudentRules($sid);
        $stu['ADDRESS'] = SicHomeAddress($sid);
        $stu['CONTACTS'] = SicStudentContacts($sid);
        $stu['SECONDARY'] = null;
        foreach ($stu['CONTACTS'] as $c) {
            $people[$c['PERSON_ID']] = $c;
            if ($c['EMERGENCY_TYPE'] == 'Secondary') {
                $stu['SECONDARY'] = $c;
                $stu['SEC_ADDRESS'] = SicContactAddress($sid, 'Secondary', $c['PERSON_ID']);
            }
        }
        $enr = DBGet(DBQuery("SELECT SCHOOL_ID FROM student_enrollment WHERE STUDENT_ID=" . (int) $sid . " AND SYEAR=" . (int) $syear . " ORDER BY START_DATE DESC LIMIT 1"));
        $stu['SCHOOL_ID'] = (int) $enr[1]['SCHOOL_ID'];
        $students[$sid] = $stu;
    }
    foreach ($people as $pid => $c)
        $people[$pid]['ROLES'] = $roles[$pid] ?? array();
    return array($students, $people, $children);
}

list($sic_students, $sic_people, $sic_children) = sic_load($sic_parent, $sic_syear);

// ---------------------------------------------------------------- Save
// "Enregistrer" stores whatever is filled in and valid, even when the file is not complete yet, so
// nothing typed is lost. A value that is filled in but wrong (postal code, code permanent, phone…)
// is not stored and is listed for correction. The parent comes back to this page at each sign-in
// until nothing is missing.
// Since 2026-12-30 the page saves by itself (modfunc=autosave): when the parent leaves a field, that
// field is sent in the background with its group (a contact's name and phones, an address, the
// emergency contact, the father's or mother's birth information). So every value below is written
// only when it was sent: a value that was not sent stays as it is on file.
$sic_saved = false;
$sic_auto = ($_REQUEST['modfunc'] ?? '') == 'autosave';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $sic_auto && empty($sic_students)) {
    echo '<!--SICJSON' . json_encode(array('ok' => true, 'errors' => array(), 'complete' => true,
        'kids' => sic_kids_html($sic_children, $sic_students)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . 'SICJSON-->';
    return;
}
if ($_SERVER['REQUEST_METHOD'] == 'POST' && in_array($_REQUEST['modfunc'] ?? '', array('save', 'autosave'), true) && !empty($sic_students)) {
    $sic_saved = true;
    $posted_sic = $_POST['sic'] ?? array();
    mysqli_begin_transaction($connection);

    // Contact people: names (a blank name keeps the one on file) and phones (valid or emptied)
    foreach ($sic_people as $pid => $c) {
        $pid = (int) $pid;
        if (!isset($posted_sic['P'][$pid]))
            continue;
        $first = sic_post(array('P', $pid, 'FIRST_NAME'));
        $last = sic_post(array('P', $pid, 'LAST_NAME'));
        $who = trim(($first !== '' ? $first : $c['FIRST_NAME']) . ' ' . ($last !== '' ? $last : $c['LAST_NAME']));
        if ($who === '')
            $who = 'Contact';
        $set = array();
        if ($first !== '')
            $set[] = "FIRST_NAME='" . SicEsc($first) . "'";
        if ($last !== '')
            $set[] = "LAST_NAME='" . SicEsc($last) . "'";
        foreach (array('CELL_PHONE' => 'le cellulaire', 'HOME_PHONE' => 'le téléphone fixe', 'WORK_PHONE' => 'le téléphone au travail') as $k => $label) {
            if (!isset($posted_sic['P'][$pid][$k]))
                continue;
            $v = sic_post(array('P', $pid, $k));
            if ($v === '' || SicPhoneOk($v))
                $set[] = "$k='" . SicEsc($v) . "'";
            else
                $sic_errors[] = "$who : $label doit être complet (10 chiffres).";
        }
        if (!empty($set))
            DBQuery("UPDATE people SET " . implode(',', $set) . " WHERE STAFF_ID=$pid");
    }

    // The family address (entered once) and each secondary contact's own address, if "Autre adresse"
    $fam = isset($posted_sic['S'][0]) ? sic_read_address(0, 'FAM_', 'Adresse de la famille', $sic_errors) : null;
    $fam_sql = SicAddressFilled($fam) ? sic_address_sql($fam) : '';
    $p_addr = array();
    foreach ($sic_people as $pid => $c)
        if (sic_post(array('P', $pid, 'ADDR_MODE')) === 'other')
            $p_addr[$pid] = sic_read_address($pid, '', 'Adresse de ' . sic_name($c), $sic_errors, 'P');

    foreach ($sic_students as $sid => $stu) {
        $sid = (int) $sid;
        if ($stu['CONTACT_ONLY'] || !isset($posted_sic['S'][$sid]))
            continue; // no section on the page for this child: nothing posted, nothing written
        $name = $stu['FIRST_NAME'] . ' ' . $stu['LAST_NAME'];
        $school = $stu['SCHOOL_ID'];

        $set = array();
        $gender = sic_post(array('S', $sid, 'GENDER'));
        if (in_array($gender, array('Male', 'Female'), true))
            $set[] = "GENDER='$gender'";
        $ethnicity = sic_post(array('S', $sid, 'ETHNICITY'));
        if (isset($sic_ethnicities[$ethnicity]))
            $set[] = "ETHNICITY_ID=" . (int) $ethnicity;
        $language = sic_post(array('S', $sid, 'LANGUAGE'));
        if (isset($sic_languages[$language]))
            $set[] = "LANGUAGE_ID=" . (int) $language;
        $code = strtoupper(str_replace(' ', '', sic_post(array('S', $sid, 'CODE'))));
        if ($code !== '') {
            $taken = SicCodePermanentOk($code) ? DBGet(DBQuery("SELECT STUDENT_ID FROM students WHERE UPPER(ALT_ID)='" . SicEsc($code) . "' AND STUDENT_ID<>$sid LIMIT 1")) : array();
            if (!SicCodePermanentOk($code))
                $sic_errors[] = "$name : le code permanent doit avoir 4 lettres suivies de 8 chiffres (ex. ABCD12345678).";
            elseif (!empty($taken))
                $sic_errors[] = "$name : ce code permanent est déjà inscrit pour un autre étudiant. Vérifiez-le ou communiquez avec l'école.";
            else
                $set[] = "ALT_ID='" . SicEsc($code) . "'";
        }
        // Previous school: free text
        if (isset($posted_sic['S'][$sid]['PREV_SCHOOL'])) {
            $typed = trim(preg_replace('/\s+/u', ' ', sic_post(array('S', $sid, 'PREV_SCHOOL'))));
            if ($typed !== '')
                $set[] = "CUSTOM_" . SIC_PREV_SCHOOL_FIELD . "='" . SicEsc(mb_substr($typed, 0, 255)) . "'";
        }
        // Father / mother: name, country of birth, province (Canada) or region (elsewhere)
        foreach (SicBirthParentFields() as $key => $who) {
            if (!isset($posted_sic['S'][$sid][$key . '_NOM']) && !isset($posted_sic['S'][$sid][$key . '_PAYS']))
                continue;
            $clean = function ($v) { return trim(preg_replace('/\s+/u', ' ', $v)); };
            $nom = $clean(sic_post(array('S', $sid, $key . '_NOM')));
            $pays = $clean(sic_post(array('S', $sid, $key . '_PAYS')));
            if ($nom !== '')
                $set[] = "CUSTOM_" . $who['NAME'] . "='" . SicEsc(mb_substr($nom, 0, 255)) . "'";
            if ($pays === '')
                continue;
            if (SicIsCanada($pays)) {
                $set[] = "CUSTOM_" . $who['PAYS'] . "='Canada'";
                $prov = sic_post(array('S', $sid, $key . '_PROV'));
                if ($prov !== '' && isset($sic_provinces[$prov]))
                    $set[] = "CUSTOM_" . $who['PROV'] . "='" . SicEsc($prov) . "'";
                elseif ($prov !== '')
                    $sic_errors[] = "$name : choisissez la province de naissance " . ($who['LABEL'] == 'père' ? 'du père' : 'de la mère') . " dans la liste.";
            } else {
                $set[] = "CUSTOM_" . $who['PAYS'] . "='" . SicEsc(mb_substr($pays, 0, 255)) . "'";
                $set[] = "CUSTOM_" . $who['PROV'] . "='" . SicEsc(mb_substr($clean(sic_post(array('S', $sid, $key . '_REGION'))), 0, 255)) . "'";
            }
        }
        // Emergency contact: a blank name or relationship keeps the one on file; phones valid or emptied
        if (count(array_intersect(array('URG_NOM', 'URG_LIEN', 'URG_CELL', 'URG_MAISON', 'URG_TRAVAIL'), array_keys($posted_sic['S'][$sid]))) > 0) {
            $em = SicEmergencyFields();
            foreach (array('NOM', 'LIEN') as $k) {
                $typed = trim(preg_replace('/\s+/u', ' ', sic_post(array('S', $sid, 'URG_' . $k))));
                if ($typed !== '')
                    $set[] = "CUSTOM_" . $em[$k] . "='" . SicEsc(mb_substr($typed, 0, 255)) . "'";
            }
            foreach (array('CELL' => 'le cellulaire', 'MAISON' => 'le téléphone fixe', 'TRAVAIL' => 'le téléphone au travail') as $k => $label) {
                if (!isset($posted_sic['S'][$sid]['URG_' . $k]))
                    continue;
                $typed = sic_post(array('S', $sid, 'URG_' . $k));
                if ($typed === '' || SicPhoneOk($typed))
                    $set[] = "CUSTOM_" . $em[$k] . "='" . SicEsc(mb_substr($typed, 0, 255)) . "'";
                else
                    $sic_errors[] = "$name, contact d'urgence : $label doit être complet (10 chiffres).";
            }
        }
        // Health insurance card: each value saved only if valid
        if (isset($posted_sic['S'][$sid]['RAMQ'])) {
            $typed = sic_post(array('S', $sid, 'RAMQ'));
            if ($typed !== '') {
                if (SicRamqNumber($typed) === '')
                    $sic_errors[] = "$name : le numéro d'assurance maladie doit avoir 4 lettres suivies de 8 chiffres (ex. ABCD 1234 5678).";
                else
                    $set[] = "CUSTOM_" . SIC_RAMQ_FIELD . "='" . SicEsc(SicRamqNumber($typed)) . "'";
            }
        }
        if (isset($posted_sic['S'][$sid]['RAMQ_EXP'])) {
            $typed = sic_post(array('S', $sid, 'RAMQ_EXP'));
            if ($typed !== '') {
                if (($err = SicRamqExpiryError($typed)) !== '')
                    $sic_errors[] = "$name : expiration de la carte d'assurance maladie : $err.";
                else
                    $set[] = "CUSTOM_" . SIC_RAMQ_EXPIRY_FIELD . "='" . SicEsc(SicRamqExpiry($typed)) . "'";
            }
        }
        foreach ($sic_custom as $f) {
            $v = sic_post(array('S', $sid, 'CUSTOM', $f['ID']));
            if ($v === '')
                continue;
            if ($f['TYPE'] == 'numeric' && !is_numeric($v))
                $sic_errors[] = "$name : « " . $f['TITLE'] . " » doit être un nombre.";
            elseif ($f['TYPE'] == 'date' && !DateTime::createFromFormat('!Y-m-d', $v))
                $sic_errors[] = "$name : « " . $f['TITLE'] . " » doit être une date.";
            else
                $set[] = "CUSTOM_" . (int) $f['ID'] . "='" . SicEsc($v) . "'";
        }
        // Santé et allergies: Oui/Non answers, their details and notes (details are kept as typed, also for Non)
        if (isset($posted_sic['S'][$sid]['H'])) {
            foreach (SicHealthQuestions() as $q) {
                foreach (array_keys($q['FIELDS'] ?? array()) as $f) // the doctor's name and phone
                    if (isset($posted_sic['S'][$sid]['H'][$f]))
                        $set[] = "CUSTOM_" . (int) $f . "='" . SicEsc(mb_substr(trim(preg_replace('/\s+/u', ' ', sic_post(array('S', $sid, 'H', $f)))), 0, 255)) . "'";
                if (!empty($q['YN'])) {
                    $yn = SicYesNo(sic_post(array('S', $sid, 'H', $q['YN'])));
                    if ($yn !== '')
                        $set[] = "CUSTOM_" . (int) $q['YN'] . "='$yn'";
                    if (!empty($q['D']) && isset($posted_sic['S'][$sid]['H'][$q['D']]))
                        $set[] = "CUSTOM_" . (int) $q['D'] . "='" . SicEsc(mb_substr(trim(preg_replace('/\s+/u', ' ', sic_post(array('S', $sid, 'H', $q['D'])))), 0, 255)) . "'";
                }
                $t = (int) ($q['NOTE'] ?? $q['TEXT'] ?? 0);
                if ($t && isset($posted_sic['S'][$sid]['H'][$t]))
                    $set[] = "CUSTOM_$t='" . SicEsc(mb_substr(trim(str_replace("\r", '', strip_tags((string) ($posted_sic['S'][$sid]['H'][$t] ?? '')))), 0, $t == 13 ? 2000 : 255)) . "'";
            }
        }
        if (!empty($set))
            DBQuery("UPDATE students SET " . implode(',', $set) . " WHERE STUDENT_ID=$sid");

        // Home address: what is typed, even if not complete yet
        $typed = sic_post(array('S', $sid, 'HOME_MODE')) === 'other'
            ? sic_read_address($sid, '', "$name (adresse du domicile)", $sic_errors)
            : $fam;
        $home = SicHomeAddress($sid);
        if ($typed !== null) {
            if (!empty($home))
                DBQuery("UPDATE student_address SET " . sic_address_sql($typed) . " WHERE ID=" . (int) $home['ID']);
            else
                DBQuery("INSERT INTO student_address SET STUDENT_ID=$sid,SYEAR=$sic_syear,SCHOOL_ID=$school,TYPE='Home Address'," . sic_address_sql($typed));
            $home = SicHomeAddress($sid);
        }
        // Copies of the home address (mailing address, always the same, and contacts' addresses) only once it is complete
        $home_ok = SicAddressFilled($home);
        $addr = $home_ok ? sic_address_sql($home) : '';
        SicMailFromHome($sid, $sic_syear, $school);

        foreach ($stu['CONTACTS'] as $c) {
            $pid = (int) $c['PERSON_ID'];
            $type = $c['EMERGENCY_TYPE'] == 'Secondary' ? 'Secondary' : 'Primary';
            $rel = sic_post(array('S', $sid, 'REL', $pid));
            if ($rel !== '' && $rel !== '---' && (isset($sic_rel[$rel]) || $rel === $c['RELATIONSHIP']))
                DBQuery("UPDATE students_join_people SET RELATIONSHIP='" . SicEsc($rel) . "' WHERE STUDENT_ID=$sid AND PERSON_ID=$pid");

            // The contact's own address row: the secondary contact's as chosen on the form;
            // the primary contact's is a copy of the home address when it has none
            $ca = SicContactAddress($sid, $type, $pid);
            $ca_sql = '';
            if ($type == 'Secondary') {
                $pm = sic_post(array('P', $pid, 'ADDR_MODE'));
                if ($pm === 'family')
                    $ca_sql = $fam_sql;
                elseif ($pm === 'other' && ($p_addr[$pid] ?? null) !== null)
                    $ca_sql = sic_address_sql($p_addr[$pid]);
            } elseif ($home_ok && !SicAddressFilled($ca))
                $ca_sql = $addr;
            if (empty($ca)) {
                if ($ca_sql !== '')
                    DBQuery("INSERT INTO student_address SET STUDENT_ID=$sid,SYEAR=$sic_syear,SCHOOL_ID=$school,TYPE='$type',PEOPLE_ID=$pid,$ca_sql");
            } elseif ($ca_sql !== '' || (int) $ca['PEOPLE_ID'] !== $pid)
                DBQuery("UPDATE student_address SET PEOPLE_ID=$pid" . ($ca_sql !== '' ? ",$ca_sql" : '') . " WHERE ID=" . (int) $ca['ID']);
        }
    }
    mysqli_commit($connection);

    SicResetGate();
    list($sic_students, $sic_people, $sic_children) = sic_load($sic_parent, $sic_syear);
    if ($sic_auto) {
        // answer of the background save, read by sic_autosave() (Ajax.php prints its own script first)
        if (empty($sic_students))
            $_SESSION['SIC_COMPLETE_' . $sic_syear] = true;
        echo '<!--SICJSON' . json_encode(array('ok' => true, 'errors' => array_values($sic_errors), 'complete' => empty($sic_students),
            'kids' => sic_kids_html($sic_children, $sic_students)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . 'SICJSON-->';
        return;
    }
    if (empty($sic_students) && empty($sic_errors)) {
        $_SESSION['SIC_COMPLETE_' . $sic_syear] = true;
        echo sic_page_css() . '<div class="panel panel-default sicp"><div class="panel-body">';
        echo '<div class="alert alert-success"><b>Merci!</b> ' . (count($sic_children) > 1 ? 'Les dossiers ' . sic_h(sic_de(sic_list_fr(array_column($sic_children, 'FIRST_NAME')))) . ' sont maintenant complets.' : 'Le dossier est maintenant complet.') . '</div>';
        echo '</div></div>';
        return;
    }
}

if (empty($sic_students)) {
    $_SESSION['SIC_COMPLETE_' . $sic_syear] = true;
    echo sic_page_css() . '<div class="panel panel-default sicp"><div class="panel-body"><div class="alert alert-success">Le dossier est complet. Merci!</div>';
    // complete, but an optional value typed on the last save was wrong (e.g. the secondary contact's postal code)
    if (!empty($sic_errors)) {
        echo '<div class="alert alert-warning"><b>Ces valeurs n\'ont pas été enregistrées :</b><ul>';
        foreach ($sic_errors as $e)
            echo '<li>' . sic_h($e) . '</li>';
        echo '</ul>Vous pourrez les faire corriger par l\'école.</div>';
    }
    // no « Continuer » button (user decision 2026-12-30): the left menu is back, the parent goes on from there
    echo '</div></div>';
    return;
}

// ---------------------------------------------------------------- Form
$posted = $_SERVER['REQUEST_METHOD'] == 'POST' && ($_REQUEST['modfunc'] ?? '') == 'save';
// Value shown in a field: what the parent just typed (after an error) or what is on file
function sic_val($path, $stored)
{
    global $posted;
    return $posted ? sic_post($path) : (string) $stored;
}

function sic_field($label, $html, $required = true, $width = 6)
{
    return '<div class="col-md-' . $width . '"><div class="form-group"><label class="control-label">' . $label . ($required ? ' <span class="text-danger sic-req">*</span>' : '') . '</label>' . $html . '</div></div>';
}

function sic_select($name, $options, $value, $extra = 'required')
{
    $h = '<select class="form-control" name="' . $name . '" ' . $extra . '><option value="">-- Choisir --</option>';
    if ($value !== '' && !isset($options[$value]) && $value !== '---')
        $options = array($value => $value) + $options; // keep a value already on file that isn't in the list
    foreach ($options as $k => $v)
        $h .= '<option value="' . sic_h($k) . '"' . ((string) $k === (string) $value ? ' selected' : '') . '>' . sic_h($v) . '</option>';
    return $h . '</select>';
}

// Street / apartment / city / province / postal code fields for sic[<root>][id][<prefix>...]
function sic_address_fields($sid, $prefix, $a, $required = 'required', $root = 'S')
{
    global $sic_provinces;
    $n = "sic[$root][$sid][$prefix";
    $v = function ($k, $stored) use ($root, $sid, $prefix) { return sic_h(sic_val(array($root, $sid, $prefix . $k), $stored)); };
    $h = '<div class="row">';
    $h .= sic_field('Adresse (numéro et rue)', '<input class="form-control" name="' . $n . 'STREET]" ' . $required . ' maxlength="200" value="' . $v('STREET', $a['STREET_ADDRESS_1'] ?? '') . '">', true, 8);
    $h .= sic_field('Appartement', '<input class="form-control" name="' . $n . 'STREET2]" maxlength="50" value="' . $v('STREET2', $a['STREET_ADDRESS_2'] ?? '') . '">', false, 4);
    $h .= '</div><div class="row">';
    $h .= sic_field('Ville', '<input class="form-control" name="' . $n . 'CITY]" ' . $required . ' maxlength="100" value="' . $v('CITY', $a['CITY'] ?? '') . '">', true, 5);
    $state = ($a['STATE'] ?? '') !== '' ? $a['STATE'] : 'QC';
    $h .= sic_field('Province', sic_select($n . 'STATE]', $sic_provinces, sic_val(array($root, $sid, $prefix . 'STATE'), $state), $required), true, 4);
    $h .= sic_field('Code postal', '<input class="form-control" name="' . $n . 'ZIP]" ' . $required . ' maxlength="7" pattern="[A-Za-z][0-9][A-Za-z] ?[0-9][A-Za-z][0-9]" placeholder="A1A 1A1" value="' . $v('ZIP', $a['ZIPCODE'] ?? '') . '">', true, 3);
    return $h . '</div>';
}

echo sic_page_css();
// While the form is shown, the Portail's left menu and its buttons are hidden (2026-12-30, user request):
// the parent can only fill in the file. This style is part of the form, so the menu comes back as
// soon as the form is replaced (« Merci », then the Portail).
// Only the form: no left menu, no top bar (school year, child, term), no blue band, no footer
// (2026-12-31, user request); « Se déconnecter » is in the form's own bar
echo '<style>.sidebar-main,.sidebar-main-toggle,.sidebar-mobile-main-toggle,.navbar.navbar-inverse,.page-header,.navbar.footer{display:none!important}</style>';
echo '<div class="panel panel-default sicp"><div class="panel-heading"><h5 class="panel-title"><i class="fa fa-pencil-square-o"></i> Compléter le dossier</h5></div><div class="panel-body">';
// The bar with what is left, « Terminer » and « Se déconnecter » stays at the top of the screen while
// the parent scrolls (2026-12-30, user request)
echo '<div class="sic-top sic-sticky"><div class="sic-actions"><button type="button" id="sic_btn" class="btn btn-primary" onclick="sic_finish()"><i class="fa fa-check"></i> Terminer</button>'
    . '<span id="sic_left" class="sic-left"></span>'
    . '<span id="sic_status" class="sic-status"></span>'
    . '<span class="note">Vos réponses sont enregistrées automatiquement dès que vous quittez un champ.</span>'
    . '<a href="index.php?modfunc=logout" class="btn btn-link" onclick="return sic_leave(this.href);">Se déconnecter</a></div>';
// Each child and what is still missing, in the sticky block too (2026-12-31, user request); refreshed
// after every auto-save
echo sic_kids_html($sic_children, $sic_students) . '</div>';
echo '<div class="sic-intro">Bienvenue sur le Portail. Avant de continuer, il manque quelques informations au dossier '
    . (count($sic_students) > 1 ? 'de vos enfants' : sic_h(sic_de($sic_students[array_key_first($sic_students)]['FIRST_NAME']))) . '. '
    . '<b>Les champs marqués <span class="text-danger sic-req">*</span> sont obligatoires.</b> Ceux qui manquent encore sont surlignés en rouge.</div>';


if (!empty($_REQUEST['sic_done']))
    echo '<div class="alert alert-warning" id="sic_done_msg"><b>Le dossier n\'est pas encore complet.</b> Les champs qui manquent sont surlignés en rouge ci-dessous. '
        . 'Ce que vous avez déjà rempli est enregistré : vous pouvez aussi vous déconnecter et revenir plus tard.</div>';
if ($sic_saved)
    echo '<div class="alert alert-info"><b>Vos informations ont été enregistrées.</b> Ce qui manque encore est indiqué dans le tableau ci-dessous. '
        . 'Vous pouvez le compléter maintenant, ou vous déconnecter et revenir plus tard : cette page s\'affichera à votre prochaine connexion.</div>';
if (!empty($sic_errors)) {
    echo '<div class="alert alert-danger"><b>Ces valeurs n\'ont pas été enregistrées, veuillez les corriger :</b><ul>';
    foreach ($sic_errors as $e)
        echo '<li>' . sic_h($e) . '</li>';
    echo '</ul></div>';
}

echo '<form id="sic_form" action="Ajax.php?modname=' . SIC_PAGE . '&modfunc=save" method="post" novalidate onsubmit="sic_finish(); return false;">';

// The address is entered once for the whole family: each child and the secondary contact live
// there unless "Autre adresse" is chosen for them. Prefilled with an address already on file.
$sic_form_kids = array_filter($sic_students, function ($s) { return !$s['CONTACT_ONLY']; });
$sic_sec_people = array(); // secondary contacts of the children on the form => their address on file
foreach ($sic_form_kids as $sid => $stu)
    if ($stu['SECONDARY'] && !isset($sic_sec_people[$stu['SECONDARY']['PERSON_ID']]))
        $sic_sec_people[(int) $stu['SECONDARY']['PERSON_ID']] = $stu['SEC_ADDRESS'] ?? array();
$sic_fam_on_file = array();
foreach (array_merge(array_values(array_column($sic_form_kids, 'ADDRESS')), array_values(array_column($sic_children, 'ADDRESS'))) as $a)
    if (!empty($a) && !SicBlank($a['STREET_ADDRESS_1'])) {
        $sic_fam_on_file = $a;
        break;
    }
$sic_family_block = !empty($sic_form_kids) && (count($sic_form_kids) >= 2 || !empty($sic_sec_people));
// "Adresse de la famille" / "Autre adresse" choice; the fields show only for "Autre adresse"
function sic_address_choice($root, $id, $label_family, $on_file, $fam_on_file, $default_empty = 'family')
{
    if (empty($on_file) || SicBlank($on_file['STREET_ADDRESS_1']))
        $stored = $default_empty;
    else
        $stored = SicSameAddress($on_file, $fam_on_file) ? 'family' : 'other';
    $mode = sic_val(array($root, $id, $root == 'S' ? 'HOME_MODE' : 'ADDR_MODE'), $stored);
    $name = "sic[$root][$id][" . ($root == 'S' ? 'HOME_MODE' : 'ADDR_MODE') . ']';
    $box = 'sic_addr_' . $root . $id;
    $h = '<div class="form-group">';
    // Nothing on file yet but « family » preselected and the family address known: this choice looks
    // done on the page, yet nothing would be sent unless the parent changes it, so it is saved on load.
    $save_now = $mode == 'family' && (empty($on_file) || SicBlank($on_file['STREET_ADDRESS_1'])) && SicAddressFilled($fam_on_file);
    $h .= '<label class="sic-choice"><input type="radio" name="' . $name . '" value="family" data-box="' . $box . '" onchange="sic_addr_mode(this)"' . ($mode == 'family' ? ' checked' : '') . ($save_now ? ' data-sic-save-now="1"' : '') . '><span>' . $label_family . '</span></label>';
    $h .= '<label class="sic-choice"><input type="radio" name="' . $name . '" value="other" data-box="' . $box . '" onchange="sic_addr_mode(this)"' . ($mode == 'other' ? ' checked' : '') . '><span>Autre adresse</span></label>';
    $h .= '</div><div id="' . $box . '" style="' . ($mode == 'other' ? '' : 'display:none') . '">';
    $h .= sic_address_fields($id, '', $mode == 'other' || $stored == 'other' ? $on_file : array(), '', $root);
    return $h . '</div>';
}

// ---- Block 1: one « Dossier » per child
$sic_many = count($sic_form_kids) >= 2;
$sic_row = array(); // custom fields on file, per child
$sic_fam_shown = false;
foreach ($sic_form_kids as $sid => $stu) {
    $sid = (int) $sid;
    $first = $stu['FIRST_NAME'];
    $sub = array();
    if ($stu['GRADE'] !== null && $stu['GRADE'] !== '')
        $sub[] = sic_h($stu['GRADE']);
    if (sic_date_fr($stu['BIRTHDATE']) !== '')
        $sub[] = 'né(e) le ' . sic_date_fr($stu['BIRTHDATE']);
    echo sic_card_open('child', 'fa-user', 'Dossier ' . sic_h(sic_de($stu['FIRST_NAME'] . ' ' . $stu['LAST_NAME'])), !empty($sub) ? '(' . implode(' · ', $sub) . ')' : '');
    echo '<div class="row">';
    echo sic_field('Sexe', sic_select("sic[S][$sid][GENDER]", array('Female' => 'Féminin', 'Male' => 'Masculin'), sic_val(array('S', $sid, 'GENDER'), $stu['GENDER'])), true, 4);
    echo sic_field('Code permanent', '<input class="form-control" name="sic[S][' . $sid . '][CODE]" required maxlength="14" pattern="[A-Za-z]{4} ?[0-9]{8}" placeholder="ABCD12345678" style="text-transform:uppercase" value="' . sic_h(sic_val(array('S', $sid, 'CODE'), $stu['ALT_ID'])) . '"><span class="help-block">4 lettres et 8 chiffres. Il figure sur le bulletin scolaire.</span>', true, 4);
    echo sic_field('Origine ethnique', sic_select("sic[S][$sid][ETHNICITY]", $sic_ethnicities, sic_val(array('S', $sid, 'ETHNICITY'), (int) $stu['ETHNICITY_ID'] ?: '')), true, 4);
    echo '</div>';
    $ramq = DBGet(DBQuery("SELECT CUSTOM_" . SIC_RAMQ_FIELD . " AS N,CUSTOM_" . SIC_RAMQ_EXPIRY_FIELD . " AS E,CUSTOM_" . SIC_PREV_SCHOOL_FIELD . " AS PREV,CUSTOM_14 AS C14,CUSTOM_15 AS C15,CUSTOM_16 AS C16,CUSTOM_17 AS C17,CUSTOM_18 AS C18,CUSTOM_19 AS C19,CUSTOM_4 AS C4,CUSTOM_5 AS C5,CUSTOM_6 AS C6,CUSTOM_7 AS C7,CUSTOM_8 AS C8 FROM students WHERE STUDENT_ID=" . (int) $sid));
    $sic_row[$sid] = $ramq[1];
    $ramq_req = ' required';
    echo '<div class="row">';
    echo sic_field('Numéro d\'assurance maladie', '<input class="form-control" name="sic[S][' . $sid . '][RAMQ]"' . $ramq_req . ' maxlength="16" pattern="\\s*[A-Za-z]{4}[\\s\\-]*[0-9]{4}[\\s\\-]*[0-9]{4}\\s*" placeholder="ABCD 1234 5678" style="text-transform:uppercase" title="4 lettres suivies de 8 chiffres" value="' . sic_h(sic_val(array('S', $sid, 'RAMQ'), $ramq[1]['N'] ?? '')) . '"><span class="help-block">4 lettres et 8 chiffres, sur la carte d\'assurance maladie.</span>', true, 4);
    echo sic_field('Expiration de la carte', '<input class="form-control" name="sic[S][' . $sid . '][RAMQ_EXP]"' . $ramq_req . ' maxlength="7" inputmode="numeric" oninput="var d=this.value.replace(/\\D/g,\'\').slice(0,6);this.value=d.length>4?d.slice(0,4)+\'-\'+d.slice(4):d;" placeholder="AAAA-MM" data-sic-expiry="' . date('Y-m') . '" title="Année et mois, par exemple 2028-05" value="' . sic_h(sic_val(array('S', $sid, 'RAMQ_EXP'), $ramq[1]['E'] ?? '')) . '"><span class="help-block">Année et mois inscrits sur la carte (ex. 2028-05).</span>', true, 4);
    echo '</div>';
    echo '<div class="row">';
    echo sic_field('École précédente', '<input class="form-control" name="sic[S][' . $sid . '][PREV_SCHOOL]"' . (!empty($stu['STRICT']) ? ' required' : '') . ' maxlength="255" placeholder="Nom de l\'école et ville" value="' . sic_h(sic_val(array('S', $sid, 'PREV_SCHOOL'), $ramq[1]['PREV'] ?? '')) . '"><span class="help-block">L\'école que ' . sic_h($first) . ' fréquentait avant le CADO. Si c\'est sa première école, écrivez « Aucune ».</span>', !empty($stu['STRICT']), 8);
    echo sic_field('Langue parlée à la maison', sic_select("sic[S][$sid][LANGUAGE]", $sic_languages, sic_val(array('S', $sid, 'LANGUAGE'), (int) $stu['LANGUAGE_ID'] ?: '')) . '<span class="help-block">La langue la plus souvent parlée à la maison.</span>', true, 4);
    echo '</div>';

    if (!$sic_family_block) {
        // one child, no secondary contact: just the home address
        echo '<h6 class="text-primary">Adresse du domicile ' . sic_h(sic_de($first)) . '</h6>';
        echo '<input type="hidden" name="sic[S][' . $sid . '][HOME_MODE]" value="other">';
        echo sic_address_fields($sid, '', $stu['ADDRESS']);
    } else {
        if (!$sic_fam_shown) {
            // the family address, once, in the first child's block
            $sic_fam_shown = true;
            echo '<h6 class="text-primary">' . ($sic_many ? 'Adresse de la famille' : 'Adresse du domicile ' . sic_h(sic_de($first))) . '</h6>';
            echo '<p class="text-muted" style="margin-top:-5px">' . ($sic_many ? 'Entrez l\'adresse une seule fois : elle sert pour ' . sic_h(sic_list_fr(array_column($sic_form_kids, 'FIRST_NAME'))) . (!empty($sic_sec_people) ? ' et pour le tuteur secondaire' : '') : 'Elle sert aussi pour le tuteur secondaire')
                . '. Si quelqu\'un habite ailleurs, choisissez « Autre adresse » pour cette personne.</p>';
            echo sic_address_fields(0, 'FAM_', $sic_fam_on_file);
        }
        if ($sic_many) {
            echo '<h6 class="text-primary">Adresse du domicile ' . sic_h(sic_de($first)) . '</h6>';
            echo sic_address_choice('S', $sid, sic_h($first) . ' habite à l\'adresse de la famille', $stu['ADDRESS'], $sic_fam_on_file);
        } else
            echo '<input type="hidden" name="sic[S][' . $sid . '][HOME_MODE]" value="family">';
    }

    if (!empty($sic_custom)) {
        $cv = DBGet(DBQuery("SELECT * FROM students WHERE STUDENT_ID=" . (int) $sid));
        $cv = $cv[1];
        echo '<h6 class="text-primary">Autres renseignements sur ' . sic_h($first) . '</h6><div class="row">';
        foreach ($sic_custom as $f) {
            $name = "sic[S][$sid][CUSTOM][" . (int) $f['ID'] . "]";
            $val = sic_val(array('S', $sid, 'CUSTOM', $f['ID']), $cv['CUSTOM_' . (int) $f['ID']]);
            if (in_array($f['TYPE'], array('select', 'autos', 'edits', 'exports'), true)) {
                $opts = array();
                foreach (preg_split('/\r\n|\r|\n/', (string) $f['SELECT_OPTIONS']) as $o)
                    if (trim($o) !== '')
                        $opts[trim($o)] = trim($o);
                $html = sic_select($name, $opts, $val);
            } elseif ($f['TYPE'] == 'textarea')
                $html = '<textarea class="form-control" name="' . $name . '" required>' . sic_h($val) . '</textarea>';
            elseif ($f['TYPE'] == 'date')
                $html = '<input type="date" class="form-control" name="' . $name . '" required value="' . sic_h($val) . '">';
            elseif ($f['TYPE'] == 'numeric')
                $html = '<input type="number" step="any" class="form-control" name="' . $name . '" required value="' . sic_h($val) . '">';
            else
                $html = '<input class="form-control" name="' . $name . '" required value="' . sic_h(str_replace('||', ' ', $val)) . '">';
            echo sic_field(sic_h($f['TITLE']), $html);
        }
        echo '</div>';
    }
    echo sic_card_close();
}

// ---- Block 2: the tutors
$tel = 'pattern="(.*[0-9]){10}.*" placeholder="819-555-1234"';
echo sic_card_open('parents', 'fa-phone', 'Tuteurs');
if (count($sic_children) > 1)
    echo '<p class="text-muted">Ces coordonnées valent pour tous vos enfants (' . sic_h(sic_list_fr(array_column($sic_children, 'FIRST_NAME'))) . ') : entrez-les une seule fois.</p>';
foreach ($sic_people as $pid => $c) {
    $pid = (int) $pid;
    $what = array();
    foreach (array('Primary' => 'tuteur primaire', 'Secondary' => 'tuteur secondaire') as $t => $label)
        if (!empty($c['ROLES'][$t]))
            $what[] = $label . ' ' . sic_de(sic_list_fr(array_unique($c['ROLES'][$t])));
    $mine = $pid == $sic_parent ? ' (vous)' : '';
    echo '<h6 class="text-primary">' . sic_h(sic_name($c)) . $mine . ' <small class="text-muted">— ' . sic_h(implode(', ', $what)) . '</small></h6><div class="row">';
    echo sic_field('Prénom', '<input class="form-control" name="sic[P][' . $pid . '][FIRST_NAME]" required maxlength="50" value="' . sic_h(sic_val(array('P', $pid, 'FIRST_NAME'), $c['FIRST_NAME'])) . '">', true, 4);
    echo sic_field('Nom', '<input class="form-control" name="sic[P][' . $pid . '][LAST_NAME]" required maxlength="50" value="' . sic_h(sic_val(array('P', $pid, 'LAST_NAME'), $c['LAST_NAME'])) . '">', true, 4);
    foreach ($sic_form_kids as $sid => $stu)
        foreach ($stu['CONTACTS'] as $sc)
            if ((int) $sc['PERSON_ID'] === $pid)
                echo sic_field('Lien avec ' . sic_h($stu['FIRST_NAME']), sic_select('sic[S][' . (int) $sid . "][REL][$pid]", $sic_rel, sic_val(array('S', $sid, 'REL', $sc['PERSON_ID']), $sc['RELATIONSHIP'])), true, 4);
    echo '</div><div class="row sic-phones-any">';
    echo sic_field('Cellulaire', '<input type="tel" class="form-control" data-sic-phone="' . $pid . '" name="sic[P][' . $pid . '][CELL_PHONE]" ' . $tel . ' value="' . sic_h(sic_val(array('P', $pid, 'CELL_PHONE'), $c['CELL_PHONE'])) . '">', false, 4);
    $pair = 'data-sic-phone="' . $pid . '" ';
    echo sic_field('Téléphone fixe', '<input type="tel" class="form-control" ' . $pair . 'name="sic[P][' . $pid . '][HOME_PHONE]" ' . $tel . ' value="' . sic_h(sic_val(array('P', $pid, 'HOME_PHONE'), $c['HOME_PHONE'])) . '">', false, 4);
    echo sic_field('Téléphone au travail', '<input type="tel" class="form-control" ' . $pair . 'name="sic[P][' . $pid . '][WORK_PHONE]" ' . $tel . ' value="' . sic_h(sic_val(array('P', $pid, 'WORK_PHONE'), $c['WORK_PHONE'])) . '">', false, 4);
    echo '</div><p class="help-block" style="margin-top:-6px">' . '<span class="text-danger sic-req">*</span> Cellulaire, fixe ou au travail : un seul numéro pour l\'un des parents/tuteurs suffit.' . '</p>';
    if (isset($sic_sec_people[$pid])) {
        echo '<label class="control-label">Adresse ' . sic_h(sic_de(sic_name($c))) . '</label>';
        echo sic_address_choice('P', $pid, 'Même adresse que la famille', $sic_sec_people[$pid], $sic_fam_on_file);
    }
}
echo sic_card_close();

if (!empty($sic_form_kids)) {
    // ---- Block 3: father and mother; names prefilled from the tutors whose relationship is Père / Mère
    echo sic_card_open('birth', 'fa-users', 'Renseignements sur le père et la mère', $sic_many ? '' : sic_h(sic_de($sic_form_kids[array_key_first($sic_form_kids)]['FIRST_NAME'])));
    echo '<p class="text-muted">Ils peuvent être différents des tuteurs. Si un renseignement est inconnu, écrivez « Inconnu ».' . ($sic_many ? ' Ce que vous écrivez pour un enfant est repris pour les autres si leur case est vide; vous pouvez le changer.' : '') . '</p>';
    foreach ($sic_form_kids as $sid => $stu) {
        $sid = (int) $sid;
        if ($sic_many)
            echo '<h6 class="text-primary">Père et mère ' . sic_h(sic_de($stu['FIRST_NAME'])) . '</h6>';
        foreach (SicBirthParentFields() as $key => $who) {
            $stored_name = (string) ($sic_row[$sid]['C' . $who['NAME']] ?? '');
            if (trim($stored_name) === '')
                foreach ($stu['CONTACTS'] as $c)
                    if (in_array($c['RELATIONSHIP'], $who['REL'], true) && trim($c['FIRST_NAME'] . $c['LAST_NAME']) !== '') {
                        $stored_name = trim($c['FIRST_NAME'] . ' ' . $c['LAST_NAME']);
                        break;
                    }
            $pays = sic_val(array('S', $sid, $key . '_PAYS'), $sic_row[$sid]['C' . $who['PAYS']] ?? '');
            $prov_stored = (string) ($sic_row[$sid]['C' . $who['PROV']] ?? '');
            $is_ca = SicIsCanada($pays);
            $req = ' required';
            $de = $who['LABEL'] == 'père' ? 'du père' : 'de la mère';
            $box = 'sic_pm_' . $sid . '_' . $key;
            echo '<div class="row">';
            echo sic_field('Nom ' . $de, '<input class="form-control" data-sicpm="' . $key . '_NOM" name="sic[S][' . $sid . '][' . $key . '_NOM]"' . $req . ' maxlength="255" placeholder="Prénom et nom" value="' . sic_h(sic_val(array('S', $sid, $key . '_NOM'), $stored_name)) . '">', true, 4);
            echo sic_field('Pays de naissance ' . $de, '<input class="form-control" list="sic_pays" data-sicpm="' . $key . '_PAYS" data-box="' . $box . '" oninput="sic_pays_change(this)" name="sic[S][' . $sid . '][' . $key . '_PAYS]"' . $req . ' maxlength="100" placeholder="ex. Canada" value="' . sic_h($pays) . '">', true, 4);
            echo '<div id="' . $box . '_ca"' . ($is_ca ? '' : ' style="display:none"') . '>'
                . sic_field('Province de naissance', sic_select('sic[S][' . $sid . '][' . $key . '_PROV]', $sic_provinces, sic_val(array('S', $sid, $key . '_PROV'), $is_ca ? SicProvinceCode($prov_stored) : ''), 'data-sicpm="' . $key . '_PROV"'), true, 4) . '</div>';
            echo '<div id="' . $box . '_other"' . ($is_ca ? ' style="display:none"' : '') . '>'
                . sic_field('Région ou ville de naissance', '<input class="form-control" data-sicpm="' . $key . '_REGION" name="sic[S][' . $sid . '][' . $key . '_REGION]" maxlength="255" value="' . sic_h(sic_val(array('S', $sid, $key . '_REGION'), $is_ca ? '' : $prov_stored)) . '">', true, 4) . '</div>';
            echo '</div>';
        }
    }
    echo sic_card_close();

    // ---- Block 4: emergency contact (the "Contact urgence" fields of the student's file)
    $urg_tel = 'type="tel" maxlength="30" placeholder="819-555-1234"';
    echo sic_card_open('emergency', 'fa-ambulance', 'Contact d\'urgence', $sic_many ? '' : 'pour ' . sic_h($sic_form_kids[array_key_first($sic_form_kids)]['FIRST_NAME']));
    echo '<p class="text-muted">Une autre personne que les tuteurs, à joindre si nous ne pouvons pas vous rejoindre.' . ($sic_many ? ' Ce que vous écrivez pour un enfant est repris pour les autres si leur case est vide; vous pouvez le changer.' : '') . '</p>';
    foreach ($sic_form_kids as $sid => $stu) {
        $sid = (int) $sid;
        $first = $stu['FIRST_NAME'];
        if ($sic_many)
            echo '<h6 class="text-primary">Pour ' . sic_h($first) . '</h6>';
        $urg = function ($k, $extra) use ($sid, $sic_row) {
            return '<input class="form-control" data-sicpm="URG_' . $k . '" name="sic[S][' . $sid . '][URG_' . $k . ']" ' . $extra . ' value="' . sic_h(sic_val(array('S', $sid, 'URG_' . $k), $sic_row[$sid]['C' . SicEmergencyFields()[$k]] ?? '')) . '">';
        };
        echo '<div class="row">';
        echo sic_field('Nom', $urg('NOM', 'required maxlength="255" placeholder="Prénom et nom"'), true, 6);
        echo sic_field('Lien avec ' . sic_h($first), $urg('LIEN', 'required maxlength="255" list="sic_liens" placeholder="ex. grand-mère"'), true, 6);
        echo '</div><div class="row sic-phones">';
        echo sic_field('Cellulaire', $urg('CELL', $urg_tel), false, 4);
        echo sic_field('Téléphone fixe', $urg('MAISON', $urg_tel), false, 4);
        echo sic_field('Téléphone au travail', $urg('TRAVAIL', $urg_tel), false, 4);
        echo '</div><p class="help-block" style="margin-top:-6px"><span class="text-danger sic-req">*</span> Au moins un numéro de téléphone est obligatoire.</p>';
    }
    echo sic_card_close();

    // ---- Block 5: health and allergies, as on the school's paper form (« Médical CADO »)
    echo sic_card_open('health', 'fa-heartbeat', 'Santé et allergies', $sic_many ? '' : sic_h($sic_form_kids[array_key_first($sic_form_kids)]['FIRST_NAME']));
    echo '<p class="text-muted">Répondez Oui ou Non à chaque question. Si vous répondez Oui, précisez dans la case en dessous.</p>';
    foreach ($sic_form_kids as $sid => $stu) {
        $sid = (int) $sid;
        if ($sic_many)
            echo '<h6 class="text-primary">' . sic_h($stu['FIRST_NAME']) . '</h6>';
        $hrow = DBGet(DBQuery("SELECT * FROM students WHERE STUDENT_ID=$sid"));
        $hrow = $hrow[1];
        echo '<input type="hidden" name="sic[S][' . $sid . '][H][0]" value="1">';
        echo SicHealthHtml(
            function ($id) use ($sid) { return 'sic[S][' . $sid . '][H][' . (int) $id . ']'; },
            function ($id) use ($sid, $hrow) { return sic_val(array('S', $sid, 'H', $id), $hrow['CUSTOM_' . (int) $id] ?? ''); },
            false, !empty($stu['STRICT']));
    }
    echo sic_card_close();
}

// Relationships offered while typing for the emergency contact (anything else can be typed)
echo '<datalist id="sic_liens">';
foreach (SicEmergencyRelations() as $lien_opt)
    echo '<option value="' . sic_h($lien_opt) . '">';
echo '</datalist>';

// Countries offered while typing (any other country can be typed)
echo '<datalist id="sic_pays">';
foreach (SicCountries() as $pays_opt)
    echo '<option value="' . sic_h($pays_opt) . '">';
echo '</datalist>';

echo '</form></div></div>';
?>
<script>
// "Adresse de la famille" / "Autre adresse": show the person's own address fields only for "Autre adresse"
// Country of birth: the province list for Canada, a free "region or city" field elsewhere
function sic_pays_change(input) {
    var ca = $.trim(input.value).toLowerCase() === 'canada';
    $('#' + $(input).data('box') + '_ca').toggle(ca);
    $('#' + $(input).data('box') + '_other').toggle(!ca);
    if (typeof sic_mark_missing === 'function') sic_mark_missing();
}

// Several children: what is typed about the father / mother or the emergency contact of one child is copied to the
// other children's same field only while that field is empty, or was filled by this copy and not changed since.
// A value already saved or typed for a child is never overwritten, so two children can have different parents.
$(document).on('input change', '[data-sicpm]', function () {
    var key = $(this).data('sicpm'), val = $(this).val(), me = this;
    $(this).removeData('sic-copied-from');   // typed here: this child's own value from now on
    $('[data-sicpm="' + key + '"]').not(me).each(function () {
        if ($(this).val() === '' || $(this).data('sic-copied-from') === me) {
            $(this).val(val).data('sic-copied-from', me);
            if (key.slice(-5) === '_PAYS') sic_pays_change(this);
        }
    });
});

function sic_addr_mode(radio) {
    $('#' + $(radio).data('box')).toggle(radio.value === 'other' && radio.checked);
    sic_mark_missing();
}

// Expiry of the health insurance card: year and month, this month or later, at most 10 years ahead
// (same rules as SicRamqExpiryError() on save). The message replaces the help text while it is wrong.
function sic_expiry_check(input) {
    var v = $.trim(input.value), now = $(input).data('sic-expiry'), help = $(input).siblings('.help-block'), err = '', m, ym = '';
    if (help.data('text') === undefined) help.data('text', help.html());
    if ((m = v.match(/^(\d{4})\s*[-\/. ]?\s*(\d{1,2})$/)) || (m = v.match(/^(\d{1,2})\s*[-\/. ]\s*(\d{4})$/))) {
        var y = +(m[1].length === 4 ? m[1] : m[2]), mo = +(m[1].length === 4 ? m[2] : m[1]);
        if (mo >= 1 && mo <= 12 && y >= 2000 && y <= 2099) ym = y + '-' + (mo < 10 ? '0' : '') + mo;
    }
    if (v === '') err = '';
    else if (ym === '') err = 'Entrez l\'année et le mois, par exemple 2028-05.';
    else if (ym < now) err = 'Cette carte est expirée : entrez la date de la nouvelle carte.';
    else if (ym > (+now.slice(0, 4) + 10) + now.slice(4)) err = 'Cette date est trop loin dans le futur : vérifiez l\'année.';
    $(input).toggleClass('sic-missing', err !== '').closest('.form-group').toggleClass('sic-bad', err !== '');
    help.html(err !== '' ? '<i class="fa fa-exclamation-circle"></i> ' + err : help.data('text'));
    return err === '';
}

// Required fields still empty are highlighted in red (fields shown with a red *, the health questions
// not answered and the details of a Oui), and the save bar says how many are left
function sic_mark_missing() {
    var form = $('#sic_form'), left = 0;
    form.find('.sic-missing').removeClass('sic-missing'); form.find('.sic-missing-note').removeClass('sic-missing-note');
    form.find('.form-group').each(function () {
        if (!$(this).children('.control-label').find('.sic-req').length || !this.offsetParent) return;
        var f = $(this).find('input:not([type=hidden]),select,textarea').filter(function () { return this.offsetParent !== null; });
        if (f.length && f.filter(function () { return $.trim(this.value) === ''; }).length) { $(this).addClass('sic-missing'); left++; }
    });
    // a row of phones where one number is enough (emergency contact): red when all are empty
    form.find('.row.sic-phones').each(function () {
        if (!this.offsetParent) return;
        var f = $(this).find('input:not([type=hidden])');
        if (f.length && !f.filter(function () { return $.trim(this.value) !== ''; }).length) {
            $(this).find('.form-group').addClass('sic-missing');
            $(this).next('.help-block').addClass('sic-missing-note');
            left++;
        }
    });
    // the guardians' phones: one number for any of them is enough, so all are red when none is filled
    var any = form.find('.row.sic-phones-any').filter(function () { return this.offsetParent !== null; });
    if (any.length && !any.find('input:not([type=hidden])').filter(function () { return $.trim(this.value) !== ''; }).length) {
        any.find('.form-group').addClass('sic-missing');
        any.next('.help-block').addClass('sic-missing-note');
        left++;
    }
    form.find('.sich-q').each(function () {
        if (!$(this).find('.sic-req').length) return;
        var r = $(this).find('input[type=radio]');
        if (!r.filter(':checked').length) { $(this).addClass('sic-missing'); left++; return; }
        var d = $(this).find('.sich-d input');
        if (r.filter(':checked').val() === 'Oui' && d.length && $.trim(d.val()) === '') { d.addClass('sic-missing'); $(this).addClass('sic-missing'); left++; }
    });
    form.find('[data-sic-expiry]').each(function () { if (this.offsetParent && $.trim(this.value) !== '' && !sic_expiry_check(this)) left++; });
    $('#sic_left').toggleClass('done', left === 0)
        .html(left === 0 ? '<i class="fa fa-check"></i> Tous les champs obligatoires sont remplis.'
            : '<i class="fa fa-exclamation-circle"></i> ' + left + (left > 1 ? ' champs obligatoires à remplir' : ' champ obligatoire à remplir'));
}
$(document).off('.sicmiss')
    .on('input.sicmiss change.sicmiss', '.sicp input, .sicp select, .sicp textarea', function () { sic_mark_missing(); });
sic_mark_missing();

// ---- Background save (2026-12-30): a field is saved when the parent leaves it (the « change »
// event: after typing, when the field loses focus; at once for lists and Oui / Non). It is sent with
// its group, so the server has what it needs and nothing else is touched. Saves go one at a time.
var SIC_ADDR = /\[(FAM_)?(STREET|STREET2|CITY|STATE|ZIP)\]$|\[(HOME_MODE|ADDR_MODE)\]$/;
function sic_group(el) {
    var form = $('#sic_form'), n = el.name || '', m;
    if (SIC_ADDR.test(n))  // an address: all the addresses and choices (they depend on the family address)
        return form.find('input,select').filter(function () { return SIC_ADDR.test(this.name || ''); });
    if ((m = n.match(/^sic\[P\]\[(\d+)\]\[(FIRST_NAME|LAST_NAME|CELL_PHONE|HOME_PHONE|WORK_PHONE)\]$/)))
        return form.find('[name^="sic[P][' + m[1] + ']["]').filter(function () { return /\[(FIRST_NAME|LAST_NAME|CELL_PHONE|HOME_PHONE|WORK_PHONE)\]$/.test(this.name); });
    if ((m = n.match(/^sic\[S\]\[(\d+)\]\[URG_/)))
        return form.find('[name^="sic[S][' + m[1] + '][URG_"]');
    if ((m = n.match(/^sic\[S\]\[(\d+)\]\[([A-Z]+)_(NOM|PAYS|PROV|REGION)\]$/)))
        return form.find('[name^="sic[S][' + m[1] + '][' + m[2] + '_"]');
    return $(el);
}
var sic_queue = $.Deferred().resolve().promise(), sic_busy = 0;
function sic_status(cls, html) { $('#sic_status').attr('class', 'sic-status ' + cls).html(html); }
function sic_autosave(fields) {
    fields = $(fields).filter('[name^="sic["]');
    if (!fields.length) return sic_queue;
    var data = fields.serialize(), url = $('#sic_form').attr('action').replace('modfunc=save', 'modfunc=autosave');
    sic_busy++;
    sic_status('', '<i class="fa fa-spinner fa-spin"></i> Enregistrement…');
    sic_queue = sic_queue.then(function () {
        return $.post(url, data).then(function (html) {
            var m = /<!--SICJSON([\s\S]*?)SICJSON-->/.exec(html), r = m ? JSON.parse(m[1]) : null;
            fields.closest('.row').next('.sic-err').remove();
            if (!r) {
                sic_status('err', '<i class="fa fa-exclamation-triangle"></i> Non enregistré : votre session a peut-être expiré. Reconnectez-vous.');
                return;
            }
            fields.removeData('sic-dirty');
            if (r.kids) $('.sic-kids').first().replaceWith(r.kids);   // children cards: what is still missing
            if (r.errors.length) {
                fields.last().closest('.row').after('<div class="sic-err"><i class="fa fa-exclamation-circle"></i> ' + $('<div>').text(r.errors.join(' ')).html() + '</div>');
                sic_status('err', '<i class="fa fa-exclamation-triangle"></i> Une valeur n\'a pas été enregistrée : voir le message en rouge.');
            } else {
                var t = new Date();
                sic_status('ok', '<i class="fa fa-check"></i> Enregistré à ' + t.getHours() + ' h ' + ('0' + t.getMinutes()).slice(-2)
                    + (r.complete ? ' — le dossier est complet, cliquez sur Terminer.' : ''));
            }
        }, function () {
            sic_status('err', '<i class="fa fa-exclamation-triangle"></i> Non enregistré : vérifiez votre connexion Internet, puis modifiez le champ à nouveau.');
        }).always(function () { sic_busy--; });
    });
    return sic_queue;
}
$(document).off('.sicsave')
    .on('input.sicsave', '#sic_form input, #sic_form textarea', function () { $(this).data('sic-dirty', 1); })
    .on('change.sicsave', '#sic_form input, #sic_form select, #sic_form textarea', function () {
        var f = sic_group(this), key = $(this).data('sicpm');
        // a value copied to the other children (father / mother, emergency contact) is saved for them too
        var me = this;
        if (key) $('[data-sicpm="' + key + '"]').not(this).each(function () { if ($(this).data('sic-copied-from') === me) f = f.add(sic_group(this)); });
        sic_autosave(f);
    });
// an address choice that is preselected but not on file yet (see sic_address_choice()): save it now
$(function () {
    var el = $('#sic_form [data-sic-save-now]:checked').first();
    if (el.length) sic_autosave(sic_group(el[0]));
});
// fields typed but not saved yet (e.g. the page is left while still in a field)
function sic_dirty() { return $('#sic_form').find('input,textarea').filter(function () { return $(this).data('sic-dirty'); }); }
function sic_flush() {
    var d = sic_dirty(), f = $();
    d.each(function () { f = f.add(sic_group(this)); });
    return f.length ? sic_autosave(f) : sic_queue;
}
$(window).off('beforeunload.sicsave').on('beforeunload.sicsave', function () {
    if (!document.getElementById('sic_form')) return;
    if (sic_busy || sic_dirty().length) return 'Des réponses ne sont pas encore enregistrées.';
});
// « Se déconnecter »: save what is pending first
function sic_leave(href) {
    if (document.activeElement) $(document.activeElement).trigger('blur');
    sic_flush().always(function () { window.location = href; });
    return false;
}
// « Terminer »: save what is pending, then show the page again: « Merci » when the file is complete,
// otherwise the same page with what is still missing in red
function sic_finish() {
    if (document.activeElement) $(document.activeElement).trigger('blur');
    $('#sic_btn').prop('disabled', true);
    $('#loading-image').show();
    sic_flush().always(function () {
        // plain address: openSIS refuses a query string with « % » (validateQueryString) and sends back the home page
        $.get('Ajax.php?modname=miscellaneous/CompleteStudentInfo.php&sic_done=1').done(function (html) {
            $('#content').html(html);
            window.scrollTo(0, 0);
        }).always(function () {
            $('#loading-image').hide();
            $('#sic_btn').prop('disabled', false);
        });
    });
}
</script>
