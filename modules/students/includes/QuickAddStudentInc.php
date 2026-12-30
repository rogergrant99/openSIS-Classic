<?php
// Short "Ajouter un élève" form for staff (2026-12-25).
//
// Staff enter only: first name, middle name (optional), last name, birth date, grade, the primary contact
// (first name, last name, relationship, Portail username = email, password) and,
// optionally, a secondary contact. The student is enrolled right away. The parents fill in
// everything else on their first sign-in (see functions/StudentInfoCompletionFnc.php).
//
// Included from modules/students/Student.php when an admin opens "Ajouter un élève".
// It is the only way to add a student (the full openSIS form is no longer offered, 2026-12-26).

include_once(dirname(__FILE__) . '/../../../functions/PasswordHashFnc.php');
include_once(dirname(__FILE__) . '/../../../lang/language.php');

$qa_types = array('PRIMARY' => 'Tuteur primaire', 'SECONDARY' => 'Tuteur secondaire');
$qa_relations = SicRelationshipOptions();
$qa_grades = DBGet(DBQuery("SELECT ID,TITLE FROM school_gradelevels WHERE SCHOOL_ID='" . (int) UserSchool() . "' ORDER BY SORT_ORDER,TITLE"));
$qa_errors = array();
$qa_notes = array();
// "Today" from the database, the same clock the parent sign-in check uses (CURRENT_DATE >= START_DATE).
// PHP's date() runs in UTC, so in the evening it is already tomorrow and the enrollment would not
// have started yet when the parent signs in.
$qa_today_row = DBGet(DBQuery("SELECT CURDATE() AS TODAY"));
$qa_today = $qa_today_row[1]['TODAY'];
$qa = array();

function qa_h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function qa_post($name)
{
    return isset($_POST['qa'][$name]) && !is_array($_POST['qa'][$name]) ? trim(strip_tags($_POST['qa'][$name])) : '';
}

