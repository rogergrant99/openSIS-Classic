<?php
// Student file completion (2026-12-25)
//
// Staff create a student with a short form (modules/students/includes/QuickAddStudentInc.php):
// name, birth date, grade and the parent contacts with their Portail login. The parents fill in
// the rest the first time they sign in (modules/miscellaneous/CompleteStudentInfo.php).
//
// A student enrolled this school year is INCOMPLETE when any of these is missing:
//   - gender, and the code permanent (students.ALT_ID, 4 letters + 8 digits)
//   - a home address: street, city, province and postal code
//   - for each Primary / Secondary contact: first name, last name and relationship
//   - at least one phone number (cell, landline or work) for one of the two parents.
//     No email is asked: the Portail username is the email.
//   (Custody is no longer asked, user decision 2026-12-28.)

//   (The Secondary contact's address is offered on the page but is optional.)
//   - any student custom field marked "required" in openSIS (and not hidden)
//
// SicParentGate() (called from Modules.php and Ajax.php) sends a parent of an incomplete
// student to the completion page, whatever page they asked for, until the file is complete.

define('SIC_PAGE', 'miscellaneous/CompleteStudentInfo.php');

// Values stored in students_join_people.RELATIONSHIP (same list as the full Addresses & Contacts tab)
function SicRelationshipOptions()
{
    return array(
        'Mother' => _mother,
        'Father' => _father,
        'Step Mother' => _stepMother,
        'Step Father' => _stepFather,
        'Grandmother' => _grandmother,
        'Grandfather' => _grandfather,
        'Legal Guardian' => _legalGuardian,
        'Other Family Member' => _otherFamilyMember,
    );
}

function SicEsc($value)
{
    global $connection;
    return mysqli_real_escape_string($connection, (string) $value);
}

function SicBlank($value)
{
    return trim((string) $value) === '';
}

// Required, visible student custom fields whose column exists in `students`
function SicRequiredCustomFields()
{
    static $fields = null;
    if ($fields !== null)
        return $fields;
    $fields = array();
    // the health insurance fields have their own place on the parent page
    $rows = DBGet(DBQuery("SELECT ID,TITLE,TYPE,SELECT_OPTIONS FROM custom_fields WHERE REQUIRED='Y' AND (HIDE IS NULL OR HIDE<>'Y') AND ID NOT IN (" . SIC_RAMQ_FIELD . "," . SIC_RAMQ_EXPIRY_FIELD . "," . SIC_PREV_SCHOOL_FIELD . ",4,5,6,7,8,14,15,16,17,18,19) ORDER BY CATEGORY_ID,SORT_ORDER,TITLE"));
    foreach ((array) $rows as $row) {
        $col = DBGet(DBQuery("SHOW COLUMNS FROM students WHERE FIELD='CUSTOM_" . (int) $row['ID'] . "'"));
        if (!empty($col))
            $fields[] = $row;
    }
    return $fields;
}

