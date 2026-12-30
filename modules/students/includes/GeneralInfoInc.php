<?php

#**************************************************************************
#  openSIS is a free student information system for public and non-public 
#  schools from Open Solutions for Education, Inc. web: www.os4ed.com
#
#  openSIS is  web-based, open source, and comes packed with features that 
#  include student demographic info, scheduling, grade book, attendance, 
#  report cards, eligibility, transcripts, parent portal, 
#  student portal and more.   
#
#  Visit the openSIS web site at http://www.opensis.com to learn more.
#  If you have question regarding this system or the license, please send 
#  an email to info@os4ed.com.
#
#  This program is released under the terms of the GNU General Public License as  
#  published by the Free Software Foundation, version 2 of the License. 
#  See license.txt.
#
#  This program is distributed in the hope that it will be useful,
#  but WITHOUT ANY WARRANTY; without even the implied warranty of
#  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
#  GNU General Public License for more details.
#
#  You should have received a copy of the GNU General Public License
#  along with this program.  If not, see <http://www.gnu.org/licenses/>.
#
#***************************************************************************************
include('../../../RedirectIncludes.php');

include_once('modules/students/includes/FunctionsInc.php');

?>

<?php


$ethnic_option = array();
$language_option = array();
$ethnicity = DBGet(DBQuery('SELECT * FROM ethnicity'));
foreach ($ethnicity as $key => $value) {
    $ethnic_option[$value['ETHNICITY_ID']] = $value['ETHNICITY_NAME'];
}
//$ethnic_option = array($ethnicity[1]['ETHNICITY_ID'] => $ethnicity[1]['ETHNICITY_NAME'], $ethnicity[2]['ETHNICITY_ID'] => $ethnicity[2]['ETHNICITY_NAME'],$ethnicity[3]['ETHNICITY_ID'] => $ethnicity[3]['ETHNICITY_NAME'],$ethnicity[4]['ETHNICITY_ID'] => $ethnicity[4]['ETHNICITY_NAME'],$ethnicity[5]['ETHNICITY_ID'] => $ethnicity[5]['ETHNICITY_NAME'],$ethnicity[6]['ETHNICITY_ID'] => $ethnicity[6]['ETHNICITY_NAME'],$ethnicity[7]['ETHNICITY_ID'] => $ethnicity[7]['ETHNICITY_NAME'],$ethnicity[8]['ETHNICITY_ID'] => $ethnicity[8]['ETHNICITY_NAME'],$ethnicity[9]['ETHNICITY_ID'] => $ethnicity[9]['ETHNICITY_NAME'],$ethnicity[10]['ETHNICITY_ID'] => $ethnicity[10]['ETHNICITY_NAME'],$ethnicity[11]['ETHNICITY_ID'] => $ethnicity[11]['ETHNICITY_NAME']);


$language = DBGet(DBQuery('SELECT * FROM language'));
foreach ($language as $key => $value) {
    $language_option[$value['LANGUAGE_ID']] = $value['LANGUAGE_NAME'];
}
// Existing student (2026-12-27): the openSIS identification fields at the top of block 1, then the
// same blocks as the parents' « Compléter le dossier » page (functions/StudentFileStaffFnc.php).
// Sex, code permanent, health insurance and previous school are edited there, not here.
$sfs_one_tab = $_REQUEST['student_id'] != 'new' && UserStudentID();
if ($sfs_one_tab) {
    SfsRenderMessages(UserStudentID());
    SfsOpenDossier(UserStudentID());
}
echo '<div class="row">';
echo '<div class="col-md-10">';

echo '<div class="form-horizontal">';

echo '<h5 class="text-primary">' . _demographicInformation . '</h5>';