// Find who already holds a username: array('PROFILE_ID'=>..,'USER_ID'=>..) or null
function qa_username_owner($username)
{
    $rows = DBGet(DBQuery("SELECT USER_ID,PROFILE_ID FROM login_authentication WHERE LOWER(USERNAME)=LOWER('" . SicEsc($username) . "') LIMIT 1"));
    return empty($rows) ? null : $rows[1];
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && clean_param($_REQUEST['qa_save'], PARAM_ALPHA) == 'Y') {
    foreach (array('FIRST_NAME', 'MIDDLE_NAME', 'LAST_NAME', 'BIRTHDATE', 'GRADE_ID') as $f)
        $qa[$f] = qa_post($f);
    foreach ($qa_types as $t => $label)
        foreach (array('FIRST_NAME', 'LAST_NAME', 'RELATIONSHIP', 'USERNAME', 'PASSWORD') as $f)
            $qa[$t][$f] = qa_post($t . '_' . $f);

    // ---- Student
    if ($qa['FIRST_NAME'] === '')
        $qa_errors[] = 'Le prénom de l\'étudiant est obligatoire.';
    if ($qa['LAST_NAME'] === '')
        $qa_errors[] = 'Le nom de l\'étudiant est obligatoire.';
    if (mb_strlen($qa['FIRST_NAME']) > 50 || mb_strlen($qa['MIDDLE_NAME']) > 50 || mb_strlen($qa['LAST_NAME']) > 50)
        $qa_errors[] = 'Le prénom, le deuxième prénom et le nom de l\'étudiant ne peuvent dépasser 50 caractères.';
    $bd = DateTime::createFromFormat('!Y-m-d', $qa['BIRTHDATE']);
    if (!$bd || $bd->format('Y-m-d') !== $qa['BIRTHDATE'])
        $qa_errors[] = 'La date de naissance est obligatoire.';
    elseif ($qa['BIRTHDATE'] > $qa_today)
        $qa_errors[] = 'La date de naissance ne peut pas être dans le futur.';
    $grade_ok = false;
    foreach ((array) $qa_grades as $g)
        if ((string) $g['ID'] === $qa['GRADE_ID'])
            $grade_ok = true;
    if (!$grade_ok)
        $qa_errors[] = 'Le niveau scolaire est obligatoire.';

    if (empty($qa_errors)) {
        $dup = DBGet(DBQuery("SELECT STUDENT_ID FROM students WHERE LOWER(FIRST_NAME)=LOWER('" . SicEsc($qa['FIRST_NAME']) . "') AND LOWER(LAST_NAME)=LOWER('" . SicEsc($qa['LAST_NAME']) . "') AND BIRTHDATE='" . SicEsc($qa['BIRTHDATE']) . "'"));
        if (!empty($dup) && qa_post('ALLOW_DUPLICATE') != 'Y')
            $qa_errors[] = 'Un étudiant portant ce nom et cette date de naissance existe déjà (n° ' . (int) $dup[1]['STUDENT_ID'] . '). Cochez « Créer quand même » si ce n\'est pas le même étudiant.';
    }

    // ---- Contacts
    $qa_people = array(); // type => array('person_id' => existing id or null, ...)
    foreach ($qa_types as $t => $label) {
        $c = $qa[$t];
        $filled = ($c['FIRST_NAME'] . $c['LAST_NAME'] . $c['USERNAME'] . $c['PASSWORD'] . $c['RELATIONSHIP']) !== '';
        if ($t == 'SECONDARY' && !$filled)
            continue;

        $owner = null;
        if ($c['USERNAME'] === '')
            $qa_errors[] = "$label : le nom d'utilisateur (courriel) est obligatoire.";
        elseif (!filter_var($c['USERNAME'], FILTER_VALIDATE_EMAIL) || mb_strlen($c['USERNAME']) > 100)
            $qa_errors[] = "$label : le nom d'utilisateur doit être une adresse courriel valide.";
        else {
            $owner = qa_username_owner($c['USERNAME']);
            if ($owner && (int) $owner['PROFILE_ID'] != 4)
                $qa_errors[] = "$label : ce nom d'utilisateur est déjà utilisé par un compte qui n'est pas un parent.";
            elseif (!$owner) {
                $contact_only = DBGet(DBQuery("SELECT STAFF_ID FROM people WHERE LOWER(EMAIL)=LOWER('" . SicEsc($c['USERNAME']) . "') LIMIT 1"));
                if (!empty($contact_only))
                    $qa_errors[] = "$label : ce courriel appartient déjà à un contact sans accès au Portail. Utilisez un autre courriel, ou, après l'inscription, reliez ce contact avec « Ajouter un contact » (même courriel) dans l'onglet « Informations générales ».";
            }
        }
        if ($c['RELATIONSHIP'] === '' || !array_key_exists($c['RELATIONSHIP'], $qa_relations))
            $qa_errors[] = "$label : le lien avec l'étudiant est obligatoire.";

        if ($owner && (int) $owner['PROFILE_ID'] == 4) {
            // Parent already has a Portail account (brother or sister already at school): link it
            $qa_people[$t] = array('person_id' => (int) $owner['USER_ID']);
        } else {
            if ($c['FIRST_NAME'] === '' || $c['LAST_NAME'] === '')
                $qa_errors[] = "$label : le prénom et le nom sont obligatoires.";
            if (mb_strlen($c['PASSWORD']) < 8)
                $qa_errors[] = "$label : le mot de passe doit avoir au moins 8 caractères.";
            $qa_people[$t] = array('person_id' => null);
        }
    }
    if (isset($qa_people['SECONDARY']) && strcasecmp($qa['PRIMARY']['USERNAME'], $qa['SECONDARY']['USERNAME']) === 0)
        $qa_errors[] = 'Les deux tuteurs doivent avoir des noms d\'utilisateur différents.';

    // ---- Enrollment settings
    $syear = (int) UserSyear();
    $school = (int) UserSchool();
    $code = DBGet(DBQuery("SELECT ID FROM student_enrollment_codes WHERE SYEAR=$syear AND TYPE='Add' ORDER BY ID LIMIT 1"));
    $cal = DBGet(DBQuery("SELECT CALENDAR_ID FROM school_calendars WHERE SYEAR=$syear AND SCHOOL_ID=$school ORDER BY DEFAULT_CALENDAR='Y' DESC,CALENDAR_ID LIMIT 1"));
    if (empty($code))
        $qa_errors[] = 'Aucun code d\'inscription de type « Add » pour cette année scolaire.';
    if (empty($cal))
        $qa_errors[] = 'Aucun calendrier pour cette école et cette année scolaire.';

    if (empty($qa_errors)) {
        $year_start = DBGet(DBQuery("SELECT START_DATE FROM school_years WHERE SYEAR=$syear AND SCHOOL_ID=$school"));
        $start = (!empty($year_start) && $year_start[1]['START_DATE'] > $qa_today) ? $year_start[1]['START_DATE'] : $qa_today;

        SicStrictFromStudentId(); // sets the "new students" starting point before the first one is created
        mysqli_begin_transaction($connection);
        DBQuery("INSERT INTO students (FIRST_NAME,MIDDLE_NAME,LAST_NAME,BIRTHDATE) VALUES ('" . SicEsc($qa['FIRST_NAME']) . "'," . ($qa['MIDDLE_NAME'] !== '' ? "'" . SicEsc($qa['MIDDLE_NAME']) . "'" : 'NULL') . ",'" . SicEsc($qa['LAST_NAME']) . "','" . SicEsc($qa['BIRTHDATE']) . "')");
        $new_id = (int) mysqli_insert_id($connection);
        // A student row in login_authentication is needed by the student pages, even without a login
        DBQuery("INSERT INTO login_authentication (PROFILE_ID,USER_ID) VALUES (3,$new_id)");
        DBQuery("INSERT INTO student_enrollment (SYEAR,SCHOOL_ID,STUDENT_ID,GRADE_ID,START_DATE,ENROLLMENT_CODE,NEXT_SCHOOL,CALENDAR_ID) VALUES ($syear,$school,$new_id," . (int) $qa['GRADE_ID'] . ",'$start'," . (int) $code[1]['ID'] . ",$school," . (int) $cal[1]['CALENDAR_ID'] . ")");
        DBQuery("INSERT INTO medical_info (STUDENT_ID,SYEAR,SCHOOL_ID) VALUES ($new_id,$syear,$school)");

        foreach ($qa_people as $t => $p) {
            $c = $qa[$t];
            $person_id = $p['person_id'];
            if (!$person_id) {
                DBQuery("INSERT INTO people (CURRENT_SCHOOL_ID,FIRST_NAME,LAST_NAME,EMAIL,PROFILE,PROFILE_ID) VALUES ($school,'" . SicEsc($c['FIRST_NAME']) . "','" . SicEsc($c['LAST_NAME']) . "','" . SicEsc(strtolower($c['USERNAME'])) . "','parent',4)");
                $person_id = (int) mysqli_insert_id($connection);
                DBQuery("INSERT INTO login_authentication (USER_ID,USERNAME,PASSWORD,PROFILE_ID) VALUES ($person_id,'" . SicEsc(strtolower($c['USERNAME'])) . "','" . SicEsc(GenerateNewHash($c['PASSWORD'])) . "',4)");
            } else {
                $qa_notes[] = $qa_types[$t] . ' : ' . qa_h($c['USERNAME']) . ' avait déjà un compte parent. Il a été relié à l\'étudiant et son mot de passe n\'a pas changé.';
            }
            DBQuery("INSERT INTO students_join_people (STUDENT_ID,PERSON_ID,EMERGENCY_TYPE,RELATIONSHIP) VALUES ($new_id,$person_id,'" . ($t == 'PRIMARY' ? 'Primary' : 'Secondary') . "','" . SicEsc($c['RELATIONSHIP']) . "')");
        }
        mysqli_commit($connection);

        $_SESSION['student_id'] = $new_id;
        $_SESSION['total_stu'] = $_SESSION['total_stu'] + 1;

        echo '<div class="panel panel-default"><div class="panel-body">';
        echo '<div class="alert alert-success">Étudiant créé et inscrit : <b>' . qa_h(implode(' ', array_filter(array($qa['FIRST_NAME'], $qa['MIDDLE_NAME'], $qa['LAST_NAME']), 'strlen'))) . '</b> (n° ' . $new_id . ').<br>Les parents compléteront le dossier (adresse, téléphones, etc.) à leur première connexion au Portail.</div>';
        foreach ($qa_notes as $n)
            echo '<div class="alert alert-info">' . $n . '</div>';
        echo '<a href="javascript:void(0)" class="btn btn-primary" onclick="check_content(\'Ajax.php?modname=students/Student.php&include=GeneralInfoInc&category_id=1&student_id=' . $new_id . '\');">Ouvrir le dossier de l\'étudiant</a> ';
        echo '<a href="javascript:void(0)" class="btn btn-default" onclick="check_content(\'Ajax.php?modname=students/Student.php&include=GeneralInfoInc&student_id=new\');">Ajouter un autre étudiant</a>';
        echo '</div></div>';
        return;
    }
}