// Primary / Secondary contacts of a student, with their details: one per type, the first row,
// as the Addresses & Contacts tab shows it. Some students have extra copies of a contact (made by
// re-saving that tab, with no email or login); openSIS never shows them, so they are ignored here.
function SicStudentContacts($student_id)
{
    $student_id = (int) $student_id;
    $rows = DBGet(DBQuery("SELECT sjp.PERSON_ID,sjp.EMERGENCY_TYPE,sjp.RELATIONSHIP,p.FIRST_NAME,p.LAST_NAME,p.HOME_PHONE,p.WORK_PHONE,p.CELL_PHONE,p.EMAIL,
        (SELECT la.USERNAME FROM login_authentication la WHERE la.USER_ID=p.STAFF_ID AND la.PROFILE_ID=4 LIMIT 1) AS USERNAME
        FROM students_join_people sjp JOIN people p ON p.STAFF_ID=sjp.PERSON_ID
        WHERE sjp.STUDENT_ID=$student_id AND sjp.EMERGENCY_TYPE IN ('Primary','Secondary')
        ORDER BY FIELD(sjp.EMERGENCY_TYPE,'Primary','Secondary'),sjp.ID"));
    $out = array();
    foreach ((array) $rows as $row)
        if (!isset($out[$row['EMERGENCY_TYPE']]))
            $out[$row['EMERGENCY_TYPE']] = $row;
    return array_values($out);
}

// First student id held to the full rules (SicFullRules()) from the start. Stored in program_config
// the first time it is needed: one more than the highest student id at that moment, so on a
// server it is set when the code is deployed (the short form calls it before creating a student).
function SicStrictFromStudentId()
{
    static $first = null;
    if ($first !== null)
        return $first;
    $row = DBGet(DBQuery("SELECT VALUE FROM program_config WHERE PROGRAM='StudentInfoCompletion' AND TITLE='STRICT_FROM_STUDENT_ID' LIMIT 1"));
    if (!empty($row))
        return $first = (int) $row[1]['VALUE'];
    $max = DBGet(DBQuery("SELECT COALESCE(MAX(STUDENT_ID),0)+1 AS NEXT_ID FROM students"));
    $first = (int) $max[1]['NEXT_ID'];
    DBQuery("INSERT INTO program_config (PROGRAM,TITLE,VALUE) VALUES ('StudentInfoCompletion','STRICT_FROM_STUDENT_ID','$first')");
    return $first;
}

// True for a student created after this went live: the full rules apply from the start
function SicStrictRules($student_id)
{
    return (int) $student_id >= SicStrictFromStudentId();
}

// A parent chose « Compléter le dossier » on the child's Informations générales page (2026-12-29,
// user request): the file is then completed like a new student's (everything required, health
// included) and the parent is held on the completion page until it is. Stored in program_config
// (PROGRAM 'StudentInfoCompletionOptIn', TITLE = student id), forgotten once the file is complete.
function SicOptedIn($student_id)
{
    $student_id = (int) $student_id;
    $row = DBGet(DBQuery("SELECT 1 AS F FROM program_config WHERE PROGRAM='StudentInfoCompletionOptIn' AND TITLE='$student_id' LIMIT 1"));
    return !empty($row);
}

function SicMarkOptIn($student_id, $on = true)
{
    $student_id = (int) $student_id;
    DBQuery("DELETE FROM program_config WHERE PROGRAM='StudentInfoCompletionOptIn' AND TITLE='$student_id'");
    if ($on)
        DBQuery("INSERT INTO program_config (PROGRAM,TITLE,VALUE) VALUES ('StudentInfoCompletionOptIn','$student_id',CURDATE())");
}

// The new-student rules: a new student, or a file the parent chose to complete
function SicNewStudentRules($student_id)
{
    return SicStrictRules($student_id) || SicOptedIn($student_id);
}

// A full phone number: at least 10 digits
function SicPhoneOk($value)
{
    return strlen(preg_replace('/\D/', '', (string) $value)) >= 10;
}

// Québec code permanent: 4 letters + 8 digits (e.g. ABCD12345678)
function SicCodePermanentOk($value)
{
    return preg_match('/^[A-Z]{4}[0-9]{8}$/', strtoupper(trim((string) $value))) === 1;
}

// Health insurance (RAMQ) card, "Médical CADO" category (2026-12-27): the number in custom field 28
// (4 letters + 8 digits, stored in capitals without spaces) and its expiry in custom field 30
// (stored as AAAA-MM). Required on the parent page (see SicFullRules()).
define('SIC_RAMQ_FIELD', 28);
define('SIC_RAMQ_EXPIRY_FIELD', 30);

// "École précédente" (custom field 31, General Info, 2026-12-27): asked on the parent page, required
// only under the new-student rules (SicNewStudentRules(), user decision 2026-12-30).
define('SIC_PREV_SCHOOL_FIELD', 31);

// Emergency contact: someone other than the parents ("Contact urgence" category, 2026-12-28): name,
// relationship (free text) and phones. Name, relationship and one phone are required on the parent
// page (SicFullRules()).
function SicEmergencyFields()
{
    return array('NOM' => 4, 'LIEN' => 5, 'CELL' => 8, 'MAISON' => 6, 'TRAVAIL' => 7);
}

// Relationships offered while typing for the emergency contact (anything else can be typed)
function SicEmergencyRelations()
{
    return array('Grand-mère', 'Grand-père', 'Grands-parents', 'Tante', 'Oncle', 'Sœur', 'Frère', 'Marraine', 'Parrain', 'Belle-mère', 'Beau-père', 'Ami(e) de la famille', 'Voisin(e)');
}

// Father / mother of the student ("Parents" category, 2026-12-27): name, country of birth and, for
// Canada, the province of birth (stored as a code, QC, ON...), elsewhere the region or city.
// Required on the parent page (SicFullRules()).
function SicBirthParentFields()
{
    return array(
        'PERE' => array('NAME' => 14, 'PROV' => 15, 'PAYS' => 16, 'LABEL' => 'père', 'REL' => array('Father', 'Père')),
        'MERE' => array('NAME' => 17, 'PROV' => 18, 'PAYS' => 19, 'LABEL' => 'mère', 'REL' => array('Mother', 'Mère')),
    );
}

// "canada", " Canada ", "CANADA" -> true
function SicIsCanada($country)
{
    $v = strtolower(trim(html_entity_decode((string) $country, ENT_QUOTES, 'UTF-8')));
    return $v === 'canada';
}

// Missing for one parent: name or country, the province when born in Canada, the region or city elsewhere
function SicBirthParentComplete($name, $prov, $pays)
{
    if (SicBlank($name) || SicBlank($pays))
        return false;
    return SicIsCanada($pays) ? SicProvinceCode($prov) !== '' : !SicBlank($prov);
}

// TWO LEVELS OF RULES (2026-12-27, user decision):
//  - basic rules (sex, code permanent, home address, contacts, one phone): a gap sends the parent to the
//    page at sign-in. Today only a few code permanent are missing, so few families are sent there.
//  - full rules: everything on the page, except the extra phones and the apartment (health insurance
//    card, previous school, ethnic origin, home language, father / mother, emergency contact). They do NOT send anyone to the page by themselves,
//    but once a child's section has been shown to a parent, the file is complete only when they are all
//    filled. New students (SicStrictRules()) follow the full rules from the start.
// The children shown on the page are remembered in program_config (PROGRAM 'StudentInfoCompletionFull',
// TITLE = student id) and forgotten once their file is complete.
function SicFullRules($student_id)
{
    $student_id = (int) $student_id;
    if (SicNewStudentRules($student_id))
        return true;
    $row = DBGet(DBQuery("SELECT 1 AS F FROM program_config WHERE PROGRAM='StudentInfoCompletionFull' AND TITLE='$student_id' LIMIT 1"));
    return !empty($row);
}

function SicMarkFullRules($student_id, $on = true)
{
    $student_id = (int) $student_id;
    DBQuery("DELETE FROM program_config WHERE PROGRAM='StudentInfoCompletionFull' AND TITLE='$student_id'");
    if ($on)
        DBQuery("INSERT INTO program_config (PROGRAM,TITLE,VALUE) VALUES ('StudentInfoCompletionFull','$student_id',CURDATE())");
}

// Origine ethnique (students.ETHNICITY_ID): the choices of the `ethnicity` table, id => name.
// Required on the parent page (SicFullRules()).
function SicEthnicities()
{
    $out = array();
    foreach ((array) DBGet(DBQuery('SELECT ETHNICITY_ID,ETHNICITY_NAME FROM ethnicity ORDER BY SORT_ORDER,ETHNICITY_ID')) as $row)
        $out[$row['ETHNICITY_ID']] = $row['ETHNICITY_NAME'];
    return $out;
}

// Langue parlée à la maison (students.LANGUAGE_ID): the choices of the `language` table, id => name,
// Français and Anglais first, "Autre" last. Required on the parent page (SicFullRules()).
function SicLanguages()
{
    $out = array();
    foreach ((array) DBGet(DBQuery("SELECT LANGUAGE_ID,LANGUAGE_NAME FROM language ORDER BY LANGUAGE_NAME='Autre',LANGUAGE_NAME='Français' DESC,LANGUAGE_NAME='Anglais' DESC,LANGUAGE_NAME")) as $row)
        $out[$row['LANGUAGE_ID']] = $row['LANGUAGE_NAME'];
    return $out;
}

// "abcd 1234 5678" -> "ABCD12345678"; '' if it is not 4 letters followed by 8 digits
function SicRamqNumber($value)
{
    $v = strtoupper(preg_replace('/[\s-]+/', '', (string) $value));
    return preg_match('/^[A-Z]{4}[0-9]{8}$/', $v) ? $v : '';
}

// Expiry as typed ("2028-05", "2028/05", "2028 05", "202805", "05/2028") -> "2028-05"; '' if not a valid year-month
function SicRamqExpiry($value)
{
    $v = trim((string) $value);
    if (preg_match('/^(\d{4})\s*[-\/. ]?\s*(\d{1,2})$/', $v, $m))
        list(, $y, $mo) = $m;
    elseif (preg_match('/^(\d{1,2})\s*[-\/. ]\s*(\d{4})$/', $v, $m))
        list(, $mo, $y) = $m;
    else
        return '';
    $y = (int) $y;
    $mo = (int) $mo;
    if ($mo < 1 || $mo > 12 || $y < 2000 || $y > 2099)
        return '';
    return sprintf('%04d-%02d', $y, $mo);
}

// What is wrong with a typed expiry date, '' when it is fine (2026-12-30, user request): the format
// (year and month), then a date in the past (a card is valid until the end of its month, so the
// current month is accepted) or more than 10 years ahead (a typing mistake).
function SicRamqExpiryError($value)
{
    $ym = SicRamqExpiry($value);
    if ($ym === '')
        return 'doit être une année et un mois (ex. 2028-05)';
    if ($ym < date('Y-m'))
        return 'la carte est expirée (' . $ym . ') : entrez la date de la nouvelle carte';
    if ($ym > (date('Y') + 10) . date('-m'))
        return 'la date ' . $ym . ' est trop loin dans le futur : vérifiez l\'année';
    return '';
}

// The address row of a student's Primary or Secondary contact. Some older rows still point to a
// previous contact (PEOPLE_ID), so match on the type and prefer the row of this contact.
function SicContactAddress($student_id, $type, $person_id)
{
    $rows = DBGet(DBQuery("SELECT ID,PEOPLE_ID,STREET_ADDRESS_1,STREET_ADDRESS_2,CITY,STATE,ZIPCODE FROM student_address WHERE STUDENT_ID=" . (int) $student_id . " AND TYPE='" . ($type == 'Secondary' ? 'Secondary' : 'Primary') . "' ORDER BY PEOPLE_ID=" . (int) $person_id . " DESC,ID DESC LIMIT 1"));
    return empty($rows) ? array() : $rows[1];
}

function SicAddressFilled($a)
{
    return !empty($a) && !SicBlank($a['STREET_ADDRESS_1']) && !SicBlank($a['CITY']) && !SicBlank($a['STATE']) && !SicBlank($a['ZIPCODE']);
}

// Same address, ignoring case, spaces and the apartment (the full openSIS form compares the same way)
function SicSameAddress($a, $b)
{
    $n = function ($v) { return strtoupper(preg_replace('/\s+/', '', (string) $v)); };
    foreach (array('STREET_ADDRESS_1', 'STREET_ADDRESS_2', 'CITY', 'STATE', 'ZIPCODE') as $k)
        if ($n($a[$k] ?? '') !== $n($b[$k] ?? ''))
            return false;
    return true;
}

// A contact's email: the openSIS email field, or else the Portail username when it is an email address
function SicContactEmail($contact)
{
    if (!SicBlank($contact['EMAIL']))
        return trim($contact['EMAIL']);
    if (filter_var(trim((string) $contact['USERNAME']), FILTER_VALIDATE_EMAIL))
        return strtolower(trim($contact['USERNAME']));
    return '';
}

function SicHomeAddress($student_id)
{
    $rows = DBGet(DBQuery("SELECT ID,STREET_ADDRESS_1,STREET_ADDRESS_2,CITY,STATE,ZIPCODE FROM student_address WHERE STUDENT_ID=" . (int) $student_id . " AND TYPE='Home Address' ORDER BY ID DESC LIMIT 1"));
    return empty($rows) ? array() : $rows[1];
}

// Mailing address: always the home address (user request, 2026-12-28). openSIS reads the "Mail" rows
// of student_address, sometimes without looking at the school year, so every one the student has is
// kept equal to the home address; one is added when there is none.
function SicMailFromHome($student_id, $syear, $school_id)
{
    $sid = (int) $student_id;
    $home = SicHomeAddress($sid);
    if (!SicAddressFilled($home))
        return;
    $set = array();
    foreach (array('STREET_ADDRESS_1', 'STREET_ADDRESS_2', 'CITY', 'STATE', 'ZIPCODE') as $k)
        $set[] = "$k='" . SicEsc($home[$k]) . "'";
    $set = implode(',', $set);
    $rows = DBGet(DBQuery("SELECT ID,STREET_ADDRESS_1,STREET_ADDRESS_2,CITY,STATE,ZIPCODE FROM student_address WHERE STUDENT_ID=$sid AND TYPE='Mail'"));
    if (empty($rows))
        DBQuery("INSERT INTO student_address SET STUDENT_ID=$sid,SYEAR=" . (int) $syear . ",SCHOOL_ID=" . (int) $school_id . ",TYPE='Mail',$set");
    foreach ((array) $rows as $row)
        if (!SicSameAddress($row, $home))
            DBQuery("UPDATE student_address SET $set WHERE ID=" . (int) $row['ID']);
}

// List of what is missing for one student (empty array = complete). Messages in French.
// $new: the new-student rules, i.e. also the previous school and the health questions (default:
// SicNewStudentRules())
function SicStudentGaps($student_id, $full = null, $new = null)
{
    $student_id = (int) $student_id;
    if ($full === null)
        $full = SicFullRules($student_id);
    if ($new === null)
        $new = SicNewStudentRules($student_id);
    $gaps = array();
    $custom = SicRequiredCustomFields();
    $cols = 'GENDER,ALT_ID,ETHNICITY_ID,LANGUAGE_ID';
    foreach ($custom as $f)
        $cols .= ',CUSTOM_' . (int) $f['ID'];
    $stu = DBGet(DBQuery("SELECT $cols FROM students WHERE STUDENT_ID=$student_id"));
    $stu = empty($stu) ? array() : $stu[1];

    if (SicBlank($stu['GENDER']))
        $gaps[] = 'Sexe';
    if (!SicCodePermanentOk($stu['ALT_ID']))
        $gaps[] = 'Code permanent';
    if ($full) {
        if ((int) $stu['ETHNICITY_ID'] === 0)
            $gaps[] = 'Origine ethnique';
        if ((int) $stu['LANGUAGE_ID'] === 0)
            $gaps[] = 'Langue parlée à la maison';
        $ramq = DBGet(DBQuery("SELECT CUSTOM_" . SIC_RAMQ_FIELD . " AS N,CUSTOM_" . SIC_RAMQ_EXPIRY_FIELD . " AS E FROM students WHERE STUDENT_ID=$student_id"));
        if (SicRamqNumber($ramq[1]['N'] ?? '') === '')
            $gaps[] = 'Numéro d\'assurance maladie';
        // missing, or the card on file has expired
        if (SicRamqExpiryError($ramq[1]['E'] ?? '') !== '')
            $gaps[] = 'Expiration de la carte d\'assurance maladie';
    }
    foreach ($custom as $f)
        if (SicBlank(str_replace('||', '', (string) $stu['CUSTOM_' . (int) $f['ID']])))
            $gaps[] = $f['TITLE'];

    $addr = SicHomeAddress($student_id);
    if (!SicAddressFilled($addr))
        $gaps[] = 'Adresse du domicile';

    $contacts = SicStudentContacts($student_id);
    if ($full) {
        // École précédente: required for new students only (user decision 2026-12-30)
        $prev = DBGet(DBQuery("SELECT CUSTOM_" . SIC_PREV_SCHOOL_FIELD . " AS V FROM students WHERE STUDENT_ID=$student_id"));
        if ($new && SicBlank($prev[1]['V'] ?? ''))
            $gaps[] = 'École précédente';
        $pm = DBGet(DBQuery("SELECT * FROM students WHERE STUDENT_ID=$student_id"));
        foreach (SicBirthParentFields() as $who) {
            if (!SicBirthParentComplete($pm[1]['CUSTOM_' . $who['NAME']] ?? '', $pm[1]['CUSTOM_' . $who['PROV']] ?? '', $pm[1]['CUSTOM_' . $who['PAYS']] ?? ''))
                $gaps[] = $who['LABEL'] == 'père' ? 'Renseignements sur le père' : 'Renseignements sur la mère';
        }
    }
    if ($full) {
        $em = array();
        foreach (SicEmergencyFields() as $k => $id)
            $em[$k] = $pm[1]['CUSTOM_' . $id] ?? '';
        if (SicBlank($em['NOM']) || SicBlank($em['LIEN']) || SicBlank($em['CELL'] . $em['MAISON'] . $em['TRAVAIL']))
            $gaps[] = 'Contact d\'urgence';
        // Santé et allergies: required for new students only, or when the parent chose to complete
        // the file (user decisions 2026-12-29)
        if ($new)
            foreach (SicHealthGaps($pm[1] ?? array()) as $g)
                $gaps[] = $g;
    }
    $has_primary = false;
    $has_phone = false;
    foreach ($contacts as $c) {
        $label = $c['EMERGENCY_TYPE'] == 'Primary' ? 'Tuteur primaire' : 'Tuteur secondaire';
        if ($c['EMERGENCY_TYPE'] == 'Primary')
            $has_primary = true;
        if (SicBlank($c['FIRST_NAME']) || SicBlank($c['LAST_NAME']))
            $gaps[] = "$label : nom";
        if (SicBlank($c['RELATIONSHIP']) || $c['RELATIONSHIP'] == '---')
            $gaps[] = "$label : lien avec l'étudiant";
        if (!SicBlank($c['CELL_PHONE']) || !SicBlank($c['HOME_PHONE']) || !SicBlank($c['WORK_PHONE']))
            $has_phone = true;
    }
    if (!$has_primary)
        $gaps[] = 'Tuteur primaire';
    if (!empty($contacts) && !$has_phone)
        $gaps[] = 'Téléphone (au moins un parent/tuteur)';
    return $gaps;
}

// ---------------------------------------------------------------- Santé et allergies
// The « Médical CADO » tab (category 9) as on the school's paper form (2026-12-29). Each question is
// a Oui/Non field (YN) with a details field (D), always shown and never emptied automatically.
// Fields 32-41 were added for the Oui/Non answers and 42-47 for the new details; the old free-text
// fields hold the other details (20, 21, 22, 11, 12), the troubles note (10) and « Autre
// information » (13). Required only under the new-student rules (SicNewStudentRules(), user decision 2026-12-29):
// every Oui/Non, and the details of every Oui. Existing students' parents can fill them in, but
// nothing is flagged as missing.
define('SIC_HEALTH_CAT', 9);

function SicHealthQuestions()
{
    return array(
        array('SEC' => 'Allergies', 'ICON' => 'fa-exclamation-triangle'),
        array('N' => '1', 'Q' => 'L\'enfant est-il allergique à un médicament ?', 'YN' => 32, 'D' => 20, 'DL' => 'Si oui, lequel ?', 'G' => 'allergie à un médicament'),
        array('N' => '2', 'Q' => 'L\'enfant souffre-t-il d\'allergies alimentaires ?', 'YN' => 33, 'D' => 21, 'DL' => 'Si oui, lesquelles ?', 'G' => 'allergies alimentaires'),
        array('N' => '3', 'Q' => 'L\'enfant souffre-t-il d\'autres allergies ?', 'YN' => 34, 'D' => 22, 'DL' => 'Si oui, lesquelles ?', 'G' => 'autres allergies'),
        array('N' => '4', 'Q' => 'L\'enfant a-t-il un Épipen ?', 'YN' => 9, 'D' => 42, 'DL' => 'Si oui, précisez (pour quelle allergie, où il se trouve…)', 'G' => 'Épipen'),
        array('SEC' => 'Développement et apprentissage', 'ICON' => 'fa-graduation-cap', 'INTRO' => '5. L\'enfant souffre-t-il de :'),
        array('SUB' => true, 'Q' => 'Déficit d\'attention avec/sans hyperactivité ?', 'YN' => 35, 'D' => 43, 'DL' => 'Si oui, précisez', 'G' => 'déficit d\'attention'),
        array('SUB' => true, 'Q' => 'Difficultés d\'apprentissage ?', 'YN' => 36, 'D' => 44, 'DL' => 'Si oui, précisez', 'G' => 'difficultés d\'apprentissage'),
        array('SUB' => true, 'Q' => 'Trouble de comportement ?', 'YN' => 37, 'D' => 45, 'DL' => 'Si oui, précisez', 'G' => 'trouble de comportement'),
        array('SUB' => true, 'Q' => 'Handicap intellectuel ?', 'YN' => 38, 'D' => 46, 'DL' => 'Si oui, précisez', 'G' => 'handicap intellectuel'),
        array('SUB' => true, 'Q' => 'Trouble envahissant du développement ?', 'YN' => 39, 'D' => 47, 'DL' => 'Si oui, précisez', 'G' => 'trouble envahissant du développement'),
        array('NOTE' => 10, 'DL' => 'Précisions sur les troubles (facultatif)'),
        array('SEC' => 'Suivi médical', 'ICON' => 'fa-stethoscope'),
        // The doctor: two plain fields, optional (user request 2027-01-01)
        array('FIELDS' => array(29 => array('Nom du médecin soins primaires', 'maxlength="255" placeholder="Prénom et nom"'), 27 => array('Téléphone du médecin', 'type="tel" maxlength="30" placeholder="819-555-1234"'))),
        array('N' => '6', 'Q' => 'L\'enfant a-t-il été évalué par un spécialiste ?', 'YN' => 40, 'D' => 11, 'DL' => 'Si oui, veuillez spécifier', 'G' => 'évaluation par un spécialiste'),
        array('N' => '7', 'Q' => 'L\'enfant prend-il un ou des médicament(s) prescrit(s) ?', 'YN' => 41, 'D' => 12, 'DL' => 'Si oui, veuillez spécifier (nom, dose)', 'G' => 'médicaments prescrits'),
        array('SEC' => 'Autre information', 'ICON' => 'fa-commenting-o'),
        array('N' => '8', 'Q' => 'Autre information médicale ou pertinente (facultatif)', 'TEXT' => 13),
    );
}

// Every field id the questions use (Oui/Non, details, notes)
function SicHealthFieldIds()
{
    $ids = array();
    foreach (SicHealthQuestions() as $q) {
        foreach (array('YN', 'D', 'NOTE', 'TEXT') as $k)
            if (!empty($q[$k]))
                $ids[] = (int) $q[$k];
        foreach (array_keys($q['FIELDS'] ?? array()) as $id)
            $ids[] = (int) $id;
    }
    return $ids;
}

// A stored Oui/Non answer as 'Oui', 'Non' or ''
function SicYesNo($v)
{
    $v = mb_strtolower(trim((string) $v));
    return $v === 'oui' ? 'Oui' : ($v === 'non' ? 'Non' : '');
}

// Gaps for a row of `students` (new students only, see SicStudentGaps()): one « Santé et allergies »
// when a question is not answered, and one per Oui whose details are blank
function SicHealthGaps($row)
{
    $gaps = array();
    $unanswered = false;
    foreach (SicHealthQuestions() as $q) {
        if (empty($q['YN']))
            continue;
        $yn = SicYesNo($row['CUSTOM_' . $q['YN']] ?? '');
        if ($yn === '')
            $unanswered = true;
        elseif ($yn === 'Oui' && !empty($q['D']) && SicBlank($row['CUSTOM_' . $q['D']] ?? ''))
            $gaps[] = 'Santé et allergies : précisez ' . $q['G'];
    }
    if ($unanswered)
        array_unshift($gaps, 'Santé et allergies');
    return $gaps;
}

// The questions as on the paper form, in 4 sections. $name(id) = the input name for field id,
// $val(id) = the value to show; $ro: text only; $required: red stars (new students on the parent page).
// Oui / Non are two buttons; a Oui is highlighted (something the school must know).
function SicHealthHtml($name, $val, $ro, $required)
{
    $h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
    $star = $required ? ' <span class="text-danger sic-req">*</span>' : '';
    static $css = false;
    $out = '';
    if (!$css) {
        $css = true;
        $out .= '<style>'
            . '.sich{margin-bottom:15px}'
            . '.sich-sec{background:#fff;border:1px solid #dfe5e5;border-radius:4px;margin-bottom:14px;overflow:hidden}'
            . '.sich-sec-h{background:#eef6f5;color:#00695c;font-weight:bold;padding:8px 14px;border-bottom:1px solid #dfe5e5;font-size:14px}'
            . '.sich-sec-h i{margin-right:6px}'
            . '.sich-intro{padding:9px 14px 0;font-weight:600}'
            . '.sich-q{padding:9px 14px;border-top:1px solid #f0f0f0}.sich-sec-h+.sich-q,.sich-intro+.sich-q{border-top:0}'
            . '.sich-q.sub{padding-left:30px}'
            . '.sich-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}'
            . '.sich-text{flex:1 1 300px}.sich-n{display:inline-block;min-width:20px;color:#00695c;font-weight:bold}'
            . '.sich-yn{white-space:nowrap}'
            . '.sich-opt{margin:0 0 0 4px;font-weight:normal;cursor:pointer;position:relative}'
            . '.sich-opt input{position:absolute;opacity:0;width:1px;height:1px}'
            . '.sich-opt span{display:inline-block;min-width:58px;text-align:center;padding:4px 12px;border:1px solid #c9d1d1;border-radius:15px;background:#fff;color:#555}'
            . '.sich-opt:hover span{border-color:#00796b}'
            . '.sich-opt input:focus+span{box-shadow:0 0 0 2px rgba(0,121,107,.35)}'
            . '.sich-opt input:checked+span.oui{background:#fff3e0;border-color:#ef6c00;color:#e65100;font-weight:bold}'
            . '.sich-opt input:checked+span.non{background:#e8f5e9;border-color:#43a047;color:#2e7d32;font-weight:bold}'
            . '.sich-badge{display:inline-block;min-width:44px;text-align:center;padding:2px 10px;border-radius:12px;font-weight:bold}'
            . '.sich-badge.oui{background:#fff3e0;color:#e65100}.sich-badge.non{background:#e8f5e9;color:#2e7d32}'
            . '.sich-d{margin-top:6px}.sich-d label{font-weight:normal;color:#777;font-size:12px;margin-bottom:2px}'
            . '.sich-d .form-control{height:30px;padding:4px 8px}.sich textarea.form-control{height:auto}'
            . '.sich-ro{color:#333;padding:2px 0}'
            . '</style>';
    }
    $out .= '<div class="sich">';
    $open = false;
    foreach (SicHealthQuestions() as $q) {
        if (!empty($q['SEC'])) {
            if ($open)
                $out .= '</div>';
            $open = true;
            $out .= '<div class="sich-sec"><div class="sich-sec-h"><i class="fa ' . $q['ICON'] . '"></i>' . $h($q['SEC']) . '</div>';
            if (!empty($q['INTRO']))
                $out .= '<div class="sich-intro">' . $h($q['INTRO']) . '</div>';
            continue;
        }
        if (!empty($q['FIELDS'])) {
            $out .= '<div class="sich-q"><div class="row">';
            foreach ($q['FIELDS'] as $id => $f) {
                $v = (string) $val($id);
                $field = $ro ? '<div class="sich-ro">' . ($v !== '' ? $h($v) : '<span class="text-muted">—</span>') . '</div>'
                    : '<input class="form-control" name="' . $name($id) . '" value="' . $h($v) . '" ' . $f[1] . '>';
                $out .= '<div class="col-sm-6"><div class="sich-d" style="margin-top:0"><label>' . $h($f[0]) . '</label>' . $field . '</div></div>';
            }
            $out .= '</div></div>';
            continue;
        }
        if (!empty($q['NOTE']) || !empty($q['TEXT'])) {
            $id = (int) ($q['NOTE'] ?? $q['TEXT']);
            $v = (string) $val($id);
            $text = !empty($q['TEXT']) ? '<span class="sich-n">' . $q['N'] . '.</span> ' . $h($q['Q']) : $h($q['DL']);
            $field = $ro ? '<div class="sich-ro">' . ($v !== '' ? nl2br($h($v)) : '<span class="text-muted">—</span>') . '</div>'
                : '<textarea class="form-control" rows="' . (!empty($q['TEXT']) ? 3 : 2) . '" name="' . $name($id) . '" maxlength="2000">' . $h($v) . '</textarea>';
            $out .= '<div class="sich-q">' . (!empty($q['TEXT']) ? '<div>' . $text . '</div><div class="sich-d">' : '<div class="sich-d"><label>' . $text . '</label>') . $field . '</div></div>';
            continue;
        }
        $id = (int) $q['YN'];
        $yn = SicYesNo($val($id));
        if ($ro)
            $answer = $yn !== '' ? '<span class="sich-badge ' . strtolower($yn) . '">' . $yn . '</span>' : '<span class="text-muted">—</span>';
        else {
            $answer = '';
            foreach (array('Oui', 'Non') as $o)
                $answer .= '<label class="sich-opt"><input type="radio" name="' . $name($id) . '" value="' . $o . '"' . ($yn === $o ? ' checked' : '') . '><span class="' . strtolower($o) . '">' . $o . '</span></label>';
        }
        $num = !empty($q['N']) ? '<span class="sich-n">' . $q['N'] . '.</span> ' : '';
        $out .= '<div class="sich-q' . (!empty($q['SUB']) ? ' sub' : '') . '"><div class="sich-row"><div class="sich-text">' . $num . $h($q['Q']) . $star . '</div><div class="sich-yn">' . $answer . '</div></div>';
        if (!empty($q['D'])) {
            $d = (int) $q['D'];
            $dv = (string) $val($d);
            if ($ro)
                $out .= $dv !== '' ? '<div class="sich-d"><label>' . $h($q['DL']) . '</label><div class="sich-ro">' . $h($dv) . '</div></div>' : '';
            else
                $out .= '<div class="sich-d"><label>' . $h($q['DL']) . '</label><input class="form-control" name="' . $name($d) . '" maxlength="255" value="' . $h($dv) . '"></div>';
        }
        $out .= '</div>';
    }
    if ($open)
        $out .= '</div>';
    return $out . '</div>';
}

// Students linked to this parent, enrolled this school year, that are incomplete: [student_id => gaps]
// Countries offered while typing a country of birth (any other country can be typed)
function SicCountries()
{
    return array('Canada', 'Afghanistan', 'Algérie', 'Allemagne', 'Angola', 'Arabie saoudite', 'Argentine', 'Belgique', 'Bénin', 'Bosnie-Herzégovine', 'Brésil', 'Bulgarie', 'Burkina Faso', 'Burundi',
        'Cameroun', 'Chili', 'Chine', 'Colombie', 'Congo', 'Corée du Sud', 'Côte d\'Ivoire', 'Cuba', 'Djibouti', 'Égypte', 'El Salvador', 'Équateur', 'Espagne', 'États-Unis', 'Éthiopie',
        'France', 'Gabon', 'Guatemala', 'Guinée', 'Haïti', 'Honduras', 'Inde', 'Irak', 'Iran', 'Irlande', 'Italie', 'Jamaïque', 'Japon', 'Jordanie', 'Kazakhstan', 'Kenya', 'Koweït', 'Liban', 'Madagascar',
        'Mali', 'Maroc', 'Maurice', 'Mexique', 'Moldavie', 'Niger', 'Nigeria', 'Pakistan', 'Pérou', 'Philippines', 'Pologne', 'Portugal', 'République centrafricaine',
        'République démocratique du Congo', 'République dominicaine', 'Roumanie', 'Royaume-Uni', 'Russie', 'Rwanda', 'Sénégal', 'Somalie', 'Soudan', 'Sri Lanka', 'Suisse',
        'Syrie', 'Tchad', 'Togo', 'Tunisie', 'Turquie', 'Ukraine', 'Venezuela', 'Vietnam');
}

// Canadian provinces and territories: code stored in student_address.STATE => French name
function SicProvinces()
{
    return array('QC' => 'Québec', 'ON' => 'Ontario', 'NB' => 'Nouveau-Brunswick', 'NS' => 'Nouvelle-Écosse', 'PE' => 'Île-du-Prince-Édouard', 'NL' => 'Terre-Neuve-et-Labrador', 'MB' => 'Manitoba', 'SK' => 'Saskatchewan', 'AB' => 'Alberta', 'BC' => 'Colombie-Britannique', 'YT' => 'Yukon', 'NT' => 'Territoires du Nord-Ouest', 'NU' => 'Nunavut');
}

// The province code for a value on file: "QC", or a name typed in full ("Québec", "Qu&eacute;bec",
// "ontario"); '' when it is not a Canadian province
function SicProvinceCode($value)
{
    $v = trim(html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8'));
    $list = SicProvinces();
    if (isset($list[strtoupper($v)]))
        return strtoupper($v);
    $n = function ($s) { return strtolower(preg_replace('/[^a-z]/i', '', iconv('UTF-8', 'ASCII//TRANSLIT', $s))); };
    foreach ($list as $code => $name)
        if ($n($name) === $n($v))
            return $code;
    return '';
}

// Province drop-down for openSIS's own screens (staff address page). The <select> has the field's
// name as its id, like openSIS's plain inputs, so its scripts that copy an address
// (getElementById('values[student_address][...][STATE]').value = 'QC') still work. A value on file
// that is not a Canadian province (e.g. an address abroad) stays as an extra choice so that saving
// the page does not erase it. Read-only text when the user may not edit.
function SicProvinceSelect($name, $value)
{
    $code = SicProvinceCode($value);
    $list = SicProvinces();
    $h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
    if (!AllowEdit())
        return '<div class="form-control" disabled=disabled>' . $h($code !== '' ? $list[$code] : ((string) $value !== '' ? $value : '-')) . '</div>';
    $out = '<select class="form-control" id="' . $h($name) . '" name="' . $h($name) . '"><option value="">-- Choisir --</option>';
    foreach ($list as $k => $label)
        $out .= '<option value="' . $k . '"' . ($k === $code ? ' selected' : '') . '>' . $h($label) . '</option>';
    if ($code === '' && trim((string) $value) !== '')
        $out .= '<option value="' . $h($value) . '" selected>' . $h($value) . ' (hors Canada)</option>';
    return $out . '</select>';
}

// Ids of the parent's children (not disabled, enrolled this school year), by name
// (students.IS_DISABLE, « Désactiver l'élève », only blocks the student's own login: the parents still
// see the child on the Portail, so the child is counted, 2026-12-30)
function SicStudentsForParent($person_id, $syear)
{
    $person_id = (int) $person_id;
    $syear = (int) $syear;
    $rows = DBGet(DBQuery("SELECT DISTINCT s.STUDENT_ID,s.LAST_NAME,s.FIRST_NAME FROM students s
        JOIN students_join_people sjp ON sjp.STUDENT_ID=s.STUDENT_ID AND sjp.PERSON_ID=$person_id
        WHERE EXISTS (SELECT 1 FROM student_enrollment se WHERE se.STUDENT_ID=s.STUDENT_ID AND se.SYEAR=$syear
                    AND (se.END_DATE IS NULL OR se.END_DATE='0000-00-00' OR se.END_DATE>=CURDATE()))
        ORDER BY s.LAST_NAME,s.FIRST_NAME"));
    return array_map('intval', array_column((array) $rows, 'STUDENT_ID'));
}

function SicIncompleteStudentsForParent($person_id, $syear)
{
    $out = array();
    foreach (SicStudentsForParent($person_id, $syear) as $sid) {
        $gaps = SicStudentGaps($sid);
        if (!empty($gaps))
            $out[$sid] = $gaps;
    }
    return $out;
}

// True when a gap is filled in the contacts part of the page (a phone number or a contact's
// name), not in the child's own part
function SicGapIsContactOnly($gap)
{
    return $gap === 'Téléphone (au moins un parent/tuteur)' || substr($gap, -6) === ' : nom';
}

// Forget the "complete" result kept in the session (after a save)
function SicResetGate()
{
    foreach (array_keys($_SESSION) as $k)
        if (strpos($k, 'SIC_COMPLETE_') === 0)
            unset($_SESSION[$k]);
}

// Send a parent with an incomplete student to the completion page. Checked once per session
// and school year once complete, so complete parents pay for it only on their first page.
function SicParentGate()
{
    if (User('PROFILE') != 'parent' || !UserID())
        return;
    // « Compléter le dossier » on the child's Informations générales page: this child's file now
    // follows the new-student rules (only for the parent's own child, enrolled this year)
    $optin = (int) ($_REQUEST['sic_optin'] ?? 0);
    if ($optin > 0 && in_array($optin, array_map('intval', SicStudentsForParent(UserID(), UserSyear())), true)
        && !empty(SicStudentGaps($optin, true, true))) {
        SicMarkOptIn($optin);
        SicResetGate();
    }
    $key = 'SIC_COMPLETE_' . UserSyear();
    if (!empty($_SESSION[$key]))
        return;
    $incomplete = SicIncompleteStudentsForParent(UserID(), UserSyear());
    if (empty($incomplete)) {
        $_SESSION[$key] = true;
        return;
    }
    $_GET['modname'] = $_REQUEST['modname'] = SIC_PAGE;
    unset($_POST['modname']);
}