//echo '<div class="">';
//echo '<label class="co-md-3">Name <span class="text-danger">*</span>:</label>';
if ($_REQUEST['student_id'] == 'new') {
    unset($_SESSION['students_order']);
    echo '<div class="well m-b-20 clearfix"><h6 class="m-t-0 text-success">' . _name . '</h6><div class="row"><div class="col-lg-6"><div class="form-group">' . TextInput($student['FIRST_NAME'], 'students[FIRST_NAME]', '' . _firstName . ' *', 'size=12 class=form-control maxlength=50') . '</div></div><div class="col-lg-6"><div class="form-group">' . TextInput($student['MIDDLE_NAME'], 'students[MIDDLE_NAME]', '' . _middleName . '', 'class=form-control maxlength=50') . '</div></div></div><div class="row"><div class="col-lg-6"><div class="form-group m-b-0">' . TextInput($student['LAST_NAME'], 'students[LAST_NAME]', '' . _lastName . ' *', 'size=12 class=form-control maxlength=50') . '</div></div><div class="col-lg-6"><div class="form-group m-b-0">' . SelectInput($student['NAME_SUFFIX'], 'students[NAME_SUFFIX]', ''._suffix.'', array('Jr.' => 'Jr.', 'Sr.' => 'Sr.', 'II' => 'II', 'III' => 'III', 'IV' => 'IV', 'V' => 'V'), '', '') . '</div></div></div></div>';
} else
    echo '<DIV id=student_name><div class=form-group onclick=\'addHTML("<div class=\"well m-b-20 clearfix\"><h6 class=\"m-t-0 text-success\">' . _name . '</h6><div class=\"row\"><div class=\"col-lg-6\"><div class=\"form-group\">' . str_replace('"', '\"', TextInput($student['FIRST_NAME'], 'students[FIRST_NAME]', '' . _firstName . ' *', 'maxlength=50 style="font-size:14px;"', false)) . '</div></div><div class=col-lg-6><div class=form-group>' . str_replace('"', '\"', TextInput($student['LAST_NAME'], 'students[LAST_NAME]', '' . _lastName . ' *', 'maxlength=50 ', false)) . '</div></div></div><div class=row><div class=col-lg-6><div class=\"form-group m-b-0\">' . str_replace('"', '\"', TextInput($student['MIDDLE_NAME'], 'students[MIDDLE_NAME]', '' . _middleName . '', 'size=3 maxlength=50', false)) . '</div></div><div class=col-lg-6><div class=\"form-group m-b-0\">' . str_replace('"', '\"', SelectInput($student['NAME_SUFFIX'], 'students[NAME_SUFFIX]', '' . _suffix . '', array('Jr.' => 'Jr.', 'Sr.' => 'Sr.', 'II' => 'II', 'III' => 'III', 'IV' => 'IV', 'V' => 'V'), '', '', false)) . '</div></div></div></div>","student_name",true);\'><label class="control-label col-lg-2 text-right">' . _name . '</label><div class="col-lg-10"><h3 class="m-0 text-success">' . $student['FIRST_NAME'] . ' ' . $student['MIDDLE_NAME'] . ' ' . $student['LAST_NAME'] . ' ' . $student['NAME_SUFFIX'] . '</h3></div></div></DIV>';
//echo '</div>'; //.form-group

// Not shown (user request, 2026-12-28): estimated graduation date, common name, email. Values on file are kept.
// Existing student: the student number and grade, built further down, are shown here, just below the
// name (2026-12-28); the fields in between are held back until then
if ($sfs_one_tab)
    ob_start();
echo '<div class="row">';
echo '<div class="col-lg-6">';
echo '<div class="form-group"><label class="control-label col-lg-4 text-right">' . _ethnicity . '</label><div class="col-lg-8">' . SelectInput($student['ETHNICITY_ID'], 'students[ETHNICITY_ID]', '', $ethnic_option, 'N/A', '') . '</div></div>';
echo '</div><div class="col-lg-6">';
if (!$sfs_one_tab)
    echo '<div class="form-group"><label class="control-label col-lg-4 text-right">' . _gender . '</label><div class="col-lg-8">' . SelectInput($student['GENDER'], 'students[GENDER]', '', array('Male' => 'Male', 'Female' => 'Female'), 'N/A', '') . '</div></div>';
else
    echo '<div class="form-group">' . TextInput($student['PHONE'], 'students[PHONE]', '' . _phone . '', 'size=100 class=cell_medium maxlength=100') . '</div>';
echo '</div>'; //.col-lg-6
echo '</div>'; //.row