// ---------------------------------------------------------------- Family suggestions
// Students enrolled this school year with their parents who have a Portail account (first Primary
// and first Secondary contact, as openSIS shows them). The page filters this list as the last name
// is typed (the student's or a parent's last name, accents and hyphens ignored), so a brother's or
// sister's parents can be reused in one click; a parent already holding an account is linked
// (password unchanged).
function qa_families()
{
    $syear = (int) UserSyear();
    $rows = DBGet(DBQuery("SELECT s.STUDENT_ID,s.FIRST_NAME,s.LAST_NAME,
            (SELECT g.TITLE FROM student_enrollment se2 JOIN school_gradelevels g ON g.ID=se2.GRADE_ID
             WHERE se2.STUDENT_ID=s.STUDENT_ID AND se2.SYEAR=$syear ORDER BY se2.START_DATE DESC LIMIT 1) AS GRADE,
            sjp.EMERGENCY_TYPE,sjp.RELATIONSHIP,p.STAFF_ID,p.FIRST_NAME AS P_FIRST,p.LAST_NAME AS P_LAST,la.USERNAME
        FROM students s
        JOIN students_join_people sjp ON sjp.STUDENT_ID=s.STUDENT_ID AND sjp.EMERGENCY_TYPE IN ('Primary','Secondary')
        JOIN people p ON p.STAFF_ID=sjp.PERSON_ID
        JOIN login_authentication la ON la.USER_ID=p.STAFF_ID AND la.PROFILE_ID=4 AND la.USERNAME IS NOT NULL AND la.USERNAME<>''
        WHERE (s.IS_DISABLE IS NULL OR s.IS_DISABLE<>'Y')
        AND EXISTS (SELECT 1 FROM student_enrollment se WHERE se.STUDENT_ID=s.STUDENT_ID AND se.SYEAR=$syear
                    AND (se.END_DATE IS NULL OR se.END_DATE='0000-00-00' OR se.END_DATE>=CURDATE()))
        ORDER BY s.LAST_NAME,s.FIRST_NAME,s.STUDENT_ID,FIELD(sjp.EMERGENCY_TYPE,'Primary','Secondary'),sjp.ID"));
    $out = array();
    foreach ((array) $rows as $r) {
        $sid = (int) $r['STUDENT_ID'];
        if (!isset($out[$sid]))
            $out[$sid] = array('name' => trim($r['FIRST_NAME'] . ' ' . $r['LAST_NAME']), 'last' => (string) $r['LAST_NAME'], 'grade' => (string) $r['GRADE'], 'PRIMARY' => null, 'SECONDARY' => null);
        $t = $r['EMERGENCY_TYPE'] == 'Primary' ? 'PRIMARY' : 'SECONDARY';
        if ($out[$sid][$t] === null) // first contact of each type only, like openSIS
            $out[$sid][$t] = array('first' => (string) $r['P_FIRST'], 'last' => (string) $r['P_LAST'], 'rel' => (string) $r['RELATIONSHIP'], 'user' => strtolower((string) $r['USERNAME']));
    }
    return array_values($out);
}

// ---------------------------------------------------------------- Form
function qa_input($name, $value, $type = 'text', $extra = '')
{
    return '<input type="' . $type . '" class="form-control" name="qa[' . $name . ']" value="' . qa_h($value) . '" ' . $extra . '>';
}

function qa_row($label, $field, $required = true)
{
    return '<div class="col-md-6"><div class="form-group"><label class="control-label col-md-4 text-right">' . $label . ($required ? ' <span class="text-danger">*</span>' : '') . '</label><div class="col-md-8">' . $field . '</div></div></div>';
}

echo '<div class="panel panel-default"><div class="panel-heading"><h6 class="panel-title">Ajouter un étudiant</h6></div>';
echo '<div class="panel-body">';
echo '<p class="text-muted">Entrez seulement l\'essentiel : l\'étudiant est inscrit tout de suite. À sa première connexion au Portail, le parent devra compléter le reste du dossier (adresse, téléphones, etc.).</p>';

if (!empty($qa_errors)) {
    echo '<div class="alert alert-danger"><b>Impossible d\'enregistrer :</b><ul>';
    foreach ($qa_errors as $e)
        echo '<li>' . qa_h($e) . '</li>';
    echo '</ul></div>';
}

echo '<form id="qa_form" class="form-horizontal" autocomplete="off" action="Ajax.php?modname=students/Student.php&include=GeneralInfoInc&student_id=new" method="post" novalidate onsubmit="return qa_submit(this);">';
echo '<input type="hidden" name="qa_save" value="Y">';

echo '<h6 class="text-primary">Étudiant</h6><div class="row">';
echo qa_row('Prénom', qa_input('FIRST_NAME', $qa['FIRST_NAME'], 'text', 'required maxlength="50"'));
echo qa_row(_middleName, qa_input('MIDDLE_NAME', $qa['MIDDLE_NAME'], 'text', 'maxlength="50"'), false);
echo '</div><div class="row">';
echo qa_row('Nom', qa_input('LAST_NAME', $qa['LAST_NAME'], 'text', 'required maxlength="50"'));
echo qa_row('Date de naissance', qa_input('BIRTHDATE', $qa['BIRTHDATE'], 'date', 'required max="' . $qa_today . '"'));
echo '</div><div class="row">';
$opts = '<option value="">-- Choisir --</option>';
foreach ((array) $qa_grades as $g)
    $opts .= '<option value="' . (int) $g['ID'] . '"' . ((string) $g['ID'] === (string) $qa['GRADE_ID'] ? ' selected' : '') . '>' . qa_h($g['TITLE']) . '</option>';
echo qa_row('Niveau scolaire', '<select class="form-control" name="qa[GRADE_ID]" required>' . $opts . '</select>');
echo '</div>';
echo '<div id="qa_suggest" style="display:none;margin-bottom:15px"></div>';
if (!empty($qa_errors) && strpos(implode(' ', $qa_errors), 'Créer quand même') !== false)
    echo '<div class="row"><div class="col-md-12"><label class="checkbox-inline"><input type="checkbox" name="qa[ALLOW_DUPLICATE]" value="Y"> Créer quand même</label></div></div>';

foreach ($qa_types as $t => $label) {
    $req = $t == 'PRIMARY';
    echo '<h6 class="text-primary" style="margin-top:20px">' . $label . ($req ? '' : ' <small class="text-muted">(facultatif)</small>') . '</h6>';
    $r = $req ? 'required' : 'data-qa-sec="1"';
    echo '<div class="row">';
    echo qa_row('Prénom', qa_input($t . '_FIRST_NAME', $qa[$t]['FIRST_NAME'], 'text', $r), $req);
    echo qa_row('Nom', qa_input($t . '_LAST_NAME', $qa[$t]['LAST_NAME'], 'text', $r), $req);
    echo '</div><div class="row">';
    $opts = '<option value="">-- Choisir --</option>';
    foreach ($qa_relations as $k => $v)
        $opts .= '<option value="' . qa_h($k) . '"' . ($k === $qa[$t]['RELATIONSHIP'] ? ' selected' : '') . '>' . qa_h($v) . '</option>';
    echo qa_row('Lien avec l\'étudiant', '<select class="form-control" name="qa[' . $t . '_RELATIONSHIP]" ' . $r . '>' . $opts . '</select>', $req);
    echo '</div><div class="row">';
    echo qa_row('Nom d\'utilisateur', qa_input($t . '_USERNAME', $qa[$t]['USERNAME'], 'email', $r . ' placeholder="courriel du parent" autocomplete="off" data-qa-user="' . $t . '"') . '<span class="help-block text-success" id="qa_known_' . $t . '" style="display:none"></span><span class="help-block">Le nom d\'utilisateur est le courriel du parent (le code de connexion y est envoyé). Si ce parent a déjà un compte, il sera relié à l\'étudiant.</span>', $req);
    echo qa_row('Mot de passe', qa_input($t . '_PASSWORD', '', 'password', ($req ? '' : 'data-qa-sec="1" ') . 'minlength="8" autocomplete="new-password"') . '<span class="help-block">8 caractères minimum. Laisser vide si le parent a déjà un compte.</span>', $req);
    echo '</div>';
}

echo '<hr><button type="submit" id="qa_btn" class="btn btn-primary">Enregistrer et inscrire</button>';
echo '</form></div></div>';
echo '<script>var qa_families = ' . json_encode(qa_families(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
    . ' var qa_rel_labels = ' . json_encode($qa_relations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
?>
<script>
// ---- Family suggestions (see qa_families())
function qa_norm(v) {
    return String(v || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
}
function qa_tokens(v) {
    return qa_norm(v).split(/[\s\-']+/).filter(function (t) { return t.length >= 2; });
}
function qa_esc(v) {
    return $('<div>').text(v == null ? '' : String(v)).html();
}
// A last name matches when one of its words starts with one of the typed words
// ("Proulx" finds "Delarosbil-Proulx" and the parent "Philippe Proulx")
function qa_name_match(name, typed) {
    var words = qa_tokens(name);
    return typed.some(function (t) { return words.some(function (w) { return w.indexOf(t) === 0; }); });
}
function qa_contact_text(c) {
    if (!c) return '';
    var rel = qa_rel_labels[c.rel] || c.rel || '';
    return qa_esc(c.first + ' ' + c.last) + (rel ? ' (' + qa_esc(rel) + ')' : '') + ' <small class="text-muted">' + qa_esc(c.user) + '</small>';
}
function qa_show_suggestions() {
    var typed = qa_tokens($('#qa_form [name="qa[LAST_NAME]"]').val());
    var box = $('#qa_suggest');
    if (!typed.length) { box.hide().empty(); return; }
    var found = (qa_families || []).filter(function (f) {
        return qa_name_match(f.last, typed)
            || (f.PRIMARY && qa_name_match(f.PRIMARY.last, typed))
            || (f.SECONDARY && qa_name_match(f.SECONDARY.last, typed));
    });
    if (!found.length) { box.hide().empty(); return; }
    var more = found.length > 8 ? found.length - 8 : 0;
    var h = '<div class="panel panel-flat" style="border:1px solid #ddd"><div class="panel-body" style="padding:10px 15px">'
        + '<b>Frère ou sœur déjà à l\'école?</b> <span class="text-muted">Cliquez pour reprendre ses parents (leurs comptes du Portail seront reliés au nouvel étudiant).</span>'
        + '<table class="table table-condensed" style="margin:8px 0 0"><tbody>';
    found.slice(0, 8).forEach(function (f) {
        var i = qa_families.indexOf(f);
        h += '<tr><td style="width:28%"><b>' + qa_esc(f.name) + '</b>' + (f.grade ? '<br><small class="text-muted">' + qa_esc(f.grade) + '</small>' : '') + '</td>'
            + '<td>' + (f.PRIMARY ? 'Tuteur primaire : ' + qa_contact_text(f.PRIMARY) : '<span class="text-muted">Pas de tuteur primaire avec un compte</span>')
            + (f.SECONDARY ? '<br>Tuteur secondaire : ' + qa_contact_text(f.SECONDARY) : '') + '</td>'
            + '<td style="width:150px;text-align:right"><button type="button" class="btn btn-default btn-xs" onclick="qa_use_family(' + i + ')">Reprendre ces parents</button></td></tr>';
    });
    h += '</tbody></table>' + (more ? '<small class="text-muted">… et ' + more + ' autre(s) : précisez le nom.</small>' : '') + '</div></div>';
    box.html(h).show();
}
function qa_fill(t, c) {
    var f = $('#qa_form');
    f.find('[name="qa[' + t + '_FIRST_NAME]"]').val(c ? c.first : '');
    f.find('[name="qa[' + t + '_LAST_NAME]"]').val(c ? c.last : '');
    f.find('[name="qa[' + t + '_RELATIONSHIP]"]').val(c && qa_rel_labels[c.rel] ? c.rel : '');
    f.find('[name="qa[' + t + '_USERNAME]"]').val(c ? c.user : '');
    f.find('[name="qa[' + t + '_PASSWORD]"]').val('');
    qa_check_user(t);
}
function qa_use_family(i) {
    var fam = qa_families[i];
    qa_fill('PRIMARY', fam.PRIMARY);
    qa_fill('SECONDARY', fam.SECONDARY);
    $('#qa_form [name="qa[PRIMARY_FIRST_NAME]"]')[0].scrollIntoView({block: 'center'});
}
// Under a username: whose Portail account it already is (the password is then left unchanged)
function qa_check_user(t) {
    var u = qa_norm($('#qa_form [name="qa[' + t + '_USERNAME]"]').val());
    var kids = [], who = null;
    (qa_families || []).forEach(function (f) {
        ['PRIMARY', 'SECONDARY'].forEach(function (k) {
            if (f[k] && f[k].user === u) { who = f[k]; kids.push(f.name); }
        });
    });
    var el = $('#qa_known_' + t);
    if (!who) { el.hide().empty(); return; }
    el.html('<i class="fa fa-check"></i> Compte existant : ' + qa_esc(who.first + ' ' + who.last) + ', parent de ' + qa_esc(kids.join(', '))
        + '. Il sera relié au nouvel étudiant; son mot de passe ne change pas.').show();
}
$(function () {
    var timer = null;
    $('#qa_form [name="qa[LAST_NAME]"]').on('input', function () { clearTimeout(timer); timer = setTimeout(qa_show_suggestions, 250); });
    $('#qa_form [data-qa-user]').on('input', function () { qa_check_user($(this).data('qa-user')); });
    qa_show_suggestions();
    qa_check_user('PRIMARY');
    qa_check_user('SECONDARY');
});

// POST with jQuery (UTF-8, nothing in the URL) instead of openSIS's ajaxform, which sends
// the fields in the query string and mangles accents
// The form has novalidate so this runs before any browser check (the secondary contact's fields
// become required only once one of them is filled); reportValidity() then shows the messages.
function qa_submit(form) {
    // The secondary contact is optional, but once any field is filled its fields are required
    var sec = $(form).find('[data-qa-sec]');
    var any = sec.filter(function () { return $.trim(this.value) !== ''; }).length > 0;
    sec.each(function () {
        if (this.name.indexOf('PASSWORD') === -1) this.required = any;
    });
    if (!form.reportValidity()) return false;
    $('#qa_btn').prop('disabled', true);
    $('#loading-image').show();
    $.post(form.action, $(form).serialize()).done(function (data) {
        $('#content').html(data);
    }).always(function () {
        $('#loading-image').hide();
        $('#qa_btn').prop('disabled', false);
    });
    return false;
}
</script>
