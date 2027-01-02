<?php
// Number of class days of a marking period (« Nombre de jours de classe », shown on the report card
// as « Absences / Jours de classe »), counted from the calendar (user request 2027-01-01) instead of
// being typed in Marking Periods (school_quarters.DAYS).
//
// A class day is a day of the student's calendar (attendance_calendar, minutes > 0) between the
// period's start and end dates, that is not also a « Journée pédagogique », a « Rentrée des
// enseignants » or a « Congé férié »: the same rule as the student count of the Calendrier page
// (modules/schoolsetup/Calendar.php).
//
// School years before SCHOOL_DAYS_FROM_CALENDAR_SINCE keep the number typed at the time: the
// 2024-2025 calendar was not kept up to date (its Étape 3 has 100 days, 59 were typed), while
// 2025-2026 matches the typed numbers exactly.
define('SCHOOL_DAYS_FROM_CALENDAR_SINCE', 2025);

// The calendar to count for a student (their enrollment's calendar that year), else the school's
// default calendar that year; 0 if none.
function SchoolDaysCalendar($syear, $school_id, $student_id = 0)
{
    $syear = (int) $syear;
    $school_id = (int) $school_id;
    if ((int) $student_id > 0) {
        $r = DBGet(DBQuery("SELECT CALENDAR_ID FROM student_enrollment WHERE STUDENT_ID=" . (int) $student_id . " AND SYEAR=$syear AND SCHOOL_ID=$school_id AND CALENDAR_ID IS NOT NULL ORDER BY START_DATE DESC LIMIT 1"));
        if (!empty($r) && (int) $r[1]['CALENDAR_ID'] > 0)
            return (int) $r[1]['CALENDAR_ID'];
    }
    $r = DBGet(DBQuery("SELECT CALENDAR_ID FROM school_calendars WHERE SYEAR=$syear AND SCHOOL_ID=$school_id ORDER BY DEFAULT_CALENDAR='Y' DESC,CALENDAR_ID LIMIT 1"));
    return empty($r) ? 0 : (int) $r[1]['CALENDAR_ID'];
}

// Class days between two dates (inclusive) in a calendar
function SchoolDaysBetween($calendar_id, $syear, $start, $end)
{
    $calendar_id = (int) $calendar_id;
    $syear = (int) $syear;
    if ($calendar_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $end))
        return 0;
    $r = DBGet(DBQuery("SELECT COUNT(*) AS N FROM attendance_calendar a WHERE a.CALENDAR_ID=$calendar_id AND a.SYEAR=$syear AND a.MINUTES>0"
        . " AND a.SCHOOL_DATE BETWEEN '$start' AND '$end'"
        . " AND NOT EXISTS (SELECT 1 FROM calendar_events e WHERE e.SYEAR=$syear AND e.CALENDAR_ID IN ($calendar_id,0) AND e.SCHOOL_DATE=a.SCHOOL_DATE"
        . " AND TRIM(e.TITLE) IN ('Journée pédagogique','Rentrée des enseignants','Congé férié'))"));
    return (int) $r[1]['N'];
}

// Class days of a marking period, for a student's calendar when given. Before
// SCHOOL_DAYS_FROM_CALENDAR_SINCE: the typed number. '' for an unknown period.
function SchoolDaysForMP($marking_period_id, $student_id = 0)
{
    static $cache = array();
    $key = (int) $marking_period_id . '_' . (int) $student_id;
    if (isset($cache[$key]))
        return $cache[$key];
    $mp = DBGet(DBQuery("SELECT SYEAR,SCHOOL_ID,START_DATE,END_DATE,DAYS FROM school_quarters WHERE MARKING_PERIOD_ID=" . (int) $marking_period_id));
    if (empty($mp))
        return $cache[$key] = '';
    $mp = $mp[1];
    if ((int) $mp['SYEAR'] < SCHOOL_DAYS_FROM_CALENDAR_SINCE)
        return $cache[$key] = $mp['DAYS'];
    $cal = SchoolDaysCalendar($mp['SYEAR'], $mp['SCHOOL_ID'], $student_id);
    return $cache[$key] = SchoolDaysBetween($cal, $mp['SYEAR'], substr((string) $mp['START_DATE'], 0, 10), substr((string) $mp['END_DATE'], 0, 10));
}