if ($student['BIRTHDATE'] != '') {
    $userDob = $student['BIRTHDATE'];
    $dob = new DateTime($userDob);
    $now = new DateTime(date('Y-m-d'));
    $stu_age = $now->diff($dob);
    // $show_stu_age = '<div class="col-lg-4"><div class="p-t-10 text-right">'._bAge.'</b> '.(($stu_age->y)."yrs").', '.(($stu_age->m)."mo").'</div></div>';
    $show_stu_age = '<div class="p-t-10 text-right stu_age"><b>Age:</b> ' . (($stu_age->y) . "yrs") . ', ' . (($stu_age->m) . "mo") . '</div>';
    // $birthay_holder_class = 'col-md-4';
    $birthay_holder_class = 'col-lg-8';
} else {
    $show_stu_age = '';
    $birthay_holder_class = 'col-lg-8';
}

echo '<div class="row">';
echo '<div class="col-lg-6">';
//echo '<div class="form-group"><label class="control-label col-lg-4">Date of Birth<span class="text-danger">*</span></label><div class="col-lg-8">' . DateInputAY(isset($student['BIRTHDATE']) && $student['BIRTHDATE']!="" ? date("d-M-Y", strtotime($student['BIRTHDATE'])) : "", 'students[BIRTHDATE]', '2', false, '') . '</div></div>';
echo '<div class="form-group"><label class="control-label col-lg-4 text-right">' . _dateOfBirth . ' <span class="text-danger">*</span></label><div class="col-lg-8">' . DateInputAY(isset($student['BIRTHDATE']) && $student['BIRTHDATE'] != "" ? $student['BIRTHDATE'] : "", 'students[BIRTHDATE]', '2', false, '') . '</div></div>';
echo '</div><div class="col-lg-6">';
echo '<div class="form-group"><label class="control-label col-lg-4 text-right">' . _language . '</label><div class="col-lg-8">' . SelectInput($student['LANGUAGE_ID'], 'students[LANGUAGE_ID]', '', $language_option, 'N/A', '') . '</div></div>';
echo '<input type=hidden id=current_date value=' . date('Y-m-d') . '>';
echo '</div>'; //.col-lg-6
echo '</div>'; //.row

if (!$sfs_one_tab) {
    echo '<div class="row"><div class="col-lg-6">';
    echo '<div class="form-group">' . TextInput($student['PHONE'], 'students[PHONE]', '' . _phone . '', 'size=100 class=cell_medium maxlength=100') . '</div>';
    echo '</div></div>';
}
#############################################CUSTOM FIELDS###############################
$fields_RET = DBGet(DBQuery('SELECT ID,TITLE,TYPE,SELECT_OPTIONS,DEFAULT_SELECTION,REQUIRED,HIDE,SORT_ORDER FROM custom_fields WHERE SYSTEM_FIELD=\'N\' AND CATEGORY_ID=\'' . $_REQUEST['category_id'] . '\' ORDER BY SORT_ORDER,TITLE'));

if (UserStudentID()) {
    $custom_RET = DBGet(DBQuery('SELECT * FROM students WHERE STUDENT_ID=\'' . UserStudentID() . '\''));
    $value = $custom_RET[1];
}


if (count($fields_RET))
    echo $separator;
$i = 1;
echo '<div class="row">';
$row = 1;
foreach ($fields_RET as $field) {
    if ($row == 3) {
        echo '</div><div class="row">';
        $row = 1;
    }
    // Hidden fields are skipped (the test used a stale index, so they were shown anyway; fixed 2026-12-27)
    if ($field['HIDE'] == 'Y')
        continue;
    // in the student's file section below
    if ($sfs_one_tab && in_array((int) $field['ID'], array(SIC_RAMQ_FIELD, SIC_RAMQ_EXPIRY_FIELD, SIC_PREV_SCHOOL_FIELD), true))
        continue;
    if ($field['REQUIRED'] == 'Y') {
        $req = ' <span class=text-danger>*</span> ';
    } else {
        $req = '';
    }
    switch ($field['TYPE']) {
        case 'text':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo _makeTextInput('CUSTOM_' . $field['ID'], '', 'class=form-control', 'students');
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;

        case 'autos':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo _makeAutoSelectInput('CUSTOM_' . $field['ID'], '', 'students');
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;

        case 'edits':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo _makeAutoSelectInput('CUSTOM_' . $field['ID'], '');
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;

        case 'numeric':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo _makeTextInput('CUSTOM_' . $field['ID'], '', 'size=5 maxlength=10 class=cell_medium');
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;

        case 'date':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo DateInputAY($value['CUSTOM_' . $field['ID']], 'students[CUSTOM_' . $field['ID'] . ']', $field['ID'] + 2);
            echo '<input type=hidden name=custom_date_id[] value="' . $field['ID'] . '" />';
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;


        case 'codeds':
        case 'select':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo _makeSelectInput('CUSTOM_' . $field['ID'], '', 'students');
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;

        case 'multiple':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo _makeMultipleInput('CUSTOM_' . $field['ID'], '');
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;

        case 'radio':
            echo '<div class="col-md-6">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label><div class="col-lg-8">';
            echo _makeCheckboxInput('CUSTOM_' . $field['ID'], '');
            echo '</div></div>';
            echo '</div>';
            $i++;
            break;
    }

    $row++;
}
echo '</div>';

$i = 1;
echo '<div class="row">';
$row = 1;
foreach ($fields_RET as $field) {
    if ($row == 3) {
        echo '</div><div class="row">';
        $row = 1;
    }
    if ($field['TYPE'] == 'textarea') {
        if ($field['REQUIRED'] == 'Y') {
            $req = ' <span class="text-danger">*</span>';
        } else {
            $req = '';
        }
        echo '<div class="col-md-6">';
        echo '<div class="form-group">';
        echo '<label class="control-label col-lg-4 text-right">' . $field['TITLE'] . $req . '</label>';
        echo '<div class="col-lg-8">';
        echo _makeTextareaInput('CUSTOM_' . $field['ID'], '');
        echo '</div>'; //.col-lg-8
        echo '</div>'; //.form-group
        echo '</div>'; //.col-md-6
    }
    $row++;
}
echo '</div>'; //.row
#############################################CUSTOM FIELDS###############################


if ($sfs_one_tab) {
    $sfs_ident_html = ob_get_clean();
    ob_start();
} else
    echo '<h5 class="pt-20 text-primary">' . _schoolInformation . '</h5>';


echo '<div class="row">';
echo '<div class="col-md-6">';
echo '<div class="form-group">';
if ($_REQUEST['student_id'] == 'new') {
    echo NoInput(_willAutomaticallyBeAssigned, _studentId);

    echo '<span id="ajax_output_stid"></span>';
} else
    echo NoInput(UserStudentID(), _studentId);
echo '</div></div>'; //.col-md-6
// Existing student: the grade goes beside the student number, in the same row (2026-12-28)
if (!$sfs_one_tab) {
    echo '<div class="col-md-6"><div class="form-group">';
    echo TextInput($student['ALT_ID'], 'students[ALT_ID]', '' . _alternateId . '', 'size=10 maxlength=45');
    echo '</div></div>'; //.col-md-6
    echo '</div>'; //.row
}



if ($_REQUEST['student_id'] != 'new' && $student['SCHOOL_ID'])
    $school_id = $student['SCHOOL_ID'];
else
    $school_id = UserSchool();
$sql = 'SELECT ID,TITLE FROM school_gradelevels WHERE SCHOOL_ID=\'' . $school_id . '\' ORDER BY SORT_ORDER';
$QI = DBQuery($sql);
$grades_RET = DBGet($QI);
unset($options);
if (count($grades_RET)) {
    foreach ($grades_RET as $value)
        $options[$value['ID']] = $value['TITLE'];
}
if ($_REQUEST['student_id'] != 'new' && $student['SCHOOL_ID'] != UserSchool()) {
    $allow_edit = $_openSIS['allow_edit'];
    $AllowEdit = $_openSIS['AllowEdit'][$_REQUEST['modname']];
    $_openSIS['AllowEdit'][$_REQUEST['modname']] = $_openSIS['allow_edit'] = false;
}

if ($_REQUEST['student_id'] == 'new')
    $student_id = 'new';
else
    $student_id = UserStudentID();

if ($student_id == 'new' && !VerifyDate($_REQUEST['day_values']['student_enrollment']['new']['START_DATE'] . '-' . $_REQUEST['month_values']['student_enrollment']['new']['START_DATE'] . '-' . $_REQUEST['year_values']['student_enrollment']['new']['START_DATE']))
    unset($student['GRADE_ID']);

if (!$sfs_one_tab)
    echo '<div class="row">';
echo '<div class="col-md-6">';
echo '<div class="form-group"><label class="control-label col-lg-4 text-right">' . _grade . ' <span class="text-danger">*</span></label><div class="col-lg-8">';
echo SelectInput($student['GRADE_ID'], 'values[student_enrollment][' . $student_id . '][GRADE_ID]', '', $options, '', '') . '</div></div>';
echo '</div>'; //.col-md-6


if ($_REQUEST['student_id'] != 'new' && $student['SCHOOL_ID'])
    $school_id = $student['SCHOOL_ID'];
else
    $school_id = UserSchool();
// « Section » is not shown (user request, 2026-12-28): the school has no sections.
echo '</div>'; //.row






// Existing student: Portail access is kept for the end of block 1
if ($sfs_one_tab) {
    echo ob_get_clean() . $sfs_ident_html;
    ob_start();
}
echo '<h5 class="pt-20 text-primary">' . _accessInformation . '</h5>';
echo '<div class="row">';
echo '<div class="col-lg-6">';
echo '<div class="form-group">';
echo '<label class="control-label col-md-4 text-right">' . _username . '</label>';
echo '<div class="col-md-8">';
if (User('PROFILE') == 'admin') {
    if ($student['STUDENT_ID'] != '')
        echo TextInput($student['USERNAME'], 'students[USERNAME]', '', $student['USERNAME'] == '' ? 'onkeyup="usercheck_init_student(this, ' . $student['STUDENT_ID'] . ', 3)" onBlur="usercheck_init_student_Mod(this, ' . $student['STUDENT_ID'] . ', 3)"' : 'onkeyup=\"usercheck_init_student(this, ' . $student['STUDENT_ID'] . ', 3)\" onBlur=\"usercheck_init_student_Mod(this, ' . $student['STUDENT_ID'] . ', 3)\"');
    else
        echo TextInput($student['USERNAME'], 'students[USERNAME]', '', $student['USERNAME'] == '' ? 'onkeyup="usercheck_init_student(this, \'\', 3)" onBlur="usercheck_init_student_Mod(this, \'\', 3)"' : 'onkeyup=\"usercheck_init_student(this, \'\', 3)\" onBlur=\"usercheck_init_student_Mod(this, \'\', 3)\"');

    echo '<div class="help-block" id="ajax_output_st"></div>';
}
else
    echo NoInput($student['USERNAME']);
echo '</div>';
echo '</div>'; //.form-group
echo '</div><div class="col-lg-6">';
echo '<div class="form-group">';
echo '<label class="control-label text-right col-lg-4">' . _password . '</label>';
echo '<div class="col-lg-8">';
echo TextInput(str_repeat('*', 8), 'students[PASSWORD]', '', 'onkeyup=passwordStrength(this.value)', 'AUTOCOMPLETE = off');
echo '<p id="passwordStrength" class="help-block"></p>';
echo '</div>';
echo '</div>';
echo '</div>'; //.col-md-6
echo '</div>'; //.row


if ($student['USERNAME'] && $student['USERNAME'] != '') {
    echo '<input id="stu_username_flag" type="hidden" value="1">';
} else {
    echo '<input id="stu_username_flag" type="hidden" value="0">';
}


echo '<div class="row">';
if ($_REQUEST['student_id'] != 'new') {
    echo '<div class="col-lg-6">';
    echo '<div class="form-group">' . NoInput(ProperDate(substr($student['LAST_LOGIN'], 0, 10)) . substr($student['LAST_LOGIN'], 10), _lastLogin);
    echo '</div></div>'; //.col-lg-6

    if (User('PROFILE') == 'admin') {
        echo '<div class="col-lg-6">';
        echo '<div class="form-group"><label class="control-label col-lg-4 text-right">' . _disableStudent . '</label><div class="col-lg-8">';
        echo CheckboxInput($student['IS_DISABLE'], 'students[IS_DISABLE]', '', 'CHECKED', $new, '<i class="icon-checkbox-checked"></i>', '<i class="icon-checkbox-unchecked"></i>');
        echo '</div></div></div>';
    }
}
echo '</div>'; //.row
if ($sfs_one_tab)
    $sfs_portal_html = '<div class="form-horizontal">' . ob_get_clean() . '</div>';
echo '</div>'; //.form-horizontal


echo '</div>'; //.col-md-10 (Main columns)
echo '<div class="col-md-2">';


if (UserStudentID()) {
    $stu_img_info = DBGet(DBQuery('SELECT * FROM user_file_upload WHERE USER_ID=' . UserStudentID() . ' AND PROFILE_ID=3 AND SCHOOL_ID=' . UserSchool() . ' AND FILE_INFO=\'stuimg\' AND ID = (SELECT MAX(ID) AS LATEST_UPLOADED_IMG FROM user_file_upload WHERE USER_ID=' . UserStudentID() . ' AND PROFILE_ID=3)')); //  AND SYEAR=' . UserSyear() . '
}
if ($_REQUEST['student_id'] != 'new' && count($stu_img_info) > 0) {

    echo '<div width=150 align="center"><IMG src="data:image/jpeg;base64,' . base64_encode($stu_img_info[1]['CONTENT']) . '" width=150 class=pic>';
    if (User('PROFILE') == 'admin' && User('PROFILE') != 'student' && User('PROFILE') != 'parent')
        echo '<br><a href=Modules.php?modname=students/Upload.php?modfunc=edit class="btn btn-white btn-xs m-t-5"><b>' . _changePhoto . '</b></a></div>';
    else
        echo '</div>';
} else {
    if ($_REQUEST['student_id'] != 'new') {

        echo '<div align="center">' . _uploadStudentSPhoto . ':<br/><IMG SRC="assets/noimage.jpg?id=' . rand(6, 100000) . '" width=144 class=pic>';
        if (User('PROFILE') == 'admin' && User('PROFILE') != 'student' && User('PROFILE') != 'parent') {
            echo '<label class="fileUpload btn btn-primary btn-xs btn-block m-t-10"><span>' . _selectFile . '</span><input id="uploadBtn" type="file" name="file" class="upload" onchange="selectFile(this)" /></label>';
            echo '<div id="uploadFile"></div>';
        }
        echo '</div>'; // was left open: the blocks below ended up inside the first one
    } else {
        echo '<div align="center">' . _uploadStudentSPhoto . ':<br/><IMG SRC="assets/noimage.jpg?id=' . rand(6, 100000) . '" width=144 class=pic>';
        if (User('PROFILE') == 'admin' && User('PROFILE') != 'student' && User('PROFILE') != 'parent')
            echo '<label class="fileUpload btn_ btn btn-primary btn-block btn-xs"><span>' . _selectFile . '</span><input id="uploadBtn" type="file" name="file" class="upload" onchange="selectFile(this)" /></label>';
        echo '<div id="uploadFile"></div>';
    }
}

echo '</div>'; //.col-md-2
echo '</div>'; //.row
if ($sfs_one_tab)
    SfsRender(UserStudentID(), $sfs_portal_html);
//////////////Modal For Filter Save////////////////////
echo '<div id="modal_crop_image" class="modal fade">';
echo '<div class="modal-dialog">';
echo '<div class="modal-content">';
echo '<div class="modal-header">';
echo '<button type="button" class="close" data-dismiss="modal">×</button>';
echo '<h5 class="modal-title">' . _uploadPhoto . '</h5>';
echo '</div>';

echo '<div class="modal-body">';
echo '<div class="image-cropper-container content-group" id=div_img style="height: 400px;">
          <img src="" alt="" class="cropper" id="demo-cropper-image">
          
      </div>';
echo '<input type=hidden name=imgblob id=imgblob value=>';
echo '<input type="submit" class="btn btn-primary legitRipple" name="upbtn" value="' . _upload . '">';
echo '</div>'; //.modal-body

echo '</div>'; //.modal-content
echo '</div>'; //.modal-dialog
echo '</div>'; //.modal
?>
